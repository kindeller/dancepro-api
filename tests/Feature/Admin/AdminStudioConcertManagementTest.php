<?php

namespace Tests\Feature\Admin;

use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Support\ConcertStatus;
use App\Features\Customers\Support\UserType;
use App\Features\Studios\Models\Studio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminStudioConcertManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_browse_create_and_edit_studios(): void
    {
        $staff = User::factory()->staff()->create();

        $this->actingAs($staff)->get('/admin/studios')
            ->assertOk()
            ->assertSee('Add studio');

        $this->actingAs($staff)->post('/admin/studios', [
            'name' => 'Fictional Coast Dance',
            'status' => 'active',
            'brand_color' => '#126A8A',
            'contact_email' => 'studio@example.test',
            'description' => 'A fictional studio used by this feature test.',
        ])->assertRedirect();

        $studio = Studio::query()->where('name', 'Fictional Coast Dance')->firstOrFail();
        $this->assertNotNull($studio->uuid);
        $this->assertStringStartsWith('fictional-coast-dance-', $studio->slug);

        $this->actingAs($staff)->put('/admin/studios/'.$studio->uuid, [
            'name' => 'Fictional Coast Performing Arts',
            'slug' => $studio->slug,
            'status' => 'inactive',
            'brand_color' => '#126A8A',
        ])->assertRedirect();

        $this->assertDatabaseHas('studios', [
            'uuid' => $studio->uuid,
            'name' => 'Fictional Coast Performing Arts',
            'status' => 'inactive',
        ]);
    }

    public function test_staff_can_create_and_approve_a_password_protected_concert(): void
    {
        $staff = User::factory()->staff()->create();
        $studio = Studio::factory()->create();

        $this->actingAs($staff)->post('/admin/concerts', [
            'studio_id' => $studio->id,
            'name' => 'Fictional Winter Showcase',
            'status' => ConcertStatus::Published->value,
            'event_date' => now()->subDay()->toDateString(),
            'is_enabled' => '1',
            'requires_approval' => '1',
            'is_approved' => '0',
            'access_password' => 'concert-password',
            'available_from' => now()->subHour()->format('Y-m-d\TH:i'),
            'available_until' => now()->addWeek()->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $concert = Concert::query()->where('name', 'Fictional Winter Showcase')->firstOrFail();
        $this->assertFalse($concert->isPubliclyAvailable());
        $this->assertTrue($concert->passwordMatches('concert-password'));
        $this->assertSame('concert-password', $concert->access_password_encrypted);
        $this->assertNotSame('concert-password', $concert->getRawOriginal('access_password_encrypted'));
        $this->actingAs($staff)->get(route('admin.concerts.edit', $concert))
            ->assertOk()->assertSee('value="concert-password"', false);
        $this->assertSame($concert->uuid.'/', $concert->storage_prefix);

        $this->actingAs($staff)->put('/admin/concerts/'.$concert->uuid, [
            'studio_id' => $studio->id,
            'name' => $concert->name,
            'slug' => $concert->slug,
            'status' => ConcertStatus::Published->value,
            'event_date' => $concert->event_date->toDateString(),
            'is_enabled' => '1',
            'requires_approval' => '1',
            'is_approved' => '1',
            'available_from' => now()->subHour()->format('Y-m-d\TH:i'),
            'available_until' => now()->addWeek()->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $concert->refresh();
        $this->assertTrue($concert->isPubliclyAvailable());
        $this->assertTrue($concert->approvedBy->is($staff));
        $this->assertTrue($concert->passwordMatches('concert-password'));
        $this->assertSame('concert-password', $concert->access_password_encrypted);
    }

    public function test_new_concert_expiry_defaults_to_the_end_of_the_following_year(): void
    {
        $staff = User::factory()->staff()->create();
        $studio = Studio::factory()->create();
        $payload = ['studio_id' => $studio->id, 'name' => 'Expiry Test', 'status' => 'draft'];

        foreach (['2026-12-05' => '2027-12-31', '2027-07-15' => '2028-12-31'] as $created => $expiry) {
            $this->travelTo(Carbon::parse($created));
            $this->actingAs($staff)->get(route('admin.concerts.create'))
                ->assertOk()->assertSee('value="'.$expiry.'T23:59"', false);
            $this->post(route('admin.concerts.store'), $payload + ['available_until' => ''])
                ->assertRedirect()->assertSessionHasNoErrors();
            $concert = Concert::query()->latest('id')->firstOrFail();
            $this->assertSame($expiry.' 23:59:00', $concert->available_until->format('Y-m-d H:i:s'));
        }

        $this->put(route('admin.concerts.update', $concert), $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2028-12-31', $concert->refresh()->available_until->toDateString());
        $this->put(route('admin.concerts.update', $concert), $payload + ['available_until' => null])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($concert->refresh()->available_until);
        $this->travelBack();
    }

    public function test_customer_cannot_manage_studios_or_concerts(): void
    {
        $customer = User::factory()->customer()->create(['type' => UserType::Customer->value]);

        $this->actingAs($customer)->get('/admin/studios')->assertForbidden();
        $this->actingAs($customer)->get('/admin/concerts')->assertForbidden();
    }

    public function test_staff_can_replace_an_old_hashed_code_and_clear_a_visible_code(): void
    {
        $staff = User::factory()->staff()->create();
        $concert = Concert::factory()->create(['access_password_hash' => 'old-secret']);

        $this->actingAs($staff)->get(route('admin.concerts.edit', $concert))
            ->assertOk()->assertSee('older hashed code that cannot be displayed');

        $payload = [
            'studio_id' => $concert->studio_id,
            'name' => $concert->name,
            'status' => 'draft',
            'is_enabled' => '1',
            'access_password' => 'new-shared-code',
        ];
        $this->actingAs($staff)->put(route('admin.concerts.update', $concert), $payload)->assertRedirect();
        $this->assertTrue($concert->refresh()->passwordMatches('new-shared-code'));
        $this->assertSame('new-shared-code', $concert->access_password_encrypted);
        $this->assertArrayNotHasKey('access_password_encrypted', $concert->toArray());

        $this->actingAs($staff)->put(route('admin.concerts.update', $concert), array_merge($payload, [
            'clear_access_password' => '1',
        ]))->assertRedirect();
        $this->assertFalse($concert->refresh()->requiresPassword());
        $this->assertNull($concert->access_password_encrypted);
    }

    public function test_admin_navigation_contains_studio_and_concert_links(): void
    {
        $this->actingAs(User::factory()->staff()->create())
            ->get('/admin')
            ->assertOk()
            ->assertSee(route('admin.studios.index'), false)
            ->assertSee(route('admin.concerts.index'), false);
    }

    public function test_studio_edit_page_lists_associated_concerts_and_links_to_their_admin_pages(): void
    {
        $staff = User::factory()->staff()->create();
        $studio = Studio::factory()->create();
        $concert = Concert::factory()->published()->for($studio)->create([
            'name' => 'Fictional Linked Concert',
        ]);

        $this->actingAs($staff)
            ->get(route('admin.studios.edit', $studio))
            ->assertOk()
            ->assertSee('Associated Concerts')
            ->assertSee('Fictional Linked Concert')
            ->assertSee(route('admin.concerts.edit', $concert), false)
            ->assertSee(route('concerts.show', $concert), false)
            ->assertSee(route('admin.concerts.create', ['studio_id' => $studio->id]), false);
    }

    public function test_add_concert_link_preselects_the_studio(): void
    {
        $staff = User::factory()->staff()->create();
        $studio = Studio::factory()->create();

        $this->actingAs($staff)
            ->get(route('admin.concerts.create', ['studio_id' => $studio->id]))
            ->assertOk()
            ->assertSee('value="'.$studio->id.'" selected', false);
    }
}
