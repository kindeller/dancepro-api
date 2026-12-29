<?php

namespace App\Features\Customers\Actions;

use App\Features\Customers\Models\MediaAccessCodeFailure;

class PruneMediaCodeFailures
{
    public function execute(): int
    {
        return MediaAccessCodeFailure::query()->where('expires_at', '<=', now())->delete();
    }
}
