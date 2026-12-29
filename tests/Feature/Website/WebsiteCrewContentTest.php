<?php

namespace Tests\Feature\Website;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Website\Actions\LinkWebsiteCrewBiography;
use App\Features\Website\Models\WebsitePage;
use App\Features\Website\Services\WebsiteCrewContent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteCrewContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplied_bios_render_without_creating_accounts_and_missing_information_stays_blank(): void
    {
        $response = $this->get('/about')->assertOk()->assertSee('Sabrina')->assertSee('Addison')
            ->assertSee('https://www.dianaabeledaphotography.com/')->assertDontSee('Placeholder biography');
        $this->assertSame(14, substr_count($response->getContent(), 'data-crew-bio'));
        $this->assertSame(0, CrewProfile::count());
        $this->assertSame(0, User::count());
        $sections = collect(WebsitePage::where('slug', 'about')->first()->published['sections'])->where('kind', 'crew_bio');
        $this->assertCount(6, $sections->where('body', ''));
        foreach ($sections as $section) {
            $photo = config('website.crew_photos.'.$section['photo']);
            $this->assertFileExists(public_path($photo['path']));
        }
        $this->assertStringContainsString('alt=""', $response->getContent());
    }

    public function test_about_editor_preserves_blank_bios_and_validates_curated_photos(): void
    {
        $page = WebsitePage::where('slug', 'about')->firstOrFail();
        $input = [...$page->draft, 'action' => 'draft'];
        $index = collect($input['sections'])->search(fn ($section) => ($section['title'] ?? '') === 'Emilee');
        $input['sections'][$index]['body'] = '';
        $input['sections'][$index]['photo'] = '../../private.jpg';
        $this->actingAs(User::factory()->admin()->create())->patch(route('admin.website.pages.update', $page), $input)
            ->assertSessionHasErrors('sections.'.$index.'.photo');
        $input['sections'][$index]['photo'] = 'camera-09';
        $input['sections'][$index]['body'] = '<script>unsafe()</script>';
        $this->patch(route('admin.website.pages.update', $page), $input)->assertSessionHasNoErrors();
        $this->get('/about')->assertDontSee('unsafe()');
        $this->get(route('admin.website.pages.preview', $page))->assertSee('&lt;script&gt;unsafe()&lt;/script&gt;', false)
            ->assertDontSee('<script>unsafe()</script>', false);
        $input['sections'][$index]['body'] = '';
        $input['action'] = 'publish';
        $this->patch(route('admin.website.pages.update', $page), $input)->assertSessionHasNoErrors();
        $this->assertEmpty($page->fresh()->published['sections'][$index]['body']);
        $this->assertSame('camera-09', $page->fresh()->published['sections'][$index]['photo']);
    }

    public function test_import_and_rollback_preserve_custom_text_and_hidden_pages(): void
    {
        $service = app(WebsiteCrewContent::class);
        $page = WebsitePage::where('slug', 'about')->firstOrFail();
        $draft = $page->draft;
        $index = collect($draft['sections'])->search(fn ($section) => ($section['title'] ?? '') === 'Sabrina');
        $draft['sections'][$index]['body'] = 'Edited by the administrator';
        $draft['heading'] = 'Independent draft heading';
        $page->update(['draft' => $draft, 'published' => null]);
        $service->apply();
        $service->apply();
        $this->assertNull($page->fresh()->published);
        $this->assertSame($draft, $page->fresh()->draft);
        $service->rollback();
        $remaining = collect($page->fresh()->draft['sections']);
        $this->assertCount(1, $remaining->where('kind', 'crew_bio'));
        $this->assertSame('Edited by the administrator', $remaining->where('kind', 'crew_bio')->first()['body']);
        $this->assertSame('Independent draft heading', $page->fresh()->draft['heading']);
        $this->assertTrue($remaining->where('kind', 'crew_placeholder')->every(fn ($section) => $section['visible']));
    }

    public function test_admin_can_link_a_supplied_bio_preserving_text_photo_and_private_source_without_duplicates(): void
    {
        $crew = CrewProfile::factory()->create(['preferred_name' => 'Sabrina', 'biography' => 'Private crew submission']);
        $card = collect(app(LinkWebsiteCrewBiography::class)->available())->firstWhere('title', 'Sabrina');
        $input = ['action' => 'link', 'about_card' => $card['hash'], 'source_hash' => hash('sha256', $crew->biography)];
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.website.bios.edit', $crew))->assertOk()->assertSee('Link and publish selected biography');
        $this->patch(route('admin.website.bios.update', $crew), $input)->assertSessionHasNoErrors();
        $bio = $crew->fresh()->websiteBiography;
        $this->assertSame($card['body'], $bio->published['body']);
        $this->assertSame($card['photo'], $bio->published['photo']);
        $this->assertSame('Private crew submission', $crew->fresh()->biography);
        $response = $this->get('/about')->assertSee($card['body'])->assertDontSee('Private crew submission');
        $this->assertSame(1, substr_count($response->getContent(), '<h3>Sabrina</h3>'));
        app(WebsiteCrewContent::class)->apply();
        $this->assertSame(13, substr_count($this->get('/about')->getContent(), 'data-crew-bio'));
        $crew->user->update(['is_active' => false]);
        $this->get('/about')->assertDontSee('<h3>Sabrina</h3>', false);
    }

    public function test_link_requires_current_review_and_admin_and_preserves_independent_about_edits(): void
    {
        $crew = CrewProfile::factory()->create(['biography' => 'Crew source']);
        $card = collect(app(LinkWebsiteCrewBiography::class)->available())->firstWhere('title', 'Grace');
        $input = ['action' => 'link', 'about_card' => $card['hash'], 'source_hash' => hash('sha256', $crew->biography)];
        $this->actingAs(User::factory()->customer()->create())->patch(route('admin.website.bios.update', $crew), $input)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $crew->update(['biography' => 'Updated private source']);
        $this->patch(route('admin.website.bios.update', $crew), $input)->assertSessionHasErrors('body');
        $input['source_hash'] = hash('sha256', $crew->biography);
        $page = WebsitePage::where('slug', 'about')->firstOrFail();
        $draft = $page->draft;
        $index = collect($draft['sections'])->search(fn ($section) => ($section['title'] ?? '') === 'Grace');
        $draft['sections'][$index]['body'] = 'Unpublished About edits';
        $page->update(['draft' => $draft]);
        $this->patch(route('admin.website.bios.update', $crew), $input)->assertSessionHasErrors('about_card');
        $this->assertNull($crew->fresh()->websiteBiography);
        $this->assertSame($draft, $page->fresh()->draft);
        $published = $page->published;
        $published['sections'][$index]['body'] = 'Changed public biography';
        $page->update(['published' => $published]);
        $this->patch(route('admin.website.bios.update', $crew), $input)->assertSessionHasErrors('about_card');
        $this->assertNull($crew->fresh()->websiteBiography);
    }

    public function test_blank_supplied_bio_can_be_linked_and_later_edited_without_losing_the_generic_photo(): void
    {
        $crew = CrewProfile::factory()->create(['biography' => null]);
        $card = collect(app(LinkWebsiteCrewBiography::class)->available())->firstWhere('title', 'Emilee');
        $input = ['action' => 'link', 'about_card' => $card['hash'], 'source_hash' => hash('sha256', '')];
        $this->actingAs(User::factory()->admin()->create())->patch(route('admin.website.bios.update', $crew), $input)->assertSessionHasNoErrors();
        $bio = $crew->fresh()->websiteBiography;
        $this->assertSame('', $bio->published['body']);
        $this->patch(route('admin.website.bios.update', $crew), [...$bio->draft, 'action' => 'publish', 'source_hash' => hash('sha256', ''), 'sort_order' => 0, 'body' => 'A newly supplied biography'])->assertSessionHasNoErrors();
        $this->assertSame($card['photo'], $bio->fresh()->published['photo']);
        $this->assertSame('Emilee', $bio->fresh()->published['source_card_name']);
        $this->patch(route('admin.website.bios.update', $crew), $input)->assertSessionHasErrors('about_card');
    }
}
