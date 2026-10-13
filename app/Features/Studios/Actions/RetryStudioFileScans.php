<?php

namespace App\Features\Studios\Actions;

use App\Features\Studios\Jobs\ScanStudioEventFile;
use App\Shared\Uploads\Models\DirectUpload;

class RetryStudioFileScans
{
    public function execute(bool $includeFailed = false): int
    {
        DirectUpload::where('status', 'uploading')->where('expires_at', '<=', now())->get()->each(function (DirectUpload $upload): void {
            $upload->update(['status' => 'expired']);
            $upload->studioFile?->update(['upload_status' => 'expired', 'status' => 'upload_expired', 'scan_error' => 'The upload was not completed before its session expired. Select the file and upload again.']);
        });
        $count = 0;
        DirectUpload::where('purpose', 'studio')->where('status', 'complete')
            ->whereHas('studioFile', fn ($query) => $query->whereIn('scan_status', $includeFailed ? ['pending', 'scanning', 'failed', 'limited'] : ['pending', 'scanning'])
                ->where('updated_at', '<', now()->subMinutes(20)))
            ->limit(100)->get()->each(function (DirectUpload $upload) use (&$count): void {
                $upload->studioFile->update(['scan_status' => 'pending', 'status' => 'scan_pending', 'scan_error' => null]);
                ScanStudioEventFile::dispatch($upload->id);
                $count++;
            });

        return $count;
    }
}
