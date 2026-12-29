<?php

namespace App\Features\Customers\Controllers;

use App\Features\Customers\Requests\CustomerCompetitionsRequest;
use App\Features\Customers\Services\CustomerCompetitionAccess;
use App\Features\Customers\Services\CustomerMediaArchives;
use App\Features\Customers\Services\CustomerMediaReviewExamples;
use App\Features\Customers\Services\CustomerPurchasedMedia;
use App\Features\Customers\Services\PurchasedPhotoThumbnail;
use App\Features\Orders\Actions\RecordPurchasedMediaDownload;
use App\Features\Orders\Services\AuthorizePurchasedMediaDownload;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerMediaLibraryController extends Controller
{
    public function show(CustomerCompetitionsRequest $request, string $kind, string $event, CustomerPurchasedMedia $purchases, CustomerMediaReviewExamples $examples): Response
    {
        $owned = $purchases->forUser($request->user());
        $card = collect([...$owned['photos'], ...$owned['videos']])
            ->first(fn (array $entry) => $entry['kind'] === $kind && $entry['event']->uuid === $event);
        if ($card || ($kind === 'concert' && $purchases->hasAddedVideo($request->user(), $event))) {
            abort_unless($card['can_browse'] ?? true, 403);
            $album = $purchases->albumForUser($request->user(), $kind, $event, $request->validated('routine'), $request->validated('media', 'all'));
        } else {
            $review = $examples->forUser($request->user());
            $album = collect([...$review['photos'], ...$review['videos']])
                ->first(fn (array $entry) => $entry['kind'] === $kind && $entry['event']->uuid === $event);
            abort_unless($album, 404);
        }

        return response()->view('customers.media.library', $album)->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function thumbnail(CustomerCompetitionsRequest $request, string $kind, string $event, string $asset, CustomerPurchasedMedia $purchases, CustomerCompetitionAccess $access): StreamedResponse
    {
        $album = $purchases->albumForUser($request->user(), $kind, $event);
        if ($kind === 'competition') {
            $owned = $purchases->forUser($request->user());
            abort_unless(collect([...$owned['photos'], ...$owned['videos']])->contains(fn ($card) => $card['event']->uuid === $event && $card['can_browse']), 403);
        }
        $media = $album['assets']->firstWhere('uuid', $asset);
        abort_unless($media, 404);

        return app(PurchasedPhotoThumbnail::class)->response($media, $request->validated('size', 'thumbnail'));
    }

    public function downloadAll(CustomerCompetitionsRequest $request, string $kind, string $event, CustomerPurchasedMedia $purchases, CustomerMediaArchives $archives, RecordPurchasedMediaDownload $record): StreamedResponse|RedirectResponse
    {
        $album = $purchases->albumForUser($request->user(), $kind, $event, $request->validated('routine'), 'photos');
        $assets = $album['assets'];
        abort_if($assets->count() < 2, 404);
        foreach ($assets as $asset) {
            $entitlement = $album['entitlementByAsset']->get($asset->id);
            abort_unless($entitlement, 404);
            app(AuthorizePurchasedMediaDownload::class)->execute($request->user(), $entitlement, $asset);
        }
        abort_if($assets->count() > 1000 || $assets->contains(fn ($asset) => ! $asset->size_bytes) || $assets->sum('size_bytes') > 995_000_000, 422, 'This album is too large for one ZIP. Download individual files or use the split ZIPs in My Orders.');
        $archiveTitle = $album['selectedFolder']['title'] ?? $album['title'];
        $archive = $archives->request($request->user(), $kind, $event, $archiveTitle, $assets);
        if (! $archive) {
            return back()->with('status', 'Your archive is being prepared. Use Download all again shortly to collect it.');
        }
        foreach ($assets as $asset) {
            if ($entitlement = $album['entitlementByAsset']->get($asset->id)) {
                $record->execute($request->user(), $entitlement, $asset, $request);
            }
        }
        $archive->forceFill([
            'download_count' => $archive->download_count + 1,
            'last_download_at' => now(),
            'expires_at' => now()->addDays($archive->scope === 'shared' ? 30 : 2),
        ])->save();

        return Storage::disk($archive->storage_disk)->download($archive->storage_key, $archive->filename, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
