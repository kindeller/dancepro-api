<?php

namespace App\Features\Customers\Models;

use App\Models\User;
use App\Shared\Models\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaAccessCodeFailure extends Model
{
    use HasPublicUuid;

    protected $guarded = ['id'];

    protected $hidden = ['entered_code'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['entered_code' => 'encrypted', 'occurred_at' => 'datetime', 'expires_at' => 'datetime', 'year' => 'integer'];
    }
}
