<?php

namespace App\Features\Orders\Jobs;

use App\Features\Orders\Models\Order;
use App\Features\Orders\Services\CustomerOrderDownloads;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

class PrepareOrderPhotoZip implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1200;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $orderId, public readonly string $part) {}

    public function handle(CustomerOrderDownloads $downloads): void
    {
        $downloads->build(Order::findOrFail($this->orderId), $this->part);
    }

    public function failed(?Throwable $exception): void
    {
        if ($order = Order::find($this->orderId)) {
            if ((Cache::get(app(CustomerOrderDownloads::class)->cacheKey($order, $this->part))['state'] ?? null) === 'ready') {
                return;
            }
            Cache::put(app(CustomerOrderDownloads::class)->cacheKey($order, $this->part), ['state' => 'failed'], now()->addMinutes(30));
        }
    }
}
