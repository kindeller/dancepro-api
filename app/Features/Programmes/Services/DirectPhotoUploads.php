<?php

namespace App\Features\Programmes\Services;

use App\Features\Media\Services\S3MediaStorage;
use App\Features\Programmes\Actions\ReceiveProgrammePhoto;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Programmes\Models\ProgrammePhotoGallery;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class DirectPhotoUploads
{
    public function __construct(private readonly PhotoUploadContext $context, private readonly S3MediaStorage $transport, private readonly ReceiveProgrammePhoto $receive) {}

    public function start(SchedulingEvent $event, ProgrammePhotoFile $file, User $user): array
    {
        $context = $this->context->validate($event, $file, $user);
        if ($file->status === 'verified') {
            $gallery = ProgrammePhotoGallery::findOrFail($file->programme_photo_gallery_id);

            return ['enabled' => true, 'receipt' => [
                'uuid' => $file->uuid, 'photo_uuid' => $file->client_photo_uuid, 'event_uuid' => $event->uuid,
                'plan_uuid' => $context['plan_uuid'], 'gallery_uuid' => $gallery->uuid, 'item_uuid' => $context['item_uuid'],
                'contribution_uuid' => $context['contribution_uuid'], 'sha256' => $file->sha256, 'byte_count' => $file->byte_count,
                'status' => 'verified', 'visibility' => 'private',
                'photo_package' => app(PreparedPhotoVariants::class)->currentReceipt($event, $file),
            ]];
        }
        if (! config('uploads.direct_enabled')) {
            return ['enabled' => false];
        }
        $disk = (string) config('durable-storage.disks.originals');
        abort_unless(config("filesystems.disks.{$disk}.driver") === 's3' || app()->environment(['local', 'testing']), 503, 'Photo uploads require private S3.');
        $key = 'photo-upload-staging/'.$event->uuid.'/'.$file->uuid.'/'.Str::uuid().'.jpg';
        $expires = now()->addMinutes(15);
        $signed = $this->transport->presignPut($disk, $key, 'image/jpeg', base64_encode(hex2bin($file->sha256)), $expires);
        $file->update(['direct_upload_disk' => $disk, 'direct_upload_key' => $key, 'direct_upload_expires_at' => $expires, 'direct_upload_status' => 'uploading', 'direct_upload_error' => null]);

        return ['enabled' => true, 'url' => $signed['url'], 'headers' => $signed['headers'], 'expires_at' => $expires->toIso8601String()];
    }

    public function complete(SchedulingEvent $event, ProgrammePhotoFile $file, User $user): array
    {
        $this->context->validate($event, $file, $user);
        abort_unless($file->direct_upload_disk && $file->direct_upload_key, 409, 'Start this photo upload first.');
        $head = $this->transport->head($file->direct_upload_disk, $file->direct_upload_key);
        abort_unless($head && $head['size'] === $file->byte_count
            && hash_equals(base64_encode(hex2bin($file->sha256)), $head['checksum_sha256'] ?? ''), 422, 'S3 did not confirm the reserved photo checksum and size.');
        $file->update(['direct_upload_status' => 'verifying', 'direct_upload_error' => null]);
        $stream = Storage::disk($file->direct_upload_disk)->readStream($file->direct_upload_key);
        abort_unless(is_resource($stream), 503, 'Unable to read the uploaded photo.');
        try {
            // Reuse JPEG decoding, assignment/revision checks, checksum verification and gallery tracking.
            // The retained original is a separate key; a still-valid staging PUT cannot overwrite it.
            $receipt = $this->receive->execute($event, $file, $user, $stream);
            $file->update(['direct_upload_status' => 'verified', 'direct_upload_error' => null]);

            return $receipt;
        } catch (Throwable $exception) {
            $file->update(['direct_upload_status' => 'error', 'direct_upload_error' => 'Photo verification failed. Retry from the original file.']);
            throw $exception;
        } finally {
            fclose($stream);
        }
    }
}
