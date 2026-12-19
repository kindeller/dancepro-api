<?php

namespace App\Features\Media\Models;

use App\Features\Concerts\Models\Concert;
use App\Features\Media\Support\MediaCatalogueMode;
use App\Features\Media\Support\MediaCollectionStatus;
use App\Features\Media\Support\MediaCollectionVisibility;
use App\Features\Media\Support\MediaType;
use App\Models\User;
use App\Shared\Models\HasPublicUuid;
use Database\Factories\MediaCollectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['uuid', 'concert_id', 'competition_id', 'name', 'media_type', 'catalogue_mode', 'status', 'visibility', 'storage_disk', 'storage_prefix', 'manifest_key', 'created_by_user_id', 'idempotency_key', 'sort_order', 'published_at', 'archived_at', 'metadata'])]
class MediaCollection extends Model
{
    /** @use HasFactory<MediaCollectionFactory> */
    use HasFactory, HasPublicUuid, SoftDeletes;

    public function concert(): BelongsTo
    {
        return $this->belongsTo(Concert::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(MediaAsset::class);
    }

    public function usesManualOrder(): bool
    {
        return ($this->metadata['asset_order'] ?? null) === 'manual';
    }

    public function sortAssetsForDisplay(): void
    {
        if ($this->usesManualOrder()) {
            // Saved positions start at one. Newly uploaded, unranked assets follow them.
            $this->setRelation('assets', $this->assets->sortBy(
                fn (MediaAsset $asset) => $asset->sort_order ?: PHP_INT_MAX,
            )->values());

            return;
        }

        $this->setRelation('assets', $this->assets->sortBy(
            fn (MediaAsset $asset) => $asset->display_name ?? $asset->original_filename,
            SORT_NATURAL | SORT_FLAG_CASE,
        )->values());
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    protected function casts(): array
    {
        return [
            'media_type' => MediaType::class, 'catalogue_mode' => MediaCatalogueMode::class,
            'status' => MediaCollectionStatus::class, 'visibility' => MediaCollectionVisibility::class,
            'sort_order' => 'integer', 'published_at' => 'datetime', 'archived_at' => 'datetime', 'metadata' => 'array',
        ];
    }

    protected static function newFactory(): MediaCollectionFactory
    {
        return MediaCollectionFactory::new();
    }
}
