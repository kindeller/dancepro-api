<?php

namespace App\Features\Customers\Models;

use App\Shared\Models\HasPublicUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['uuid', 'user_id', 'studio_id', 'code_hash', 'revoked_at'])]
class CustomerConcertCodeRegistration extends Model
{
    use HasPublicUuid;

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['revoked_at' => 'datetime'];
    }
}
