# Storage occurrence inventory

Snapshot: 1 October 2026, after implementation. The initial searches were run before
edits; this inventory gives current source locations for review. Scope is the
Laravel backend: PHP, extraction Python, views, configuration, seeders, tests and
operator tools. Third-party dependencies, compiled assets, ignored runtime output
and documentation prose are excluded. No `.env` values were read.

Classification: **1** temporary processing, **2** durable application data,
**3** application/runtime files, **4** unclear/requires review.
Rows classify each matching source line; a line may contain multiple calls serving
the same purpose. File paths below are source locations, not stored object keys.
Mixed services (preview rendering, backups, operator archives) are classified by
operation. Configuration defines both local scratch/emulation and remote storage;
see the responsibility matrix in [the implementation handbook](Durable-Storage.md).
No unresolved server write was found in inspected source. Existing V2 data and
external file trees require a migration inventory before cutover (category 4);
they are not present in this repository and have not been inspected.

Local-only seeders intentionally preserve their fixed fixture keys/disks.
Date-object `copy()` matches are recorded as non-filesystem runtime operations
rather than silently discarded.

| Source | Category | Reason | Matching source |
|---|---|---|---|
| `composer.json:47` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `"@php -r \"file_exists('.env') &#124;&#124; copy('.env.example', '.env');\"",` |
| `composer.json:69` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `"@php -r \"file_exists('.env') &#124;&#124; copy('.env.example', '.env');\""` |
| `scripts/help-screenshots/render.php:23` | 3 | Operator tooling or documentation screenshot artifact | `File::ensureDirectoryExists(base_path('tmp/help-screenshots'));` |
| `scripts/help-screenshots/render.php:41` | 3 | Operator tooling or documentation screenshot artifact | `file_put_contents(base_path('tmp/help-screenshots/'.$name.'.html'), view($view, $data)->render());` |
| `config/logging.php:63` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'path' => storage_path('logs/laravel.log'),` |
| `config/logging.php:70` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'path' => storage_path('logs/laravel.log'),` |
| `config/logging.php:127` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'path' => storage_path('logs/laravel.log'),` |
| `routes/console.php:151` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `$source = $this->argument('source') ?: storage_path('app/private/imports/venue-maps');` |
| `config/website.php:4` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'photography' => json_decode(file_get_contents(resource_path('content/website-photography.json')), true, flags: JSON_THROW_ON_ERROR),` |
| `config/deployment.php:7` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'vite_hot_file' => public_path('hot'),` |
| `database/seeders/LocalDevelopmentSeeder.php:332` | 3 | Development/demo fixture; not a production ingestion path | `? file_get_contents(database_path('seeders/assets/dancepro-demo-video.mp4'))` |
| `database/seeders/LocalDevelopmentSeeder.php:334` | 3 | Development/demo fixture; not a production ingestion path | `Storage::disk('local')->put($asset->storage_key, $bytes);` |
| `config/filesystems.php:39` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'root' => storage_path('app/private'),` |
| `config/filesystems.php:48` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'root' => storage_path('app/public'),` |
| `config/filesystems.php:59` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'root' => $localAwsDisks ? storage_path('app/local-aws/default') : env('AWS_ROOT', ''),` |
| `config/filesystems.php:75` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'root' => $localAwsDisks ? storage_path('app/local-aws/public-uploads') : env('AWS_PUBLIC_UPLOADS_ROOT', ''),` |
| `config/filesystems.php:92` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'root' => $localAwsDisks ? storage_path('app/local-aws/competitions') : env('AWS_COMPETITIONS_ROOT', ''),` |
| `config/filesystems.php:108` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'root' => $localAwsDisks ? storage_path('app/local-aws/concerts') : env('AWS_CONCERT_ROOT', ''),` |
| `config/filesystems.php:124` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'root' => $localAwsDisks ? storage_path('app/local-aws/concerts-legacy') : env('AWS_CONCERT_LEGACY_ROOT', ''),` |
| `config/filesystems.php:152` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `public_path('storage') => storage_path('app/public'),` |
| `database/seeders/ConcertTrackerDemoSeeder.php:35` | 3 | Development/demo fixture; not a production ingestion path | `Storage::disk(config('uploads.public_disk'))->put($logoPath, $this->studioLogo());` |
| `database/seeders/ConcertTrackerDemoSeeder.php:141` | 3 | Development/demo fixture; not a production ingestion path | `Storage::disk('local')->put($key, $bytes);` |
| `database/seeders/ConcertTrackerDemoSeeder.php:161` | 3 | Development/demo fixture; not a production ingestion path | `$videoBytes = file_get_contents(database_path('seeders/assets/dancepro-demo-video.mp4'));` |
| `database/seeders/ConcertTrackerDemoSeeder.php:162` | 3 | Development/demo fixture; not a production ingestion path | `Storage::disk('local')->put('tracker-demo/videos/concert.mp4', $videoBytes);` |
| `config/concerts.php:26` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'private_key_path' => storage_path(env(` |
| `config/cache.php:52` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'path' => storage_path('framework/cache/data'),` |
| `config/cache.php:53` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'lock_path' => storage_path('framework/cache/data'),` |
| `app/Features/Programmes/Services/ProgrammePdfExtractor.php:14` | 1 | Unique local processing/upload validation workspace or stream | `$directory = storage_path('app/private/programme-extraction');` |
| `app/Features/Programmes/Services/ProgrammePdfExtractor.php:18` | 1 | Unique local processing/upload validation workspace or stream | `$path = tempnam($directory, 'pdf-');` |
| `app/Features/Programmes/Services/ProgrammePdfExtractor.php:25` | 1 | Unique local processing/upload validation workspace or stream | `$disk = Storage::disk($source->disk);` |
| `app/Features/Programmes/Services/ProgrammePdfExtractor.php:30` | 1 | Unique local processing/upload validation workspace or stream | `$output = fopen($path, 'wb');` |
| `app/Features/Programmes/Services/ProgrammePdfExtractor.php:70` | 1 | Unique local processing/upload validation workspace or stream | `@unlink($path);` |
| `app/Features/Programmes/Services/CompetitionMediaVideos.php:49` | 2 | Durable object read/write/delivery via disk and logical key | `$keys = collect(Storage::disk($disk)->files($prefix))` |
| `app/Features/Programmes/Services/CompetitionMediaVideos.php:117` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($disk)->size($key);` |
| `config/session.php:63` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'files' => storage_path('framework/sessions'),` |
| `config/durable-storage.php:14` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `'temporary_directory' => env('MEDIA_TEMPORARY_DIRECTORY', storage_path('framework/media-processing')),` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:76` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($key, $bytes);` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:118` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:145` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:187` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:214` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:274` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:303` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:332` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:360` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:371` | 1 | Isolated test fixture or verification file | `$this->assertTrue(Storage::disk('local')->exists($first['assets']->first()->thumbnail_storage_key));` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:385` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:405` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:425` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:448` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:484` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:540` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:562` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:591` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:629` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:640` | 1 | Isolated test fixture or verification file | `$this->assertNotSame(Storage::disk('local')->get($second->storage_key), $response->streamedContent());` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:643` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->delete($second->storage_key);` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:649` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/CompetitionGalleryTest.php:665` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/ProgrammePhotoPreviewTest.php:30` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($key, $bytes);` |
| `tests/Feature/Programmes/ProgrammePhotoPreviewTest.php:37` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/ProgrammePhotoPreviewTest.php:40` | 1 | Isolated test fixture or verification file | `$disk = Storage::disk('local');` |
| `tests/Feature/Programmes/ProgrammePhotoPreviewTest.php:59` | 1 | Isolated test fixture or verification file | `touch($disk->path($key), 1000000000);` |
| `tests/Feature/Programmes/ProgrammePhotoPreviewTest.php:62` | 1 | Isolated test fixture or verification file | `$this->assertSame(1000000000, filemtime($disk->path($key)), 'Cached previews must not be regenerated.');` |
| `tests/Feature/Programmes/ProgrammePhotoPreviewTest.php:71` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/ProgrammePhotoPreviewTest.php:76` | 1 | Isolated test fixture or verification file | `$bytes = Storage::disk('local')->get($service->key($file, 'preview'));` |
| `tests/Feature/Programmes/ProgrammePhotoPreviewTest.php:90` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/ProgrammePhotoPreviewTest.php:92` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($file->storage_key, 'damaged');` |
| `tests/Feature/Programmes/ProgrammePhotoPreviewTest.php:99` | 1 | Isolated test fixture or verification file | `$this->assertSame([], array_filter(Storage::disk('local')->allFiles('programme-previews'), fn ($path) => str_ends_with($path, '.jpg')));` |
| `app/Features/CompetitionContacts/Models/CompetitionContact.php:30` | 2 | Durable object read/write/delivery via disk and logical key | `return $this->logo_path ? Storage::disk(config('uploads.public_disk'))->url($this->logo_path) : null;` |
| `app/Features/Programmes/Services/ValidateTitleCardArchive.php:7` | 1 | Unique local processing/upload validation workspace or stream | `use ZipArchive;` |
| `app/Features/Programmes/Services/ValidateTitleCardArchive.php:13` | 1 | Unique local processing/upload validation workspace or stream | `$zip = new ZipArchive;` |
| `tests/Feature/Programmes/ProgrammePreparationTest.php:32` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/ProgrammePreparationTest.php:41` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('original.pdf', '%PDF-1.4 original');` |
| `tests/Feature/Programmes/ProgrammePreparationTest.php:51` | 1 | Isolated test fixture or verification file | `$this->assertSame('%PDF-1.4 original', Storage::disk('local')->get($programme->source->path));` |
| `tests/Feature/Programmes/ProgrammePreparationTest.php:68` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('programme.png', $image);` |
| `tests/Feature/Programmes/ProgrammePreparationTest.php:73` | 1 | Isolated test fixture or verification file | `$this->assertSame($image, Storage::disk('local')->get('programme.png'));` |
| `tests/Feature/Programmes/ProgrammePreparationTest.php:184` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('event.pdf', '%PDF-1.4 original');` |
| `tests/Feature/Programmes/ProgrammePreparationTest.php:192` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($source->path);` |
| `tests/Feature/Programmes/ProgrammePreparationTest.php:208` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($path);` |
| `tests/Feature/Programmes/ProgrammePreparationTest.php:287` | 1 | Isolated test fixture or verification file | `$this->assertSame(Storage::disk('local')->get($original->path), $response->streamedContent());` |
| `tests/Feature/Programmes/ProgrammePreparationTest.php:290` | 1 | Isolated test fixture or verification file | `$this->assertSame(Storage::disk('local')->get($original->path), $pinned->streamedContent());` |
| `app/Features/CompetitionContacts/Actions/SaveCompetitionContact.php:38` | 2 | Durable object read/write/delivery via disk and logical key | `$contact->logo_path = $data['logo']->storeAs(` |
| `app/Features/Operations/Services/OperationsFileStorage.php:16` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($this->diskName());` |
| `app/Features/Operations/Services/OperationsFileStorage.php:33` | 2 | Durable object read/write/delivery via disk and logical key | `return $file->store($directory, $this->diskName());` |
| `tests/Feature/Programmes/CompetitionVideoUploadTest.php:33` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_competitions');` |
| `tests/Feature/Programmes/CompetitionVideoUploadTest.php:63` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, function (MockInterface $mock) use ($digest, $secondDigest, $bytes): void {` |
| `tests/Feature/Programmes/CompetitionVideoUploadTest.php:118` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('2026/EDC926/'.$existingName, 'existing live video');` |
| `tests/Feature/Programmes/CompetitionVideoUploadTest.php:128` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->assertExists('2026/EDC926/'.$existingName);` |
| `database/seeders/CompetitionGalleryDemoSeeder.php:188` | 3 | Date/value-object copy; no filesystem operation | `'shift_date' => $event->event_date, 'starts_at' => $event->event_date->copy()->setTime(8, 0),` |
| `database/seeders/CompetitionGalleryDemoSeeder.php:189` | 3 | Date/value-object copy; no filesystem operation | `'estimated_finish_at' => $event->event_date->copy()->setTime(13, 0),` |
| `database/seeders/CompetitionGalleryDemoSeeder.php:215` | 3 | Development/demo fixture; not a production ingestion path | `Storage::disk('local')->put($key, $bytes);` |
| `database/seeders/CompetitionGalleryDemoSeeder.php:242` | 3 | Development/demo fixture; not a production ingestion path | `$bytes = file_get_contents(database_path('seeders/assets/dancepro-demo-video.mp4'));` |
| `database/seeders/CompetitionGalleryDemoSeeder.php:243` | 3 | Development/demo fixture; not a production ingestion path | `Storage::disk($disk)->put($key, $bytes);` |
| `database/seeders/CompetitionGalleryDemoSeeder.php:295` | 3 | Date/value-object copy; no filesystem operation | `'fulfilled_at' => $paidAt->copy()->addDay(), 'metadata' => ['source' => 'customer_cart', 'kind' => 'competition',` |
| `app/Features/Operations/Services/UploadMalwareScanner.php:38` | 1 | Unique local processing/upload validation workspace or stream | `$stream = fopen($file->getRealPath(), 'rb');` |
| `tests/Feature/Programmes/ConcertTitlePackageTest.php:19` | 1 | Isolated test fixture or verification file | `use ZipArchive;` |
| `tests/Feature/Programmes/ConcertTitlePackageTest.php:35` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/ConcertTitlePackageTest.php:48` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($package->path);` |
| `tests/Feature/Programmes/ConcertTitlePackageTest.php:70` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($package->path);` |
| `tests/Feature/Programmes/ConcertTitlePackageTest.php:136` | 1 | Isolated test fixture or verification file | `$zip = new ZipArchive;` |
| `tests/Feature/Programmes/ConcertTitlePackageTest.php:137` | 1 | Isolated test fixture or verification file | `$zip->open($file->getRealPath(), ZipArchive::CREATE &#124; ZipArchive::OVERWRITE);` |
| `tests/Feature/Programmes/ConcertTitlePackageTest.php:141` | 1 | Isolated test fixture or verification file | `return UploadedFile::fake()->createWithContent('titles.zip', file_get_contents($file->getRealPath()));` |
| `database/seeders/CrewSchedulingDemoSeeder.php:147` | 3 | Date/value-object copy; no filesystem operation | `$date = $startDate->copy()->addDays($day);` |
| `tests/Feature/Media/GalleryCoverWatermarkTest.php:18` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/GalleryCoverWatermarkTest.php:20` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('original.jpg', $original);` |
| `tests/Feature/Media/GalleryCoverWatermarkTest.php:25` | 1 | Isolated test fixture or verification file | `$this->assertSame(Storage::disk('local')->get($concert), Storage::disk('local')->get($competition));` |
| `tests/Feature/Media/GalleryCoverWatermarkTest.php:26` | 1 | Isolated test fixture or verification file | `$this->assertBranded(Storage::disk('local')->get($concert));` |
| `tests/Feature/Media/GalleryCoverWatermarkTest.php:27` | 1 | Isolated test fixture or verification file | `$this->assertSame($original, Storage::disk('local')->get('original.jpg'));` |
| `tests/Feature/Media/GalleryCoverWatermarkTest.php:42` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/GalleryCoverWatermarkTest.php:43` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Media/GalleryCoverWatermarkTest.php:45` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put('managed/cover', $original);` |
| `tests/Feature/Media/GalleryCoverWatermarkTest.php:51` | 1 | Isolated test fixture or verification file | `$this->assertSame($original, Storage::disk('s3_concerts')->get('managed/cover'));` |
| `tests/Feature/Media/GalleryCoverWatermarkTest.php:53` | 1 | Isolated test fixture or verification file | `$this->assertCount(2, array_filter(Storage::disk('local')->allFiles('gallery-covers'), fn ($key) => str_ends_with($key, '.jpg')));` |
| `app/Features/Programmes/Services/CompetitionVideoUploads.php:82` | 2 | Durable object read/write/delivery via disk and logical key | `if (Storage::disk($disk)->exists($key)) {` |
| `database/seeders/TimesheetInvoiceDemoSeeder.php:133` | 3 | Date/value-object copy; no filesystem operation | `'roster_published_at' => $date->copy()->subMonth(),` |
| `database/seeders/TimesheetInvoiceDemoSeeder.php:150` | 3 | Date/value-object copy; no filesystem operation | `'published_at' => $date->copy()->subMonth(),` |
| `database/seeders/TimesheetInvoiceDemoSeeder.php:152` | 3 | Date/value-object copy; no filesystem operation | `'acknowledged_at' => $date->copy()->subWeeks(3),` |
| `database/seeders/TimesheetInvoiceDemoSeeder.php:186` | 3 | Date/value-object copy; no filesystem operation | `'roster_published_at' => $date->copy()->subMonth(),` |
| `database/seeders/TimesheetInvoiceDemoSeeder.php:203` | 3 | Date/value-object copy; no filesystem operation | `'published_at' => $date->copy()->subMonth(),` |
| `database/seeders/TimesheetInvoiceDemoSeeder.php:205` | 3 | Date/value-object copy; no filesystem operation | `'acknowledged_at' => $date->copy()->subWeeks(3),` |
| `tests/Feature/Customers/CustomerMediaTest.php:103` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Customers/CustomerMediaTest.php:115` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('thumbs/first.jpg', 'first thumbnail');` |
| `tests/Feature/Customers/CustomerMediaTest.php:116` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('thumbs/second.jpg', 'second thumbnail');` |
| `tests/Feature/Customers/CustomerMediaTest.php:185` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Customers/CustomerMediaTest.php:194` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('originals/one.jpg', 'one');` |
| `tests/Feature/Customers/CustomerMediaTest.php:195` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('originals/two.jpg', 'two');` |
| `tests/Feature/Media/MediaIngestApiTest.php:89` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, function (MockInterface $mock) use ($asset, $checksum): void {` |
| `tests/Feature/Media/MediaIngestApiTest.php:126` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, function (MockInterface $mock): void {` |
| `tests/Feature/Media/MediaIngestApiTest.php:154` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, function (MockInterface $mock) use ($checksum): void {` |
| `tests/Feature/Media/MediaIngestApiTest.php:216` | 1 | Isolated test fixture or verification file | `Storage::fake('legacy_test');` |
| `tests/Feature/Media/MediaIngestApiTest.php:217` | 1 | Isolated test fixture or verification file | `Storage::disk('legacy_test')->put('concert-42/opening.mp4', 'legacy-video');` |
| `resources/views/admin/concerts/media.blade.php:106` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `<script src="{{ asset('js/admin-concert-uploader.js') }}?v={{ filemtime(public_path('js/admin-concert-uploader.js')) }}" defer></script>` |
| `tests/Feature/Programmes/ProgrammeExtractionTest.php:31` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/ProgrammeExtractionTest.php:122` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($programme->source->path);` |
| `tests/Feature/Programmes/ProgrammeExtractionTest.php:168` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($programme->source->path, $pdf->output());` |
| `tests/Feature/Programmes/ProgrammeExtractionTest.php:203` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($programme->source->path);` |
| `app/Features/Operations/Actions/SaveOperationalResource.php:23` | 2 | Durable object read/write/delivery via disk and logical key | `$resource->file_path = $this->files->store($data['file'], "operations/resources/{$resource->uuid}");` |
| `app/Features/Programmes/Services/VerifyPhotoBytes.php:13` | 1 | Unique local processing/upload validation workspace or stream | `$temp = tmpfile();` |
| `tests/Feature/Media/HlsFinalizationTest.php:75` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($prefix.'master.m3u8', self::MASTER."#EXT-X-STREAM-INF:BANDWIDTH=1000000,RESOLUTION=854x480\n480p.m3u8\n");` |
| `tests/Feature/Media/HlsFinalizationTest.php:76` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($prefix.'480p.m3u8', self::CHILD);` |
| `tests/Feature/Media/HlsFinalizationTest.php:85` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($this->prefix($asset).'segment.m4s', 'fragment');` |
| `tests/Feature/Media/HlsFinalizationTest.php:88` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($this->prefix($asset).'init.mp4', 'initialization');` |
| `tests/Feature/Media/HlsFinalizationTest.php:95` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($this->prefix($asset).'segment.ts', '');` |
| `tests/Feature/Media/HlsFinalizationTest.php:122` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, function (MockInterface $mock) use ($objects, $prefix, $child): void {` |
| `tests/Feature/Media/HlsFinalizationTest.php:137` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Media/HlsFinalizationTest.php:146` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($base.$key, $contents);` |
| `app/Features/Media/Services/LocalMediaStorage.php:40` | 3 | Explicit local-only S3 transport emulator, gated out of production | `return '"'.md5_file(Storage::disk('s3_concerts')->path($partKey)).'"';` |
| `app/Features/Media/Services/LocalMediaStorage.php:48` | 3 | Explicit local-only S3 transport emulator, gated out of production | `$disk = Storage::disk('s3_concerts');` |
| `app/Features/Media/Services/LocalMediaStorage.php:49` | 3 | Explicit local-only S3 transport emulator, gated out of production | `$output = fopen('php://temp/maxmemory:2097152', 'w+b');` |
| `app/Features/Media/Services/LocalMediaStorage.php:63` | 3 | Explicit local-only S3 transport emulator, gated out of production | `if (! hash_equals($part['ETag'], '"'.md5_file($disk->path($partKey)).'"')` |
| `app/Features/Media/Services/LocalMediaStorage.php:92` | 3 | Explicit local-only S3 transport emulator, gated out of production | `$disk = Storage::disk('s3_concerts');` |
| `app/Features/Media/Services/LocalMediaStorage.php:102` | 3 | Explicit local-only S3 transport emulator, gated out of production | `$disk = Storage::disk('s3_concerts');` |
| `app/Features/Media/Services/LocalMediaStorage.php:128` | 3 | Explicit local-only S3 transport emulator, gated out of production | `$disk = Storage::disk('s3_concerts');` |
| `database/seeders/RealisticMediaDemoSeeder.php:101` | 3 | Date/value-object copy; no filesystem operation | `$dayDate = $date->copy()->addDays($offset);` |
| `database/seeders/RealisticMediaDemoSeeder.php:135` | 3 | Date/value-object copy; no filesystem operation | `$shiftDate = $event->event_date->copy()->addDays(((int) $day['number']) - 1);` |
| `database/seeders/RealisticMediaDemoSeeder.php:137` | 3 | Date/value-object copy; no filesystem operation | `'starts_at' => $shiftDate->copy()->setTime(8, 0),` |
| `database/seeders/RealisticMediaDemoSeeder.php:138` | 3 | Date/value-object copy; no filesystem operation | `'estimated_finish_at' => $shiftDate->copy()->setTime(17, 0),` |
| `database/seeders/RealisticMediaDemoSeeder.php:246` | 3 | Development/demo fixture; not a production ingestion path | `$stream = fopen($source, 'rb');` |
| `database/seeders/RealisticMediaDemoSeeder.php:247` | 3 | Development/demo fixture; not a production ingestion path | `Storage::disk('local')->put($key, $stream);` |
| `app/Features/Media/Services/AdminConcertPhotoPreview.php:30` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk(config('durable-storage.disks.derivatives'))->response($key, $asset->uuid.'-cover.jpg',` |
| `app/Features/Media/Services/AdminConcertPhotoPreview.php:37` | 2 | Durable object read/write/delivery via disk and logical key | `&& Storage::disk($asset->thumbnail_storage_disk)->exists($asset->thumbnail_storage_key);` |
| `app/Features/Media/Services/AdminConcertPhotoPreview.php:41` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($disk && $key && Storage::disk($disk)->exists($key), 404);` |
| `app/Features/Media/Services/AdminConcertPhotoPreview.php:43` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($disk)->response(` |
| `app/Features/Operations/Actions/PostEventMessage.php:20` | 2 | Durable object read/write/delivery via disk and logical key | `$path = $attachment ? $this->files->store($attachment, 'event-communications/'.$event->uuid) : null;` |
| `app/Features/Operations/Actions/SaveVenueMap.php:16` | 2 | Durable object read/write/delivery via disk and logical key | `$venue->update(['map_path' => $this->files->store($map, "operations/venues/{$venue->uuid}")]);` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:83` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:96` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($prefix.'original/video.mp4', 'original');` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:97` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($prefix.'stream/fallback.mp4', 'playback');` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:110` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertExists($prefix.'original/video.mp4');` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:115` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertMissing($prefix.'original/video.mp4');` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:116` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertMissing($prefix.'stream/fallback.mp4');` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:135` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:146` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($prefix.'original/video.mp4', 'original');` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:151` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($prefix.'stream/fallback.mp4', 'playback');` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:156` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertExists($prefix.'original/video.mp4');` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:165` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertMissing($prefix.'original/video.mp4');` |
| `tests/Feature/Media/AdminConcertMediaUploadTest.php:166` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertMissing($prefix.'stream/fallback.mp4');` |
| `app/Features/Media/Services/AdminTopPics.php:116` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($file->storage_disk && Storage::disk($file->storage_disk)->exists($file->storage_key), 404);` |
| `app/Features/Media/Services/AdminTopPics.php:119` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($file->storage_disk)->download($file->storage_key, $file->file_name, ['Cache-Control' => 'private, no-store']);` |
| `resources/views/admin/concerts/_media_management.blade.php:44` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `<script src="{{ asset('js/admin-concert-media-management.js') }}?v={{ filemtime(public_path('js/admin-concert-media-management.js')) }}" defer></script>` |
| `app/Features/Operations/Actions/SecureExistingInternalDocuments.php:24` | 2 | Durable object read/write/delivery via disk and logical key | `$inPublic = Storage::disk('public')->exists($path);` |
| `app/Features/Operations/Actions/SecureExistingInternalDocuments.php:35` | 2 | Durable object read/write/delivery via disk and logical key | `Storage::disk('public')->delete($path);` |
| `app/Features/Operations/Actions/SecureExistingInternalDocuments.php:73` | 2 | Durable object read/write/delivery via disk and logical key | `$stream = Storage::disk('public')->readStream($path);` |
| `app/Features/Operations/Actions/SecureExistingInternalDocuments.php:89` | 2 | Durable object read/write/delivery via disk and logical key | `Storage::disk('public')->delete($path);` |
| `app/Features/Operations/Actions/SecureExistingInternalDocuments.php:94` | 2 | Durable object read/write/delivery via disk and logical key | `if (Storage::disk('public')->size($path) !== $this->files->disk()->size($path)) {` |
| `app/Features/Operations/Actions/SaveEventOperations.php:18` | 2 | Durable object read/write/delivery via disk and logical key | `$event->programme_path = $this->files->store($data['programme'], "operations/events/{$event->uuid}");` |
| `tests/Feature/LocalDevelopmentSeederTest.php:37` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/LocalDevelopmentSeederTest.php:38` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_competitions');` |
| `tests/Feature/LocalDevelopmentSeederTest.php:75` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists('local-development/concerts/moonlit-harbour/videos/opening-number.mp4');` |
| `tests/Feature/LocalDevelopmentSeederTest.php:76` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->assertExists('2026/SDC926/SDC926_07_01.mp4');` |
| `tests/Feature/Customers/GuestGalleryAccessTest.php:40` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Customers/GuestGalleryAccessTest.php:303` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($key, $bytes);` |
| `tests/Feature/Customers/GuestGalleryAccessTest.php:342` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('guest-competition/photo.jpg', $bytes);` |
| `app/Features/Media/Services/StoredGalleryCover.php:21` | 2 | Durable object read/write/delivery via disk and logical key | `$cache = Storage::disk($diskName);` |
| `app/Features/Media/Services/StoredGalleryCover.php:36` | 2 | Durable object read/write/delivery via disk and logical key | `$stream = Storage::disk($disk)->readStream($key);` |
| `app/Features/Media/Services/StoredGalleryCover.php:58` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `$temp = tempnam(dirname($destination), '.cover-');` |
| `app/Features/Media/Services/StoredGalleryCover.php:61` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `abort_unless(imagejpeg($image, $temp, 88) && chmod($temp, 0600) && rename($temp, $destination), 503);` |
| `app/Features/Media/Services/StoredGalleryCover.php:65` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `unlink($temp);` |
| `app/Features/Programmes/Services/CompetitionGallery.php:92` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($file->storage_disk && Storage::disk($file->storage_disk)->exists($file->storage_key), 404);` |
| `app/Features/Programmes/Services/CompetitionGallery.php:94` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk(config('durable-storage.disks.derivatives'))->response($this->previews->key($file, $size, $event), $file->uuid.'-'.$size.'.jpg', [` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:82` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($storageKey, $bytes);` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:95` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:132` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:150` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:161` | 3 | Date/value-object copy; no filesystem operation | `Storage::disk('local')->copy($f['photo']->storage_key, $late->storage_key);` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:185` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:220` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:289` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:305` | 3 | Date/value-object copy; no filesystem operation | `Storage::disk('local')->copy($asset->storage_key, $extraKey);` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:334` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:353` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:367` | 3 | Date/value-object copy; no filesystem operation | `Storage::disk('local')->copy($second['photo']->storage_key, $selected->storage_key);` |
| `tests/Feature/Media/ConcertPhotoGallerySetupTest.php:410` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `app/Features/Programmes/Services/ProgrammePhotoPreview.php:37` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk($diskName);` |
| `app/Features/Programmes/Services/ProgrammePhotoPreview.php:38` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($file->storage_disk && Storage::disk($file->storage_disk)->exists($file->storage_key), 404);` |
| `app/Features/Programmes/Services/ProgrammePhotoPreview.php:81` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `$temp = tempnam(dirname($destination), '.preview-');` |
| `app/Features/Programmes/Services/ProgrammePhotoPreview.php:84` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `abort_unless(imagejpeg($preview, $temp, 88) && chmod($temp, 0600) && rename($temp, $destination), 503, 'Unable to save photo preview.');` |
| `app/Features/Programmes/Services/ProgrammePhotoPreview.php:88` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `unlink($temp);` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:107` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:108` | 1 | Isolated test fixture or verification file | `Storage::fake('s3');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:116` | 1 | Isolated test fixture or verification file | `$this->assertSame($bytes, Storage::disk('s3')->get($file->storage_key));` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:117` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertDirectoryEmpty('/');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:122` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:148` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($asset->thumbnail_storage_key);` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:171` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:191` | 1 | Isolated test fixture or verification file | `$this->assertSame($bytes, Storage::disk('local')->get($file->storage_key));` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:198` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:227` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:250` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:296` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:311` | 1 | Isolated test fixture or verification file | `$this->assertCount(1, Storage::disk('local')->allFiles());` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:319` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:331` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($legacy->storage_key, $bytes);` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:335` | 1 | Isolated test fixture or verification file | `$this->assertCount(2, Storage::disk('local')->allFiles());` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:409` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:460` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:485` | 1 | Isolated test fixture or verification file | `$this->assertSame($bytes, Storage::disk('local')->get($stored->storage_key));` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:555` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:624` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:662` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:708` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:772` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:783` | 1 | Isolated test fixture or verification file | `$this->assertSame($bytes, Storage::disk('local')->get($saved->storage_key));` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:793` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:805` | 1 | Isolated test fixture or verification file | `$this->assertSame([], Storage::disk('local')->allFiles());` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:810` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:828` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:838` | 1 | Isolated test fixture or verification file | `$this->assertSame($firstBytes, Storage::disk('local')->get($file->storage_key));` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:843` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:860` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:868` | 1 | Isolated test fixture or verification file | `$temp = tmpfile();` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:877` | 1 | Isolated test fixture or verification file | `$this->assertSame([], Storage::disk('local')->allFiles());` |
| `tests/Feature/Programmes/PhotoContributionsTest.php:888` | 1 | Isolated test fixture or verification file | `Storage::shouldReceive('disk')->with('local')->andReturn($disk);` |
| `tests/Feature/Customers/CustomerConcertGalleryTest.php:23` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Customers/CustomerConcertGalleryTest.php:37` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('concerts/summer/photo.jpg', $original);` |
| `app/Features/Programmes/Services/ProgrammeSourceStorage.php:27` | 2 | Durable object read/write/delivery via disk and logical key | `$path = $this->files->store($upload, $directory);` |
| `app/Features/Programmes/Services/ProgrammeSourceStorage.php:37` | 2 | Durable object read/write/delivery via disk and logical key | `if (! $this->files->disk()->copy($original, $path)) {` |
| `app/Features/Programmes/Services/ProgrammeSourceStorage.php:56` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk($source->disk);` |
| `tests/Feature/Customers/CustomerMessagesTest.php:32` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Customers/CustomerMessagesTest.php:42` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($attachment->attachment['path']);` |
| `tests/Feature/Customers/CustomerMessagesTest.php:191` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Customers/CustomerMessagesTest.php:210` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertMissing($path);` |
| `tests/Feature/Programmes/DressRehearsalPhotosTest.php:71` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Customers/ConcertCodeGroupTest.php:50` | 3 | Date/value-object copy; no filesystem operation | `$this->travelTo($group->released_at->copy()->addMonths(7));` |
| `tests/Feature/Customers/ConcertCodeGroupTest.php:61` | 3 | Date/value-object copy; no filesystem operation | `$this->travelTo($group->released_at->copy()->addMonths(13));` |
| `tests/Feature/Operations/EventOperationsTest.php:24` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Operations/EventOperationsTest.php:47` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($resource->file_path);` |
| `tests/Feature/Operations/EventOperationsTest.php:49` | 1 | Isolated test fixture or verification file | `$this->assertSame(Storage::disk('local')->size($resource->file_path), $resource->file_size);` |
| `tests/Feature/Operations/EventOperationsTest.php:50` | 1 | Isolated test fixture or verification file | `$this->assertSame(hash('sha256', Storage::disk('local')->get($resource->file_path)), $resource->file_checksum);` |
| `tests/Feature/Operations/EventOperationsTest.php:57` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertMissing($previousResourcePath);` |
| `tests/Feature/Operations/EventOperationsTest.php:58` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($resource->refresh()->file_path);` |
| `tests/Feature/Operations/EventOperationsTest.php:59` | 1 | Isolated test fixture or verification file | `$this->assertSame(hash('sha256', Storage::disk('local')->get($resource->file_path)), $resource->file_checksum);` |
| `tests/Feature/Operations/EventOperationsTest.php:64` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($venue->refresh()->map_path);` |
| `tests/Feature/Operations/EventOperationsTest.php:69` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertMissing($previousMapPath);` |
| `tests/Feature/Operations/EventOperationsTest.php:70` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($venue->refresh()->map_path);` |
| `tests/Feature/Operations/EventOperationsTest.php:77` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($event->programme_path);` |
| `tests/Feature/Operations/EventOperationsTest.php:82` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertMissing($previousProgrammePath);` |
| `tests/Feature/Operations/EventOperationsTest.php:83` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($event->refresh()->programme_path);` |
| `app/Features/Media/Services/MediaWatermarks.php:68` | 2 | Durable object read/write/delivery via disk and logical key | `if (! Storage::disk(config('durable-storage.disks.watermarks'))->put($key, $bytes)) {` |
| `app/Features/Media/Services/MediaWatermarks.php:139` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless(Storage::disk($disk)->size($key) <= 16 * 1024 * 1024, 503, 'Watermark artwork is too large.');` |
| `app/Features/Media/Services/MediaWatermarks.php:141` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($disk)->get($key);` |
| `app/Features/Media/Services/MediaWatermarks.php:147` | 2 | Durable object read/write/delivery via disk and logical key | `&& Storage::disk($watermark->storage_disk)->exists($watermark->storage_key)) {` |
| `app/Features/Media/Services/MediaWatermarks.php:160` | 2 | Durable object read/write/delivery via disk and logical key | `if ($configured && Storage::disk($disk)->exists($configured)) {` |
| `tests/Feature/Operations/InternalDocumentAccessTest.php:35` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Operations/InternalDocumentAccessTest.php:47` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Operations/InternalDocumentAccessTest.php:72` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($otherEvent->programme_path, 'private');` |
| `tests/Feature/Operations/InternalDocumentAccessTest.php:78` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Operations/InternalDocumentAccessTest.php:110` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($path, 'private');` |
| `app/Features/Website/Services/WebsiteEvents.php:15` | 3 | Date/value-object copy; no filesystem operation | `$until = $today->copy()->addMonthsNoOverflow(6);` |
| `app/Features/Media/Services/ConcertPhotoGallerySetup.php:140` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($file->storage_disk && Storage::disk($file->storage_disk)->exists($file->storage_key), 409,` |
| `tests/Feature/Families/CustomerFamilyTest.php:289` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Families/CustomerFamilyTest.php:294` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('thumb.jpg', 'thumbnail');` |
| `tests/Feature/Families/CustomerFamilyTest.php:295` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($asset->storage_key, 'photo');` |
| `tests/Feature/Crew/CrewMobileReadApiTest.php:112` | 1 | Isolated test fixture or verification file | `Storage::fake('public', ['url' => $publicBase]);` |
| `tests/Feature/Crew/CrewMobileReadApiTest.php:235` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Crew/CrewMobileReadApiTest.php:236` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Crew/CrewMobileReadApiTest.php:253` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('venues/map.pdf', 'map');` |
| `tests/Feature/Crew/CrewMobileReadApiTest.php:254` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('events/programme.pdf', 'programme');` |
| `tests/Feature/Crew/CrewMobileReadApiTest.php:255` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('resources/checklist.pdf', 'checklist');` |
| `tests/Feature/Crew/CrewMobileReadApiTest.php:256` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->put('venues/reference.jpg', 'image');` |
| `app/Features/Media/Services/S3MediaStorage.php:25` | 2 | Durable object read/write/delivery via disk and logical key | `$request = Storage::disk($disk)->temporaryUploadUrl($key, $expiresAt, [` |
| `app/Features/Media/Services/S3MediaStorage.php:136` | 2 | Durable object read/write/delivery via disk and logical key | `$filesystem = Storage::disk($disk);` |
| `app/Features/Media/Services/S3MediaStorage.php:175` | 2 | Durable object read/write/delivery via disk and logical key | `$contents = Storage::disk($disk)->get($key);` |
| `app/Features/Media/Services/S3MediaStorage.php:188` | 2 | Durable object read/write/delivery via disk and logical key | `$filesystem = Storage::disk($disk);` |
| `app/Features/Media/Services/S3MediaStorage.php:213` | 2 | Durable object read/write/delivery via disk and logical key | `'key' => ltrim(substr((string) $object['Key'], strlen($filesystem->path(''))), '/'),` |
| `app/Features/Media/Services/S3MediaStorage.php:226` | 2 | Durable object read/write/delivery via disk and logical key | `$filesystem = Storage::disk($disk);` |
| `app/Features/Media/Services/S3MediaStorage.php:231` | 2 | Durable object read/write/delivery via disk and logical key | `return [$filesystem, (string) $filesystem->getConfig()['bucket'], $filesystem->path($key)];` |
| `tests/Feature/Media/LocalMediaDevelopmentTest.php:31` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Media/LocalMediaDevelopmentTest.php:32` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/LocalMediaDevelopmentTest.php:44` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($key, 'local-video');` |
| `tests/Feature/Media/LocalMediaDevelopmentTest.php:63` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($coverKey, file_get_contents($cover->getRealPath()));` |
| `tests/Feature/Media/LocalMediaDevelopmentTest.php:77` | 1 | Isolated test fixture or verification file | `$storage = app(S3MediaStorage::class);` |
| `tests/Feature/Media/LocalMediaDevelopmentTest.php:104` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertExists($key);` |
| `tests/Feature/Media/LocalMediaDevelopmentTest.php:110` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/LocalMediaDevelopmentTest.php:118` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($key, 'demo-video');` |
| `tests/Feature/Media/LocalMediaDevelopmentTest.php:156` | 1 | Isolated test fixture or verification file | `$url = app(S3MediaStorage::class)->presignPut('s3_concerts', $key, 'video/iso.segment', $checksum, now()->addMinute())['url'];` |
| `tests/Feature/Media/LocalMediaDevelopmentTest.php:159` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertMissing($key);` |
| `tests/Feature/Media/LocalMediaDevelopmentTest.php:161` | 1 | Isolated test fixture or verification file | `$this->assertSame($checksum, app(S3MediaStorage::class)->head('s3_concerts', $key)['checksum_sha256']);` |
| `tests/Feature/Operations/CrewMobileOfflineApiTest.php:25` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Operations/CrewMobileOfflineApiTest.php:26` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('operations/guide.pdf', 'private handbook contents');` |
| `tests/Feature/Operations/CrewMobileOfflineApiTest.php:40` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('operations/guide.pdf', 'changed after metadata was recorded');` |
| `tests/Feature/Operations/CrewMobileOfflineApiTest.php:44` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('operations/guide.pdf', 'private handbook contents');` |
| `tests/Feature/Operations/CrewMobileOfflineApiTest.php:77` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Operations/CrewMobileOfflineApiTest.php:78` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put('operations/guide.pdf', 'guide');` |
| `tests/Feature/Auth/LegacyApiTokenTest.php:18` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_competitions');` |
| `tests/Feature/Operations/UploadMalwareScannerTest.php:15` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Operations/UploadMalwareScannerTest.php:25` | 1 | Isolated test fixture or verification file | `app(OperationsFileStorage::class)->store(` |
| `tests/Feature/Operations/UploadMalwareScannerTest.php:34` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertDirectoryEmpty('event-communications');` |
| `app/Features/Website/Services/CustomerFeatureGuides.php:17` | 3 | Shipped JSON/font/logo asset or transient rendered PDF | `return json_decode(file_get_contents(resource_path('content/website-customer-guides.json')), true, flags: JSON_THROW_ON_ERROR);` |
| `tests/Feature/Media/MediaIngestRecoveryTest.php:35` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, function (MockInterface $mock) use ($upload): void {` |
| `tests/Feature/Media/MediaIngestRecoveryTest.php:64` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, function (MockInterface $mock) use ($upload): void {` |
| `tests/Feature/Media/MediaIngestRecoveryTest.php:77` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, function (MockInterface $mock) use ($checksum, $size): void {` |
| `tests/Feature/Media/MediaIngestRecoveryTest.php:101` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, fn (MockInterface $mock) => $mock->shouldNotReceive('startMultipart', 'presignPut'));` |
| `tests/Feature/Media/MediaIngestRecoveryTest.php:115` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, fn (MockInterface $mock) => $mock->shouldNotReceive('head', 'presignPut', 'startMultipart', 'presignPart', 'completeMultipart', 'abortMultipart'));` |
| `tests/Feature/Media/MediaIngestRecoveryTest.php:137` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, fn (MockInterface $mock) => $mock->shouldNotReceive('head', 'completeMultipart'));` |
| `tests/Feature/Media/MediaIngestRecoveryTest.php:152` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, function (MockInterface $mock): void {` |
| `tests/Feature/Operations/CrewChatTest.php:26` | 1 | Isolated test fixture or verification file | `Storage::fake('public', ['url' => '/storage']);` |
| `tests/Feature/Operations/CrewChatTest.php:90` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Operations/CrewChatTest.php:106` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($message->attachment_path);` |
| `app/Features/Website/Services/WebsiteContentRefresh.php:13` | 3 | Shipped JSON/font/logo asset or transient rendered PDF | `return json_decode(file_get_contents(resource_path('content/website-2026-refresh.json')), true, flags: JSON_THROW_ON_ERROR);` |
| `tests/Feature/Admin/AdminStudioConcertManagementTest.php:21` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Admin/AdminStudioConcertManagementTest.php:49` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->assertExists($studio->logo_path);` |
| `tests/Feature/Contacts/ContactDirectoryTransferTest.php:15` | 1 | Isolated test fixture or verification file | `use ZipArchive;` |
| `tests/Feature/Contacts/ContactDirectoryTransferTest.php:27` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Contacts/ContactDirectoryTransferTest.php:28` | 1 | Isolated test fixture or verification file | `$this->archive = storage_path('framework/testing/contact-directory.zip');` |
| `tests/Feature/Contacts/ContactDirectoryTransferTest.php:29` | 1 | Isolated test fixture or verification file | `File::delete($this->archive);` |
| `tests/Feature/Contacts/ContactDirectoryTransferTest.php:71` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->put('logos/source/studio.png', $this->png());` |
| `tests/Feature/Contacts/ContactDirectoryTransferTest.php:72` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->put('logos/source/competition.png', $this->png());` |
| `tests/Feature/Contacts/ContactDirectoryTransferTest.php:99` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->assertExists($importedStudio->logo_path);` |
| `tests/Feature/Contacts/ContactDirectoryTransferTest.php:100` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->assertExists($importedCompetition->logo_path);` |
| `tests/Feature/Contacts/ContactDirectoryTransferTest.php:120` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->put($studio->logo_path, $this->png());` |
| `tests/Feature/Contacts/ContactDirectoryTransferTest.php:124` | 1 | Isolated test fixture or verification file | `$zip = new ZipArchive;` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:20` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:21` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:28` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->put($resource->file_path, 'internal document');` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:31` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->assertExists($resource->file_path);` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:32` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertMissing($resource->file_path);` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:35` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->assertMissing($resource->file_path);` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:36` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($resource->file_path);` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:44` | 1 | Isolated test fixture or verification file | `app(OperationsFileStorage::class)->diskName();` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:49` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:50` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:57` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->put($resource->file_path, 'public document');` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:58` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($resource->file_path, 'different private document');` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:64` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->assertExists($resource->file_path);` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:65` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($resource->file_path);` |
| `tests/Feature/Operations/SecureExistingInternalDocumentsTest.php:66` | 1 | Isolated test fixture or verification file | `$this->assertSame('different private document', Storage::disk('local')->get($resource->file_path));` |
| `tests/Feature/Media/AdminTopPicsTest.php:30` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/AdminTopPicsTest.php:57` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($key, $bytes);` |
| `tests/Feature/Media/AdminTopPicsTest.php:132` | 1 | Isolated test fixture or verification file | `$before = Storage::disk('local')->allFiles();` |
| `tests/Feature/Media/AdminTopPicsTest.php:134` | 1 | Isolated test fixture or verification file | `$this->assertSame(Storage::disk('local')->get($f['photo']->storage_key), $response->streamedContent());` |
| `tests/Feature/Media/AdminTopPicsTest.php:135` | 1 | Isolated test fixture or verification file | `$this->assertSame($before, Storage::disk('local')->allFiles());` |
| `app/Features/Website/Services/WebsiteContent.php:135` | 2 | Durable object read/write/delivery via disk and logical key | `return $input['image']->store('website', config('uploads.public_disk'));` |
| `tests/Feature/Timesheets/CrewMobileFinancialApiTest.php:176` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Timesheets/CrewMobileFinancialApiTest.php:278` | 3 | Date/value-object copy; no filesystem operation | `$shift = $event->shifts()->create(['shift_date' => $shiftDate, 'period' => 'morning', 'posted_arrival_at' => $shiftDate->copy()->setTime(8, 0)]);` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:23` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:24` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:47` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertExists($key);` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:64` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertExists($key);` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:71` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertMissing($key);` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:89` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertExists($coverKey);` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:90` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertExists($programKey);` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:93` | 1 | Isolated test fixture or verification file | `$this->assertNotSame(Storage::disk('s3_concerts')->get($coverKey), $cover->streamedContent());` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:106` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertMissing($programKey);` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:107` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertExists($coverKey);` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:115` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertMissing($coverKey);` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:121` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:140` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($source, '%PDF-1.4 booking programme');` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:154` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertExists($key);` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:155` | 1 | Isolated test fixture or verification file | `$this->assertSame('%PDF-1.4 booking programme', Storage::disk('s3_concerts')->get($key));` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:160` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($replacement, '%PDF-1.4 revised programme');` |
| `tests/Feature/Admin/AdminBrandingMediaTest.php:163` | 1 | Isolated test fixture or verification file | `$this->assertSame('%PDF-1.4 revised programme', Storage::disk('s3_concerts')->get($key));` |
| `tests/Feature/Timesheets/InvoicePrintLayoutTest.php:40` | 1 | Isolated test fixture or verification file | `file_put_contents('/tmp/invoice-layout-'.$style.'.pdf', $pdf->output());` |
| `app/Features/Programmes/Actions/PublishConcertTitleCards.php:33` | 2 | Durable object read/write/delivery via disk and logical key | `$path = $this->files->store($upload, 'concert-title-cards/'.$event->uuid);` |
| `tests/Feature/Operations/EventCommunicationTest.php:21` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Operations/EventCommunicationTest.php:34` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($message->attachment_path);` |
| `tests/Feature/Tracking/ConcertDirectorWorkflowTest.php:315` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Tracking/ConcertDirectorWorkflowTest.php:329` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($asset->storage_key, 'test mp4 bytes');` |
| `app/Features/Website/Services/HomepageAccountContent.php:13` | 3 | Shipped JSON/font/logo asset or transient rendered PDF | `$updated = json_decode(file_get_contents(resource_path('content/website-home-account.json')), true, flags: JSON_THROW_ON_ERROR);` |
| `tests/Feature/Media/TvSlideshowTest.php:36` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/TvSlideshowTest.php:63` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($key, $bytes);` |
| `tests/Feature/Media/TvSlideshowTest.php:87` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($slide->image_key);` |
| `tests/Feature/Media/TvSlideshowTest.php:212` | 1 | Isolated test fixture or verification file | `$source = Storage::disk('local')->get($f['photo']->storage_key);` |
| `tests/Feature/Media/TvSlideshowTest.php:217` | 1 | Isolated test fixture or verification file | `$image = imagecreatefromstring(Storage::disk('local')->get($key));` |
| `tests/Feature/Media/TvSlideshowTest.php:221` | 1 | Isolated test fixture or verification file | `$this->assertSame($source, Storage::disk('local')->get($f['photo']->storage_key));` |
| `tests/Feature/Media/TvSlideshowTest.php:240` | 1 | Isolated test fixture or verification file | `$this->assertSame([1920, 1080], array_slice(getimagesizefromstring(Storage::disk('local')->get($key)), 0, 2));` |
| `tests/Feature/Media/TvSlideshowTest.php:295` | 1 | Isolated test fixture or verification file | `$bytes = Storage::disk('local')->get($key);` |
| `tests/Feature/Media/TvSlideshowTest.php:395` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($slide->video_key);` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:32` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_competitions');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:33` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('competition-a/video-2.mp4', 'video');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:34` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('competition-a/routines/video-1.mp4', 'video');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:35` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('competition-b/audio.mp3', 'audio');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:36` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('root-file.pdf', 'pdf');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:74` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_competitions');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:75` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('competition-a/video-2.mp4', 'video');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:76` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('competition-a/routines/video-1.mp4', 'video');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:120` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_competitions');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:151` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_competitions');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:152` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('competition-a/video-2.mp4', str_repeat('x', 2048));` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:153` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('competition-a/routines/video-1.mp4', 'video');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:192` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_competitions');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:215` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('2026/EDC926/'.$name, 'existing video '.$name);` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:231` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->assertExists('2026/EDC926/'.$name);` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:240` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_competitions');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:241` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('competition-a/video-2.mp4', 'video');` |
| `tests/Feature/Competition/CompetitionObjectsTest.php:242` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_competitions')->put('competition-a/routines/video-1.mp4', 'video');` |
| `tests/Feature/Admin/MessageCentreTest.php:30` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Admin/MessageCentreTest.php:57` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Admin/MessageCentreTest.php:74` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Timesheets/TimesheetInvoiceWorkflowTest.php:126` | 3 | Date/value-object copy; no filesystem operation | `$entries->push($assignment->timeEntry()->create(['actual_clock_in_at' => $date->copy()->setTime(17, 0), 'payable_start_at' => $date->copy()->setTime(17, 0), 'actual_finish_at' => $date->copy()->setTime(20, 0)]));` |
| `tests/Feature/Timesheets/TimesheetInvoiceWorkflowTest.php:150` | 3 | Date/value-object copy; no filesystem operation | `$entries->push($assignment->timeEntry()->create(['actual_clock_in_at' => $date->copy()->setTime(8, 0), 'payable_start_at' => $date->copy()->setTime(8, 0), 'actual_finish_at' => $date->copy()->setTime(10, 0)]));` |
| `tests/Feature/Media/MediaCommerceSettingsTest.php:256` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Media/MediaCommerceSettingsTest.php:267` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($watermark->storage_key);` |
| `tests/Feature/Media/MediaCommerceSettingsTest.php:268` | 1 | Isolated test fixture or verification file | `$dimensions = getimagesize(Storage::disk('local')->path($watermark->storage_key));` |
| `app/Features/Media/Actions/DeleteManagedConcertMedia.php:82` | 2 | Durable object read/write/delivery via disk and logical key | `Storage::disk($disk)->allFiles($prefix),` |
| `app/Features/Media/Actions/DeleteManagedConcertMedia.php:113` | 2 | Durable object read/write/delivery via disk and logical key | `if (! Storage::disk($disk)->delete($key)) {` |
| `tests/Feature/Tracking/ConcertEditingTest.php:100` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Tracking/ConcertEditingTest.php:109` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($source->path, '%PDF-source');` |
| `tests/Feature/Tracking/ConcertEditingTest.php:114` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($video->storage_key, 'video-content');` |
| `tests/Feature/Tracking/ConcertEditingTest.php:145` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Tracking/ConcertEditingTest.php:156` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($package->path, 'title-archive');` |
| `app/Features/Programmes/Actions/ReceiveProgrammePhoto.php:47` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk($diskName);` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:103` | 1 | Isolated test fixture or verification file | `Storage::fake('public', ['url' => '/storage']);` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:240` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:262` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($message->attachment_path);` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:279` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:322` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:328` | 1 | Isolated test fixture or verification file | `$action = \Mockery::mock(PostDirectChatMessage::class, [app(OperationsFileStorage::class)])` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:339` | 1 | Isolated test fixture or verification file | `$this->assertSame([], Storage::disk('local')->allFiles('operations/chat/direct/'.$conversation->uuid));` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:345` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:351` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->put($path, 'private briefing');` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:381` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:397` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($message->attachment_path);` |
| `tests/Feature/Chat/CrewMobileChatApiTest.php:403` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Venues/ImportVenueCatalogTest.php:20` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Venues/ImportVenueCatalogTest.php:21` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Venues/ImportVenueCatalogTest.php:23` | 1 | Isolated test fixture or verification file | `$source = storage_path('framework/testing/venue-catalog');` |
| `tests/Feature/Venues/ImportVenueCatalogTest.php:24` | 1 | Isolated test fixture or verification file | `File::deleteDirectory($source);` |
| `tests/Feature/Venues/ImportVenueCatalogTest.php:25` | 1 | Isolated test fixture or verification file | `File::ensureDirectoryExists($source);` |
| `tests/Feature/Venues/ImportVenueCatalogTest.php:30` | 1 | Isolated test fixture or verification file | `File::put($source.DIRECTORY_SEPARATOR.$filename, 'image');` |
| `tests/Feature/Venues/ImportVenueCatalogTest.php:57` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($kingsway->map_path);` |
| `tests/Feature/Venues/ImportVenueCatalogTest.php:58` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->assertExists($kingsway->reference_image_path);` |
| `tests/Feature/Website/HelpScreenshotsTest.php:21` | 1 | Isolated test fixture or verification file | `$path = public_path('images/help/'.$shot['file']);` |
| `tests/Feature/Venues/AdminVenueManagementTest.php:17` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:136` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:138` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put('concerts/performance.mp4', 'video-content');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:166` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:189` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($asset->storage_key, 'video-content');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:208` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:213` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put("{$prefix}/stream/master.m3u8", '#EXTM3U');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:214` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put("{$prefix}/stream/fallback.mp4", 'stream-video');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:215` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($asset->storage_key, 'original-video');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:248` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:253` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put("{$prefix}/stream/master.m3u8", '#EXTM3U');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:254` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put("{$prefix}/stream/fallback.mp4", 'stream-video');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:255` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($asset->storage_key, 'original-video');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:265` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:269` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($asset->storage_key, 'original-video');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:281` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:287` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put("{$prefix}/stream/master.m3u8", '#EXTM3U');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:288` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put("{$prefix}/stream/fallback.mp4", 'stream-video');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:300` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts_legacy');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:305` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts_legacy')->put($asset->storage_key, 'legacy-video');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:313` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:324` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Concerts/PublicConcertExperienceTest.php:333` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->put($asset->storage_key, 'video-content');` |
| `tests/Feature/Bookings/ConcertBookingWorkflowTest.php:56` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Bookings/ConcertBookingWorkflowTest.php:81` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Bookings/ConcertBookingWorkflowTest.php:96` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Bookings/ConcertBookingWorkflowTest.php:381` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Bookings/ConcertBookingWorkflowTest.php:404` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($firstPath);` |
| `tests/Feature/Bookings/ConcertBookingWorkflowTest.php:419` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($firstPath);` |
| `tests/Feature/Bookings/ConcertBookingWorkflowTest.php:420` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($item->refresh()->programme_path);` |
| `tests/Feature/Bookings/ConcertBookingWorkflowTest.php:427` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Tracking/ConcertVideoUploadsTest.php:39` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, function (MockInterface $mock): void {` |
| `tests/Feature/Tracking/ConcertVideoUploadsTest.php:115` | 1 | Isolated test fixture or verification file | `$this->mock(S3MediaStorage::class, fn (MockInterface $mock) => $mock->shouldReceive('head')->once()->andReturn(['size' => 10, 'checksum_sha256' => 'wrong']));` |
| `tests/Feature/Tracking/ConcertVideoUploadsTest.php:148` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts')->assertExists($batch->files()->first()->storage_key);` |
| `tests/Feature/Tracking/ConcertVideoUploadsTest.php:151` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Tracking/ConcertVideoUploadsTest.php:184` | 1 | Isolated test fixture or verification file | `$this->assertSame($bytes, Storage::disk('s3_concerts')->get($file->storage_key));` |
| `tests/Feature/Tracking/ConcertVideoUploadsTest.php:190` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Concerts/ConcertFamilySharingTest.php:220` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts_legacy')->delete($asset->storage_key);` |
| `tests/Feature/Concerts/ConcertFamilySharingTest.php:252` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts_legacy');` |
| `tests/Feature/Concerts/ConcertFamilySharingTest.php:261` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts_legacy')->put($asset->storage_key, 'video bytes');` |
| `database/migrations/2026_10_01_000000_add_website_terms_pages.php:10` | 3 | Shipped application asset | `return json_decode(file_get_contents(resource_path('content/website-terms-2026.json')), true, flags: JSON_THROW_ON_ERROR);` |
| `tests/Feature/Bookings/BookingChangeWorkflowTest.php:44` | 3 | Date/value-object copy; no filesystem operation | `$shift->update(['posted_arrival_at' => $shift->starts_at->copy()->subHours(2)]);` |
| `tests/Feature/Concerts/ConcertVideoDeliveryTest.php:22` | 1 | Isolated test fixture or verification file | `$before = Storage::disk('s3_concerts_legacy')->allFiles();` |
| `tests/Feature/Concerts/ConcertVideoDeliveryTest.php:26` | 1 | Isolated test fixture or verification file | `$this->assertSame($before, Storage::disk('s3_concerts_legacy')->allFiles());` |
| `tests/Feature/Concerts/ConcertVideoDeliveryTest.php:56` | 1 | Isolated test fixture or verification file | `Storage::set('s3_concerts_legacy', $disk);` |
| `tests/Feature/Concerts/ConcertVideoDeliveryTest.php:76` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Concerts/ConcertVideoDeliveryTest.php:77` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Concerts/ConcertVideoDeliveryTest.php:78` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts_legacy');` |
| `tests/Feature/Concerts/ConcertVideoDeliveryTest.php:85` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_concerts_legacy')->put($asset->storage_key, 'video bytes');` |
| `app/Features/Media/Controllers/AdminConcertPhotoGalleryController.php:66` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($file->storage_disk && Storage::disk($file->storage_disk)->exists($file->storage_key), 404);` |
| `app/Features/Media/Controllers/AdminConcertPhotoGalleryController.php:68` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk(config('durable-storage.disks.derivatives'))->response($preview->key($file, $request->validated('size', 'preview'), $schedulingEvent),` |
| `tests/Feature/CompetitionContacts/CompetitionContactManagementTest.php:18` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/CompetitionContacts/CompetitionContactManagementTest.php:41` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->assertExists($contact->logo_path);` |
| `app/Features/Media/Controllers/AdminMediaWatermarkController.php:36` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk($watermark->storage_disk);` |
| `app/Features/Media/Controllers/AdminMediaWatermarkController.php:51` | 2 | Durable object read/write/delivery via disk and logical key | `&& Storage::disk($watermark->storage_disk)->exists($watermark->storage_key)), 404);` |
| `tests/Feature/Downloads/DownloadLinksTest.php:198` | 1 | Isolated test fixture or verification file | `Storage::fake('s3');` |
| `tests/Feature/Downloads/DownloadLinksTest.php:199` | 1 | Isolated test fixture or verification file | `Storage::disk('s3')->put('folder/image.jpg', 'local image bytes');` |
| `tests/Feature/Bookings/BookingEventMaterialsTest.php:111` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($original->storage_key);` |
| `tests/Feature/Bookings/BookingEventMaterialsTest.php:129` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($programme->storage_key);` |
| `tests/Feature/Bookings/BookingEventMaterialsTest.php:404` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Downloads/DownloadUrlSignerTest.php:37` | 1 | Isolated test fixture or verification file | `Storage::shouldReceive('disk')` |
| `resources/views/public/concerts/show.blade.php:11` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `@php($playerScriptAvailable = file_exists(public_path('build/manifest.json')) &#124;&#124; file_exists(public_path('hot')))` |
| `app/Features/Media/Controllers/PublicBrandingMediaController.php:54` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless(Storage::disk($media->disk())->exists($expectedKey), 404);` |
| `app/Features/Media/Controllers/PublicBrandingMediaController.php:56` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($media->disk())->response($expectedKey, null, [` |
| `app/Features/Programmes/Controllers/ConcertTitlePackageController.php:45` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk($current->disk);` |
| `tests/Feature/Tracking/ConcertTrackerTest.php:303` | 3 | Date/value-object copy; no filesystem operation | `$this->travelTo($delivery->scheduled_at->copy()->addMinute());` |
| `tests/Feature/Tracking/ConcertTrackerTest.php:344` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Tracking/ConcertTrackerTest.php:571` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Tracking/ConcertTrackerTest.php:1106` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Tracking/ConcertTrackerTest.php:1119` | 1 | Isolated test fixture or verification file | `$this->assertSame(Storage::disk('local')->get($event->fresh()->programme_path), Storage::disk('local')->get($originalSource->path));` |
| `tests/Feature/Tracking/ConcertTrackerTest.php:1123` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertExists($originalSource->path);` |
| `tests/Feature/Tracking/ConcertTrackerTest.php:1131` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `resources/views/crew/availability/index.blade.php:20` | 3 | Date/value-object copy; no filesystem operation | `$clockOutAvailable = $nextTimeEntry?->actual_clock_in_at &#124;&#124; ($nextShift->posted_arrival_at && now()->gte($nextShift->posted_arrival_at->copy()->addHours(2)));` |
| `resources/views/crew/availability/index.blade.php:282` | 3 | Date/value-object copy; no filesystem operation | `$monthStart = $month->copy()->startOfMonth();` |
| `resources/views/crew/availability/index.blade.php:292` | 3 | Date/value-object copy; no filesystem operation | `$calendarDate = $month->copy()->day($day);` |
| `app/Features/Media/Controllers/AdminMediaCommerceController.php:204` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($path && Storage::disk($disk)->exists($path), 404);` |
| `app/Features/Media/Controllers/AdminMediaCommerceController.php:206` | 2 | Durable object read/write/delivery via disk and logical key | `return response(Storage::disk($disk)->get($path), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);` |
| `tests/Feature/Scheduling/CrewMobileCoverAndTeamApiTest.php:161` | 3 | Date/value-object copy; no filesystem operation | `'posted_arrival_at' => $date->copy()->setTime(8, 0),` |
| `tests/Feature/Scheduling/CrewMobileCoverAndTeamApiTest.php:162` | 3 | Date/value-object copy; no filesystem operation | `'starts_at' => $date->copy()->setTime(8, 30),` |
| `tests/Feature/Scheduling/CrewMobileCoverAndTeamApiTest.php:163` | 3 | Date/value-object copy; no filesystem operation | `'estimated_finish_at' => $date->copy()->setTime(17, 0),` |
| `resources/views/concert-family/guest.blade.php:32` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `@push('scripts')@if($verified && (file_exists(public_path('build/manifest.json')) &#124;&#124; file_exists(public_path('hot'))))@vite('resources/js/concert-family.js')@endif @endpush` |
| `resources/views/welcome.blade.php:12` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `@if (file_exists(public_path('build/manifest.json')) &#124;&#124; file_exists(public_path('hot')))` |
| `resources/views/invoices/print.blade.php:6` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `@font-face { font-family:"{{ $family }}"; font-weight:normal; src:url("data:font/ttf;base64,{{ base64_encode(file_get_contents(base_path('vendor/dompdf/dompdf/lib/fonts/'.$file.'.ttf'))) }}") format("truetype"); }` |
| `resources/views/invoices/print.blade.php:7` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `@font-face { font-family:"{{ $family }}"; font-weight:bold; src:url("data:font/ttf;base64,{{ base64_encode(file_get_contents(base_path('vendor/dompdf/dompdf/lib/fonts/'.$file.'-Bold.ttf'))) }}") format("truetype"); }` |
| `app/Features/Competition/Actions/ListCompetitionObjects.php:29` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk(self::DISK);` |
| `app/Features/Competition/Actions/ListCompetitionObjects.php:204` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk(self::DISK)->size($file);` |
| `app/Features/Competition/Actions/ListCompetitionObjects.php:214` | 2 | Durable object read/write/delivery via disk and logical key | `->setTimestamp(Storage::disk(self::DISK)->lastModified($file))` |
| `resources/views/website/_hero.blade.php:4` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `<img src="{{ Storage::disk(config('uploads.public_disk'))->url($heroImage) }}" alt="" fetchpriority="high" class="web-hero-image">` |
| `tests/Feature/Scheduling/EventAvailabilityTest.php:81` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Scheduling/EventAvailabilityTest.php:83` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->put($studio->logo_path, 'logo');` |
| `tests/Feature/Scheduling/EventAvailabilityTest.php:103` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Scheduling/EventAvailabilityTest.php:118` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->assertExists($event->logo_path);` |
| `tests/Feature/Scheduling/CrewAssignmentOptionsTest.php:23` | 3 | Date/value-object copy; no filesystem operation | `$shift = $event->shifts()->create(['shift_date' => $event->event_date, 'starts_at' => $event->event_date->copy()->setTime(18, 0), 'estimated_finish_at' => $event->event_date->copy()->setTime(20, 0)]);` |
| `resources/views/admin/website/_image.blade.php:1` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `@if(!empty($draft['image']))<img class="website-preview-image" src="{{ Storage::disk(config('uploads.public_disk'))->url($draft['image']) }}" alt="Current image"><label class="website-check"><input type="checkbox" name="remove_image" value="1">Remove image</label>` |
| `resources/views/website/page.blade.php:67` | 3 | Runtime configuration, CLI input/default, shipped asset or view reference | `@if(!empty($bio->published['image']))<img class="website-avatar" loading="lazy" src="{{ Storage::disk(config('uploads.public_disk'))->url($bio->published['image']) }}" alt="{{ $bio->published['name'] }}">@else<div class="web-bio-mark" aria-hidden="true">DP</div>@endif` |
| `app/Features/Chat/Actions/PostDirectChatMessage.php:23` | 2 | Durable object read/write/delivery via disk and logical key | `? $this->files->store($attachment, 'operations/chat/direct/'.$conversation->uuid)` |
| `tests/Feature/Scheduling/CrewMobileSchedulingActionsTest.php:115` | 3 | Date/value-object copy; no filesystem operation | `'posted_arrival_at' => $event->event_date->copy()->setTime(8, 0),` |
| `tests/Feature/Scheduling/CrewMobileSchedulingActionsTest.php:116` | 3 | Date/value-object copy; no filesystem operation | `'starts_at' => $event->event_date->copy()->setTime(9, 0),` |
| `tests/Feature/Scheduling/CrewMobileSchedulingActionsTest.php:117` | 3 | Date/value-object copy; no filesystem operation | `'estimated_finish_at' => $event->event_date->copy()->setTime(13, 30),` |
| `app/Features/Admin/Actions/ManageBrandingMedia.php:41` | 2 | Durable object read/write/delivery via disk and logical key | `if (! Storage::disk($this->disk())->put($key, $input, ['ContentType' => 'application/pdf'])) {` |
| `app/Features/Admin/Actions/ManageBrandingMedia.php:62` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `$stream = fopen($file->getRealPath(), 'rb');` |
| `app/Features/Admin/Actions/ManageBrandingMedia.php:64` | 2 | Durable object read/write/delivery via disk and logical key | `if (! Storage::disk($disk)->put($key, $stream, ['ContentType' => $file->getMimeType()])) {` |
| `app/Features/Admin/Actions/ManageBrandingMedia.php:99` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk($this->disk());` |
| `resources/views/customers/studio-invoices/index.blade.php:26` | 3 | Date/value-object copy; no filesystem operation | `@php($overdue = $invoice->status === 'issued' && $invoice->balanceCents() > 0 && $invoice->due_date?->copy()->endOfDay()->isPast())` |
| `tests/Feature/Scheduling/EquipmentScheduleDetailsTest.php:185` | 3 | Date/value-object copy; no filesystem operation | `$shift = $event->shifts()->create(['shift_date' => $date, 'starts_at' => $date->copy()->setTime(18, 0), 'estimated_finish_at' => $date->copy()->setTime(21, 0)]);` |
| `tests/Feature/Deployment/DurableStorageTest.php:30` | 1 | Isolated test fixture or verification file | `use ZipArchive;` |
| `tests/Feature/Deployment/DurableStorageTest.php:41` | 1 | Isolated test fixture or verification file | `$this->scratch = storage_path('framework/testing/durable-'.Str::uuid());` |
| `tests/Feature/Deployment/DurableStorageTest.php:46` | 1 | Isolated test fixture or verification file | `Storage::fake('s3');` |
| `tests/Feature/Deployment/DurableStorageTest.php:47` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Deployment/DurableStorageTest.php:50` | 1 | Isolated test fixture or verification file | `$adapter = Mockery::mock(Storage::disk('s3'))->makePartial();` |
| `tests/Feature/Deployment/DurableStorageTest.php:53` | 1 | Isolated test fixture or verification file | `Storage::set('s3', $adapter);` |
| `tests/Feature/Deployment/DurableStorageTest.php:58` | 1 | Isolated test fixture or verification file | `File::deleteDirectory($this->scratch);` |
| `tests/Feature/Deployment/DurableStorageTest.php:70` | 1 | Isolated test fixture or verification file | `$bytes = file_get_contents($upload->getRealPath());` |
| `tests/Feature/Deployment/DurableStorageTest.php:71` | 1 | Isolated test fixture or verification file | `Storage::disk('s3')->put('photos/original.jpg', $bytes);` |
| `tests/Feature/Deployment/DurableStorageTest.php:74` | 1 | Isolated test fixture or verification file | `$this->assertSame([240, 160], array_slice(getimagesizefromstring(Storage::disk('s3')->get($key)), 0, 2));` |
| `tests/Feature/Deployment/DurableStorageTest.php:75` | 1 | Isolated test fixture or verification file | `$this->assertSame($bytes, Storage::disk('s3')->get($file->storage_key));` |
| `tests/Feature/Deployment/DurableStorageTest.php:77` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertDirectoryEmpty('/');` |
| `tests/Feature/Deployment/DurableStorageTest.php:83` | 1 | Isolated test fixture or verification file | `Storage::disk('s3')->put('bad.jpg', 'broken');` |
| `tests/Feature/Deployment/DurableStorageTest.php:92` | 1 | Isolated test fixture or verification file | `$this->assertSame(['bad.jpg'], Storage::disk('s3')->allFiles());` |
| `tests/Feature/Deployment/DurableStorageTest.php:97` | 1 | Isolated test fixture or verification file | `Storage::disk('s3')->shouldReceive('put')->with('result', Mockery::type('resource'))->once()->andReturn(false);` |
| `tests/Feature/Deployment/DurableStorageTest.php:100` | 1 | Isolated test fixture or verification file | `File::put($directory.'/result', 'processed');` |
| `tests/Feature/Deployment/DurableStorageTest.php:114` | 1 | Isolated test fixture or verification file | `Storage::disk('s3')->put('originals/'.$name, $name);` |
| `tests/Feature/Deployment/DurableStorageTest.php:132` | 1 | Isolated test fixture or verification file | `$zip = new ZipArchive;` |
| `tests/Feature/Deployment/DurableStorageTest.php:139` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertDirectoryEmpty('/');` |
| `tests/Feature/Deployment/DurableStorageTest.php:166` | 1 | Isolated test fixture or verification file | `$this->assertTrue(Storage::disk('s3')->exists($slide->image_key));` |
| `app/Features/Contacts/Actions/ExportContactDirectory.php:10` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `use ZipArchive;` |
| `app/Features/Contacts/Actions/ExportContactDirectory.php:18` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `File::ensureDirectoryExists(dirname($destination));` |
| `app/Features/Contacts/Actions/ExportContactDirectory.php:20` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `$zip = new ZipArchive;` |
| `app/Features/Contacts/Actions/ExportContactDirectory.php:21` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `if ($zip->open($destination, ZipArchive::CREATE &#124; ZipArchive::OVERWRITE) !== true) {` |
| `app/Features/Contacts/Actions/ExportContactDirectory.php:97` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `File::delete($destination);` |
| `app/Features/Contacts/Actions/ExportContactDirectory.php:103` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `File::delete($destination);` |
| `app/Features/Contacts/Actions/ExportContactDirectory.php:118` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `private function addLogo(ZipArchive $zip, string $type, string $uuid, ?string $storagePath): ?array` |
| `app/Features/Contacts/Actions/ExportContactDirectory.php:124` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk(config('uploads.public_disk'));` |
| `app/Features/Contacts/Actions/ExportContactDirectory.php:146` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `return storage_path('app/private/'.ltrim($path, DIRECTORY_SEPARATOR));` |
| `app/Features/Venues/Models/Venue.php:29` | 2 | Durable object read/write/delivery via disk and logical key | `return $this->reference_image_path ? Storage::disk(config('uploads.public_disk'))->url($this->reference_image_path) : null;` |
| `tests/Feature/Deployment/DatabaseBackupTest.php:20` | 1 | Isolated test fixture or verification file | `$this->testDirectory = storage_path('framework/testing/database-backup-'.bin2hex(random_bytes(4)));` |
| `tests/Feature/Deployment/DatabaseBackupTest.php:21` | 1 | Isolated test fixture or verification file | `File::ensureDirectoryExists($this->testDirectory);` |
| `tests/Feature/Deployment/DatabaseBackupTest.php:25` | 1 | Isolated test fixture or verification file | `'backups.database.directory' => str_replace(storage_path('app/private/').'/', '', $this->testDirectory),` |
| `tests/Feature/Deployment/DatabaseBackupTest.php:43` | 1 | Isolated test fixture or verification file | `File::deleteDirectory($this->testDirectory);` |
| `tests/Feature/Deployment/DatabaseBackupTest.php:58` | 1 | Isolated test fixture or verification file | `$this->assertStringContainsString('CREATE TABLE', (string) file_get_contents('compress.zlib://'.$result['path']));` |
| `tests/Feature/Deployment/DatabaseBackupTest.php:79` | 1 | Isolated test fixture or verification file | `File::put($expired, 'expired');` |
| `tests/Feature/Deployment/DatabaseBackupTest.php:80` | 1 | Isolated test fixture or verification file | `File::put($expired.'.json', '{}');` |
| `tests/Feature/Deployment/DatabaseBackupTest.php:81` | 1 | Isolated test fixture or verification file | `File::put($unmanaged, 'unmanaged');` |
| `tests/Feature/Deployment/DatabaseBackupTest.php:106` | 1 | Isolated test fixture or verification file | `Storage::fake('s3');` |
| `tests/Feature/Deployment/DatabaseBackupTest.php:110` | 1 | Isolated test fixture or verification file | `$disk = Storage::disk('s3');` |
| `tests/Feature/Deployment/DatabaseBackupTest.php:135` | 1 | Isolated test fixture or verification file | `File::put($path, $body.PHP_EOL);` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:12` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `use ZipArchive;` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:22` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `$zip = new ZipArchive;` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:49` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `private function manifest(ZipArchive $zip): array` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:69` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `private function validateManifest(array $manifest, ZipArchive $zip): void` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:98` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `private function validateEntity(array $entity, string $label, array &$seenUuids, array &$seenCodes, bool $studio, ZipArchive $zip): void` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:153` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `private function validateLogo(mixed $logo, string $label, ZipArchive $zip): void` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:163` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `if (str_contains($path, '..') &#124;&#124; str_starts_with($path, '/') &#124;&#124; $zip->locateName($path, ZipArchive::FL_NOCASE) === false) {` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:207` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `private function importStudio(array $definition, ZipArchive $zip): void` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:221` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `private function importCompetition(array $definition, ZipArchive $zip): void` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:234` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `private function storeLogo(?array $logo, string $type, string $uuid, ZipArchive $zip): ?string` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:247` | 2 | Durable object read/write/delivery via disk and logical key | `if (! Storage::disk(config('uploads.public_disk'))->put($path, $contents)) {` |
| `app/Features/Contacts/Actions/ImportContactDirectory.php:286` | 1 | Explicit operator import/export transfer archive; not authoritative application data | `return storage_path('app/private/'.ltrim($path, DIRECTORY_SEPARATOR));` |
| `tests/Feature/Deployment/PersistentUploadsTest.php:20` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Deployment/PersistentUploadsTest.php:21` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_public_uploads');` |
| `tests/Feature/Deployment/PersistentUploadsTest.php:31` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->put($path, 'image');` |
| `tests/Feature/Deployment/PersistentUploadsTest.php:52` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_public_uploads')->assertDirectoryEmpty('/');` |
| `tests/Feature/Deployment/PersistentUploadsTest.php:57` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->assertExists($path);` |
| `tests/Feature/Deployment/PersistentUploadsTest.php:58` | 1 | Isolated test fixture or verification file | `Storage::disk('s3_public_uploads')->assertExists($path);` |
| `app/Features/Venues/Actions/ImportVenueCatalog.php:81` | 2 | Durable object read/write/delivery via disk and logical key | `: Storage::disk(config('uploads.public_disk'));` |
| `app/Features/Venues/Actions/ImportVenueCatalog.php:82` | 2 | Durable object read/write/delivery via disk and logical key | `$disk->put($destination, file_get_contents($source));` |
| `resources/views/admin/scheduling-events/show.blade.php:13` | 3 | Date/value-object copy; no filesystem operation | `<div class="card card-pad" style="margin-top:20px"><h2>Schedule</h2><p class="muted">Times may remain TBC while a competition is in draft or collecting availability.</p><div class="grid" style="margin-top:14px">@foreach($event->shifts->sortBy(fn($shift)=>$shift->shift_date->toDateString().($shift->period?->value ?? 'concert')) as $shift)<div class="card card-pad"><div class="toolbar"><div><strong>{{ $shift->shift_date->format('D j M Y') }}@if($shift->period) · {{ ucfirst($shift->period->value) }}@endif</strong><div class="muted">@if($shift->requires_setup) Setup · @endif @if($shift->requires_set_down) Set-down @endif</div></div>@if($shift->starts_at)<div><strong>{{ $shift->starts_at->format('g:i a') }}–{{ $shift->estimated_finish_at->format('g:i a') }}</strong><div class="muted">Posted arrival {{ $shift->posted_arrival_at->format('g:i a') }}</div></div>@else<span class="badge expired">Times TBC</span>@endif</div><form method="POST" action="{{ route('admin.scheduling-events.shifts.times',[$event,$shift]) }}" class="filters">@csrf @method('PATCH')<label>Start time<input type="time" name="start_time" value="{{ $shift->starts_at?->format('H:i') }}" required></label><label>Finish before set-down<input type="time" name="finish_time" value="{{ $shift->estimated_finish_at?->copy()->subMinutes($shift->requires_set_down?20:0)->format('H:i') }}" required></label><button>Save times</button></form>@if($shift->assignments->isNotEmpty())<div style="margin-top:12px;border-top:1px solid var(--line);padding-top:10px"><strong>Pre-start progress</strong>@foreach($shift->assignments as $assignment)@php($progress=$checklistProgress[$assignment->id]??['done'=>0,'total'=>0])<div class="toolbar" style="margin-top:5px"><span>{{ $assignment->crewProfile->preferred_name }} · {{ $assignment->role->name }}</span><span class="badge {{ $progress['total']>0&&$progress['done']===$progress['total']?'':'pending' }}">{{ $progress['done'] }} / {{ $progress['total'] }} complete</span></div>@endforeach</div>@endif</div>@endforeach</div></div>` |
| `tests/Feature/Deployment/ProductionEnvironmentValidationTest.php:54` | 1 | Isolated test fixture or verification file | `$hotFile = tempnam(sys_get_temp_dir(), 'dancepro-vite-hot-');` |
| `tests/Feature/Deployment/ProductionEnvironmentValidationTest.php:63` | 1 | Isolated test fixture or verification file | `unlink($hotFile);` |
| `app/Features/StudioBilling/Services/StudioInvoicePdf.php:24` | 3 | Shipped JSON/font/logo asset or transient rendered PDF | `$logo = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/brand/dancepro-logo-colour-landscape.png')));` |
| `app/Features/StudioBilling/Services/StudioInvoicePdf.php:25` | 3 | Shipped JSON/font/logo asset or transient rendered PDF | `$options = new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'chroot' => public_path()]);` |
| `app/Features/StudioBilling/Services/InvoiceTrackerWorkflow.php:77` | 3 | Date/value-object copy; no filesystem operation | `'due_date' => $delivery->sent_at->copy()->addDays(14)->toDateString()]);` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:18` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:19` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:20` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_competitions');` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:21` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:22` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts_legacy');` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:53` | 1 | Isolated test fixture or verification file | `Storage::disk('local')->assertDirectoryEmpty('deployment-health');` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:54` | 1 | Isolated test fixture or verification file | `Storage::disk('public')->assertDirectoryEmpty('deployment-health');` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:64` | 1 | Isolated test fixture or verification file | `Storage::set('s3', $disk);` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:72` | 1 | Isolated test fixture or verification file | `Storage::fake('local');` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:73` | 1 | Isolated test fixture or verification file | `Storage::fake('public');` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:74` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_competitions');` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:75` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts');` |
| `tests/Feature/Deployment/ProductionDependencyCheckTest.php:76` | 1 | Isolated test fixture or verification file | `Storage::fake('s3_concerts_legacy');` |
| `app/Features/Publicity/Services/CompetitionSlideTemplates.php:46` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk(config('durable-storage.disks.publicity'));` |
| `app/Features/Publicity/Services/CompetitionSlideTemplates.php:53` | 2 | Durable object read/write/delivery via disk and logical key | `$canvas = imagecreatefrompng($this->path($number));` |
| `app/Features/Publicity/Services/CompetitionSlideTemplates.php:65` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `return hash('sha256', json_encode(['competition-qr-v1', hash_file('sha256', $this->path($number)), self::BOXES[$number], $url]));` |
| `app/Features/Publicity/Services/SlideshowManagement.php:77` | 2 | Durable object read/write/delivery via disk and logical key | `$data = array_replace($data, app(AdvertisingVideo::class)->store($video));` |
| `app/Features/Publicity/Services/SlideshowManagement.php:81` | 2 | Durable object read/write/delivery via disk and logical key | `$bytes = file_get_contents($image->getRealPath());` |
| `app/Features/Publicity/Services/SlideshowManagement.php:95` | 2 | Durable object read/write/delivery via disk and logical key | `Storage::disk(config('durable-storage.disks.publicity'))->put($data['image_key'], $jpeg);` |
| `app/Features/Bookings/Services/SyncBookingEvent.php:41` | 3 | Date/value-object copy; no filesystem operation | `$arrival = $shift->posted_arrival_at?->copy()->addSeconds($startDelta);` |
| `app/Features/Bookings/Services/SyncBookingEvent.php:43` | 3 | Date/value-object copy; no filesystem operation | `if ($shift->posted_arrival_at?->equalTo($oldStart->copy()->subMinutes($previousVideo ? 90 : 60))) {` |
| `app/Features/Bookings/Services/SyncBookingEvent.php:44` | 3 | Date/value-object copy; no filesystem operation | `$arrival = $start->copy()->subMinutes($video ? 90 : 60);` |
| `app/Features/Bookings/Services/SyncBookingEvent.php:53` | 3 | Date/value-object copy; no filesystem operation | `'shift_date' => ($shift->starts_at?->copy()->addSeconds($startDelta) ?? $start)->toDateString(),` |
| `app/Features/Bookings/Services/SyncBookingEvent.php:55` | 3 | Date/value-object copy; no filesystem operation | `'starts_at' => $shift->starts_at?->copy()->addSeconds($startDelta) ?? $start,` |
| `app/Features/Bookings/Services/SyncBookingEvent.php:56` | 3 | Date/value-object copy; no filesystem operation | `'estimated_finish_at' => $shift->estimated_finish_at?->copy()->addSeconds($finishDelta) ?? $finish->copy()->addMinutes(20),` |
| `app/Features/Publicity/Services/AdvertisingVideo.php:46` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `$stream = fopen($file->getRealPath(), 'rb');` |
| `app/Features/Publicity/Services/AdvertisingVideo.php:48` | 2 | Durable object read/write/delivery via disk and logical key | `if (! Storage::disk(config('durable-storage.disks.publicity'))->put($key, $stream)) {` |
| `app/Features/StudioBilling/Services/BookingInvoiceSource.php:20` | 3 | Date/value-object copy; no filesystem operation | `return ['details' => $details, 'quote' => $this->quotes->calculate($details), 'bill_to' => ['name' => $booking->studio_name, 'contact' => $booking->contact_name, 'email' => $booking->contact_email, 'address' => $booking->postal_address, 'phone' => $booking->contact_phone, 'events' => $items->map(fn ($item) => ['title' => $item->title, 'date' => $item->event_date->format('j M Y')])->all()], 'due_date' => $items->max('event_date')?->copy()->addDays(7)->toDateString() ?? today()->addDays(7)->toDateString()];` |
| `app/Features/Publicity/Services/SlideshowArtwork.php:18` | 3 | Shipped application asset | `return ['event' => $this->eventLogo($event), 'dancepro' => $this->thumbnail(file_get_contents(resource_path('images/publicity/dancepro-overlay.png')), 400, 92)];` |
| `app/Features/Publicity/Services/SlideshowArtwork.php:33` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk(config('durable-storage.disks.publicity'));` |
| `app/Features/Publicity/Services/SlideshowArtwork.php:73` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk(config('uploads.public_disk'));` |
| `app/Shared/Storage/TemporaryWorkspace.php:16` | 1 | Unique local processing/upload validation workspace or stream | `File::ensureDirectoryExists($directory, 0700, true);` |
| `app/Shared/Storage/TemporaryWorkspace.php:20` | 1 | Unique local processing/upload validation workspace or stream | `File::deleteDirectory($directory);` |
| `app/Shared/Storage/TemporaryWorkspace.php:26` | 1 | Unique local processing/upload validation workspace or stream | `$input = Storage::disk($disk)->readStream($key);` |
| `app/Shared/Storage/TemporaryWorkspace.php:29` | 1 | Unique local processing/upload validation workspace or stream | `$output = fopen($destination, 'xb');` |
| `app/Shared/Storage/TemporaryWorkspace.php:45` | 1 | Unique local processing/upload validation workspace or stream | `$stream = fopen($source, 'rb');` |
| `app/Shared/Storage/TemporaryWorkspace.php:47` | 1 | Unique local processing/upload validation workspace or stream | `if (! is_resource($stream) &#124;&#124; ! Storage::disk($disk)->put($key, $stream)) {` |
| `app/Features/Publicity/Services/SlideshowPlaylist.php:94` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($slide->video_key && Storage::disk($slide->storage_disk ?: 'local')->exists($slide->video_key), 404);` |
| `app/Features/Publicity/Services/SlideshowPlaylist.php:116` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($slide->image_key && Storage::disk($slide->storage_disk ?: 'local')->exists($slide->image_key), 404);` |
| `app/Features/Training/Controllers/AdminTrainingController.php:104` | 1 | CSV response stream, no persisted server file | `$stream = fopen('php://output', 'w');` |
| `app/Features/Scheduling/Actions/SaveSchedulingEvent.php:24` | 2 | Durable object read/write/delivery via disk and logical key | `$event->logo_path = $data['logo']->storeAs(` |
| `app/Features/Scheduling/Actions/UpdateSchedulingShiftTimes.php:20` | 3 | Date/value-object copy; no filesystem operation | `'posted_arrival_at' => $startsAt->copy()->subMinutes($arrivalMinutes),` |
| `app/Features/Scheduling/Actions/UpdateSchedulingShiftTimes.php:22` | 3 | Date/value-object copy; no filesystem operation | `'estimated_finish_at' => $finishAt->copy()->addMinutes($shift->requires_set_down ? 20 : 0),` |
| `app/Features/Scheduling/Services/PaymentPreviewCalculator.php:69` | 3 | Date/value-object copy; no filesystem operation | `$rounded = $actualStart->copy()->setTime(` |
| `app/Features/Scheduling/Services/PaymentPreviewCalculator.php:75` | 3 | Date/value-object copy; no filesystem operation | `return $boundary && $rounded->lt($boundary) ? $boundary->copy() : $rounded;` |
| `app/Features/Scheduling/Services/PaymentPreviewCalculator.php:80` | 3 | Date/value-object copy; no filesystem operation | `$rounded = $actualFinish->copy();` |
| `app/Features/Scheduling/Resources/CrewAssignmentResource.php:24` | 3 | Date/value-object copy; no filesystem operation | `&#124;&#124; ($this->shift->posted_arrival_at?->copy()->addHours(2)->isPast() ?? false);` |
| `app/Features/Scheduling/Services/CrewMobileAssignmentFiles.php:53` | 2 | Durable object read/write/delivery via disk and logical key | `'venue-reference' => [Storage::disk(config('uploads.public_disk')), $venue?->reference_image_path, ($venue?->name ?? 'Venue').' reference'],` |
| `app/Features/Publicity/Controllers/ScreenController.php:59` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($playlist->imageDisk($key))->response($playlist->image($screen->event, $key), null, ['Cache-Control' => 'private, no-store']);` |
| `app/Features/Publicity/Controllers/ScreenController.php:67` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($playlist->imageDisk($key))->response($playlist->video($screen->event, $key), null, ['Cache-Control' => 'private, no-store', 'Content-Type' => 'video/mp4']);` |
| `app/Features/Scheduling/Actions/SavePayRateVersion.php:22` | 3 | Date/value-object copy; no filesystem operation | `->update(['effective_until' => $effectiveFrom->copy()->subDay()->toDateString()]);` |
| `app/Features/Scheduling/Actions/SavePayRateVersion.php:33` | 3 | Date/value-object copy; no filesystem operation | `['name' => $name, 'calculation_type' => $type, 'amount' => $data['amount'], 'is_superable' => $data['is_superable'] ?? $defaultSuperable, 'effective_until' => $nextVersion?->effective_from->copy()->subDay()->toDateString()],` |
| `app/Features/Publicity/Controllers/AdminSlideshowController.php:84` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($playlist->imageDisk($key))->response($playlist->image($schedulingEvent, $key), null, ['Cache-Control' => 'private, no-store']);` |
| `app/Features/Publicity/Controllers/AdminSlideshowController.php:89` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($playlist->imageDisk($key))->response($playlist->video($schedulingEvent, $key), null, ['Cache-Control' => 'private, no-store', 'Content-Type' => 'video/mp4']);` |
| `app/Features/Scheduling/Actions/FinishAssignmentNow.php:21` | 3 | Date/value-object copy; no filesystem operation | `if (! $entry?->actual_clock_in_at && (! $assignment->shift->posted_arrival_at &#124;&#124; now()->lt($assignment->shift->posted_arrival_at->copy()->addHours(2)))) {` |
| `app/Features/Scheduling/Models/SchedulingShiftAssignment.php:26` | 3 | Date/value-object copy; no filesystem operation | `$cutoff = $this->shift->estimated_finish_at?->copy()->addHours(2)` |
| `app/Features/Scheduling/Models/SchedulingShiftAssignment.php:27` | 3 | Date/value-object copy; no filesystem operation | `?? $this->shift->shift_date->copy()->endOfDay();` |
| `app/Features/Tracking/Controllers/AdminConcertCommunicationController.php:66` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($attachment->disk)->download($attachment->storage_key, $attachment->original_name, ['Cache-Control' => 'private, no-store']);` |
| `app/Features/Concerts/Services/ConcertStoredFiles.php:16` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless(Storage::disk($asset->storage_disk)->exists($asset->storage_key), 404);` |
| `app/Features/Concerts/Services/ConcertStoredFiles.php:25` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless(Storage::disk($asset->storage_disk)->exists($asset->storage_key), 404);` |
| `app/Features/Concerts/Services/ConcertStoredFiles.php:27` | 2 | Durable object read/write/delivery via disk and logical key | `$path = Storage::disk($asset->storage_disk)->path($asset->storage_key);` |
| `app/Features/Concerts/Services/ConcertStoredFiles.php:56` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($disk)->temporaryUrl($key, $expiresAt ?? now()->addMinutes(15), $options);` |
| `app/Features/Scheduling/Controllers/CrewAvailabilityController.php:141` | 3 | Date/value-object copy; no filesystem operation | `$calendarStart = ($assignmentDates->first()?->copy() ?? today())->startOfMonth()->min(today()->startOfMonth());` |
| `app/Features/Scheduling/Controllers/CrewAvailabilityController.php:142` | 3 | Date/value-object copy; no filesystem operation | `$calendarEnd = ($assignmentDates->last()?->copy() ?? today())->startOfMonth()->max(today()->startOfMonth());` |
| `app/Features/Scheduling/Controllers/CrewAvailabilityController.php:143` | 3 | Date/value-object copy; no filesystem operation | `$calendarMonths = collect(CarbonPeriod::create($calendarStart, '1 month', $calendarEnd))->map(fn ($month) => $month->copy());` |
| `app/Features/Scheduling/Models/SchedulingEvent.php:120` | 2 | Durable object read/write/delivery via disk and logical key | `return $this->logo_path ? Storage::disk(config('uploads.public_disk'))->url($this->logo_path) : null;` |
| `app/Features/Concerts/Actions/ResolveConcertPlaybackSource.php:21` | 2 | Durable object read/write/delivery via disk and logical key | `if ($hlsDeliveryAvailable && Storage::disk($disk)->exists($this->paths->hlsManifest($asset))) {` |
| `app/Features/Concerts/Actions/ResolveConcertPlaybackSource.php:38` | 2 | Durable object read/write/delivery via disk and logical key | `if (filled($key) && Storage::disk($disk)->exists($key)) {` |
| `app/Features/Downloads/Services/DownloadUrlSigner.php:19` | 3 | Runtime signing/configuration input; no user-content persistence | `return Storage::disk($downloadLink->storage_disk)->temporaryUrl(` |
| `app/Features/Downloads/Services/DownloadUrlSigner.php:79` | 3 | Runtime signing/configuration input; no user-content persistence | `return file_get_contents($path) ?: null;` |
| `app/Features/Concerts/Services/ConcertFamilyDelivery.php:69` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless(Storage::disk($asset->storage_disk)->exists($asset->storage_key), 404, 'This file is temporarily unavailable. No download request was counted.');` |
| `app/Features/Bookings/Actions/StoreConcertBookingProgramme.php:18` | 2 | Durable object read/write/delivery via disk and logical key | `$path = $this->files->store($programme, 'operations/event-programmes/'.$item->uuid);` |
| `app/Features/Downloads/Actions/ResolveDownloadLink.php:105` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk($downloadLink->storage_disk);` |
| `app/Features/Reporting/Controllers/AdminMediaSalesController.php:66` | 1 | CSV response stream, no persisted server file | `$output = fopen('php://output', 'w');` |
| `app/Features/Reporting/Controllers/AdminMediaSalesController.php:128` | 1 | CSV response stream, no persisted server file | `$output = fopen('php://output', 'w');` |
| `app/Features/Concerts/Services/ConcertDirectorReviews.php:185` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk($file->storage_disk);` |
| `app/Features/Concerts/Services/ConcertDirectorReviews.php:189` | 2 | Durable object read/write/delivery via disk and logical key | `return response()->file($disk->path($file->storage_key), ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store']);` |
| `app/Features/Crew/Services/CrewNavigationIndicators.php:111` | 3 | Date/value-object copy; no filesystem operation | `return ($shift->estimated_finish_at ?? $shift->shift_date->copy()->endOfDay())->lte(now());` |
| `app/Features/Bookings/Actions/ApproveConcertBooking.php:88` | 3 | Date/value-object copy; no filesystem operation | `'posted_arrival_at' => $startsAt->copy()->subMinutes($isVideo ? 90 : 60),` |
| `app/Features/Bookings/Actions/ApproveConcertBooking.php:90` | 3 | Date/value-object copy; no filesystem operation | `'estimated_finish_at' => $finishesAt->copy()->addMinutes(20),` |
| `app/Features/Concerts/Services/ConcertCloudFrontSigner.php:135` | 3 | Runtime signing/configuration input; no user-content persistence | `return file_get_contents($path) ?: null;` |
| `app/Features/Studios/Models/Studio.php:71` | 2 | Durable object read/write/delivery via disk and logical key | `return $this->logo_path ? Storage::disk(config('uploads.public_disk'))->url($this->logo_path) : null;` |
| `app/Features/Tracking/Services/ConcertTracker.php:649` | 3 | Date/value-object copy; no filesystem operation | `return $event->event_date?->copy()->addDays($days);` |
| `app/Features/Tracking/Services/ConcertTracker.php:669` | 3 | Date/value-object copy; no filesystem operation | `return $base?->copy()->addDays($definition['dueOffsetDays']);` |
| `app/Features/Crew/Models/CrewProfile.php:89` | 3 | Date/value-object copy; no filesystem operation | `return $this->commencement_date?->copy()->addWeeks(4);` |
| `app/Features/Deployment/Services/DatabaseBackup.php:44` | 1 | Local dump/compression/checksum working copy; durable output uploaded by configured disk | `: storage_path('app/private/'.trim($configuredDirectory, '/'));` |
| `app/Features/Deployment/Services/DatabaseBackup.php:45` | 1 | Local dump/compression/checksum working copy; durable output uploaded by configured disk | `File::ensureDirectoryExists($directory, 0700, true);` |
| `app/Features/Deployment/Services/DatabaseBackup.php:62` | 1 | Local dump/compression/checksum working copy; durable output uploaded by configured disk | `File::put($manifestPath, json_encode([` |
| `app/Features/Deployment/Services/DatabaseBackup.php:86` | 1 | Local dump/compression/checksum working copy; durable output uploaded by configured disk | `File::delete([$sqlPath, $archivePath, $manifestPath]);` |
| `app/Features/Deployment/Services/DatabaseBackup.php:90` | 1 | Local dump/compression/checksum working copy; durable output uploaded by configured disk | `File::delete($sqlPath);` |
| `app/Features/Deployment/Services/DatabaseBackup.php:92` | 1 | Local dump/compression/checksum working copy; durable output uploaded by configured disk | `File::deleteDirectory($directory);` |
| `app/Features/Deployment/Services/DatabaseBackup.php:161` | 1 | Local dump/compression/checksum working copy; durable output uploaded by configured disk | `$input = fopen($source, 'rb');` |
| `app/Features/Deployment/Services/DatabaseBackup.php:194` | 1 | Local dump/compression/checksum working copy; durable output uploaded by configured disk | `if (File::delete([$archive, $archive.'.json'])) {` |
| `app/Features/Studios/Actions/SaveStudio.php:75` | 2 | Durable object read/write/delivery via disk and logical key | `$studio->logo_path = $attributes['logo']->storeAs(` |
| `app/Features/Concerts/Controllers/PublicConcertController.php:144` | 2 | Durable object read/write/delivery via disk and logical key | `return response()->file(Storage::disk($source->disk)->path($source->key), [` |
| `app/Features/Concerts/Controllers/PublicConcertController.php:172` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless(Storage::disk($asset->storage_disk)->exists($asset->storage_key), 404);` |
| `app/Features/Concerts/Controllers/PublicConcertController.php:174` | 2 | Durable object read/write/delivery via disk and logical key | `return response()->download(Storage::disk($asset->storage_disk)->path($asset->storage_key), $filenames->for($concert, $asset), ['Cache-Control' => 'private, no-store']);` |
| `app/Features/Deployment/Services/ProductionDependencyCheck.php:86` | 3 | Dependency probe/signing runtime; S3 checks read-only | `$disk = Storage::disk($diskName);` |
| `app/Features/Deployment/Services/ProductionDependencyCheck.php:104` | 3 | Dependency probe/signing runtime; S3 checks read-only | `Storage::disk($diskName)->directories('deployment-health-probe');` |
| `app/Features/Deployment/Services/ProductionDependencyCheck.php:105` | 3 | Dependency probe/signing runtime; S3 checks read-only | `Storage::disk($diskName)->exists('deployment-health/read-access-probe');` |
| `app/Features/Deployment/Services/ProductionDependencyCheck.php:146` | 3 | Dependency probe/signing runtime; S3 checks read-only | `? (file_get_contents($path) ?: null)` |
| `app/Features/Tracking/Services/ConcertEditingDownloads.php:37` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk($asset['disk']);` |
| `app/Features/Crew/Actions/SaveCrewProfile.php:56` | 2 | Durable object read/write/delivery via disk and logical key | `$crewProfile->profile_photo_path = $data['profile_photo']->store(` |
| `app/Features/Notifications/Actions/CreateShiftArrivalReminders.php:20` | 3 | Date/value-object copy; no filesystem operation | `$arrivalMinute->copy()->endOfMinute(),` |
| `app/Features/Studios/Actions/StoreStudioEventFiles.php:30` | 2 | Durable object read/write/delivery via disk and logical key | `$this->store($event, $user, $kind, $file, $replaceUuid);` |
| `app/Features/Studios/Actions/StoreStudioEventFiles.php:36` | 2 | Durable object read/write/delivery via disk and logical key | `$path = $this->storage->store($file, 'studio-event-files/'.$event->uuid.'/'.$kind);` |
| `app/Features/Tracking/Services/ConcertEventGroups.php:36` | 3 | Date/value-object copy; no filesystem operation | `$end = $item->event_date->copy()->addDays(self::WINDOW_DAYS)->endOfDay();` |
| `app/Features/Tracking/Services/ConcertEventGroups.php:57` | 3 | Date/value-object copy; no filesystem operation | `return $this->firstEventDate($event)?->copy()->subDays(10);` |
| `app/Features/Tracking/Services/ConcertEventGroups.php:67` | 3 | Date/value-object copy; no filesystem operation | `return $this->lastEventDate($event)?->copy()->addDay()->startOfDay();` |
| `app/Features/Tracking/Services/ConcertEventGroups.php:84` | 3 | Date/value-object copy; no filesystem operation | `return $this->firstConcertDate($event)?->copy()->subDays($daysBefore);` |
| `app/Features/Customers/Services/CustomerAccountMediaPreview.php:21` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless(Storage::disk($asset->storage_disk)->exists($asset->storage_key), 404);` |
| `app/Features/Customers/Services/CustomerAccountMediaPreview.php:23` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($asset->storage_disk)->response(` |
| `app/Features/Deployment/Actions/MigratePublicUploads.php:22` | 2 | Durable object read/write/delivery via disk and logical key | `$source = Storage::disk($sourceDisk);` |
| `app/Features/Deployment/Actions/MigratePublicUploads.php:23` | 2 | Durable object read/write/delivery via disk and logical key | `$target = Storage::disk($targetDisk);` |
| `app/Features/Customers/Services/GuestCompetitionCart.php:202` | 3 | Date/value-object copy; no filesystem operation | `if ($event->event_date?->copy()->addYear()->isPast()) {` |
| `app/Features/Orders/Controllers/AdminOrderController.php:40` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($disk && $key && Storage::disk($disk)->exists($key), 404);` |
| `app/Features/Orders/Controllers/AdminOrderController.php:42` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($disk)->response($key, $asset->original_filename,` |
| `app/Features/Customers/Services/CompetitionOrderCatalogue.php:32` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($file->storage_disk && Storage::disk($file->storage_disk)->exists($file->storage_key), 409,` |
| `app/Features/Orders/Services/PrepareCustomerOrder.php:116` | 2 | Durable object read/write/delivery via disk and logical key | `return $this->store($user, 'account_cart', 'selected-events', $quote, $components, [` |
| `app/Features/Orders/Services/PrepareCustomerOrder.php:169` | 2 | Durable object read/write/delivery via disk and logical key | `return $this->store($user, 'competition', $event->uuid, $quote, $components,` |
| `app/Features/Orders/Services/PrepareCustomerOrder.php:196` | 2 | Durable object read/write/delivery via disk and logical key | `return $this->store($user, 'concert', $studio->uuid, $quote, $components,` |
| `app/Features/Orders/Services/PrepareCustomerOrder.php:268` | 3 | Date/value-object copy; no filesystem operation | `if ($event->event_date?->copy()->addYear()->isPast()) {` |
| `app/Features/Customers/Services/ConcertPhotoPreview.php:19` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless(Storage::disk($asset->storage_disk)->exists($asset->storage_key), 404);` |
| `app/Features/Customers/Services/ConcertPhotoPreview.php:31` | 2 | Durable object read/write/delivery via disk and logical key | `if (! Storage::disk($diskName)->exists($key)) {` |
| `app/Features/Customers/Services/ConcertPhotoPreview.php:57` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `$temp = tempnam(dirname($destination), '.preview-');` |
| `app/Features/Customers/Services/ConcertPhotoPreview.php:60` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `abort_unless(imagejpeg($preview, $temp, 88) && chmod($temp, 0600) && rename($temp, $destination), 503);` |
| `app/Features/Customers/Services/ConcertPhotoPreview.php:64` | 1 | Scratch processing or incoming UploadedFile; durable publication uses configured disk | `unlink($temp);` |
| `app/Features/Customers/Actions/PruneCustomerMediaArchives.php:14` | 2 | Durable object read/write/delivery via disk and logical key | `Storage::disk($archive->storage_disk)->delete($archive->storage_key);` |
| `app/Features/Customers/Services/CustomerPrivacyData.php:70` | 2 | Durable object read/write/delivery via disk and logical key | `Storage::disk(data_get($message->attachment, 'disk', 'local'))->delete($path);` |
| `app/Features/Customers/Services/CustomerConversations.php:95` | 2 | Durable object read/write/delivery via disk and logical key | `$path = $file->store('customer-messages/'.$message->uuid, $disk);` |
| `app/Features/Customers/Services/CustomerConversations.php:103` | 2 | Durable object read/write/delivery via disk and logical key | `abort_unless($message->attachment && Storage::disk($message->attachment['disk'] ?? 'local')->exists($message->attachment['path']), 404);` |
| `app/Features/Customers/Services/CustomerConversations.php:105` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($message->attachment['disk'] ?? 'local')->download($message->attachment['path'], $message->attachment['name'], ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);` |
| `app/Features/Customers/Services/CustomerMediaArchives.php:15` | 2 | Durable object read/write/delivery via disk and logical key | `use ZipArchive;` |
| `app/Features/Customers/Services/CustomerMediaArchives.php:34` | 2 | Durable object read/write/delivery via disk and logical key | `$zip = new ZipArchive;` |
| `app/Features/Customers/Services/CustomerMediaArchives.php:35` | 2 | Durable object read/write/delivery via disk and logical key | `if ($zip->open($zipPath, ZipArchive::CREATE &#124; ZipArchive::OVERWRITE) !== true) {` |
| `app/Features/Customers/Services/CustomerMediaArchives.php:66` | 2 | Durable object read/write/delivery via disk and logical key | `'archive_bytes' => Storage::disk($disk)->size($key),` |
| `app/Features/Customers/Services/CustomerMediaArchives.php:113` | 2 | Durable object read/write/delivery via disk and logical key | `return $archive && Storage::disk($archive->storage_disk)->exists($archive->storage_key) ? $archive : null;` |
| `app/Features/Timesheets/Controllers/AdminTimesheetController.php:66` | 1 | CSV response stream, no persisted server file | `$output = fopen('php://output', 'w');` |
| `app/Features/Customers/Services/CustomerConcertGallery.php:83` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk(config('durable-storage.disks.derivatives'))->response($key, $asset->uuid.'-'.$size.'.jpg', [` |
| `app/Features/Customers/Services/CustomerConcertGallery.php:123` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk(config('durable-storage.disks.derivatives'))->response($key, $group->uuid.'-cover.jpg', [` |
| `app/Features/Customers/Services/CustomerCompetitionCart.php:266` | 3 | Date/value-object copy; no filesystem operation | `if ($event->event_date?->copy()->addYear()->isPast()) {` |
| `app/Features/Customers/Services/StudioCommunicationHistory.php:204` | 2 | Durable object read/write/delivery via disk and logical key | `$key = $file->store('studio-communications/'.$message->studio_id.'/'.$message->uuid, $disk);` |
| `app/Features/Customers/Services/StudioCommunicationHistory.php:323` | 3 | Date/value-object copy; no filesystem operation | `$portraitRequired ? $this->hubTask('portrait_requirements', 'Confirm portrait shoot requirements', $portraitRequirementsComplete, $concertDate?->copy()->subDay(),` |
| `app/Features/Customers/Services/StudioCommunicationHistory.php:331` | 3 | Date/value-object copy; no filesystem operation | `$videoRequired ? $this->hubTask('video', 'Upload videos and slideshows', $videos->isNotEmpty(), $concertDate?->copy()->addDays(2),` |
| `app/Features/Customers/Services/StudioCommunicationHistory.php:374` | 3 | Date/value-object copy; no filesystem operation | `'upcomingCount' => $eventCards->filter(fn (array $card): bool => $card['event']->event_date?->copy()->endOfDay()->isFuture() ?? false)->count(),` |
| `app/Features/Customers/Services/StudioCommunicationHistory.php:417` | 3 | Date/value-object copy; no filesystem operation | `'overdue' => ! $complete && $dueDate?->copy()->endOfDay()->isPast(),` |
| `app/Features/Tracking/Actions/SaveConcertTrackerTaskFields.php:53` | 3 | Date/value-object copy; no filesystem operation | `$due = $fields['due_date_override'] ?? $invoice->sent_at->copy()->addDays(14)->toDateString();` |
| `app/Features/Tracking/Actions/SetSeatsFamiliesDeadline.php:23` | 3 | Date/value-object copy; no filesystem operation | `$task->update(['due_date_override' => $delivery->sent_at->copy()->addDays(10)->toDateString()]);` |
| `app/Features/Customers/Controllers/CustomerStudioCommunicationController.php:67` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($attachment->disk)->download($attachment->storage_key, $attachment->original_name, ['Cache-Control' => 'private, no-store']);` |
| `app/Features/Customers/Controllers/CustomerMediaLibraryController.php:53` | 2 | Durable object read/write/delivery via disk and logical key | `$disk = Storage::disk($media->thumbnail_storage_disk);` |
| `app/Features/Customers/Controllers/CustomerMediaLibraryController.php:86` | 2 | Durable object read/write/delivery via disk and logical key | `return Storage::disk($archive->storage_disk)->download($archive->storage_key, $archive->filename, [` |
