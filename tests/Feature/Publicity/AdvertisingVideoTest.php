<?php

namespace Tests\Feature\Publicity;

use App\Features\Publicity\Services\AdvertisingVideo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

class AdvertisingVideoTest extends TestCase
{
    public function test_missing_either_tool_skips_detailed_checks_and_preserves_slide_duration_fallback(): void
    {
        foreach (['ffmpeg', 'ffprobe'] as $missing) {
            Storage::fake('advertisements');
            config(['durable-storage.disks.publicity' => 'advertisements']);
            $finder = \Mockery::mock(ExecutableFinder::class);
            $finder->shouldReceive('find')->with('ffmpeg')->once()->andReturn($missing === 'ffmpeg' ? null : '/bin/false');
            $finder->shouldReceive('find')->with('ffprobe')->once()->andReturn($missing === 'ffprobe' ? null : '/bin/false');
            $file = UploadedFile::fake()->createWithContent('advertisement.mp4', 'Existing device-compatible advertisement');

            $result = (new AdvertisingVideo($finder))->store($file);

            Storage::disk('advertisements')->assertExists($result['video_key']);
            $this->assertSame(file_get_contents($file->getRealPath()), Storage::disk('advertisements')->get($result['video_key']));
            $this->assertNull($result['video_seconds']);
            $this->assertSame(hash_file('sha256', $file->getRealPath()), $result['video_hash']);
        }
    }

    public function test_installed_tools_that_fail_do_not_bypass_validation(): void
    {
        Storage::fake('advertisements');
        config(['durable-storage.disks.publicity' => 'advertisements']);
        $finder = \Mockery::mock(ExecutableFinder::class);
        $finder->shouldReceive('find')->with('ffmpeg')->once()->andReturn('/bin/false');
        $finder->shouldReceive('find')->with('ffprobe')->once()->andReturn('/bin/false');

        try {
            (new AdvertisingVideo($finder))->store(UploadedFile::fake()->createWithContent('advertisement.mp4', 'invalid video'));
            $this->fail('A failed installed probe must reject the upload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('video', $exception->errors());
            Storage::disk('advertisements')->assertDirectoryEmpty('/');
        }
    }
}
