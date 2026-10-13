<?php

namespace App\Features\Studios\Actions;

use App\Features\Studios\Models\StudioEventFile;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Models\User;
use App\Shared\Uploads\Models\DirectUpload;
use Illuminate\Support\Facades\DB;

class ReviewStudioEventFile
{
    public function execute(StudioEventFile $file, User $user, array $input): void
    {
        DB::transaction(function () use ($file, $user, $input): void {
            $file = StudioEventFile::whereKey($file->id)->lockForUpdate()->firstOrFail();
            if ($input['status'] === 'withdrawn') {
                abort_unless(! $file->is_current && in_array($file->status, ['processing_error', 'scan_blocked', 'rejected', 'upload_expired', 'replacement_conflict'], true), 409, 'Only failed or expired submissions can be withdrawn.');
                $file->update($input + ['reviewed_by_user_id' => $user->id, 'reviewed_at' => now()]);
                DirectUpload::where('studio_event_file_id', $file->id)->update(['status' => 'cancelled']);

                return;
            }
            abort_unless($file->is_current && $file->isAvailable(), 409, 'Only current files that completed processing can be reviewed.');
            $file->update($input + ['reviewed_by_user_id' => $user->id, 'reviewed_at' => now()]);
            if ($file->kind === 'studio_video') {
                $pending = StudioEventFile::where('scheduling_event_id', $file->scheduling_event_id)->where('kind', 'studio_video')
                    ->where(fn ($query) => $query->where('is_current', true)->orWhere(fn ($query) => $query->where('upload_status', 'complete')->whereNotIn('status', ['superseded', 'replacement_conflict', 'withdrawn'])))
                    ->where('status', '!=', 'approved')->exists();
                if (! $pending) {
                    ConcertTrackerTask::updateOrCreate(['scope_type' => 'event', 'scope_id' => $file->scheduling_event_id, 'task_key' => 'slideshow_received'],
                        ['status' => 'complete', 'completed_by_user_id' => $user->id, 'completed_at' => now()]);
                }
            }
        });
    }
}
