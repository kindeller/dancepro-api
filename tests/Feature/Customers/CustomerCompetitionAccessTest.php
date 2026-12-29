<?php

namespace Tests\Feature\Customers;

use App\Features\CompetitionContacts\Models\CompetitionContact;
use App\Features\Customers\Models\CustomerCompetitionRegistration;
use App\Features\Customers\Models\CustomerDancer;
use App\Features\Programmes\Models\CompetitionGallerySetting;
use App\Features\Programmes\Services\CompetitionGallerySettings;
use App\Features\Programmes\Services\CompetitionMediaAccessCodes;
use App\Features\Publicity\Services\PublicityEventAccess;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerCompetitionAccessTest extends TestCase
{
    use RefreshDatabase;

    private function event(array $attributes = [], string $code = 'SPRING-TEST'): SchedulingEvent
    {
        $contact = CompetitionContact::firstOrCreate(['code' => 'EDC'], ['name' => 'Express', 'code' => 'EDC', 'organiser_name' => 'Test organiser', 'organiser_email' => 'organiser@example.test', 'organiser_phone' => '0400000000']);
        $event = SchedulingEvent::create(array_replace(['name' => 'September competition', 'event_type' => 'competition',
            'event_date' => '2026-09-04', 'competition_contact_id' => $contact->id], $attributes));
        $contact->media_access_code_hash = Hash::make($code);
        $contact->save();
        CompetitionGallerySetting::create(['scheduling_event_id' => $event->id, 'version' => 1, 'login_code_hash' => Hash::make($code)]);

        return $event;
    }

    private function register(SchedulingEvent $event, string $code = 'SPRING-TEST')
    {
        CustomerDancer::firstOrCreate(['user_id' => auth()->id(), 'name' => 'Test dancer']);

        return $this->post(route('customer.competitions.store'), ['event_uuid' => $event->uuid, 'login_code' => $code]);
    }

    public function test_short_media_code_is_distinct_from_internal_competition_code(): void
    {
        $event = $this->event(['event_date' => '2026-11-06'], 'EDC');
        $this->assertSame('EDC1126', $event->eventCode());
        $this->actingAs(User::factory()->customer()->create());
        $this->register($event, 'EDC1126')->assertSessionHasErrors('login_code');
        $this->assertDatabaseCount('customer_competition_registrations', 0);
        $this->register($event, 'edc')->assertRedirect(route('customer.competitions.show', $event));
        $this->assertDatabaseCount('customer_competition_registrations', 1);
    }

    public function test_customer_selects_event_and_verifies_code_once_with_stable_access(): void
    {
        $user = User::factory()->customer()->create();
        $event = $this->event();
        $this->actingAs($user)->get(route('customer.competitions.show', $event))->assertForbidden();
        $this->get(route('customer.competitions.index'))->assertOk()->assertSee('Select an event')->assertSee('4 Sep 2026')->assertDontSee('SPRING-TEST');
        foreach ([' spring-test ', 'SPRING-TEST'] as $code) {
            $this->register($event, $code)->assertRedirect(route('customer.competitions.show', $event));
        }
        $this->assertDatabaseCount('customer_competition_registrations', 1);
        $this->assertNotNull(CustomerCompetitionRegistration::first()->access_verified_at);
        $this->get(route('customer.competitions.show', $event))->assertOk()->assertSee('Photos are being prepared')->assertDontSee('Customer preview')
            ->assertSee(route('customer.media.favourites'))
            ->assertSee(route('customer.media.cart'));
        $this->get(route('customer.competitions.favourites', $event))->assertRedirect(
            route('customer.media.favourites', ['focus_kind' => 'competition', 'focus_event' => $event->uuid])
        );
        $event->update(['event_date' => '2026-10-01']);
        CompetitionGallerySetting::where('scheduling_event_id', $event->id)->update(['login_code_hash' => Hash::make('CHANGED-TEST')]);
        $this->get(route('customer.competitions.show', $event))->assertOk();
        $this->assertSame('customer.media.index', $user->homeRouteName());
        $this->actingAs(User::factory()->customer()->create())->get(route('customer.competitions.show', $event))->assertForbidden();
    }

    public function test_recommended_event_registration_keeps_the_selected_filter_and_rejects_invalid_filters(): void
    {
        $event = $this->event();
        $this->actingAs(User::factory()->customer()->create());
        CustomerDancer::create(['user_id' => auth()->id(), 'name' => 'Test dancer']);
        foreach (['all', 'dancers', 'studios'] as $filter) {
            $this->post(route('customer.competitions.store'), ['event_uuid' => $event->uuid, 'login_code' => 'SPRING-TEST',
                'recommendation_filter' => $filter])->assertRedirect(route('customer.competitions.recommended', ['schedulingEvent' => $event, 'filter' => $filter]));
        }
        $this->post(route('customer.competitions.store'), ['event_uuid' => $event->uuid, 'login_code' => 'SPRING-TEST',
            'recommendation_filter' => 'invalid'])->assertSessionHasErrors('recommendation_filter');
    }

    public function test_franchise_code_covers_all_dates_but_registration_remains_event_scoped(): void
    {
        $first = $this->event(['event_date' => '2026-11-06'], 'EDC');
        $second = $this->event(['name' => 'January event', 'event_date' => '2027-01-09'], 'EDC');
        $this->assertSame($first->competition_contact_id, $second->competition_contact_id);
        $this->assertSame('EDC1126', $first->eventCode());
        $this->assertSame('EDC127', $second->eventCode());
        CompetitionGallerySetting::where('scheduling_event_id', $second->id)->update(['login_code_hash' => Hash::make('OLD-EVENT-CODE')]);
        $this->actingAs(User::factory()->customer()->create());
        $this->register($first, 'EDC1126')->assertSessionHasErrors('login_code');
        $this->register($first, 'edc')->assertRedirect(route('customer.competitions.show', $first));
        $this->get(route('customer.competitions.show', $second))->assertForbidden();
        $this->register($second, 'edc')->assertRedirect(route('customer.competitions.show', $second));
        $this->assertDatabaseCount('customer_competition_registrations', 2);
    }

    public function test_changing_franchise_code_applies_to_existing_and_future_events_and_invalidates_old_qrs(): void
    {
        $first = $this->event([], 'EDC');
        $second = $this->event(['name' => 'Other event'], 'EDC');
        $codes = app(CompetitionMediaAccessCodes::class);
        $sharing = app(PublicityEventAccess::class);
        $oldVersion = $sharing->version($second);
        $oldCodeVersion = $codes->fingerprint($second);
        $actor = User::factory()->staff()->create();
        app(CompetitionGallerySettings::class)->save($first, $actor, ['action' => 'login_code', 'version' => 1, 'login_code' => 'NEW-SHARED']);
        $future = SchedulingEvent::create(['name' => 'Future event', 'event_type' => 'competition', 'event_date' => '2027-01-09', 'competition_contact_id' => $first->competition_contact_id]);
        foreach ([$first->fresh(), $second->fresh(), $future] as $event) {
            $this->assertTrue($codes->matches($event, 'new-shared'));
            $this->assertFalse($codes->matches($event, 'EDC'));
        }
        $this->assertNotSame($oldVersion, $sharing->version($second->fresh()));
        $this->assertArrayNotHasKey('media_access_code_hash', $first->competitionContact->fresh()->toArray());
        $this->assertSame('EDC127', $future->eventCode());
        $this->actingAs($actor)->post(route('admin.competition-gallery.settings.update', $second), [
            'action' => 'login_code', 'version' => 1, 'login_code' => 'STALE-CODE',
            'code_version' => $oldCodeVersion,
        ])->assertStatus(409);
        $this->assertTrue($codes->matches($second->fresh(), 'NEW-SHARED'));
    }

    public function test_unconfigured_cancelled_and_invalid_events_cannot_register(): void
    {
        $event = $this->event();
        $this->actingAs(User::factory()->customer()->create());
        $this->post(route('customer.competitions.store'), ['event_code' => 'EDC926'])->assertSessionHasErrors(['event_uuid', 'login_code']);
        $event->update(['cancelled_at' => now()]);
        $this->register($event)->assertSessionHasErrors('login_code');
        $this->get(route('customer.competitions.index'))->assertOk()->assertDontSee($event->name);
        $event->update(['cancelled_at' => null]);
        CompetitionGallerySetting::where('scheduling_event_id', $event->id)->delete();
        $event->competitionContact->update(['code' => null]);
        $event->competitionContact->media_access_code_hash = null;
        $event->competitionContact->save();
        $this->register($event)->assertSessionHasErrors('login_code');
        $this->get(route('customer.competitions.index'))->assertOk()->assertSee($event->name);
        $this->get(route('customer.competitions.show', $event))->assertForbidden();
        $this->assertDatabaseCount('customer_competition_registrations', 0);
    }

    public function test_legacy_registration_requires_login_verification_and_inactive_access_is_denied(): void
    {
        $user = User::factory()->customer()->create();
        $event = $this->event();
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id]);
        $this->actingAs($user)->get(route('customer.competitions.show', $event))->assertForbidden();
        $this->register($event)->assertRedirect();
        $this->assertDatabaseCount('customer_competition_registrations', 1);
        $this->get(route('customer.competitions.show', $event))->assertOk();
        $event->update(['cancelled_at' => now()]);
        $this->get(route('customer.competitions.show', $event))->assertForbidden();
        $event->update(['cancelled_at' => null, 'event_type' => 'concert']);
        $this->get(route('customer.competitions.show', $event))->assertForbidden();
        $user->update(['is_active' => false]);
        $this->get(route('customer.competitions.index'))->assertForbidden();
        $this->register($event)->assertForbidden();
    }

    public function test_admin_can_set_code_without_exposing_it_or_overwriting_other_settings(): void
    {
        $event = $this->event();
        $this->actingAs(User::factory()->staff()->create());
        $url = route('admin.competition-gallery.settings.update', $event);
        $input = ['action' => 'login_code', 'version' => 1, 'login_code' => 'NEW-TEST'];
        $this->post($url, $input)->assertRedirect();
        $settings = CompetitionGallerySetting::where('scheduling_event_id', $event->id)->firstOrFail();
        $this->assertTrue(Hash::check('NEW-TEST', $settings->login_code_hash));
        $this->assertArrayNotHasKey('login_code_hash', $settings->toArray());
        $history = DB::table('competition_gallery_setting_changes')->where('scheduling_event_id', $event->id)->first();
        $this->assertStringNotContainsString('NEW-TEST', $history->after);
        $this->assertStringNotContainsString($settings->login_code_hash, $history->after);
        $this->get(route('admin.competition-gallery.settings', $event))->assertOk()->assertSee('A media access code is set')->assertDontSee('NEW-TEST')->assertDontSee($settings->login_code_hash);
        $this->post($url, $input)->assertConflict();
        $this->post($url, ['action' => 'title', 'version' => 2, 'display_title' => 'Gallery title'])->assertRedirect();
        $this->assertSame($settings->login_code_hash, $settings->fresh()->login_code_hash);
        $this->post($url, ['action' => 'login_code', 'version' => 3, 'login_code' => 'bad!'])->assertSessionHasErrors('login_code')->assertSessionMissing('_old_input.login_code');
        $this->get(route('customer.competitions.show', $event))->assertForbidden();
        $this->register($event, 'NEW-TEST')->assertRedirect();
        $this->actingAs(User::factory()->customer()->create())->post($url, $input)->assertForbidden();
        $this->actingAs(User::factory()->crew()->create())->get(route('customer.competitions.index'))->assertOk();
        $this->get(route('customer.competitions.show', $event))->assertForbidden();
        $this->register($event)->assertSessionHasErrors('login_code');
        $this->register($event, 'NEW-TEST')->assertRedirect();
        $this->get(route('customer.competitions.show', $event))->assertOk();
    }
}
