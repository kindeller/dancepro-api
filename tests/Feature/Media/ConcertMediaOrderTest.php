<?php

namespace Tests\Feature\Media;

use App\Features\Concerts\Models\Concert;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Support\MediaCollectionStatus;
use App\Features\Media\Support\MediaType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConcertMediaOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_order_applies_to_both_admin_pages_and_the_public_playlist(): void
    {
        $concert = Concert::factory()->published()->create();
        $collection = MediaCollection::factory()->for($concert)->create([
            'status' => MediaCollectionStatus::Published,
            'media_type' => MediaType::Video,
            'metadata' => ['source' => 'legacy'],
        ]);
        $opening = $this->video($collection, 'Dance 2');
        $finale = $this->video($collection, 'Dance 10');
        $hidden = $this->video($collection, 'Rehearsal', false);
        $url = route('admin.concerts.media.order', $collection);

        $this->actingAs(User::factory()->staff()->create());
        $this->put($url, [
            'mode' => 'manual',
            'assets' => [$finale->uuid, $hidden->uuid, $opening->uuid],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, $finale->refresh()->sort_order);
        $this->assertSame(3, $opening->refresh()->sort_order);
        $this->assertSame('legacy', $collection->refresh()->metadata['source']);
        $this->video($collection, 'Dance 1 - Encore');

        foreach (['admin.concerts.edit', 'admin.concerts.media.index'] as $page) {
            $this->get(route($page, $concert))->assertOk()
                ->assertSeeInOrder(['Dance 10', 'Rehearsal', 'Dance 2', 'Dance 1 - Encore']);
        }

        $this->get(route('concerts.show', $concert))->assertOk()
            ->assertDontSee('Rehearsal')
            ->assertSeeInOrder(['Dance 10', 'Dance 2', 'Dance 1 - Encore']);

        $this->put($url, ['mode' => 'alphabetical'])->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('concerts.show', $concert))->assertOk()
            ->assertSeeInOrder(['Dance 1 - Encore', 'Dance 2', 'Dance 10']);
    }

    public function test_only_staff_can_save_a_complete_order_for_the_target_collection(): void
    {
        $collection = MediaCollection::factory()->create(['media_type' => MediaType::Video]);
        $first = $this->video($collection, 'First');
        $second = $this->video($collection, 'Second');
        $foreign = MediaAsset::factory()->create();
        $url = route('admin.concerts.media.order', $collection);

        $this->actingAs(User::factory()->customer()->create())->put($url, [
            'mode' => 'manual',
            'assets' => [$second->uuid, $first->uuid],
        ])->assertForbidden();

        $this->actingAs(User::factory()->staff()->create());
        foreach ([[$first->uuid], [$first->uuid, $foreign->uuid], [$first->uuid, $first->uuid]] as $assets) {
            $this->put($url, ['mode' => 'manual', 'assets' => $assets])->assertSessionHasErrors();
        }

        $this->assertFalse($collection->refresh()->usesManualOrder());
        $this->assertSame(0, $first->refresh()->sort_order);
        $this->assertSame(0, $foreign->refresh()->sort_order);
    }

    private function video(MediaCollection $collection, string $title, bool $visible = true): MediaAsset
    {
        return MediaAsset::factory()->for($collection, 'collection')->create([
            'media_type' => MediaType::Video,
            'display_name' => $title,
            'is_visible' => $visible,
        ]);
    }
}
