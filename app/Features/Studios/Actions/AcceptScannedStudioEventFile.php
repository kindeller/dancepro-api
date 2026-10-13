<?php

namespace App\Features\Studios\Actions;

use App\Features\Programmes\Actions\PrepareProgramme;
use App\Features\Programmes\Actions\ReplaceProgrammeSource;
use App\Features\Programmes\Models\Programme;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\StudioEventFile;
use App\Features\Tracking\Models\ConcertTrackerAlert;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Models\User;
use App\Shared\Uploads\Models\DirectUpload;
use App\Shared\Uploads\Services\S3UploadedFile;
use Illuminate\Support\Facades\DB;

class AcceptScannedStudioEventFile
{
    public function execute(DirectUpload $upload): void
    {
        DB::transaction(function () use ($upload): void {
            $file = StudioEventFile::whereKey($upload->studio_event_file_id)->lockForUpdate()->firstOrFail();
            if ($file->is_current || in_array($file->status, ['superseded', 'replacement_conflict', 'withdrawn'], true)) {
                return;
            }
            abort_unless($file->isAvailable(), 409);
            $event = SchedulingEvent::whereKey($file->scheduling_event_id)->lockForUpdate()->firstOrFail();
            abort_if($event->cancelled_at, 409, 'The event was cancelled while the file was processing.');
            $user = User::findOrFail($upload->user_id);
            if ($upload->replace_uuid) {
                $previous = $event->studioFiles()->where('uuid', $upload->replace_uuid)->where('kind', $file->kind)->lockForUpdate()->first();
                if (! $previous?->is_current) {
                    $file->update(['status' => 'replacement_conflict', 'scan_error' => 'The previous file was already replaced. Upload again against the current version.']);

                    return;
                }
                $previous->update(['is_current' => false, 'status' => 'superseded']);
            }
            if ($file->kind === 'programme') {
                // Submission order wins, even if a slower earlier scan finishes later.
                if ($event->studioFiles()->where('kind', 'programme')->where('is_current', true)->where('id', '>', $file->id)->exists()) {
                    $file->update(['status' => 'superseded']);

                    return;
                }
                $event->studioFiles()->where('kind', 'programme')->where('is_current', true)->update(['is_current' => false, 'status' => 'superseded']);
                $event->update(['programme_path' => $file->storage_key]);
                $event->concertBookingItem?->update(['programme_path' => $file->storage_key, 'programme_name' => $file->original_name, 'programme_mime' => $file->mime_type, 'programme_size' => $file->size_bytes]);
            } else {
                ConcertTrackerTask::updateOrCreate(['scope_type' => 'event', 'scope_id' => $event->id, 'task_key' => 'slideshow_received'], ['status' => 'in_progress', 'completed_by_user_id' => null, 'completed_at' => null]);
            }
            $pdf = $file->mime_type === 'application/pdf';
            $file->update(['is_current' => true, 'status' => $file->kind === 'programme' && (! $pdf || $file->size_bytes > 100 * 1024 * 1024) ? 'needs_conversion' : 'received']);
            if ($file->kind === 'programme' && $pdf && $file->size_bytes <= 100 * 1024 * 1024) {
                // Pass a verified S3 file rather than downloading it into PHP's upload directory.
                $source = new S3UploadedFile($upload);
                $programme = Programme::where('scheduling_event_id', $event->id)->first();
                $programme ? app(ReplaceProgrammeSource::class)->execute($programme, $user, $programme->draft_version, $source)
                    : app(PrepareProgramme::class)->execute($event, $user, $source);
            }
            foreach (User::where('is_admin', true)->where('is_active', true)->get() as $admin) {
                ConcertTrackerAlert::firstOrCreate(['user_id' => $admin->id, 'dedupe_key' => 'studio_file_received:'.$file->uuid], [
                    'scheduling_event_id' => $event->id, 'type' => 'studio_file_received', 'title' => $file->kind === 'programme' ? 'Studio programme received' : 'Studio video received',
                    'body' => $event->name.' submitted '.$file->original_name.'.', 'url' => route('admin.scheduling-events.show', $event),
                ]);
            }
        });
    }
}
