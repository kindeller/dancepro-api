<?php

namespace App\Features\Concerts\Models;

use App\Features\Concerts\Support\ConcertAccessDeadline;
use App\Features\Studios\Models\Studio;
use App\Shared\Models\HasPublicUuid;
use App\Shared\Support\MediaAccessCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConcertCodeGroup extends Model
{
    use HasPublicUuid;

    protected $guarded = ['id'];

    protected $hidden = ['code_hash', 'code_encrypted'];

    public function studio(): BelongsTo
    {
        return $this->belongsTo(Studio::class);
    }

    public function concerts(): HasMany
    {
        return $this->hasMany(Concert::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(ConcertCodeGroupChange::class);
    }

    public function matches(string $code): bool
    {
        return MediaAccessCode::matches($this, $code, 'code_hash', 'code_encrypted');
    }

    public function streamEndsAt(): ?CarbonImmutable
    {
        return ConcertAccessDeadline::effective($this->postedStreamEndsAt());
    }

    public function downloadEndsAt(): ?CarbonImmutable
    {
        return ConcertAccessDeadline::effective($this->postedDownloadEndsAt());
    }

    public function postedStreamEndsAt(): ?CarbonImmutable
    {
        return $this->released_at?->toImmutable()->timezone(config('app.timezone'))->addMonthsNoOverflow(6);
    }

    public function postedDownloadEndsAt(): ?CarbonImmutable
    {
        return $this->released_at?->toImmutable()->timezone(config('app.timezone'))->addMonthsNoOverflow(12);
    }

    protected function casts(): array
    {
        return ['year' => 'integer', 'version' => 'integer', 'code_encrypted' => 'encrypted', 'released_at' => 'datetime'];
    }
}
