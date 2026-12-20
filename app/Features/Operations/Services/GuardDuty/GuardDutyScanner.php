<?php

namespace App\Features\Operations\Services\GuardDuty;

use App\Shared\Uploads\Models\DirectUpload;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class GuardDutyScanner
{
    public function __construct(private readonly ScanPlan $plan, private readonly ScanResults $results) {}

    public function assertAvailable(): void
    {
        $status = $this->disk()->getClient()->getBucketVersioning(['Bucket' => $this->plan->bucket]);
        if (($status['Status'] ?? null) !== 'Enabled') {
            throw new RuntimeException('GuardDuty intake requires S3 versioning.');
        }
    }

    public function scanForm(UploadedFile $file): void
    {
        $disk = $this->disk();
        $key = $disk->path('incoming/forms/'.Str::uuid());
        $path = $file->getRealPath();
        $digest = hash_file('sha256', $path, true);
        $result = $disk->getClient()->putObject([
            'Bucket' => $this->plan->bucket, 'Key' => $key, 'SourceFile' => $path,
            'ChecksumSHA256' => base64_encode($digest),
        ]);
        $this->results->awaitClean($key, (string) ($result['VersionId'] ?? ''));
        if (! hash_equals($digest, hash_file('sha256', $path, true))) {
            throw new RuntimeException('The upload changed during scanning.');
        }
    }

    public function release(DirectUpload $upload): void
    {
        if ($upload->disk !== config('operations.filesystem_disk') || ! str_starts_with($upload->storage_key, 'incoming/')) {
            throw new RuntimeException('Unexpected GuardDuty intake location.');
        }
        $disk = $this->disk();
        $key = $disk->path($upload->storage_key);
        $version = (string) $upload->guardduty_version;
        $this->results->awaitClean($key, $version);
        $destination = Str::after($upload->storage_key, 'incoming/');
        $disk->getClient()->copyObject([
            'Bucket' => $this->plan->bucket, 'Key' => $disk->path($destination),
            'CopySource' => rawurlencode($this->plan->bucket.'/'.$key).'?versionId='.rawurlencode($version),
            'TaggingDirective' => 'REPLACE',
        ]);
        $upload->update(['storage_key' => $destination]);
    }

    private function disk(): AwsS3V3Adapter
    {
        return Storage::disk(config('operations.filesystem_disk'));
    }
}
