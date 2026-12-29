<?php

namespace Tests\Feature\Website;

use App\Features\Customers\Models\CustomerHelpArticle;
use App\Features\Website\Models\WebsitePage;
use App\Features\Website\Services\WebsiteReviewUpdates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteReviewUpdatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviewed_content_describes_the_implemented_workflows(): void
    {
        $this->get('/book')->assertOk()->assertSee('separate videos')->assertSee('every concert in your review email')
            ->assertDontSee('review it again')->assertSee('streaming and download deadlines');
        $this->get('/privacy')->assertSee('retained for 90 days')->assertSee('Account passwords and login verification codes are not included');
        $this->get('/help')->assertSee('Prepare photo ZIP')->assertSee('My Family: linked accounts and permissions')
            ->assertSee('Share this concert with relatives: limited invitations')->assertDontSee('My Purchases');
        $this->assertNotSame(WebsitePage::where('slug', 'pose')->first()->published['description'], WebsitePage::where('slug', 'shootme')->first()->published['description']);
    }

    public function test_updates_and_rollback_preserve_custom_drafts_hidden_pages_and_later_edits(): void
    {
        $service = app(WebsiteReviewUpdates::class);
        $service->apply(revert: true);
        $page = WebsitePage::where('slug', 'home')->firstOrFail();
        $draft = $page->draft;
        $draft['body'] = 'Independent unpublished copy';
        $page->update(['draft' => $draft, 'published' => null]);
        $article = CustomerHelpArticle::where('slug', 'guide-download-history')->firstOrFail();
        $article->update(['is_published' => false, 'draft' => ['body' => 'Independent Help draft']]);
        $service->apply();
        $service->apply();
        $this->assertNull($page->fresh()->published);
        $this->assertSame('Independent unpublished copy', $page->fresh()->draft['body']);
        $this->assertFalse($article->fresh()->is_published);
        $this->assertSame('Independent Help draft', $article->fresh()->draft['body']);
        $article->update(['body' => 'Later editorial change']);
        $service->apply(revert: true);
        $this->assertSame('Later editorial change', $article->fresh()->body);
    }

    public function test_competition_launch_copy_preserves_staff_changes_on_update_and_rollback(): void
    {
        $this->get('/competition')->assertOk()->assertSee('every photo and the full video from that routine')
            ->assertDontSee('all photos from a routine');
        $page = WebsitePage::where('slug', 'competition')->firstOrFail();
        $published = $page->published;
        foreach ($published['sections'] as &$section) {
            if ($section['title'] === 'Ordering & delivery') {
                $section['body'] = 'Studio-approved custom ordering instructions';
            }
        }
        unset($section);
        $page->update(['published' => $published]);
        $service = app(WebsiteReviewUpdates::class);
        $service->apply(revert: true, resource: 'content/website-launch-review-2026-10-05.json');
        $service->apply(resource: 'content/website-launch-review-2026-10-05.json');
        $this->assertSame($published, $page->fresh()->published);
    }
}
