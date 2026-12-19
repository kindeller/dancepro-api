<?php

namespace Tests\Feature\Concerts;

use App\Features\Concerts\Models\Concert;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Support\MediaCollectionStatus;
use App\Features\Media\Support\MediaType;
use App\Features\Studios\Models\Studio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Assert;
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

        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Alpha Dance', 'Zulu Dance'])
            ->assertDontSee('Hidden Dance');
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
            ->assertSeeInOrder(['5pm show', 'Dance 0', '7pm show', 'Dance 1'])
            ->assertDontSee('crossorigin=', false);
    }

    public function test_player_displays_saved_expiry_and_expired_concerts_are_hidden_and_blocked(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05'));
        $concert = Concert::factory()->published()->create(['available_until' => '2027-12-31 23:59:00']);
        $collection = MediaCollection::factory()->for($concert)->create([
            'status' => MediaCollectionStatus::Published,
            'media_type' => MediaType::Video,
        ]);
        $asset = MediaAsset::factory()->for($collection, 'collection')->create([
            'media_type' => MediaType::Video, 'is_visible' => true,
        ]);
        $this->get(route('concerts.show', $concert))->assertOk()->assertSeeInOrder([
            'Watch the performance', 'Please download your video before 31 December 2027.',
            'Access to archived videos after this date will incur an archive access fee.',
        ]);
        $concert->update(['available_until' => null]);
        $this->get(route('concerts.show', $concert))->assertOk()->assertDontSee('archive access fee');
        $concert->update(['available_until' => '2027-12-31 23:59:00']);
        $this->travelTo(Carbon::parse('2028-01-01'));
        $this->withSession(["concert_access.{$concert->uuid}" => true])
            ->get(route('concerts.show', $concert))->assertNotFound();
        $this->get(route('concerts.media.playback', [$concert, $asset]))->assertNotFound();
        $this->getJson('/api/concerts/'.$concert->uuid)->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee($concert->studio->name);
        $this->travelBack();
    }

    public function test_signed_download_bypasses_password_without_exposing_an_internal_id(): void
    {
        Storage::fake('s3_concerts');
        config()->set('concerts.playback.cloudfront.domain', null);
        Storage::disk('s3_concerts')->buildTemporaryUrlsUsing(
            fn ($path, $expiration, $options) => 'https://s3.dancepro.test/'.rawurlencode($path).'?'.http_build_query($options),
        );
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

        $response = $this->get($url)->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertStringContainsString('performance.mp4', $query['ResponseContentDisposition']);
        $this->assertStringContainsString($concert->uuid, $url);
        $this->assertStringContainsString($asset->uuid, $url);
    }

    public function test_downloads_use_video_titles_for_generic_keys_and_unique_names_for_duplicates(): void
    {
        Storage::fake('s3_concerts');
        config()->set('concerts.playback.cloudfront.domain', null);
        Storage::disk('s3_concerts')->buildTemporaryUrlsUsing(
            fn ($path, $expiration, $options) => 'https://s3.dancepro.test/'.rawurlencode($path).'?'.http_build_query($options),
        );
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
            $response = $this->get($url)->assertRedirect();
            parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
            $this->assertStringContainsString($expectedName, $query['ResponseContentDisposition']);
        }
    }

    public function test_original_download_requests_s3_attachment_even_with_cloudfront_configured(): void
    {
        Storage::fake('s3_concerts');
        $this->configureConcertCloudFront();
        [$concert, , $asset] = $this->createVideoAsset();
        Storage::disk('s3_concerts')->buildTemporaryUrlsUsing(
            function ($path, $expiration, $options) use ($asset): string {
                Assert::assertSame($asset->storage_key, $path);
                Assert::assertEqualsWithDelta(now()->addMinutes(15)->timestamp, $expiration->timestamp, 2);

                return 'https://s3.dancepro.test/'.$path.'?'.http_build_query($options);
            },
        );

        $concert->update(['access_password_hash' => 'example-password']);
        $url = route('concerts.media.download', [$concert, $asset]);
        $this->withSession(["concert_access.{$concert->uuid}" => true])
            ->get(route('concerts.show', $concert))
            ->assertSee('controlslist="nodownload"', false)
            ->assertSee('href="'.$url.'"', false)
            ->assertSee('data-download="'.$url.'"', false);

        $this->travel(30)->minutes();
        $response = $this->get($url)->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://s3.dancepro.test/'.$asset->storage_key.'?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertStringStartsWith('attachment;', $query['ResponseContentDisposition']);
        $this->assertStringContainsString('performance.mp4', $query['ResponseContentDisposition']);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_legacy_download_uses_its_own_s3_disk_even_with_cloudfront_configured(): void
    {
        $this->configureConcertCloudFront();
        [$concert, , $asset] = $this->createVideoAsset();
        $asset->update(['storage_disk' => 's3_concerts_legacy']);
        Storage::fake('s3_concerts_legacy')->buildTemporaryUrlsUsing(
            fn ($path, $expiration, $options) => 'https://legacy-s3.dancepro.test/'.rawurlencode($path),
        );

        $this->get(route('concerts.media.download', [$concert, $asset]))
            ->assertRedirect('https://legacy-s3.dancepro.test/'.rawurlencode($asset->storage_key));
    }

    public function test_stream_file_cannot_be_signed_as_an_original(): void
    {
        [$concert, , $asset] = $this->createVideoAsset();
        $asset->update(['storage_key' => 'collection/media/asset/stream/fallback.mp4']);

        $this->get(route('concerts.media.download', [$concert, $asset]))->assertNotFound();
    }

    public function test_protected_download_requires_access_before_signing(): void
    {
        [$concert, , $asset] = $this->createVideoAsset();
        $concert->update(['access_password_hash' => 'example-password']);

        $url = route('concerts.media.download', [$concert, $asset]);
        $this->getJson($url)->assertForbidden();
        $this->get($url, ['Accept' => 'text/html'])->assertRedirect(route('concerts.show', $concert))
            ->assertSessionHasErrors('password');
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

        $this->getJson(route('concerts.media.playback', [$concert, $asset]))->assertStatus(503);
    }

    public function test_playback_returns_not_found_when_no_expected_source_exists(): void
    {
        Storage::fake('s3_concerts');
        config()->set('concerts.playback.cloudfront.domain', null);

        [$concert, , $asset] = $this->createVideoAsset();

        $this->getJson(route('concerts.media.playback', [$concert, $asset]))
            ->assertNotFound();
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
