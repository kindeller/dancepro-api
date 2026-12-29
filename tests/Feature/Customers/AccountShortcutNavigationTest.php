<?php

namespace Tests\Feature\Customers;

use App\Features\Bookings\Models\ConcertBooking;
use App\Features\Crew\Models\CrewProfile;
use App\Features\Customers\Models\CustomerMediaSelection;
use App\Features\Customers\Services\StudioCommunicationHistory;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\StudioBilling\Models\StudioInvoice;
use App\Features\Studios\Models\Studio;
use App\Features\Studios\Models\StudioAccountAccess;
use App\Features\Tracking\Models\StudioConversationMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountShortcutNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_shortcuts_are_shared_across_public_pages_and_isolated_by_account(): void
    {
        $event = SchedulingEvent::create(['name' => 'Competition', 'event_type' => 'competition', 'event_date' => today()]);
        foreach (['customer', 'crew', 'staff', 'admin'] as $type) {
            $user = User::factory()->{$type}()->create();
            if ($type === 'crew') {
                CrewProfile::factory()->create(['user_id' => $user->id]);
            }
            $item = (string) Str::uuid();
            $selection = CustomerMediaSelection::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id,
                'selection_key' => 'routine_photos:'.$item, 'product' => 'routine_photos', 'item_uuid' => $item,
                'is_favourite' => true, 'in_cart' => true]);
            foreach (['website.home', 'website.help'] as $route) {
                $html = $this->actingAs($user)->get(route($route))->assertOk()->getContent();
                $this->assertSame(1, substr_count($html, 'data-account-selection="cart"'));
                $this->assertMatchesRegularExpression('/class="app-switch-link saved-media-link" data-account-selection="cart"[^>]*(?<!hidden )>\s*<span class="app-switch-badge saved-media-count"[^>]*>1<\/span>\s*<svg/', $html);
                $this->assertDoesNotMatchRegularExpression('/data-account-selection="(?:cart|favourites)"[^>]*\bhidden\b/', $html);
                if ($type === 'admin') {
                    $this->assertLessThan(strpos($html, 'data-account-selection="favourites"'), strpos($html, '>Admin Hub</span>'));
                }
            }
            $selection->update(['in_cart' => false]);
            $html = $this->get(route('website.home'))->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/data-account-selection="cart"[^>]*\bhidden\b/', $html);
            $this->assertDoesNotMatchRegularExpression('/data-account-selection="favourites"[^>]*\bhidden\b/', $html);
        }
        $html = $this->actingAs(User::factory()->customer()->create())->get(route('website.home'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-account-shortcuts\s+hidden/', $html);
        $this->assertMatchesRegularExpression('/data-account-selection="favourites"[^>]*\bhidden\b/', $html);
    }

    public function test_studio_hub_badge_combines_actions_unread_messages_and_unpaid_invoices(): void
    {
        $user = User::factory()->customer()->create();
        $studio = Studio::factory()->create();
        $access = StudioAccountAccess::create(['studio_id' => $studio->id, 'user_id' => $user->id, 'email' => $user->email, 'status' => 'active', 'role' => 'director']);
        SchedulingEvent::create(['studio_id' => $studio->id, 'name' => 'Concert', 'event_type' => 'concert', 'event_date' => today()->addMonth()]);
        $message = StudioConversationMessage::create(['studio_id' => $studio->id, 'direction' => 'from_dancepro', 'channel' => 'web', 'subject' => 'Update', 'body' => 'Details', 'sent_at' => now()]);
        $booking = ConcertBooking::create(['studio_id' => $studio->id, 'studio_name' => $studio->name, 'contact_name' => $user->name, 'contact_email' => $user->email, 'contact_phone' => '0400000000']);
        $invoice = StudioInvoice::create(['concert_booking_id' => $booking->id, 'due_date' => today()->addWeek(), 'studio_id' => $studio->id, 'status' => 'issued', 'total_cents' => 10000, 'gst_cents' => 0, 'currency' => 'AUD', 'issuer' => [], 'bill_to' => [], 'lines' => [], 'source_hash' => 'test']);
        $this->actingAs($user);
        $hub = app(StudioCommunicationHistory::class)->forUser($user, $studio)['hub'];
        $count = $hub['actionCount'] + 2;
        $this->assertGreaterThan(2, $count);
        $this->get(route('website.home'))->assertOk()->assertSee('data-unread-count="studio_hub" aria-label="'.$count.' studio items needing attention">'.$count.'</span>', false);
        $this->postJson(route('customer.studio-communications.read', [$studio, 'message', $message->uuid]))
            ->assertOk()->assertJsonPath('data.counts.studio_hub', $count - 1);
        $invoice->payments()->create(['idempotency_key' => (string) Str::uuid(), 'provider' => 'manual', 'status' => 'succeeded', 'amount_cents' => 10000, 'currency' => 'AUD']);
        $this->get(route('website.home'))->assertOk()->assertSee('aria-label="'.($count - 2).' studio items needing attention"', false);
        $access->update(['status' => 'revoked']);
        $this->get(route('website.home'))->assertOk()->assertDontSee('data-unread-count="studio_hub"', false);
        $this->actingAs(User::factory()->customer()->create())->get(route('website.home'))->assertOk()->assertDontSee('data-unread-count="studio_hub"', false);
    }
}
