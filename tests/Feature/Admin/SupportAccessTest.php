<?php

namespace Tests\Feature\Admin;

use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Services\ConcertAccessSession;
use App\Features\Crew\Models\CrewProfile;
use App\Features\Customers\Models\CustomerInboxNotification;
use App\Features\Customers\Models\CustomerSupportRequest;
use App\Features\Studios\Models\Studio;
use App\Features\SupportAccess\Models\SupportSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupportAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_access_starts_without_an_explanation_by_default(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->customer()->create();
        $this->actingAs($admin)->post(route('support-access.store', $target))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('support_sessions', ['actor_id' => $admin->id, 'target_id' => $target->id, 'reason' => 'Administrator support access']);
    }

    public function test_support_edits_remain_available_but_opening_or_reading_notifications_preserves_unread_state(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->customer()->create();
        $notice = CustomerInboxNotification::create(['user_id' => $customer->id, 'source_key' => 'test:unread', 'type' => 'media_ready', 'subject' => 'Media ready', 'body' => 'Your photos are ready', 'occurred_at' => now()]);
        $this->start($admin, $customer);
        $this->get(route('customer.messages.index'))->assertOk()->assertSee('Notifications stay unread');
        $this->postJson(route('customer.messages.read', $notice))->assertSuccessful();
        $this->assertNull($notice->fresh()->read_at);
        $this->post(route('support-access.destroy'))->assertRedirect();
        $this->actingAs($customer)->postJson(route('customer.messages.read', $notice))->assertSuccessful();
        $this->assertNotNull($notice->fresh()->read_at);
    }

    private function start(User $admin, User $target): void
    {
        $this->actingAs($admin)->post(route('support-access.store', $target), ['reason' => 'Help with studio and gallery access'])->assertRedirect();
    }

    public function test_admin_can_act_as_customer_correct_profile_and_return_without_logging_in_as_customer(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->customer()->create();
        $remember = $customer->remember_token;
        $this->actingAs($admin)->get(route('admin.customers.index'))->assertOk()->assertSee(route('support-access.store', $customer), false);
        $this->get(route('support-access.create', $customer))->assertOk()->assertDontSee('Reason for support access');
        $this->start($admin, $customer);
        $this->get(route('customer.profile.edit'))->assertOk()->assertSee('Acting as '.$customer->name)->assertSee('Return to admin')->assertDontSee('Local test account switcher');
        $this->assertAuthenticatedAs($admin);
        $this->post(route('customer.profile.store'), [
            'action' => 'details', 'first_name' => 'Corrected', 'last_name' => 'Customer',
            'email' => $customer->email, 'current_password' => '', 'preferred_name' => 'Corrected', 'phone' => '0400000000',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Corrected Customer', $customer->fresh()->name);
        $this->assertNotSame('Corrected Customer', $admin->fresh()->name);
        $this->assertDatabaseHas('support_sessions', ['actor_id' => $admin->id, 'target_id' => $customer->id]);
        $this->assertDatabaseHas('support_session_actions', ['route' => 'customer.profile.store', 'response_status' => 302]);
        $this->assertSame($remember, $customer->fresh()->remember_token);
        $this->post(route('support-access.destroy'))->assertRedirect(route('admin.customers.index'));
        $this->assertNotNull(SupportSession::first()->ended_at);
        $this->get(route('admin.customers.index'))->assertOk()->assertDontSee('Acting as');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_only_admins_can_start_and_targets_must_be_active_and_not_self(): void
    {
        $customer = User::factory()->customer()->create();
        $admin = User::factory()->admin()->create();
        $this->actingAs($customer)->post(route('support-access.store', $admin), ['reason' => 'Escalate'])->assertForbidden();
        $this->actingAs($admin)->post(route('support-access.store', $admin), ['reason' => 'Self'])->assertUnprocessable();
        $inactive = User::factory()->customer()->inactive()->create();
        $this->post(route('support-access.store', $inactive), ['reason' => 'Inactive'])->assertUnprocessable();
        config(['security.support_access.require_reason' => true]);
        $this->post(route('support-access.store', $customer), [])->assertSessionHasErrors('reason');
        $this->get(route('support-access.create', $customer))->assertOk()->assertSee('Reason for support access');
        $this->assertDatabaseCount('support_sessions', 0);
    }

    public function test_sensitive_routes_and_nested_switches_are_blocked_even_for_an_admin_target(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->admin()->create();
        $this->start($admin, $target);
        foreach ([
            ['GET', '/account/security'], ['GET', '/admin'], ['GET', '/my/media/orders'],
            ['POST', '/my/checkout/account-cart'], ['POST', '/my/checkout/123/pay'],
            ['POST', '/my/competitions/123/checkout'], ['POST', '/my/studios/123/photo-cart/checkout'],
            ['GET', '/my/studios/123/invoices/123/token'], ['POST', '/my/studios/123/invoices/123/pay'],
            ['GET', '/crew/timesheets'], ['PUT', '/crew/profile/password'],
            ['POST', '/local/switch-account'], ['POST', '/logout'],
            ['POST', route('support-access.store', $admin)],
        ] as [$method, $url]) {
            $this->call($method, $url)->assertForbidden();
        }
        $this->assertDatabaseCount('support_sessions', 1);
        $this->assertDatabaseCount('orders', 0);
        $this->assertAuthenticatedAs($admin);
    }

    public function test_profile_cannot_change_email_or_submit_bank_details_and_bank_details_are_not_rendered(): void
    {
        $admin = User::factory()->admin()->create();
        $crew = User::factory()->crew()->create();
        $profile = CrewProfile::factory()->for($crew)->create(['bank_account_number' => '123456789', 'bank_bsb' => '123-456']);
        $this->start($admin, $crew);
        $this->get(route('crew.profile.edit'))->assertOk()->assertDontSee('123456789')->assertDontSee('123-456')->assertDontSee('name="bank_account_number"', false);
        $this->put(route('crew.profile.update'), ['email' => 'changed@example.test'])->assertForbidden();
        $this->put(route('crew.profile.update'), ['email' => $crew->email, 'bank_account_number' => '999'])->assertForbidden();
        $this->post(route('customer.profile.store'), ['action' => 'details', 'email' => 'changed@example.test'])->assertForbidden();
        $this->assertSame('123456789', $profile->fresh()->bank_account_number);
        $this->assertNotSame('changed@example.test', $crew->fresh()->email);
        $this->assertStringNotContainsString('123456789', json_encode(DB::table('support_session_actions')->get()));
    }

    public function test_expired_or_revoked_sessions_do_not_execute_a_pending_write_as_either_account(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->customer()->create();
        $this->start($admin, $target);
        $this->travel(31)->minutes();
        $this->post(route('customer.profile.store'), ['action' => 'dancer', 'name' => 'Must not save'])->assertRedirect(route('admin.customers.index'));
        $this->assertDatabaseCount('customer_dancers', 0);
        $this->assertNotNull(SupportSession::first()->ended_at);
        $this->travelBack();
        $this->start($admin, $target);
        $target->update(['is_active' => false]);
        $this->get(route('customer.profile.edit'))->assertRedirect(route('admin.customers.index'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_actor_bound_session_cannot_be_reused_by_another_account_and_target_permissions_apply(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->customer()->create();
        $this->start($admin, $target);
        $this->get(route('crew.profile.edit'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->post(route('customer.profile.store'), ['action' => 'dancer', 'name' => 'Must not save'])->assertRedirect(route('admin.customers.index'));
        $this->assertDatabaseCount('customer_dancers', 0);
    }

    public function test_message_centre_offers_support_access_for_customer_and_crew_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        foreach ([User::factory()->customer()->create(), User::factory()->crew()->create()] as $target) {
            $this->actingAs($admin)->get(route('admin.customers.index', ['q' => $target->email]))->assertOk()->assertSee(route('support-access.store', $target), false);
            $conversation = CustomerSupportRequest::create(['user_id' => $target->id, 'type' => 'general', 'subject' => 'Please help', 'message' => 'Account help', 'status' => 'pending', 'requested_at' => now(), 'context' => ['message_audience' => $target->type === 'customer' ? 'customer' : 'crew']]);
            $this->get(route('admin.messages.index', ['channel' => $target->type === 'customer' ? 'customer' : 'crew', 'thread' => $conversation->uuid]))->assertOk()->assertSee(route('support-access.store', $target), false);
        }
    }

    public function test_customer_cannot_inherit_admin_studio_access_or_session_concert_unlocks(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->customer()->create();
        $studio = Studio::factory()->create();
        $concert = Concert::factory()->published()->passwordProtected('secret-code')->create(['studio_id' => $studio->id]);
        $this->start($admin, $target);
        $this->get(route('customer.studio-communications.index', $studio))->assertForbidden();
        $this->get(route('customer.profile.studio', $studio))->assertForbidden();
        $request = Request::create('/');
        $request->setLaravelSession($this->app['session.store']);
        $request->session()->put('concert_access.'.$concert->uuid, true);
        $request->setUserResolver(fn () => $target);
        $request->attributes->set('support_session', SupportSession::first());
        $this->assertFalse(app(ConcertAccessSession::class)->allows($request, $concert));
    }

    public function test_actor_permission_revocation_ends_support_access(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->customer()->create();
        $this->start($admin, $target);
        $admin->update(['is_admin' => false]);
        $this->post(route('customer.profile.store'), ['action' => 'dancer', 'name' => 'Must not save'])->assertRedirect(route('login'));
        $this->assertDatabaseCount('customer_dancers', 0);
        $this->assertNotNull(SupportSession::first()->ended_at);
    }

    public function test_crew_profile_corrections_preserve_hidden_banking_details(): void
    {
        $admin = User::factory()->admin()->create();
        $crew = User::factory()->crew()->create();
        $profile = CrewProfile::factory()->for($crew)->create(['bank_account_number' => '123456789', 'bank_bsb' => '123-456']);
        $this->start($admin, $crew);
        $this->put(route('crew.profile.update'), [
            'email' => $crew->email, 'preferred_name' => 'Corrected', 'phone' => '0400000000',
            'address_line_1' => '1 Example Street', 'suburb' => 'Perth', 'state' => 'WA', 'postcode' => '6000',
            'working_with_children_number' => '12345', 'working_with_children_expiry' => '2028-01-01',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Corrected', $profile->fresh()->preferred_name);
        $this->assertSame('123456789', $profile->fresh()->bank_account_number);
        $this->assertSame('123-456', $profile->fresh()->bank_bsb);
    }
}
