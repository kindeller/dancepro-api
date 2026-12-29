<?php

namespace Tests\Feature\Auth;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UploaderLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['security.two_factor.enabled' => true, 'security.two_factor.enforced' => true]);
    }

    public function test_crew_sign_in_without_setup_and_can_only_use_uploader_routes(): void
    {
        $user = User::factory()->crew()->create(['password' => 'test-passphrase']);
        CrewProfile::factory()->for($user)->create();

        $response = $this->postJson('/api/uploader/login', [
            'email' => $user->email, 'password' => 'test-passphrase', 'abilities' => ['*'],
        ])->assertOk()->assertJsonPath('data.user', ['name' => $user->name])
            ->assertJsonStructure(['data' => ['token', 'expires_at']]);

        $token = $user->tokens()->sole();
        $this->assertSame(['mac-uploader'], $token->abilities);
        $this->assertTrue($token->expires_at->isFuture());
        $this->withToken($response->json('data.token'));
        $this->getJson('/api/staff/programme-events')->assertOk();
        $event = SchedulingEvent::create(['name' => 'Unassigned', 'event_type' => 'concert', 'event_date' => now()]);
        $this->getJson("/api/staff/events/{$event->uuid}/programme")->assertForbidden();
        $this->getJson("/api/staff/events/{$event->uuid}/paired-videos/v1/capability")->assertForbidden();
        foreach (['auth/me', 'v1/auth/me', 'download-links', 'competitions/objects', 'staff/studios'] as $path) {
            $this->getJson('/api/'.$path)->assertForbidden();
        }
        $this->postJson('/api/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_admin_with_crew_profile_can_sign_in_without_code_but_other_logins_still_require_it(): void
    {
        $user = User::factory()->staff()->create(['password' => 'test-passphrase', 'two_factor_confirmed_at' => now()]);
        CrewProfile::factory()->for($user)->create();
        $login = ['email' => $user->email, 'password' => 'test-passphrase', 'device_name' => 'DancePro Mac Uploader'];

        $this->postJson('/api/auth/login', $login)->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', $login)->assertUnprocessable();
        $response = $this->postJson('/api/uploader/login', $login)->assertOk();
        $this->assertSame(['mac-uploader'], $user->tokens()->sole()->abilities);
        $this->assertNotNull($user->refresh()->two_factor_confirmed_at);
        $this->withToken($response->json('data.token'));
        $this->getJson('/api/staff/programme-events')->assertOk();
        $this->getJson('/api/download-links')->assertForbidden();
        $event = SchedulingEvent::create(['name' => 'Concert', 'event_type' => 'concert', 'event_date' => now()]);
        $this->postJson("/api/staff/events/{$event->uuid}/paired-videos/v1/batches", [])
            ->assertUnprocessable()->assertJsonValidationErrors(['files']);
        $user->crewProfile()->delete();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/staff/programme-events')->assertForbidden();
    }

    public function test_sign_in_is_rate_limited(): void
    {
        $login = ['email' => 'uploader@example.test', 'password' => 'incorrect'];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/uploader/login', $login)->assertUnauthorized();
        }
        $this->postJson('/api/uploader/login', $login)->assertTooManyRequests();
    }

    public function test_invalid_credentials_inactive_users_and_accounts_without_a_crew_profile_are_rejected(): void
    {
        $inactive = User::factory()->crew()->inactive()->create(['password' => 'test-passphrase']);
        CrewProfile::factory()->for($inactive)->create();
        $admin = User::factory()->staff()->create(['password' => 'test-passphrase']);
        $customer = User::factory()->customer()->create(['password' => 'test-passphrase']);

        $this->postJson('/api/uploader/login', [])->assertUnprocessable();
        $this->postJson('/api/uploader/login', ['email' => $inactive->email, 'password' => 'incorrect'])->assertUnauthorized();
        foreach ([$admin, $customer, $inactive] as $user) {
            $this->postJson('/api/uploader/login', ['email' => $user->email, 'password' => 'test-passphrase'])->assertForbidden();
        }
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
