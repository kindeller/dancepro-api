<?php

namespace App\Features\Media\Actions;

use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Support\MediaCollectionStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveConcertMediaOrder
{
    /** @param  list<string>  $assetUuids */
    public function execute(MediaCollection $collection, string $mode, array $assetUuids): void
    {
        DB::transaction(function () use ($collection, $mode, $assetUuids): void {
            $collection = MediaCollection::query()->lockForUpdate()->findOrFail($collection->getKey());

            if ($collection->archived_at || $collection->status === MediaCollectionStatus::Archived) {
                throw ValidationException::withMessages(['mode' => 'Archived collections cannot be reordered.']);
            }

            if ($mode === 'manual') {
                $assets = $collection->assets()->lockForUpdate()->get()->keyBy('uuid');

                if ($assets->count() !== count($assetUuids) || $assets->keys()->diff($assetUuids)->isNotEmpty()) {
                    throw ValidationException::withMessages(['assets' => 'The video list changed. Refresh and try again.']);
                }

                foreach ($assetUuids as $index => $uuid) {
                    $assets[$uuid]->update(['sort_order' => $index + 1]);
                }
            }

            $collection->update(['metadata' => [
                ...($collection->metadata ?? []),
                'asset_order' => $mode,
            ]]);
        });
    }
}
