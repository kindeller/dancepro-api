<?php

namespace App\Features\Customers\Jobs;

use App\Features\Customers\Services\CustomerMediaArchives;
use App\Features\Media\Models\MediaAsset;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class BuildCustomerMediaArchive implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public int $userId, public string $kind, public string $eventUuid, public string $title, public array $assets, public string $lock) {}

    public function handle(CustomerMediaArchives $archives): void
    {
        try {
            // Immutable disk/key snapshot of the authorised request, not a fresh
            // query that could silently include newly added, unpurchased assets.
            $assets = collect($this->assets)->map(fn (array $attributes) => (new MediaAsset)->newFromBuilder($attributes));
            $archives->archive(User::findOrFail($this->userId), $this->kind, $this->eventUuid, $this->title, $assets);
        } finally {
            Cache::forget($this->lock);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        Cache::forget($this->lock);
    }
}
