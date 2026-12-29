<?php

namespace Tests\Feature\Customers;

use App\Features\Concerts\Actions\ManageConcertCodeGroup;
use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Models\ConcertAccessGrant;
use App\Features\Concerts\Models\ConcertCodeGroup;
use App\Features\Customers\Models\CustomerConcertCodeRegistration;
use App\Features\Customers\Models\CustomerStudio;
use App\Features\Customers\Services\CustomerConcertAccess;
use App\Features\Studios\Models\Studio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ConcertCodeGroupTest extends TestCase
{
    use RefreshDatabase;

    public function test_group_code_unlocks_selected_concerts_without_restarting_access_periods(): void
    {
        $studio = Studio::factory()->create();
        $first = Concert::factory()->published()->create(['studio_id' => $studio->id, 'event_date' => '2026-06-01']);
        $second = Concert::factory()->published()->create(['studio_id' => $studio->id, 'event_date' => '2026-07-01']);
        $admin = User::factory()->staff()->create();
        $customer = User::factory()->customer()->create();
        CustomerStudio::create(['user_id' => $customer->id, 'studio_id' => $studio->id, 'access_verified_at' => now()]);

        $this->actingAs($admin)->get(route('admin.concert-code-groups.index', $studio))->assertOk()->assertSee('Create code group');
        $this->post(route('admin.concert-code-groups.store', $studio), [
            'name' => 'Junior concerts', 'year' => 2026, 'code' => 'JUNIOR-26', 'concert_uuids' => [$first->uuid],
        ])->assertRedirect();
        $group = ConcertCodeGroup::firstOrFail();
        $first->refresh();
        $this->assertTrue($first->requiresPassword());
        $this->assertTrue(Hash::check('JUNIOR-26', $group->code_hash));
        $this->assertNull($group->released_at);
        $this->actingAs($customer)->post(route('customer.media.concerts.store'), ['year' => 2026, 'concert_code' => 'JUNIOR-26'])->assertSessionHasErrors('concert_code');

        $this->actingAs($admin)->post(route('admin.concert-code-groups.release', [$studio, $group]), ['version' => 1])->assertRedirect();
        $group->refresh();
        $this->assertNotNull($group->released_at);
        $this->actingAs($customer)->post(route('customer.media.concerts.store'), ['year' => 2026, 'concert_code' => 'junior-26'])->assertRedirect();
        $grant = ConcertAccessGrant::where('user_id', $customer->id)->where('concert_id', $first->id)->firstOrFail();
        $this->assertSame($group->id, $grant->concert_code_group_id);
        $this->assertTrue($grant->expires_at->equalTo($group->downloadEndsAt()));
        $this->assertTrue(app(CustomerConcertAccess::class)->allowsStreaming($customer, $first));

        $this->travelTo($group->released_at->copy()->addMonths(7));
        $this->assertFalse(app(CustomerConcertAccess::class)->allowsStreaming($customer, $first));
        $this->assertTrue(app(CustomerConcertAccess::class)->allows($customer, $first));
        $this->actingAs($admin)->post(route('admin.concert-code-groups.concerts', [$studio, $group]), [
            'version' => $group->version, 'concert_uuids' => [$second->uuid],
        ])->assertRedirect();
        $second->refresh();
        $this->actingAs($customer)->post(route('customer.media.concerts.store'), ['year' => 2026, 'concert_code' => 'JUNIOR-26'])->assertRedirect();
        $laterGrant = ConcertAccessGrant::where('user_id', $customer->id)->where('concert_id', $second->id)->firstOrFail();
        $this->assertTrue($laterGrant->expires_at->equalTo($group->downloadEndsAt()));

        $this->travelTo($group->released_at->copy()->addMonths(13));
        $this->assertFalse(app(CustomerConcertAccess::class)->allows($customer, $first));
        $this->post(route('customer.media.concerts.store'), ['year' => 2026, 'concert_code' => 'JUNIOR-26'])->assertSessionHasErrors('concert_code');
    }

    public function test_posted_deadlines_have_seven_calendar_days_of_access_through_the_last_minute(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-31 15:20:00', 'Australia/Perth'));
        $studio = Studio::factory()->create();
        $concert = Concert::factory()->published()->create(['studio_id' => $studio->id, 'event_date' => '2026-01-01']);
        $group = ConcertCodeGroup::create(['studio_id' => $studio->id, 'name' => 'Concerts', 'year' => 2026,
            'released_at' => now(), 'version' => 1, 'code_hash' => Hash::make('BUFFER'), 'code_encrypted' => 'BUFFER']);
        $concert->forceFill(['concert_code_group_id' => $group->id])->save();
        $customer = User::factory()->customer()->create();
        CustomerStudio::create(['user_id' => $customer->id, 'studio_id' => $studio->id, 'access_verified_at' => now()]);
        $this->actingAs($customer)->post(route('customer.media.concerts.store'), ['year' => 2026, 'concert_code' => 'buffer'])->assertSessionHasNoErrors();
        $this->assertSame('2026-07-31', $group->postedStreamEndsAt()->toDateString());
        $this->assertSame('2026-08-07 23:59:59', $group->streamEndsAt()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-02-07 23:59:59', $group->downloadEndsAt()->format('Y-m-d H:i:s'));
        $access = app(CustomerConcertAccess::class);
        $this->travelTo($group->streamEndsAt()->startOfSecond()->subSecond());
        $this->assertTrue($access->allowsStreaming($customer, $concert));
        $this->travelTo($group->streamEndsAt()->addSecond());
        $this->assertFalse($access->allowsStreaming($customer, $concert));
        $this->assertTrue($access->allows($customer, $concert));
        $this->travelTo($group->downloadEndsAt()->startOfSecond()->subSecond());
        $this->assertTrue($access->allows($customer, $concert));
        $this->travelTo($group->downloadEndsAt()->addSecond());
        $this->assertFalse($access->allows($customer, $concert));
    }

    public function test_existing_automatic_grants_are_buffered_once_and_manual_or_revoked_grants_are_preserved(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-02 12:00:00', 'Australia/Perth'));
        $concert = Concert::factory()->published()->create(['available_until' => now()->subDays(3)->setTime(10, 30)]);
        $user = User::factory()->customer()->create();
        $attributes = ['concert_id' => $concert->id, 'user_id' => $user->id, 'email' => $user->email,
            'source' => 'password', 'status' => 'active', 'expires_at' => $concert->available_until];
        $grant = ConcertAccessGrant::create($attributes);
        $manual = ConcertAccessGrant::create([...$attributes, 'expires_at' => now()->subDays(4)]);
        $revoked = ConcertAccessGrant::create([...$attributes, 'revoked_at' => now()]);
        $migration = require database_path('migrations/2026_10_02_080000_buffer_automatic_concert_access_deadlines.php');
        $migration->up();
        $migration->up();
        $this->assertSame('2026-10-06 23:59:59', $grant->fresh()->expires_at->format('Y-m-d H:i:s'));
        $this->assertTrue($manual->fresh()->expires_at->equalTo(now()->subDays(4)));
        $this->assertTrue($revoked->fresh()->expires_at->equalTo($concert->available_until));
        $this->assertTrue($concert->isPubliclyAvailable());
        $migration->down();
        $this->assertTrue($grant->fresh()->expires_at->equalTo($concert->available_until));
        $this->travelTo($concert->availabilityEndsAt()->addSecond());
        $this->assertFalse($concert->isPubliclyAvailable());
    }

    public function test_group_rejects_wrong_studio_and_stale_edit_without_exposing_code(): void
    {
        $studio = Studio::factory()->create();
        $other = Studio::factory()->create();
        $concert = Concert::factory()->create(['studio_id' => $other->id, 'event_date' => '2026-06-01']);
        $admin = User::factory()->staff()->create();
        $this->actingAs($admin)->post(route('admin.concert-code-groups.store', $studio), [
            'name' => 'Wrong studio', 'year' => 2026, 'code' => 'JUNIOR-26', 'concert_uuids' => [$concert->uuid],
        ])->assertSessionHasErrors('concert_uuids');
        $this->assertDatabaseCount('concert_code_groups', 0);
    }

    public function test_group_cannot_start_a_download_clock_longer_than_concert_availability(): void
    {
        $studio = Studio::factory()->create();
        $concert = Concert::factory()->published()->create(['studio_id' => $studio->id, 'event_date' => '2026-06-01',
            'available_until' => now()->addMonth()]);
        $admin = User::factory()->staff()->create();
        $this->actingAs($admin)->post(route('admin.concert-code-groups.store', $studio), [
            'name' => 'Short release', 'year' => 2026, 'code' => 'SHORT-26', 'concert_uuids' => [$concert->uuid],
        ])->assertRedirect();
        $group = ConcertCodeGroup::firstOrFail();
        $this->post(route('admin.concert-code-groups.release', [$studio, $group]), ['version' => 1])->assertSessionHasErrors('version');
        $this->assertNull($group->fresh()->released_at);
    }

    public function test_a_later_released_event_with_the_same_studio_code_is_added_for_existing_and_new_customers(): void
    {
        $studio = Studio::factory()->create();
        $admin = User::factory()->staff()->create();
        $customer = User::factory()->customer()->create();
        CustomerStudio::create(['user_id' => $customer->id, 'studio_id' => $studio->id, 'access_verified_at' => now()]);
        $manager = app(ManageConcertCodeGroup::class);
        $first = Concert::factory()->published()->create(['studio_id' => $studio->id, 'event_date' => today()]);
        $firstGroup = $manager->create($studio, $admin, ['name' => 'First review email', 'year' => $first->event_date->year,
            'code' => 'STUDIO-SHARED', 'concert_uuids' => [$first->uuid]]);
        $manager->release($firstGroup, $admin, ['version' => $firstGroup->version]);
        $this->actingAs($customer)->post(route('customer.media.concerts.store'), ['year' => $first->event_date->year, 'concert_code' => 'STUDIO-SHARED'])->assertSessionHasNoErrors();
        // Simulate an account that entered the code before registrations existed.
        CustomerConcertCodeRegistration::where('user_id', $customer->id)->delete();
        ConcertAccessGrant::where('user_id', $customer->id)->update(['metadata' => null]);
        $this->travel(1)->months();
        $second = Concert::factory()->published()->create(['studio_id' => $studio->id, 'event_date' => today()]);
        $secondGroup = $manager->create($studio, $admin, ['name' => 'Later review email', 'year' => $second->event_date->year,
            'code' => 'STUDIO-SHARED', 'concert_uuids' => [$second->uuid]]);
        $manager->release($secondGroup, $admin, ['version' => $secondGroup->version]);
        $this->get(route('customer.media.index', ['tab' => 'gallery']))->assertOk();
        $this->assertTrue(app(CustomerConcertAccess::class)->allows($customer, $second->fresh()), 'The existing customer receives the later release.');
        $this->assertDatabaseCount('concert_access_grants', 2);
        $this->assertTrue(ConcertAccessGrant::where('user_id', $customer->id)->where('concert_id', $first->id)->sole()->expires_at->equalTo($firstGroup->fresh()->downloadEndsAt()));
        $this->assertTrue(ConcertAccessGrant::where('user_id', $customer->id)->where('concert_id', $second->id)->sole()->expires_at->equalTo($secondGroup->fresh()->downloadEndsAt()));
        $newCustomer = User::factory()->customer()->create();
        CustomerStudio::create(['user_id' => $newCustomer->id, 'studio_id' => $studio->id, 'access_verified_at' => now()]);
        $this->actingAs($newCustomer)->post(route('customer.media.concerts.store'), ['year' => $second->event_date->year, 'concert_code' => 'STUDIO-SHARED'])->assertSessionHasNoErrors();
        $this->get(route('customer.media.index', ['tab' => 'gallery']))->assertOk();
        $this->assertTrue(app(CustomerConcertAccess::class)->allows($newCustomer, $first->fresh()));
        $this->assertTrue(app(CustomerConcertAccess::class)->allows($newCustomer, $second->fresh()));
        $grant = ConcertAccessGrant::where('user_id', $customer->id)->where('concert_id', $second->id)->sole();
        $grant->update(['revoked_at' => now(), 'status' => 'revoked']);
        request()->attributes->remove('concert_code_sync.'.$customer->id);
        $this->assertFalse(app(CustomerConcertAccess::class)->allows($customer, $second));
        $this->assertSame(2, ConcertAccessGrant::where('user_id', $customer->id)->count());
        CustomerStudio::where('user_id', $newCustomer->id)->update(['access_verified_at' => null]);
        $third = Concert::factory()->published()->create(['studio_id' => $studio->id, 'event_date' => today()]);
        $thirdGroup = $manager->create($studio, $admin, ['name' => 'Unverified customer', 'year' => $third->event_date->year,
            'code' => 'STUDIO-SHARED', 'concert_uuids' => [$third->uuid]]);
        $manager->release($thirdGroup, $admin, ['version' => $thirdGroup->version]);
        request()->attributes->remove('concert_code_sync.'.$newCustomer->id);
        $this->assertFalse(app(CustomerConcertAccess::class)->allows($newCustomer, $third));
        $otherStudio = Studio::factory()->create();
        $other = Concert::factory()->published()->create(['studio_id' => $otherStudio->id, 'event_date' => today()]);
        $otherGroup = $manager->create($otherStudio, $admin, ['name' => 'Other studio', 'year' => $other->event_date->year,
            'code' => 'STUDIO-SHARED', 'concert_uuids' => [$other->uuid]]);
        $manager->release($otherGroup, $admin, ['version' => $otherGroup->version]);
        CustomerStudio::create(['user_id' => $customer->id, 'studio_id' => $otherStudio->id, 'access_verified_at' => now()]);
        request()->attributes->remove('concert_code_sync.'.$customer->id);
        $this->assertFalse(app(CustomerConcertAccess::class)->allows($customer, $other));
    }

    public function test_code_rotation_is_audited_without_storing_the_code_or_revoking_grants(): void
    {
        $studio = Studio::factory()->create();
        $concert = Concert::factory()->published()->create(['studio_id' => $studio->id, 'event_date' => '2026-06-01']);
        $admin = User::factory()->staff()->create();
        $customer = User::factory()->customer()->create();
        CustomerStudio::create(['user_id' => $customer->id, 'studio_id' => $studio->id, 'access_verified_at' => now()]);
        $this->actingAs($admin)->post(route('admin.concert-code-groups.store', $studio), [
            'name' => 'Evening', 'year' => 2026, 'code' => 'OLD-CODE', 'concert_uuids' => [$concert->uuid],
        ])->assertRedirect();
        $group = ConcertCodeGroup::firstOrFail();
        $this->post(route('admin.concert-code-groups.release', [$studio, $group]), ['version' => 1])->assertRedirect();
        $this->actingAs($customer)->post(route('customer.media.concerts.store'), ['year' => 2026, 'concert_code' => 'OLD-CODE'])->assertRedirect();
        $this->assertTrue(app(CustomerConcertAccess::class)->allows($customer, $concert->fresh()));
        $this->actingAs($admin)->post(route('admin.concert-code-groups.code', [$studio, $group]), [
            'version' => $group->fresh()->version, 'code' => 'NEW-CODE',
        ])->assertRedirect();
        $this->assertTrue(Hash::check('NEW-CODE', $group->fresh()->code_hash));
        $this->assertSame('NEW-CODE', $group->fresh()->code_encrypted);
        $this->assertArrayNotHasKey('code_encrypted', $group->fresh()->toArray());
        $this->assertStringNotContainsString('NEW-CODE', $group->fresh()->getRawOriginal('code_encrypted'));
        $this->assertTrue(app(CustomerConcertAccess::class)->allows($customer, $concert->fresh()));
        $this->assertSame(['created', 'released', 'code_changed'], DB::table('concert_code_group_changes')->orderBy('id')->pluck('action')->all());
        $this->assertStringNotContainsString('NEW-CODE', DB::table('concert_code_group_changes')->get()->toJson());
        $registration = CustomerConcertCodeRegistration::where('user_id', $customer->id)->sole();
        $this->assertTrue(Hash::check('OLD-CODE', $registration->code_hash));
        $this->assertFalse(Hash::check('NEW-CODE', $registration->code_hash));
        // Historical grants must not infer a replacement code when backfilled.
        $registration->delete();
        ConcertAccessGrant::where('user_id', $customer->id)->update(['metadata' => null]);
        request()->attributes->remove('concert_code_sync.'.$customer->id);
        app(CustomerConcertAccess::class)->grants($customer)->get();
        $this->assertDatabaseCount('customer_concert_code_registrations', 0);
    }
}
