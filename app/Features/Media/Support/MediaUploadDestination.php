<?php

namespace App\Features\Media\Support;

use App\Features\Media\Models\MediaCollection;
use Illuminate\Validation\ValidationException;

class MediaUploadDestination
{
    public function __construct(private readonly MediaStorageLayout $layout) {}

    public function ensureAllowed(string $disk): void
    {
        $uploadDisk = (string) config('media.upload_disk');
        $legacyDisk = (string) config('media.legacy_disk');

        if ($disk !== $uploadDisk || $uploadDisk === '' || $uploadDisk === $legacyDisk
            || $this->layout->conflict() !== null) {
            throw ValidationException::withMessages(['storage_disk' => 'Uploads are permitted only on the dedicated media upload disk, never legacy storage.']);
        }
    }

    public function ensureCollectionAllowed(MediaCollection $collection): void
    {
        $this->ensureAllowed($collection->storage_disk);

        if ($collection->catalogue_mode !== MediaCatalogueMode::Managed || $collection->media_type !== MediaType::Video) {
            throw ValidationException::withMessages(['collection' => 'Uploads require a managed video collection.']);
        }
    }

    public function ensureCompetitionAllowed(string $disk): void
    {
        $competitionDisk = (string) config('media.competition_disk');

        if ($disk === '' || $disk !== $competitionDisk || ! config("filesystems.disks.{$disk}") || $this->layout->conflict() !== null) {
            throw ValidationException::withMessages([
                'storage_disk' => 'Competition videos must stay on the configured competition media disk.',
            ]);
        }
    }
}
