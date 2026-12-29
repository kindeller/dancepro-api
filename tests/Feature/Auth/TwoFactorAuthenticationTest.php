<?php

namespace Tests\Feature\Auth;

use App\Features\Auth\Services\TwoFactorAuthentication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_factor_is_inactive_by_default(): void
    {
        $user = User::factory()->staff()->create(['email' => 'admin@dancepro.test', 'password' => 'test-password']);

        $this->actingAs($user)->get(route('account.security'))->assertOk()->assertSee('Two-factor authentication is not currently available');
        auth()->logout();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'test-password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_pausing_two_factor_preserves_an_existing_enrolment_for_the_next_login(): void
    {
        config(['security.two_factor.enabled' => false, 'security.two_factor.enforced' => false]);
        $user = User::factory()->staff()->create(['password' => 'test-password', 'two_factor_confirmed_at' => now()]);
        $login = ['email' => $user->email, 'password' => 'test-password'];

        $this->post(route('login.store'), $login)->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->two_factor_confirmed_at);
        auth()->logout();

        config(['security.two_factor.enabled' => true, 'security.two_factor.enforced' => true]);
        $this->post(route('login.store'), $login)->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
    }

    public function test_enabled_two_factor_can_be_configured_and_challenges_the_next_login(): void
    {
        config()->set('security.two_factor.enabled', true);
        $user = User::factory()->staff()->create(['email' => 'secure@dancepro.test', 'password' => 'test-password']);

        $this->actingAs($user)->post(route('two-factor.begin'), ['current_password' => 'test-password'])->assertRedirect();
        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $code = (new Google2FA)->getCurrentOtp($user->two_factor_secret);
        $this->post(route('two-factor.confirm'), ['code' => $code])
            ->assertRedirect()
            ->assertSessionHas('two_factor_recovery_codes');
        $this->assertNotNull($user->refresh()->two_factor_confirmed_at);

        auth()->logout();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'test-password'])
            ->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Authentication code');
        $this->post(route('two-factor.verify'), ['code' => (new Google2FA)->getCurrentOtp($user->two_factor_secret)])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_can_retry_enforced_setup_save_recovery_codes_and_open_the_dashboard(): void
    {
        config()->set('security.two_factor.enabled', true);
        config()->set('security.two_factor.enforced', true);
        $admin = User::factory()->admin()->create(['password' => 'test-password']);

        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'test-password'])
            ->assertRedirect(route('account.security'));
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get(route('account.security'))->assertOk()->assertSee('Sign out')->assertDontSee('Continue to Dashboard');
        $this->post(route('two-factor.begin'), ['current_password' => 'test-password'])
            ->assertRedirect(route('account.security'));
        $this->get(route('account.security'))->assertOk()->assertSee('Confirm and enable');

        $secret = $admin->refresh()->two_factor_secret;
        $invalid = '000000';
        while (app(TwoFactorAuthentication::class)->verify($admin, $invalid)) {
            $invalid = sprintf('%06d', (int) $invalid + 1);
        }

        $this->post(route('two-factor.confirm'), ['code' => $invalid])
            ->assertRedirect(route('account.security'))->assertSessionHasErrors('code');
        $this->get(route('account.security'))->assertSee('That code did not match');
        $this->get(route('admin.dashboard'))->assertRedirect(route('account.security'));

        $code = (new Google2FA)->getCurrentOtp($secret);
        $this->post(route('two-factor.confirm'), ['code' => implode(' ', str_split($code, 3))])
            ->assertRedirect(route('account.security'))->assertSessionHas('two_factor_recovery_codes');
        $recoveryCode = session('two_factor_recovery_codes')[0];
        $this->get(route('account.security'))->assertOk()
            ->assertSee('Two-factor authentication is active')
            ->assertSee($recoveryCode)->assertSee('Continue to Dashboard')
            ->assertSee('href="'.route('admin.dashboard').'"', false)
            ->assertDontSee('Disable two-factor authentication');
        $this->get(route('admin.dashboard'))->assertOk();
        $this->get(route('account.security'))->assertDontSee($recoveryCode)->assertSee('Continue to Dashboard');
    }

    public function test_enforcement_redirects_an_unconfigured_user_to_security_setup(): void
    {
        config()->set('security.two_factor.enabled', true);
        config()->set('security.two_factor.enforced', true);
        $user = User::factory()->staff()->create();

        $this->actingAs($user)->get(route('admin.dashboard'))->assertRedirect(route('account.security'));
    }

    public function test_recovery_code_is_single_use(): void
    {
        config()->set('security.two_factor.enabled', true);
        $user = User::factory()->staff()->create();
        app(TwoFactorAuthentication::class)->begin($user);
        $plainCodes = app(TwoFactorAuthentication::class)->confirm($user->refresh(), (new Google2FA)->getCurrentOtp($user->two_factor_secret));
        $this->assertNotEmpty($plainCodes);
        $this->assertTrue(app(TwoFactorAuthentication::class)->useRecoveryCode($user->refresh(), $plainCodes[0]));
        $this->assertFalse(app(TwoFactorAuthentication::class)->useRecoveryCode($user->refresh(), $plainCodes[0]));
    }
}
