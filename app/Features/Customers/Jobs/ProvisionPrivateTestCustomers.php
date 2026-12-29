<?php

namespace App\Features\Customers\Jobs;

use App\Features\Customers\Actions\CreateCustomerAccount;
use App\Features\Deployment\Services\PrivateTestConfiguration;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ProvisionPrivateTestCustomers implements ShouldQueue
{
    use Queueable;

    // Independent random test credentials. Only bcrypt hashes belong here.
    private const CUSTOMERS = [
        'granted.customer@dancepro.test' => ['Avery Rowan', '$2y$12$SGuep.4/mQm49524khUKgu4ztFzzL4BxikaFL9cIgM8Hv5vRoWvoy'],
        'ungranted.customer@dancepro.test' => ['Jordan Wren', '$2y$12$rFuv9cee.llPY67vOUlGYeRVKmqyKxK0GNY4zr3kCoah/E/isw9G.'],
        'orders.customer@dancepro.test' => ['Riley Cove', '$2y$12$B/IoYzBylV1CNE/7uh/b9.RXLSoA.bvdTGHqczk/yTSDQO7LAz2MC'],
    ];

    public function handle(CreateCustomerAccount $create): void
    {
        if (! app()->environment('production') || config('app.debug')
            || now('UTC')->gte('2027-01-05 00:00:00') || PrivateTestConfiguration::errors()) {
            return;
        }

        DB::transaction(function () use ($create) {
            foreach (self::CUSTOMERS as $email => [$name, $hash]) {
                if (User::withTrashed()->where('email', $email)->orWhere('pending_email', $email)->exists()) {
                    continue;
                }

                $customer = $create->execute([
                    'name' => $name, 'email' => $email, 'password' => $hash,
                ], 'private_test');
                $customer->forceFill(['email_verified_at' => now(), 'onboarding_completed_at' => now()])->saveOrFail();
            }
        });
    }
}
