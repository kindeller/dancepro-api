<?php

namespace App\Features\Concerts\Models;

use App\Features\Bookings\Models\ConcertBookingItem;
use App\Features\Bookings\Support\ConcertBookingItemType;
use App\Features\Concerts\Services\ConcertProgrammes;
use App\Features\Concerts\Support\ConcertAccessDeadline;
use App\Features\Concerts\Support\ConcertStatus;
use App\Features\Customers\Services\CustomerConcertGallery;
use App\Features\Downloads\Models\DownloadLink;
use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Models\MediaPriceList;
use App\Features\Studios\Models\Studio;
use App\Models\User;
use App\Shared\Models\HasPublicUuid;
use App\Shared\Support\LocalMediaUrl;
use App\Shared\Support\MediaAccessCode;
use Carbon\CarbonImmutable;
use Database\Factories\ConcertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Hash;

#[Fillable(['uuid', 'studio_id', 'concert_booking_item_id', 'media_price_list_id', 'booking_programme_path_synced', 'name', 'slug', 'status', 'event_date', 'event_end_date', 'venue_name', 'description', 'cover_image_url', 'cover_image_storage_key', 'cover_image_revision', 'cover_image_mime_type', 'brand_color', 'is_enabled', 'requires_approval', 'approved_at', 'approved_by_user_id', 'available_from', 'available_until', 'program_url', 'program_storage_key', 'program_revision', 'program_mime_type', 'external_gallery_url', 'storage_disk', 'storage_prefix', 'access_password_hash', 'access_password_encrypted', 'published_at', 'archived_at', 'created_by_user_id', 'updated_by_user_id', 'legacy_id', 'notes'])]
class Concert extends Model
{
    /** @use HasFactory<ConcertFactory> */
    use HasFactory, HasPublicUuid, SoftDeletes;

    protected $hidden = ['access_password_hash', 'access_password_encrypted'];

    public function studio(): BelongsTo
    {
        return $this->belongsTo(Studio::class);
    }

    public function codeGroup(): BelongsTo
    {
        return $this->belongsTo(ConcertCodeGroup::class, 'concert_code_group_id');
    }

    public function bookingItem(): BelongsTo
    {
        return $this->belongsTo(ConcertBookingItem::class, 'concert_booking_item_id');
    }

    public function isDressRehearsal(): bool
    {
        return $this->bookingItem?->item_type === ConcertBookingItemType::DressRehearsal;
    }

    public function photoGalleryTitle(): string
    {
        return $this->isDressRehearsal() ? 'Dress Rehearsal Portraits' : $this->name;
    }

    public function mediaCollections(): HasMany
    {
        return $this->hasMany(MediaCollection::class);
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(MediaPriceList::class, 'media_price_list_id');
    }

    public function accessGrants(): HasMany
    {
        return $this->hasMany(ConcertAccessGrant::class);
    }

    public function accesses(): HasMany
    {
        return $this->hasMany(ConcertAccess::class);
    }

    public function downloadLinks(): HasMany
    {
        return $this->hasMany(DownloadLink::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function isPubliclyAvailable(): bool
    {
        return $this->is_enabled
            && $this->status === ConcertStatus::Published
            && ($this->concert_booking_item_id === null || $this->bookingItem?->cancelled_at === null)
            && (! $this->requires_approval || $this->approved_at !== null)
            && ($this->available_from === null || $this->available_from->isPast())
            && ($this->available_until === null || $this->availabilityEndsAt()->isFuture());
    }

    public function hasReleasedVideo(): bool
    {
        if (! $this->isPubliclyAvailable() || $this->isDressRehearsal()) {
            return false;
        }
        $booking = $this->bookingItem?->booking;
        if ($booking && ! $booking->wants_concert_videography) {
            return false;
        }

        return $this->mediaCollections()->where('media_type', 'video')->where('status', 'published')
            ->whereHas('assets', fn ($query) => $query->where('media_type', 'video')
                ->where('status', 'available')->where('is_visible', true))->exists();
    }

    public function availabilityEndsAt(): ?CarbonImmutable
    {
        return ConcertAccessDeadline::effective($this->available_until);
    }

    public function isPhotoGalleryAvailable(): bool
    {
        if ($this->isPubliclyAvailable()) {
            return true;
        }

        // Native photos can be explicitly released while the concert video is still a draft.
        // This never grants video playback, which keeps using isPubliclyAvailable().
        return $this->status === ConcertStatus::Draft
            && $this->bookingItem?->approval_status === 'approved'
            && $this->bookingItem->cancelled_at === null
            && $this->bookingItem->schedulingEvent?->cancelled_at === null
            && $this->mediaCollections()->where('media_type', 'photo')->where('status', 'published')
                ->whereIn('visibility', ['customer', 'public'])->whereNotNull('published_at')->exists();
    }

    public function requiresPassword(): bool
    {
        return $this->access_password_hash !== null || $this->concert_code_group_id !== null;
    }

    public function coverImageForDisplay(): ?string
    {
        return app(LocalMediaUrl::class)->display($this->cover_image_url);
    }

    public function eventName(): string
    {
        return trim($this->bookingItem?->title ?? '') ?: $this->name;
    }

    public function programForDisplay(): ?string
    {
        if (app(ConcertProgrammes::class)->source($this)) {
            return route('concerts.program', $this);
        }

        return app(LocalMediaUrl::class)->display($this->program_url);
    }

    public function photoGalleryForDisplay(): ?string
    {
        if ($this->isPhotoGalleryAvailable() && app(CustomerConcertGallery::class)->hasNativeAlbums($this)) {
            return route('customer.concerts.photos.show', $this);
        }

        return $this->galleryForDisplay();
    }

    public function galleryForDisplay(): ?string
    {
        return app(LocalMediaUrl::class)->display($this->external_gallery_url);
    }

    public function passwordMatches(string $password): bool
    {
        if ($this->concert_code_group_id !== null) {
            return $this->codeGroup?->downloadEndsAt()?->isFuture() && $this->codeGroup->matches($password);
        }

        return MediaAccessCode::matches($this, $password, 'access_password_hash', 'access_password_encrypted');
    }

    protected function accessPasswordHash(): Attribute
    {
        return Attribute::set(fn (?string $value) => $value === null || Hash::needsRehash($value) ? ($value === null ? null : Hash::make(MediaAccessCode::normalize($value))) : $value);
    }

    protected function casts(): array
    {
        return [
            'status' => ConcertStatus::class,
            'access_password_encrypted' => 'encrypted',
            'event_date' => 'date', 'event_end_date' => 'date',
            'published_at' => 'datetime', 'archived_at' => 'datetime',
            'is_enabled' => 'boolean', 'requires_approval' => 'boolean', 'approved_at' => 'datetime',
            'available_from' => 'datetime', 'available_until' => 'datetime',
        ];
    }

    protected static function newFactory(): ConcertFactory
    {
        return ConcertFactory::new();
    }
}
