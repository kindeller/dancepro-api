<?php

namespace App\Features\Programmes\Services;

use App\Features\Media\Services\MediaWatermarks;
use App\Features\Programmes\Models\PreparedPhotoPackage;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PreparedPhotoVariants
{
    public function __construct(private readonly PhotoUploadContext $context, private readonly PhotoProcessingProfiles $profiles, private readonly VerifyPhotoBytes $bytes) {}

    public function reserve(SchedulingEvent $event, ProgrammePhotoFile $file, User $user, array $input): array
    {
        return DB::transaction(function () use ($event, $file, $user, $input): array {
            $this->context->validate($event, $file, $user);
            $file = ProgrammePhotoFile::whereKey($file->id)->lockForUpdate()->firstOrFail();
            $profile = $this->profiles->describe($event, $file);
            abort_unless(hash_equals($profile['profile'], $input['profile']), 409, 'Photo settings changed. Refresh the processing profile and prepare again.');
            abort_unless(hash_equals($file->sha256, $input['original_sha256']) && $file->byte_count === $input['original_byte_count'], 409, 'The package belongs to a different original.');
            $variants = collect($input['variants'])->keyBy('kind');
            abort_unless($variants->has('preview') && $variants->has('thumbnail'), 422, 'Preview and thumbnail are required.');
            abort_if($variants->has('cover') && (! $profile['can_prepare_cover'] || (! $file->is_top_pic && ! $profile['required_cover'])), 422, 'Only P1 Top Pics prepare initial covers.');
            foreach ($variants as $kind => $variant) {
                $edge = $kind === 'preview' ? 1600 : ($kind === 'thumbnail' ? 480 : 600);
                abort_if(max($variant['width'], $variant['height']) > $edge, 422, 'A derivative exceeds the approved dimensions.');
                abort_if($kind === 'cover' && abs($variant['width'] / $variant['height'] - 1.5) > 0.03, 422, 'Gallery covers must use the approved 3:2 crop.');
            }
            $package = PreparedPhotoPackage::firstOrCreate([
                'programme_photo_file_id' => $file->id, 'profile' => $input['profile'],
            ], ['original_sha256' => $file->sha256, 'cover_fingerprint' => app(MediaWatermarks::class)->galleryCover()['fingerprint'], 'variants' => $input['variants']]);
            foreach ($package->variants as $variant) {
                $expected = $variants[$variant['kind']] ?? null;
                abort_unless($expected && collect($variant)->only(['kind', 'byte_count', 'sha256', 'width', 'height'])->sortKeys()->all() === collect($expected)->sortKeys()->all(), 409,
                    'A prepared package already exists with different bytes. Existing versions were kept.');
            }
            abort_unless(count($package->variants) === $variants->count(), 409, 'A package cannot change its required variants.');

            return $this->receipt($file, $package);
        });
    }

    public function receive(SchedulingEvent $event, ProgrammePhotoFile $file, User $user, string $kind, mixed $input): array
    {
        $this->context->validate($event, $file, $user);
        $profile = $this->profiles->describe($event, $file);
        $package = PreparedPhotoPackage::where('programme_photo_file_id', $file->id)->where('profile', $profile['profile'])->firstOrFail();
        $variant = collect($package->variants)->firstWhere('kind', $kind);
        abort_unless($variant, 404);
        $expected = new ProgrammePhotoFile(['sha256' => $variant['sha256'], 'byte_count' => $variant['byte_count']]);
        $temp = $this->bytes->copyAndVerify($input, $expected);
        try {
            $info = getimagesize(stream_get_meta_data($temp)['uri']);
            abort_unless($info[0] === $variant['width'] && $info[1] === $variant['height'], 422, 'Derivative dimensions do not match.');

            return DB::transaction(function () use ($event, $file, $user, $package, $profile, $kind, $temp): array {
                $this->context->validate($event, $file, $user);
                abort_unless(hash_equals($profile['profile'], $this->profiles->describe($event, $file)['profile']), 409, 'Photo settings changed during upload.');
                $package = PreparedPhotoPackage::whereKey($package->id)->lockForUpdate()->firstOrFail();
                $variants = $package->variants;
                foreach ($variants as &$variant) {
                    if ($variant['kind'] !== $kind) {
                        continue;
                    }
                    $key = 'prepared-photo-variants/'.$package->uuid.'/'.$kind.'.jpg';
                    if (! isset($variant['verified_at']) || ! Storage::disk(config('durable-storage.disks.derivatives'))->exists($key)) {
                        rewind($temp);
                        abort_unless(Storage::disk(config('durable-storage.disks.derivatives'))->put($key, $temp), 503, 'Unable to store the prepared derivative.');
                    }
                    $stored = Storage::disk(config('durable-storage.disks.derivatives'))->readStream($key);
                    abort_unless(is_resource($stored), 503, 'Stored derivative is missing.');
                    try {
                        $hash = hash_init('sha256');
                        $count = hash_update_stream($hash, $stored);
                        abort_unless($count === $variant['byte_count'] && hash_equals($variant['sha256'], hash_final($hash)), 503, 'Stored derivative verification failed.');
                    } finally {
                        fclose($stored);
                    }
                    $variant['storage_key'] = $key;
                    $variant['verified_at'] ??= now()->toIso8601String();
                }
                unset($variant);
                $complete = collect($variants)->every(fn ($variant) => isset($variant['verified_at']));
                $package->update(['variants' => $variants, 'verified_at' => $complete ? ($package->verified_at ?? now()) : null]);

                return $this->receipt($file, $package);
            });
        } finally {
            fclose($temp);
        }
    }

    public function assertReady(SchedulingEvent $event, ProgrammePhotoFile $file, string $original): void
    {
        $packages = PreparedPhotoPackage::where('programme_photo_file_id', $file->id)->get();
        if ($packages->isEmpty()) {
            return; // Legacy uploader remains supported with server generation.
        }
        $profile = $this->profiles->describe($event, $file);
        $package = $packages->firstWhere('profile', $profile['profile']);
        abort_unless($package && $package->verified_at, 409, 'All current photo derivatives must verify before the original is accepted.');
        $info = getimagesize($original);
        $exif = function_exists('exif_read_data') ? @exif_read_data($original, 'IFD0') : false;
        [$width, $height] = in_array((int) ($exif['Orientation'] ?? 1), [5, 6, 7, 8], true)
            ? [$info[1], $info[0]] : [$info[0], $info[1]];
        foreach ($package->variants as $variant) {
            $edge = $variant['kind'] === 'preview' ? 1600 : ($variant['kind'] === 'thumbnail' ? 480 : 600);
            $scale = min(1, $edge / max($width, $height));
            $expectedWidth = max(1, (int) round($width * $scale));
            $expectedHeight = max(1, (int) round($height * $scale));
            if ($variant['kind'] === 'cover') {
                $expectedWidth = min($expectedWidth, (int) floor($expectedHeight * 1.5));
                $expectedHeight = min($expectedHeight, (int) floor($expectedWidth / 1.5));
            }
            // ImageIO and GD rounding may differ by a pixel, never by an alternate ratio/size.
            abort_unless(abs($variant['width'] - $expectedWidth) <= 1 && abs($variant['height'] - $expectedHeight) <= 1, 422,
                'Prepared dimensions do not match the original and approved profile.');
            abort_unless(Storage::disk(config('durable-storage.disks.derivatives'))->exists($variant['storage_key']), 409, 'A verified derivative is missing. Retry its upload.');
        }
    }

    /** Current fingerprints select uploaded derivatives; changed settings use the existing renderer. */
    public function key(string $digest, array $watermark, string $kind): ?string
    {
        if (! Schema::hasTable('prepared_photo_packages')) {
            return null;
        }
        $query = PreparedPhotoPackage::where('original_sha256', $digest)->whereNotNull('verified_at');
        $packages = ($kind === 'cover' ? $query->where('cover_fingerprint', $watermark['fingerprint'])
            : $query->where('profile', $this->profiles->version($watermark)))->get();
        foreach ($packages as $package) {
            $variant = collect($package->variants)->firstWhere('kind', $kind);
            if (isset($variant['verified_at'], $variant['storage_key']) && Storage::disk(config('durable-storage.disks.derivatives'))->exists($variant['storage_key'])) {
                return $variant['storage_key'];
            }
        }

        return null;
    }

    public function currentReceipt(SchedulingEvent $event, ProgrammePhotoFile $file): ?array
    {
        $packages = PreparedPhotoPackage::where('programme_photo_file_id', $file->id)->whereNotNull('verified_at')->get();
        if ($packages->isEmpty()) {
            return null;
        }
        $package = $packages->firstWhere('profile', $this->profiles->version($this->profiles->watermark($event, $file)));

        return $package ? $this->receipt($file, $package) : null;
    }

    public function receipt(ProgrammePhotoFile $file, PreparedPhotoPackage $package): array
    {
        $complete = $package->verified_at && collect($package->variants)->every(fn ($variant) => isset($variant['verified_at'], $variant['storage_key'])
            && Storage::disk(config('durable-storage.disks.derivatives'))->exists($variant['storage_key']));

        return ['schema_version' => 1, 'file_uuid' => $file->uuid, 'profile' => $package->profile,
            'original_sha256' => $file->sha256, 'original_byte_count' => $file->byte_count,
            'status' => $complete ? 'verified' : 'awaiting_variants',
            'variants' => collect($package->variants)->map(fn ($variant) => collect($variant)
                ->only(['kind', 'sha256', 'byte_count', 'width', 'height'])->all()
                + ['status' => isset($variant['verified_at'], $variant['storage_key']) && Storage::disk(config('durable-storage.disks.derivatives'))->exists($variant['storage_key']) ? 'verified' : 'reserved'])->values()->all()];
    }
}
