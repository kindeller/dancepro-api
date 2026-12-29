<?php

namespace Tests\Feature\Customers;

use App\Features\Customers\Jobs\ProvisionPrivateTestCustomers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PrivateTestCustomersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 12, 29));
        Hash::driver()->setRounds(12);
        config([
            'app.debug' => false, 'mail.default' => 'array',
            'services.google_maps.browser_key' => '', 'services.google_maps.server_key' => '',
            'mobile.push.gateway_url' => '', 'mobile.push.gateway_token' => '',
            'concerts.playback.cloudfront.cookie_domain' => '',
        ]);
    }

    public function test_only_v3_migrations_queue_setup_during_the_test_window(): void
    {
        Queue::fake();
        $migration = require database_path('migrations/2026_12_29_191500_prepare_private_my_media_customers.php');
        $migration->up();
        $this->app['env'] = 'production';
        $migration->up();
        Queue::assertNothingPushed();

        app()->useEnvironmentPath('/etc/dancepro-migrations');
        $migration->up();
        Queue::assertPushedOn('default', ProvisionPrivateTestCustomers::class);
        $this->travel(10)->days();
        $migration->up();
        Queue::assertPushed(ProvisionPrivateTestCustomers::class, 1);
    }

    public function test_private_customers_can_open_my_media_without_mail_or_staff_access(): void
    {
        Notification::fake();
        $this->app['env'] = 'production';
        ProvisionPrivateTestCustomers::dispatchSync();
        ProvisionPrivateTestCustomers::dispatchSync();
        $this->app['env'] = 'testing';

        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('customer_profiles', 3);
        $hashes = [];
        foreach (['granted', 'ungranted', 'orders'] as $key) {
            $user = User::where('email', $key.'.customer@dancepro.test')->sole();
            $this->assertTrue($user->hasVerifiedEmail() && $user->canAccessCustomer());
            $this->assertFalse($user->canAccessAdmin() || $user->canAccessCrew());
            $this->assertSame('private_test', $user->customerProfile->registration_source);
            $this->assertSame('bcrypt', Hash::info($user->password)['algoName']);
            $hashes[] = $user->password;
            $this->flushSession();
            $this->actingAs($user)->get(route('customer.media.index'))->assertOk();
        }
        $this->assertCount(3, array_unique($hashes));
        Notification::assertNothingSent();
    }

    public function test_existing_pending_and_deleted_addresses_are_untouched(): void
    {
        $unverified = User::factory()->unverified()->create(['email' => 'granted.customer@dancepro.test']);
        $pending = User::factory()->create(['pending_email' => 'orders.customer@dancepro.test']);
        $deleted = User::factory()->create(['email' => 'ungranted.customer@dancepro.test']);
        $deleted->delete();
        $this->app['env'] = 'production';
        ProvisionPrivateTestCustomers::dispatchSync();
        $this->assertNull($unverified->fresh()->email_verified_at);
        $this->assertSame($unverified->password, $unverified->fresh()->password);
        $this->assertSame($pending->pending_email, $pending->fresh()->pending_email);
        $this->assertSoftDeleted($deleted);
        $this->assertDatabaseCount('users', 3);
    }

    public function test_worker_refuses_other_environments_live_mail_and_stale_jobs(): void
    {
        ProvisionPrivateTestCustomers::dispatchSync();
        $this->app['env'] = 'production';
        config(['mail.default' => 'smtp']);
        ProvisionPrivateTestCustomers::dispatchSync();
        config(['mail.default' => 'array']);
        $this->travel(10)->days();
        ProvisionPrivateTestCustomers::dispatchSync();
        $this->assertDatabaseCount('users', 0);
    }
}
