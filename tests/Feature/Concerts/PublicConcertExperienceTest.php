<?php

namespace Tests\Feature\Concerts;

use App\Features\Concerts\Models\Concert;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Support\MediaCollectionStatus;
use App\Features\Media\Support\MediaType;
use App\Features\Studios\Models\Studio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PublicConcertExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_studios_with_available_concerts_are_listed_alphabetically(): void
    {
        $zulu = Studio::factory()->create(['name' => 'Zulu Dance']);
        $alpha = Studio::factory()->create(['name' => 'Alpha Dance']);
        $hidden = Studio::factory()->create(['name' => 'Hidden Dance']);
        Concert::factory()->published()->for($zulu)->create();
        Concert::factory()->published()->for($alpha)->create();
        Concert::factory()->for($hidden)->create();

        $this->get(route('studios.index'))
            ->assertOk()
            ->assertSeeInOrder(['Alpha Dance', 'Zulu Dance'])
            ->assertDontSee('Hidden Dance');
    }

    public function test_public_catalogue_api_preserves_its_data_shape_and_caps_large_results(): void
    {
        config()->set('concerts.public_api.studio_limit', 2);
        foreach (['Alpha Dance', 'Bravo Dance', 'Charlie Dance'] as $name) {
            Concert::factory()->published()->for(Studio::factory()->create(['name' => $name]))->create();
        }

        $this->getJson('/api/studios')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Alpha Dance')
            ->assertJsonPath('data.1.name', 'Bravo Dance')
            ->assertJsonPath('meta.limit', 2)
            ->assertJsonPath('meta.truncated', true);
    }

    public function test_public_catalogue_api_is_rate_limited_by_ip_address(): void
    {
        config()->set('concerts.public_api.rate_limit_per_minute', 2);

        $this->getJson('/api/studios')->assertOk();
        $this->getJson('/api/studios')->assertOk();
        $this->getJson('/api/studios')->assertTooManyRequests();
    }

    public function test_public_studio_api_caps_concerts_without_changing_the_response_shape(): void
    {
        config()->set('concerts.public_api.concert_limit_per_studio', 2);
        $studio = Studio::factory()->create();
        Concert::factory()->published()->for($studio)->create(['event_date' => '2026-01-01']);
        Concert::factory()->published()->for($studio)->create(['event_date' => '2026-02-01']);
        Concert::factory()->published()->for($studio)->create(['event_date' => '2026-03-01']);

        $this->getJson('/api/studios/'.$studio->uuid)
            ->assertOk()
            ->assertJsonCount(2, 'data.concerts')
            ->assertJsonPath('data.concerts.0.event_date', '2026-03-01')
            ->assertJsonPath('data.concerts.1.event_date', '2026-02-01')
            ->assertJsonPath('meta.limit', 2)
            ->assertJsonPath('meta.truncated', true);
    }

    public function test_password_and_student_name_unlock_a_concert_for_the_session(): void
    {
        $concert = Concert::factory()->published()->create(['access_password_hash' => 'dance123']);

        $this->get(route('concerts.show', $concert))->assertOk()->assertSee('Unlock concert');

        $this->post(route('concerts.unlock', $concert), [
            'student_name' => 'Taylor Student',
            'password' => 'wrong',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseHas('concert_accesses', [
            'concert_id' => $concert->id,
            'student_name' => 'Taylor Student',
            'was_successful' => false,
        ]);

        $this->post(route('concerts.unlock', $concert), [
            'student_name' => 'Taylor Student',
            'password' => 'dance123',
        ])->assertRedirect(route('concerts.show', $concert));

        $this->get(route('concerts.show', $concert))
            ->assertOk()
            ->assertDontSee('Unlock concert')
            ->assertSee('Media is not available yet');
    }

    public function test_unavailable_concert_is_not_public(): void
    {
        $concert = Concert::factory()->published()->create(['available_from' => now()->addDay()]);

        $this->get(route('concerts.show', $concert))->assertNotFound();
        $this->getJson('/api/concerts/'.$concert->uuid)->assertNotFound();
    }

    public function test_public_playlist_groups_videos_from_multiple_shows(): void
    {
        $concert = Concert::factory()->published()->create();
        foreach (['5pm show', '7pm show'] as $index => $name) {
            $collection = MediaCollection::factory()->for($concert)->create([
                'name' => $name,
                'status' => MediaCollectionStatus::Published,
                'media_type' => MediaType::Video,
                'sort_order' => $index,
            ]);
            MediaAsset::factory()->for($collection, 'collection')->create([
                'media_type' => MediaType::Video,
                'display_name' => "Dance {$index}",
                'is_visible' => true,
            ]);
        }

        $this->get(route('concerts.show', $concert))->assertOk()
            ->assertSeeInOrder(['5pm show', 'Dance 0', '7pm show', 'Dance 1']);
    }

    public function test_concert_resources_link_released_native_photos_and_omit_generic_playlist_labels(): void
    {
        $concert = Concert::factory()->published()->create();
        $videoAlbum = MediaCollection::factory()->for($concert)->create(['name' => 'Edited videos',
            'status' => MediaCollectionStatus::Published, 'media_type' => MediaType::Video]);
        MediaAsset::factory()->for($videoAlbum, 'collection')->create(['media_type' => MediaType::Video,
            'display_name' => '01. Opening.mp4', 'duration_seconds' => null, 'is_visible' => true]);
        $photos = MediaCollection::factory()->for($concert)->create(['name' => 'Concert photos',
            'status' => MediaCollectionStatus::Published, 'visibility' => 'customer', 'published_at' => now(), 'media_type' => MediaType::Photo]);
        $this->get(route('concerts.show', $concert))->assertOk()->assertSee('Concert resources')->assertSee('Open photo gallery')
            ->assertSee(route('customer.concerts.photos.show', $concert), false)->assertDontSee('Edited videos')
            ->assertDontSee('<span class="meta">Video</span>', false)->assertSee('01. Opening.mp4');
        $photos->update(['status' => 'draft', 'visibility' => 'private', 'published_at' => null]);
        $this->get(route('concerts.show', $concert))->assertDontSee('Open photo gallery')->assertSee('Photo gallery not released yet');
        $concert->update(['external_gallery_url' => 'https://example.test/photos']);
        $this->get(route('concerts.show', $concert))->assertSee('https://example.test/photos', false);
    }

    public function test_signed_download_bypasses_password_without_exposing_an_internal_id(): void
    {
        Storage::fake('s3_concerts');
        $this->configureConcertCloudFront();
        Storage::disk('s3_concerts')->put('concerts/performance.mp4', 'video-content');
        $concert = Concert::factory()->published()->create(['access_password_hash' => 'secret']);
        $collection = MediaCollection::factory()->for($concert)->create([
            'status' => MediaCollectionStatus::Published,
            'media_type' => MediaType::Video,
            'storage_disk' => 's3_concerts',
        ]);
        $asset = MediaAsset::factory()->for($collection, 'collection')->create([
            'storage_disk' => 's3_concerts',
            'storage_key' => 'concerts/performance.mp4',
            'original_filename' => 'performance.mp4',
            'media_type' => MediaType::Video,
        ]);
        $url = URL::temporarySignedRoute('concerts.media.download', now()->addMinute(), [
            'concert' => $concert,
            'asset' => $asset,
            'access' => 1,
        ]);

        $location = $this->get($url)->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('media.dancepro.test', $location);
        $this->assertStringContainsString('performance.mp4', urldecode($location));
        $this->assertStringContainsString($concert->uuid, $url);
        $this->assertStringContainsString($asset->uuid, $url);
    }

    public function test_downloads_use_video_titles_for_generic_keys_and_unique_names_for_duplicates(): void
    {
        Storage::fake('s3_concerts');
        $this->configureConcertCloudFront();
        $concert = Concert::factory()->published()->create();
        $collection = MediaCollection::factory()->for($concert)->create([
            'status' => MediaCollectionStatus::Published,
            'media_type' => MediaType::Video,
            'storage_disk' => 's3_concerts',
        ]);

        foreach ([
            ['Ballet', 'video.mp4', 'Ballet.mp4'],
            ['First dance', 'performance.mp4', null],
            ['Second dance', 'performance.mp4', null],
        ] as [$title, $originalName, $expectedName]) {
            $asset = MediaAsset::factory()->for($collection, 'collection')->create([
                'storage_disk' => 's3_concerts',
                'storage_key' => 'concerts/'.str_replace(' ', '-', $title).'/video.mp4',
                'original_filename' => $originalName,
                'display_name' => $title,
                'media_type' => MediaType::Video,
                'extension' => 'mp4',
                'is_visible' => true,
            ]);
            Storage::disk('s3_concerts')->put($asset->storage_key, 'video-content');
            $expectedName ??= 'performance-'.substr($asset->uuid, 0, 8).'.mp4';
            $url = URL::temporarySignedRoute('concerts.media.download', now()->addMinute(), [
                'concert' => $concert,
                'asset' => $asset,
                'access' => 1,
            ]);
            // Check after both duplicates exist below.
            $downloads[] = [$url, $expectedName];
        }

        foreach ($downloads as [$url, $expectedName]) {
            $location = $this->get($url)->assertRedirect()->headers->get('Location');
            $this->assertStringContainsString($expectedName, urldecode($location));
        }
    }

    public function test_playback_prefers_hls_and_returns_cloudfront_cookies_and_progressive_fallback(): void
    {
        Storage::fake('s3_concerts');
        $this->configureConcertCloudFront();

        [$concert, $collection, $asset] = $this->createVideoAsset();
        $prefix = "{$collection->uuid}/media/{$asset->uuid}";
        Storage::disk('s3_concerts')->put("{$prefix}/stream/master.m3u8", '#EXTM3U');
        Storage::disk('s3_concerts')->put("{$prefix}/stream/fallback.mp4", 'stream-video');
        Storage::disk('s3_concerts')->put($asset->storage_key, 'original-video');

        $response = $this->getJson(route('concerts.media.playback', [$concert, $asset]))
            ->assertOk()
            ->assertJsonPath('data.format', 'hls')
            ->assertJsonPath('data.url', "https://media.dancepro.test/{$prefix}/stream/master.m3u8");

        $cookies = collect($response->headers->getCookies())->keyBy->getName();
        $cookieNames = $cookies->keys()->all();
        $this->assertContains('CloudFront-Policy', $cookieNames);
        $this->assertContains('CloudFront-Signature', $cookieNames);
        $this->assertContains('CloudFront-Key-Pair-Id', $cookieNames);

        $encodedPolicy = $cookies->get('CloudFront-Policy')?->getValue();
        $this->assertIsString($encodedPolicy);
        $policy = json_decode(base64_decode(strtr($encodedPolicy, '-_~', '+=/')), true);
        $this->assertSame(
            "https://media.dancepro.test/{$prefix}/*",
            $policy['Statement'][0]['Resource'],
        );

        $fallbackUrl = $response->json('data.fallback_url');
        $this->assertIsString($fallbackUrl);
        $fallbackResponse = $this->get($fallbackUrl)->assertRedirect();
        $this->assertStringStartsWith(
            "https://media.dancepro.test/{$prefix}/stream/fallback.mp4?",
            $fallbackResponse->headers->get('Location'),
        );
        $this->assertStringContainsString('Signature=', $fallbackResponse->headers->get('Location'));
    }

    public function test_playback_fails_closed_when_cloudfront_is_not_configured(): void
    {
        Storage::fake('s3_concerts');
        config()->set('concerts.playback.cloudfront.domain', null);

        [$concert, $collection, $asset] = $this->createVideoAsset();
        $prefix = "{$collection->uuid}/media/{$asset->uuid}";
        Storage::disk('s3_concerts')->put("{$prefix}/stream/master.m3u8", '#EXTM3U');
        Storage::disk('s3_concerts')->put("{$prefix}/stream/fallback.mp4", 'stream-video');
        Storage::disk('s3_concerts')->put($asset->storage_key, 'original-video');

        $response = $this->getJson(route('concerts.media.playback', [$concert, $asset]))
            ->assertStatus(503);

        $this->get(route('concerts.media.stream', [$concert, $asset]))->assertStatus(503);
    }

    public function test_playback_falls_back_to_the_recorded_original_storage_key(): void
    {
        Storage::fake('s3_concerts');
        $this->configureConcertCloudFront();

        [$concert, , $asset] = $this->createVideoAsset();
        Storage::disk('s3_concerts')->put($asset->storage_key, 'original-video');

        $response = $this->getJson(route('concerts.media.playback', [$concert, $asset]))
            ->assertOk()
            ->assertJsonPath('data.format', 'progressive');

        $this->assertStringStartsWith('https://media.dancepro.test/legacy/', $response->json('data.url'));
        $this->assertStringContainsString('Signature=', $response->json('data.url'));
    }

    public function test_progressive_playback_needs_no_cookie_domain_for_local_testing(): void
    {
        Storage::fake('s3_concerts');
        $this->configureConcertCloudFront();
        config()->set('concerts.playback.cloudfront.cookie_domain', null);

        [$concert, $collection, $asset] = $this->createVideoAsset();
        $prefix = "{$collection->uuid}/media/{$asset->uuid}";
        Storage::disk('s3_concerts')->put("{$prefix}/stream/master.m3u8", '#EXTM3U');
        Storage::disk('s3_concerts')->put("{$prefix}/stream/fallback.mp4", 'stream-video');

        $response = $this->getJson(route('concerts.media.playback', [$concert, $asset]))
            ->assertOk()
            ->assertJsonPath('data.format', 'progressive')
            ->assertJsonPath('data.fallback_url', null)
            ->assertJsonStructure(['data' => ['url']]);
        $this->assertStringContainsString('Signature=', $response->json('data.url'));
    }

    public function test_playback_does_not_assume_legacy_disk_uses_the_new_cloudfront_origin(): void
    {
        Storage::fake('s3_concerts_legacy');
        $this->configureConcertCloudFront();

        [$concert, , $asset] = $this->createVideoAsset();
        $asset->update(['storage_disk' => 's3_concerts_legacy']);
        Storage::disk('s3_concerts_legacy')->put($asset->storage_key, 'legacy-video');

        $response = $this->getJson(route('concerts.media.playback', [$concert, $asset]))->assertOk()->assertJsonPath('data.format', 'progressive');
        $this->assertStringNotContainsString('media.dancepro.test', $response->json('data.url'));
    }

    public function test_playback_returns_not_found_when_no_expected_source_exists(): void
    {
        Storage::fake('s3_concerts');
        config()->set('concerts.playback.cloudfront.domain', null);

        [$concert, , $asset] = $this->createVideoAsset();

        $this->getJson(route('concerts.media.playback', [$concert, $asset]))
            ->assertNotFound();
    }

    public function test_public_concert_media_endpoints_are_rate_limited_independently(): void
    {
        Storage::fake('s3_concerts');
        $this->configureConcertCloudFront();
        config([
            'concerts.rate_limits.playback_per_minute' => 1,
            'concerts.rate_limits.media_per_minute' => 1,
            'concerts.rate_limits.download_per_minute' => 1,
        ]);

        [$concert, , $asset] = $this->createVideoAsset();
        Storage::disk('s3_concerts')->put($asset->storage_key, 'video-content');

        foreach (['playback', 'stream', 'download'] as $endpoint) {
            $url = route("concerts.media.{$endpoint}", [$concert, $asset]);
            $response = $this->get($url);
            $endpoint === 'playback' ? $response->assertSuccessful() : $response->assertRedirect();
            $this->get($url)->assertTooManyRequests();
        }
    }

    /**
     * @return array{Concert, MediaCollection, MediaAsset}
     */
    private function createVideoAsset(): array
    {
        $concert = Concert::factory()->published()->create();
        $collection = MediaCollection::factory()->for($concert)->create([
            'status' => MediaCollectionStatus::Published,
            'media_type' => MediaType::Video,
            'storage_disk' => 's3_concerts',
        ]);
        $asset = MediaAsset::factory()->for($collection, 'collection')->create([
            'storage_disk' => 's3_concerts',
            'storage_key' => "legacy/{$collection->uuid}/performance.mp4",
            'original_filename' => 'performance.mp4',
            'media_type' => MediaType::Video,
            'mime_type' => 'video/mp4',
        ]);

        return [$concert, $collection, $asset];
    }

    private function configureConcertCloudFront(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($key);
        $this->assertTrue(openssl_pkey_export($key, $privateKey));

        config()->set('concerts.playback.cloudfront', [
            'domain' => 'media.dancepro.test',
            'key_pair_id' => 'KTESTKEYPAIR',
            'private_key' => $privateKey,
            'private_key_path' => null,
            'cookie_domain' => '.dancepro.test',
            'cookie_path' => '/',
            'cookie_secure' => true,
            'cookie_same_site' => 'lax',
        ]);
        config()->set('concerts.playback.signed_url_ttl_minutes', 15);
    }
}
