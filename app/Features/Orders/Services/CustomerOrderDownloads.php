<?php

namespace App\Features\Orders\Services;

use App\Features\Customers\Models\CustomerMediaArchive;
use App\Features\Customers\Services\CustomerMediaArchives;
use App\Features\Media\Models\MediaAsset;
use App\Features\Orders\Actions\RecordPurchasedMediaDownload;
use App\Features\Orders\Jobs\PrepareOrderPhotoZip;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderMediaEntitlement;
use App\Features\Orders\Support\OrderStatus;
use App\Features\Payments\Services\CustomerMediaNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerOrderDownloads
{
    public const PART_BYTES = 995_000_000; // Leave room for ZIP headers beneath the 1 GB ceiling.

    public const PART_FILES = 1000;

    public function available(Order $order): Builder
    {
        return MediaAsset::query()
            ->join('order_media_entitlement_assets as links', 'links.media_asset_id', '=', 'media_assets.id')
            ->join('order_media_entitlements as access', 'access.id', '=', 'links.order_media_entitlement_id')
            ->join('order_items as lines', 'lines.id', '=', 'access.order_item_id')
            ->where('lines.order_id', $order->id)
            ->whereRaw($this->isPaid($order) ? '1 = 1' : '1 = 0')
            ->whereNull('access.revoked_at')->whereNotNull('access.ready_at')->where('access.expires_at', '>', now())
            ->whereColumn('access.media_type', 'media_assets.media_type')->where('media_assets.status', 'available')
            ->where(function (Builder $query): void {
                $query->where('media_assets.media_type', 'photo')
                    ->orWhereHas('collection', function (Builder $collection): void {
                        $collection->whereNull('metadata->source')->orWhere('metadata->source', '!=', 'competition_video_upload')
                            ->orWhere(function (Builder $released): void {
                                $released->where('status', 'published')->whereIn('visibility', ['customer', 'public'])
                                    ->where('media_assets.is_visible', true);
                            });
                    });
            })
            ->select('media_assets.*')->selectRaw('MIN(access.id) as entitlement_id')
            ->groupBy('media_assets.id')->orderBy('media_assets.id');
    }

    public function isPaid(Order $order): bool
    {
        return $order->paid_at !== null && in_array($order->status, [OrderStatus::Paid, OrderStatus::Fulfilled], true);
    }

    /** Deterministic, bounded photo bundles. Unknown/oversize files stay individual downloads. */
    public function parts(Order $order): array
    {
        $parts = [];
        $current = ['ids' => [], 'bytes' => 0];
        foreach ($this->available($order)->where('media_assets.media_type', 'photo')->select('media_assets.id', 'media_assets.uuid', 'media_assets.size_bytes', 'media_assets.updated_at')->cursor() as $asset) {
            if (! $asset->size_bytes || $asset->size_bytes > self::PART_BYTES) {
                continue;
            }
            if (count($current['ids']) >= self::PART_FILES || $current['bytes'] + $asset->size_bytes > self::PART_BYTES) {
                $parts[] = $this->describe($order, $current);
                $current = ['ids' => [], 'bytes' => 0];
            }
            $current['ids'][] = $asset->id;
            $current['bytes'] += $asset->size_bytes;
            $current['versions'][] = [$asset->uuid, $asset->size_bytes, $asset->updated_at?->toIso8601String()];
        }
        if ($current['ids']) {
            $parts[] = $this->describe($order, $current);
        }

        return array_sum(array_map(fn (array $part): int => count($part['ids']), $parts)) > 10 ? $parts : [];
    }

    public function cacheKey(Order $order, string $part): string
    {
        return 'order-photo-zip:'.$order->uuid.':'.$part;
    }

    private function describe(Order $order, array $part): array
    {
        $part['key'] = hash('sha256', json_encode($part['versions']));
        unset($part['versions']);
        $status = Cache::get($this->cacheKey($order, $part['key']), ['state' => 'new']);
        if (($status['state'] ?? null) === 'ready' && ! $this->archive($order, $status)) {
            $status = ['state' => 'new'];
        }
        $part['state'] = $status['state'];
        $part['message'] = match ($status['state']) {
            'queued' => 'Queued for preparation. You can leave this page and return later.',
            'processing' => 'Preparing your ZIP in the background. You can leave this page and return later.',
            'ready' => 'Your ZIP is ready to download.',
            'failed' => 'This ZIP could not be prepared. Try again, or download individual files below.',
            default => 'Ready to prepare. Your individual files are available below.',
        };

        return $part;
    }

    public function prepare(Order $order, string $part): void
    {
        $plan = collect($this->parts($order))->firstWhere('key', $part);
        abort_unless($plan, 404);
        if (in_array($plan['state'], ['queued', 'processing', 'ready'], true)) {
            return;
        }
        Cache::lock($this->cacheKey($order, $part).':request', 10)->get(function () use ($order, $part): void {
            $status = Cache::get($this->cacheKey($order, $part));
            if (in_array($status['state'] ?? null, ['queued', 'processing'], true)
                || (($status['state'] ?? null) === 'ready' && $this->archive($order, $status))) {
                return;
            }
            Cache::put($this->cacheKey($order, $part), ['state' => 'queued', 'request_uuid' => (string) Str::uuid()], now()->addMinutes(30));
            try {
                PrepareOrderPhotoZip::dispatch($order->id, $part)->onConnection('media-archives')->onQueue('media-archives');
            } catch (\Throwable $exception) {
                Cache::forget($this->cacheKey($order, $part));
                throw $exception;
            }
        });
    }

    public function build(Order $order, string $part): void
    {
        $plans = collect($this->parts($order));
        $plan = $plans->firstWhere('key', $part);
        abort_unless($plan, 404);
        $partNumber = $plans->search(fn ($entry) => $entry['key'] === $part) + 1;
        $assets = $this->available($order)->whereIn('media_assets.id', $plan['ids'])->get();
        foreach ($assets as $asset) {
            app(AuthorizePurchasedMediaDownload::class)->execute($order->user, OrderMediaEntitlement::findOrFail($asset->entitlement_id), $asset);
        }
        $requestUuid = Cache::get($this->cacheKey($order, $part))['request_uuid'] ?? (string) Str::uuid();
        Cache::put($this->cacheKey($order, $part), ['state' => 'processing', 'request_uuid' => $requestUuid], now()->addMinutes(30));
        $archive = app(CustomerMediaArchives::class)->archive($order->user, 'order', $order->uuid,
            'DancePro Order '.$order->displayNumber().' Photos Part '.$partNumber, $assets, self::PART_BYTES);
        Cache::put($this->cacheKey($order, $part), ['state' => 'ready', 'archive_id' => $archive->id, 'request_uuid' => $requestUuid], now()->addDays(2));
        app(CustomerMediaNotifications::class)->zipReady($order->user, $archive,
            'Order '.$order->displayNumber().' photos, part '.$partNumber,
            route('customer.checkout.show', $order).'#downloads', $requestUuid, $order);
    }

    private function archive(Order $order, array $status): ?CustomerMediaArchive
    {
        $archive = CustomerMediaArchive::whereKey($status['archive_id'] ?? null)
            ->where('user_id', $order->user_id)->where('kind', 'order')->where('event_uuid', $order->uuid)
            ->where('expires_at', '>', now())->first();

        return $archive && Storage::disk($archive->storage_disk)->exists($archive->storage_key) ? $archive : null;
    }

    public function download(Request $request, Order $order, string $part): StreamedResponse
    {
        abort_unless($order->user_id === $request->user()->id && $this->isPaid($order), 404);
        $plan = collect($this->parts($order))->firstWhere('key', $part);
        abort_unless($plan, 404);
        $archive = $this->archive($order, Cache::get($this->cacheKey($order, $part), []));
        abort_unless($archive, 409, 'Please prepare this photo ZIP before downloading it.');
        $assets = $this->available($order)->whereIn('media_assets.id', $plan['ids'])->get();
        $entitlements = OrderMediaEntitlement::whereIn('id', $assets->pluck('entitlement_id'))->get()->keyBy('id');
        foreach ($assets as $asset) {
            app(AuthorizePurchasedMediaDownload::class)->execute($request->user(), $entitlements[$asset->entitlement_id], $asset);
        }
        foreach ($assets as $asset) {
            app(RecordPurchasedMediaDownload::class)->execute($request->user(), $entitlements[$asset->entitlement_id], $asset, $request);
        }
        $archive->increment('download_count');
        $archive->update(['last_download_at' => now()]);

        return Storage::disk($archive->storage_disk)->download($archive->storage_key, $archive->filename,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
