<?php

namespace App\Features\Customers\Services;

use App\Features\Media\Models\MediaAsset;
use App\Features\Orders\Models\OrderMediaEntitlement;
use App\Features\Orders\Services\AuthorizePurchasedMediaDownload;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerPurchasedPhotoPreview
{
    public function __construct(private readonly AuthorizePurchasedMediaDownload $authorize) {}

    public function response(User $user, OrderMediaEntitlement $entitlement, MediaAsset $asset): StreamedResponse
    {
        $asset = $this->authorize->execute($user, $entitlement, $asset);
        abort_unless($asset->media_type->value === 'photo' && $asset->is_visible, 404);
        $disk = Storage::disk($asset->storage_disk);
        abort_unless($disk->exists($asset->storage_key), 404);

        // Read the existing clean original. Previewing is not recorded as a download.
        return $disk->response($asset->storage_key, $asset->original_filename, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ], 'inline');
    }
}
