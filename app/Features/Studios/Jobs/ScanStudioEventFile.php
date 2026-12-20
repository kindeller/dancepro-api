<?php

namespace App\Features\Studios\Jobs;

use App\Features\Operations\Services\GuardDuty\GuardDutyScanner;
use App\Features\Operations\Services\MalwareDetected;
use App\Features\Operations\Services\ScanLimitExceeded;
use App\Features\Operations\Services\UploadMalwareScanner;
use App\Features\Studios\Actions\AcceptScannedStudioEventFile;
use App\Features\Studios\Models\StudioEventFile;
use App\Shared\Uploads\Models\DirectUpload;
use App\Shared\Uploads\Services\S3UploadedFile;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ScanStudioEventFile implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 900;

    public int $uniqueFor = 960;

    public function __construct(public readonly int $uploadId) {}

    public function uniqueId(): string
    {
        return 'studio-upload:'.$this->uploadId;
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('studio-upload:'.$this->uploadId))->releaseAfter(60)->expireAfter(960)];
    }

    public function handle(UploadMalwareScanner $scanner, AcceptScannedStudioEventFile $accept): void
    {
        $upload = DirectUpload::with('studioFile')->find($this->uploadId);
        if (! $upload || $upload->status !== 'complete' || ! $upload->studioFile || in_array($upload->studioFile->scan_status, ['infected', 'limited'], true)) {
            return;
        }
        $file = $upload->studioFile;
        try {
            if (! $file->isAvailable()) {
                if (! config('operations.malware_scan.enabled') && ! app()->environment(['local', 'testing'])) {
                    throw new RuntimeException('Studio security scanning is disabled. This file remains blocked.');
                }
                $scan = DB::transaction(function () use ($file, $upload): bool {
                    StudioEventFile::whereKey($file->id)->lockForUpdate()->firstOrFail();
                    if (DirectUpload::whereKey($upload->id)->value('status') !== 'complete') {
                        return false;
                    }
                    $file->refresh()->update(['scan_status' => 'scanning', 'status' => 'scanning', 'scan_error' => null]);

                    return true;
                });
                if (! $scan) {
                    return;
                }
                $source = new S3UploadedFile($upload);
                if (str_starts_with($upload->storage_key, 'incoming/')) {
                    app(GuardDutyScanner::class)->release($upload);
                } elseif (! $upload->guardduty_version) {
                    if (config('guardduty.enabled')) {
                        throw new RuntimeException('Resolve pre-cutover studio uploads before enabling GuardDuty.');
                    }
                    $stream = $source->readStream();
                    try {
                        $scanner->scanStream($stream, $file->size_bytes);
                    } finally {
                        fclose($stream);
                    }
                }
                $file->update(['scan_status' => config('operations.malware_scan.enabled') ? 'clean' : 'skipped', 'scanned_at' => now(), 'mime_type' => $source->getMimeType(), 'scan_error' => null]);
            }
            $accept->execute($upload);
        } catch (ScanLimitExceeded $exception) {
            $file->update(['scan_status' => 'limited', 'status' => 'scan_blocked', 'scan_error' => 'The scanner could not inspect the complete file within its limits. It remains blocked; contact DancePro.', 'scanned_at' => now()]);
        } catch (MalwareDetected $exception) {
            $file->update(['scan_status' => 'infected', 'status' => 'rejected', 'scan_error' => 'The file failed its security scan. Upload a safe replacement.', 'scanned_at' => now()]);
        } catch (Throwable $exception) {
            // Do not expose daemon addresses, AWS errors or internal paths to customers.
            $file->update(['scan_status' => $file->isAvailable() ? $file->scan_status : 'error', 'status' => 'processing_error', 'scan_error' => 'Processing did not complete. The file remains blocked; DancePro will retry or review it.']);
            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $upload = DirectUpload::find($this->uploadId);
        if ($upload?->status !== 'complete') {
            return;
        }
        $file = $upload->studioFile;
        if ($file && ! $file->isAvailable() && ! $file->is_current && ! in_array($file->scan_status, ['infected', 'limited'], true)) {
            $file->update(['scan_status' => 'failed', 'status' => 'processing_error', 'scan_error' => 'Processing failed after retries. DancePro needs to review this upload.']);
        }
    }
}
