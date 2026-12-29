<?php

namespace Tests\Feature\Website;

use App\Features\Website\Models\WebsitePage;
use App\Features\Website\Services\HomepageAccountContent;
use App\Features\Website\Services\WebsiteContentRefresh;
use App\Features\Website\Services\WebsiteReviewUpdates;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomepageAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_prioritises_event_discovery_for_guests(): void
    {
        $response = $this->get('/')->assertOk()
            ->assertSee('DancePro Photography & Video')
            ->assertSee('stage-soloist', false)
            ->assertSeeInOrder(['Find your event', 'Your DancePro account', 'Create an account', 'Sign in', 'Browse concert galleries', 'Browse competition galleries'])
            ->assertDontSee('<details class="web-account"', false)
            ->assertSeeInOrder(['Create your account', 'Add your studio or event', 'Access your photos &amp; videos'], false)
            ->assertSee(route('guest-galleries.index', ['type' => 'concert']))
            ->assertSee(route('guest-galleries.index', ['type' => 'competition']))
            ->assertSee(route('customer.register'))->assertSee(route('login'))
            ->assertDontSee('Open My Media')->assertDontSee('Plan your event');
        $this->assertStringContainsString('home-performance', $response->getContent());
        $this->get(route('login'))->assertOk();
        $this->get(route('customer.register'))->assertOk();
    }

    public function test_the_aperture_is_only_used_with_the_default_soloist(): void
    {
        $page = WebsitePage::where('slug', 'home')->firstOrFail();
        $page->update(['published' => [...$page->published, 'image' => 'website/custom.webp']]);

        $this->get('/')->assertOk()->assertSee('website/custom.webp')->assertDontSee('stage-soloist');
        $this->get('/about')->assertOk()->assertSee('ensemble-1280.webp')->assertDontSee('joy-1280.webp');
    }

    public function test_design_copy_refresh_keeps_owner_edits_and_can_be_reversed(): void
    {
        $page = WebsitePage::where('slug', 'home')->firstOrFail();
        $published = $page->published;
        $page->update(['draft' => [...$published, 'heading' => 'New draft', 'image' => 'website/custom.webp']]);
        $booking = WebsitePage::where('slug', 'book')->firstOrFail();
        $booking->update(['published' => null]);
        $about = WebsitePage::where('slug', 'about')->firstOrFail();
        $updates = app(WebsiteReviewUpdates::class);
        $resource = 'content/website-design-2026-12-29.json';

        $updates->apply(revert: true, resource: $resource);
        $this->assertSame('Your performance. Yours to keep.', $page->fresh()->published['heading']);
        $this->assertContains('Meet the team', array_column($about->fresh()->published['sections'], 'title'));
        $this->assertSame('Concert bookings', $booking->fresh()->draft['eyebrow']);
        $updates->apply(resource: $resource);
        $updates->apply(resource: $resource);
        $page->refresh();
        $this->assertEquals($published, $page->published);
        $this->assertSame('New draft', $page->draft['heading']);
        $this->assertSame('website/custom.webp', $page->draft['image']);
        $this->assertEquals($about->published, $about->fresh()->published);
        $this->assertSame('For studios and schools', $booking->fresh()->draft['eyebrow']);
        $this->assertNull($booking->fresh()->published);
    }

    public function test_signed_in_customers_and_admins_have_direct_media_actions(): void
    {
        foreach ([User::factory()->customer()->create(), User::factory()->admin()->create()] as $user) {
            $response = $this->actingAs($user)->get('/')->assertOk()->assertSee('Open My Media')
                ->assertSee(route('customer.media.index', ['tab' => 'events']).'#add-media-heading', false);
            preg_match('/<div class="web-hero-actions">(.*?)<\/div>/s', $response->getContent(), $actions);
            $this->assertStringNotContainsString(route('customer.register'), $actions[1]);
            $this->assertStringNotContainsString(route('login'), $actions[1]);
        }
        $this->get(route('customer.media.index', ['tab' => 'events']))->assertOk()->assertSee('id="add-media-heading"', false);
    }

    public function test_refresh_and_rollback_preserve_images_custom_drafts_and_hidden_pages(): void
    {
        $page = WebsitePage::where('slug', 'home')->firstOrFail();
        $previous = app(WebsiteContentRefresh::class)->content()['pages']['home'];
        $custom = [...$previous, 'heading' => 'Owner heading', 'sections' => [['title' => 'Owner section']], 'image' => 'website/owner.webp'];
        $page->update(['draft' => $custom, 'published' => null]);
        $service = app(HomepageAccountContent::class);
        $service->apply();
        $service->apply();
        $page->refresh();
        $this->assertNull($page->published);
        $this->assertSame($custom['sections'], $page->draft['sections']);
        $this->assertSame('Owner heading', $page->draft['heading']);
        $this->assertSame('website/owner.webp', $page->draft['image']);
        $this->assertStringContainsString('DancePro account', $page->draft['description']);
        $service->apply(revert: true);
        $this->assertEquals($custom, $page->fresh()->draft);
        $this->assertNull($page->fresh()->published);

        $page->update(['draft' => $previous, 'published' => $previous]);
        $service->apply();
        $this->assertCount(3, $page->fresh()->published['sections']);
        $service->apply(revert: true);
        $this->assertEquals($previous, $page->fresh()->published);
    }
}
