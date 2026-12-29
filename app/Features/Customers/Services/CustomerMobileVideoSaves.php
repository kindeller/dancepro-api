<?php

namespace App\Features\Customers\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Customers\Models\CustomerMobileMediaSave;
use App\Features\Media\Models\MediaAsset;
use App\Features\Orders\Models\OrderMediaEntitlement;
use App\Features\Orders\Services\AuthorizePurchasedMediaDownload;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CustomerMobileVideoSaves
{
    public function __construct(private readonly CustomerConcertAccess $concertAccess,
        private readonly AuthorizePurchasedMediaDownload $purchaseAccess,
        private readonly CustomerMobileVideoVersion $versions) {}

    public function authorize(User $user, Concert|OrderMediaEntitlement $access, MediaAsset $asset, bool $streaming = false): void
    {
        if ($access instanceof OrderMediaEntitlement) {
            $this->purchaseAccess->execute($user, $access, $asset);
        } else {
            abort_unless($streaming ? $this->concertAccess->allowsStreaming($user, $access) : $this->concertAccess->allows($user, $access), 403);
            abort_unless($asset->collection()->where('concert_id', $access->id)->where('status', 'published')->exists()
                && $asset->is_visible && $asset->status->value === 'available', 404);
        }
        abort_unless($asset->media_type->value === 'video', 404);
    }

    public function describe(User $user, Concert|OrderMediaEntitlement $access, MediaAsset $asset, string $intent = 'stream'): array
    {
        $this->authorize($user, $access, $asset, $intent === 'stream');
        $version = $this->versions->resolve($asset);
        unset($version['disk'], $version['key']);
        $route = $access instanceof Concert ? 'concerts.mobile-version' : 'gallery.mobile-version';

        return $version + ['intent' => $intent,
            'can_stream' => $access instanceof Concert ? $this->concertAccess->allowsStreaming($user, $access) : true,
            'content_url' => route('api.v1.customer.'.$route.'.content', [$access, $asset, 'intent' => $intent]),
            'save_url' => route('api.v1.customer.'.$route.'.save', [$access, $asset]),
            'can_save' => true, 'offline_expires_at' => null];
    }

    public function content(User $user, Concert|OrderMediaEntitlement $access, MediaAsset $asset, string $intent = 'stream')
    {
        $this->authorize($user, $access, $asset, $intent === 'stream');

        return $this->versions->content($this->versions->resolve($asset), $intent === 'download');
    }

    public function save(User $user, Concert|OrderMediaEntitlement $access, MediaAsset $asset, array $input): array
    {
        return DB::transaction(function () use ($user, $access, $asset, $input): array {
            // Serialise a user's retries before looking up the operation's receipt.
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $asset = MediaAsset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();
            $this->authorize($user, $access, $asset);
            $version = $this->versions->resolve($asset);
            abort_unless(hash_equals($version['version'], $input['version'])
                && hash_equals($version['checksum_sha256'], $input['checksum_sha256'])
                && $version['size_bytes'] === (int) $input['size_bytes'], 409, 'The cached file does not match the current mobile version. Refresh the mobile version before saving.');
            $identity = ['media_asset_id' => $asset->id,
                'concert_id' => $access instanceof Concert ? $access->id : null,
                'order_media_entitlement_id' => $access instanceof OrderMediaEntitlement ? $access->id : null,
                'version' => $version['version']];
            $receipt = CustomerMobileMediaSave::query()->where('user_id', $user->id)->where('idempotency_key', $input['idempotency_key'])->first();
            $created = $receipt === null;
            if ($receipt) {
                foreach ($identity as $field => $value) {
                    abort_unless($value === $receipt->$field, 409, 'This idempotency key was used for a different save.');
                }
            } else {
                $receipt = CustomerMobileMediaSave::create($identity + ['user_id' => $user->id,
                    'idempotency_key' => $input['idempotency_key'], 'checksum_sha256' => $version['checksum_sha256'],
                    'size_bytes' => $version['size_bytes'], 'authorized_at' => now()]);
            }

            return ['created' => $created, 'data' => ['uuid' => $receipt->uuid, 'asset_uuid' => $asset->uuid,
                'kind' => 'mobile_mp4', 'version' => $receipt->version, 'size_bytes' => $receipt->size_bytes,
                'authorized_at' => $receipt->authorized_at->toIso8601String(), 'offline_expires_at' => null,
                'transfer_required' => false]];
        });
    }
}
