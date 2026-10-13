<?php

namespace App\Shared\Uploads\Models;

use App\Features\Studios\Models\StudioEventFile;
use App\Shared\Models\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DirectUpload extends Model
{
    use HasPublicUuid;

    protected $guarded = ['id'];

    public function studioFile(): BelongsTo
    {
        return $this->belongsTo(StudioEventFile::class, 'studio_event_file_id');
    }

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'completed_at' => 'datetime', 'size_bytes' => 'integer'];
    }
}
