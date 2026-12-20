<?php

namespace Tests\Feature\Media;

use App\Features\Competition\Actions\ListCompetitionObjects;
use App\Features\Deployment\Services\ProductionEnvironmentValidator;
use App\Features\Media\Services\S3MediaStorage;
use App\Features\Media\Support\MediaUploadDestination;
use Aws\MockHandler;
use Aws\Result;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SharedMediaBucketTest extends TestCase
{
    private MockHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handler = new MockHandler;
        $template = Dotenv::parse(file_get_contents(base_path('.env.production.example')));
        $this->assertNotEmpty($template['AWS_BUCKET']);
        config([
            'uploads.public_disk' => 's3_public_uploads',
            'operations.filesystem_disk' => 's3',
            'filesystems.disks.s3.bucket' => 'private-v3',
            'filesystems.disks.s3.root' => '',
        ]);

        foreach ([
            's3_concerts' => 'AWS_CONCERT',
            's3_concerts_legacy' => 'AWS_CONCERT_LEGACY',
            's3_competitions' => 'AWS_COMPETITIONS',
            's3_public_uploads' => 'AWS_PUBLIC_UPLOADS',
        ] as $disk => $variable) {
            $this->assertSame($template['AWS_BUCKET'], $template[$variable.'_BUCKET']);
            config(["filesystems.disks.$disk" => [
                'driver' => 's3', 'bucket' => 'private-v3', 'region' => 'ap-southeast-2',
                'credentials' => false, 'handler' => $this->handler, 'root' => $template[$variable.'_ROOT'],
            ]]);
            Storage::forgetDisk($disk);
        }
    }

    public function test_shared_disk_browsing_keeps_api_keys_relative_and_requests_scoped(): void
    {
        $this->handler->append(new Result([
            'CommonPrefixes' => [['Prefix' => 'media/competitions/show/'], ['Prefix' => 'media/competitions-old/']],
            'Contents' => [['Key' => 'media/competitions/'], ['Key' => 'media/concerts/hidden.mp4']],
            'NextContinuationToken' => 'next', 'IsTruncated' => true,
        ]));
        $browser = app(ListCompetitionObjects::class);
        $page = $browser->handle(null);
        $this->assertSame('media/competitions/', $this->handler->getLastCommand()['Prefix']);
        $this->assertSame('private-v3', $this->handler->getLastCommand()['Bucket']);
        $this->assertSame(['show'], array_column($page['directories'], 'prefix'));
        $this->assertSame([], $page['files']);
        $this->assertSame('next', $page['pagination']['next_token']);

        $this->handler->append(new Result(['Contents' => [
            ['Key' => 'media/competitions/show/sample.mp4'],
            ['Key' => 'media/competitions/show2/other.mp4'],
        ]]));
        $page = $browser->handle('show', 20, 'cursor');
        $command = $this->handler->getLastCommand();
        $this->assertSame('media/competitions/show/', $command['Prefix']);
        $this->assertSame('cursor', $command['ContinuationToken']);
        $this->assertSame(['show/sample.mp4'], array_column($page['files'], 'key'));
        $this->assertStringContainsString('prefix=media%2Fcompetitions%2Fshow%2Fsample.mp4', $page['files'][0]['console_url']);
    }

    public function test_media_paths_are_separate_and_legacy_cannot_be_an_upload_target(): void
    {
        $destination = app(MediaUploadDestination::class);
        $destination->ensureAllowed('s3_concerts');
        $destination->ensureCompetitionAllowed('s3_competitions');
        $this->assertSame('media/concerts/show.mp4', Storage::disk('s3_concerts')->path('show.mp4'));
        $this->handler->append(new Result(['Contents' => [[
            'Key' => 'media/legacy/concerts/2020/show.mp4', 'Size' => 20, 'LastModified' => null,
        ]]]));
        $page = app(S3MediaStorage::class)->listObjects('s3_concerts_legacy', '2020/', 10, null);
        $this->assertSame('media/legacy/concerts/2020/', $this->handler->getLastCommand()['Prefix']);
        $this->assertSame('2020/show.mp4', $page['objects'][0]['key']);
        $this->expectException(ValidationException::class);
        $destination->ensureAllowed('s3_concerts_legacy');
    }

    public function test_independent_bucket_and_empty_root_keep_the_same_relative_keys(): void
    {
        config([
            'filesystems.disks.s3_competitions.bucket' => 'dedicated',
            'filesystems.disks.s3_competitions.root' => '',
            'filesystems.disks.s3_concerts_legacy.bucket' => 'archive',
            'filesystems.disks.s3_concerts_legacy.root' => '',
        ]);
        app(MediaUploadDestination::class)->ensureAllowed('s3_concerts');
        $this->handler->append(new Result(['Contents' => [['Key' => 'show/sample.mp4']]]));
        $page = app(ListCompetitionObjects::class)->handle('show');
        $this->assertSame('dedicated', $this->handler->getLastCommand()['Bucket']);
        $this->assertSame('show/', $this->handler->getLastCommand()['Prefix']);
        $this->assertSame('show/sample.mp4', $page['files'][0]['key']);
    }

    public function test_similar_sibling_names_do_not_overlap(): void
    {
        config(['filesystems.disks.s3_concerts_legacy.root' => 'media/concerts-legacy/']);
        app(MediaUploadDestination::class)->ensureAllowed('s3_concerts');
        $this->assertSame('media/concerts-legacy/show.mp4', Storage::disk('s3_concerts_legacy')->path('show.mp4'));
    }

    public function test_competition_listing_fails_before_an_unscoped_s3_request(): void
    {
        config(['filesystems.disks.s3_competitions.root' => '']);
        try {
            app(ListCompetitionObjects::class)->handle(null);
            $this->fail('Unscoped competition listing succeeded.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
            $this->assertNull($this->handler->getLastCommand());
        }
    }

    public static function unsafeRoots(): array
    {
        return [
            [''], ['media/concerts/'], ['media'], ['media/concerts/old'],
            ['media/../other'], ['/absolute'], ['media//old'], ['incoming/test'],
            ['media/competitions'], ['public-assets/legacy'],
        ];
    }

    #[DataProvider('unsafeRoots')]
    public function test_unsafe_legacy_roots_fail_validation_and_block_managed_writes(string $root): void
    {
        config(['filesystems.disks.s3_concerts_legacy.root' => $root]);
        $errors = app(ProductionEnvironmentValidator::class)->errors();
        $this->assertStringContainsString('s3_concerts_legacy', implode(' ', $errors));
        $this->expectException(ValidationException::class);
        app(MediaUploadDestination::class)->ensureAllowed('s3_concerts');
    }
}
