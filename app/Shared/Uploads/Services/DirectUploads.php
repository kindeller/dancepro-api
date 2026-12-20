<?php

namespace App\Shared\Uploads\Services;

use App\Features\Customers\Services\StudioCommunicationHistory;
use App\Features\Media\Services\S3MediaStorage;
use App\Features\Operations\Services\GuardDuty\GuardDutyScanner;
use App\Features\Operations\Services\GuardDuty\ScanPlan;
use App\Features\Operations\Services\MalwareDetected;
use App\Features\Operations\Services\OperationsFileStorage;
use App\Features\Operations\Services\UploadMalwareScanner;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Jobs\ScanStudioEventFile;
use App\Features\Studios\Models\StudioEventFile;
use App\Models\User;
use App\Shared\Uploads\Models\DirectUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DirectUploads
{
    public const PART_SIZE = 32 * 1024 * 1024;

    public function __construct(private readonly S3MediaStorage $transport, private readonly OperationsFileStorage $files, private readonly StudioCommunicationHistory $history) {}

    public function start(User $user, array $input): DirectUpload
    {
        abort_unless(config('uploads.direct_enabled'), 503, 'Direct uploads have not been configured.');
        abort_if(DirectUpload::where('user_id', $user->id)->where('status', 'uploading')->where('expires_at', '>', now())->count() >= 20, 429, 'Too many unfinished uploads. Wait for them to expire before starting more.');
        $event = null;
        if ($input['purpose'] === 'studio') {
            $event = SchedulingEvent::with('studio')->where('uuid', $input['event_uuid'])->firstOrFail();
            $this->authorizeEvent($user, $event);
            if (! empty($input['replace_uuid'])) {
                abort_unless($user->canAccessAdmin() && $event->studioFiles()->where('uuid', $input['replace_uuid'])->where('kind', $input['kind'])->where('is_current', true)->exists(), 403);
            }
        } else {
            abort_unless($input['purpose'] === 'customer' ? $user->canAccessCustomer() : ($user->canAccessAdmin() || $user->canAccessCrew()), 403);
            $target = Request::create($input['target_path'], $input['target_method']);
            abort_if(str_contains($input['target_path'], '?') || str_starts_with($input['target_path'], '//'), 422);
            $route = Route::getRoutes()->match($target);
            if ($input['purpose'] === 'customer') {
                abort_unless(in_array($route->getName(), ['customer.messages.store', 'customer.messages.reply', 'customer.studio-communications.store'], true)
                    && $input['field'] === 'attachment' && $input['size_bytes'] <= 10 * 1024 * 1024, 422, 'Choose a customer message attachment no larger than 10 MiB.');
            } else {
                abort_unless(str_starts_with($route->getName() ?? '', 'admin.') || str_starts_with($route->getName() ?? '', 'crew.'), 422, 'Choose an internal application form.');
            }
            // Studio materials have their own asynchronous flow, even when submitted by staff.
            abort_if($route->getName() === 'admin.concert-booking-events.files', 422, 'Use the studio submission transport for this form.');
        }
        $input['original_name'] = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $input['original_name']))) ?? '') ?: 'Upload';
        $disk = $this->files->diskName();
        abort_unless(config("filesystems.disks.{$disk}.driver") === 's3' || app()->environment(['local', 'testing']), 503, 'Direct uploads require private S3 storage.');
        $uuid = (string) Str::uuid();
        $key = $event
            ? 'studio-event-files/'.$event->uuid.'/'.$input['kind'].'/'.$uuid.'/source'
            : 'direct-uploads/'.$uuid.'/source';
        if (config('guardduty.enabled')) {
            app(ScanPlan::class);
            $key = 'incoming/'.$key;
        }
        $started = $this->transport->startMultipart($disk, $key, $input['content_type'], basename($input['original_name']));

        return DB::transaction(function () use ($user, $input, $event, $disk, $key, $started, $uuid): DirectUpload {
            $file = $event ? StudioEventFile::create([
                'scheduling_event_id' => $event->id, 'kind' => $input['kind'], 'status' => 'uploading', 'is_current' => false,
                'upload_status' => 'uploading', 'scan_status' => 'pending', 'disk' => $disk, 'storage_key' => Str::after($key, 'incoming/'),
                'original_name' => basename($input['original_name']), 'mime_type' => $input['content_type'],
                'size_bytes' => $input['size_bytes'], 'uploaded_by_user_id' => $user->id,
            ]) : null;

            return DirectUpload::create([
                'uuid' => $uuid, 'user_id' => $user->id, 'purpose' => $input['purpose'], 'studio_event_file_id' => $file?->id,
                'replace_uuid' => $input['replace_uuid'] ?? null, 'target_path' => $input['target_path'] ?? null,
                'target_method' => $input['target_method'] ?? null, 'field' => $input['field'] ?? null,
                'original_name' => basename($input['original_name']), 'content_type' => $input['content_type'],
                'size_bytes' => $input['size_bytes'], 'checksum' => $input['checksum'], 'disk' => $disk,
                'storage_key' => $key, 'provider_upload_id' => $started['upload_id'], 'status' => 'uploading', 'expires_at' => now()->addDay(),
            ]);
        });
    }

    public function authorize(User $user, DirectUpload $upload): void
    {
        abort_unless($upload->user_id === $user->id, 403);
        if ($upload->purpose === 'studio') {
            $this->authorizeEvent($user, $upload->studioFile->event);
        } else {
            abort_unless($upload->purpose === 'customer' ? $user->canAccessCustomer() : ($user->canAccessAdmin() || $user->canAccessCrew()), 403);
        }
    }

    public function parts(User $user, DirectUpload $upload, array $parts): array
    {
        $this->authorize($user, $upload);
        abort_unless($upload->status === 'uploading' && $upload->expires_at->isFuture(), 409, 'This upload has completed or expired.');
        $count = (int) ceil($upload->size_bytes / self::PART_SIZE);

        return array_map(function (array $part) use ($upload, $count): array {
            abort_if($part['part_number'] > $count, 422, 'Invalid part number.');
            $partSize = min(self::PART_SIZE, $upload->size_bytes - ($part['part_number'] - 1) * self::PART_SIZE);

            return ['part_number' => $part['part_number']] + $this->transport->presignPart($upload->disk, $upload->storage_key, $upload->provider_upload_id, $part['part_number'], $part['checksum_crc64nvme'], now()->addMinutes(15), $partSize);
        }, $parts);
    }

    public function complete(User $user, DirectUpload $upload, array $parts): DirectUpload
    {
        $this->authorize($user, $upload);
        $upload = DB::transaction(function () use ($upload, $parts): DirectUpload {
            $upload = DirectUpload::whereKey($upload->id)->lockForUpdate()->firstOrFail();
            if ($upload->status === 'complete') {
                return $upload;
            }
            abort_unless($upload->expires_at->isFuture(), 409, 'This upload has expired.');
            usort($parts, fn ($a, $b) => $a['part_number'] <=> $b['part_number']);
            abort_unless(array_column($parts, 'part_number') === range(1, (int) ceil($upload->size_bytes / self::PART_SIZE)), 422, 'Supply every upload part.');
            // Recover safely if S3 completed but the database transaction or response was lost.
            $head = $this->transport->head($upload->disk, $upload->storage_key);
            if ($head === null) {
                $this->transport->completeMultipart($upload->disk, $upload->storage_key, $upload->provider_upload_id, array_map(fn ($part) => [
                    'PartNumber' => $part['part_number'], 'ETag' => $part['etag'], 'ChecksumCRC64NVME' => $part['checksum_crc64nvme'],
                ], $parts), $upload->checksum, $upload->size_bytes);
                $head = $this->transport->head($upload->disk, $upload->storage_key);
            }
            if (! $head || $head['size'] !== $upload->size_bytes || ! hash_equals($upload->checksum, $head['checksum_crc64nvme'] ?? '')) {
                throw ValidationException::withMessages(['upload' => 'S3 did not confirm the expected file size and checksum.']);
            }
            $intake = str_starts_with($upload->storage_key, 'incoming/');
            abort_unless($intake === config('guardduty.enabled'), 409, 'The scanning configuration changed. Start a new upload.');
            if ($intake) {
                $version = $head['version_id'] ?? null;
                abort_unless(is_string($version) && filled($version) && $version !== 'null', 503, 'The upload could not be versioned.');
                $upload->guardduty_version = $version;
                if ($upload->purpose !== 'studio') {
                    try {
                        app(GuardDutyScanner::class)->release($upload);
                    } catch (MalwareDetected $exception) {
                        throw ValidationException::withMessages(['attachment' => $exception->getMessage()]);
                    }
                }
            } elseif ($upload->purpose === 'customer') {
                // Small message attachments stay within their existing 10 MiB cap.
                // Scan the private S3 source before issuing a reference to the message action.
                abort_unless(config('operations.malware_scan.enabled') || app()->environment(['local', 'testing']), 503, 'The upload security scanner is unavailable.');
                $stream = (new S3UploadedFile($upload))->readStream();
                try {
                    app(UploadMalwareScanner::class)->scanStream($stream, $upload->size_bytes);
                } catch (MalwareDetected $exception) {
                    throw ValidationException::withMessages(['attachment' => $exception->getMessage()]);
                } finally {
                    fclose($stream);
                }
            }
            $upload->update(['status' => 'complete', 'completed_at' => now()]);
            $upload->studioFile?->update(['status' => 'scan_pending', 'upload_status' => 'complete', 'uploaded_at' => now()]);

            return $upload;
        });
        if ($upload->studioFile && in_array($upload->studioFile->scan_status, ['pending', 'error'], true)) {
            ScanStudioEventFile::dispatch($upload->id)->afterCommit();
        }

        return $upload;
    }

    public function state(DirectUpload $upload): array
    {
        return ['uuid' => $upload->uuid, 'status' => $upload->status, 'part_size_bytes' => self::PART_SIZE,
            'expires_at' => $upload->expires_at->toIso8601String(), 'scan_status' => $upload->studioFile?->scan_status,
            'file_status' => $upload->studioFile?->status, 'error' => $upload->studioFile?->scan_error];
    }

    private function authorizeEvent(User $user, SchedulingEvent $event): void
    {
        abort_if($event->cancelled_at || ! $event->studio, 403);
        abort_unless($user->canAccessAdmin() ? $user->canManageScheduling() : ($user->canAccessCustomer() && $this->history->canView($user, $event->studio)), 403);
    }
}
