<?php

namespace App\Features\Orders\Models;

use App\Features\Media\Models\MediaAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class OrderMediaEntitlement extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (self $entitlement): void {
            $entitlement->uuid ??= (string) Str::uuid();
        });
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(MediaAsset::class, 'order_media_entitlement_assets');
    }

    public function assetDownloads(): HasMany
    {
        return $this->hasMany(OrderMediaAssetDownload::class);
    }

    protected function casts(): array
    {
        return ['ready_at' => 'datetime', 'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'first_download_at' => 'datetime', 'last_download_at' => 'datetime',
            'download_count' => 'integer'];
    }
}
