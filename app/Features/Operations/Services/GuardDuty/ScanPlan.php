<?php

namespace App\Features\Operations\Services\GuardDuty;

use RuntimeException;

final readonly class ScanPlan
{
    public string $bucket;

    public string $region;

    public string $account;

    public string $prefix;

    public string $arn;

    public string $queue;

    public static function required(): bool
    {
        return config('operations.malware_scan.enabled') || ! app()->environment(['local', 'testing']);
    }

    public function __construct()
    {
        $disk = config('operations.filesystem_disk');
        $this->bucket = (string) config("filesystems.disks.$disk.bucket");
        $this->region = (string) config("filesystems.disks.$disk.region");
        $root = trim((string) config("filesystems.disks.$disk.root"), '/');
        $this->prefix = ($root === '' ? '' : $root.'/').'incoming/';
        $this->arn = (string) config('guardduty.plan_arn');
        $this->queue = (string) config('guardduty.queue_url');

        if (! config('operations.malware_scan.enabled')
            || config("filesystems.disks.$disk.driver") !== 's3' || $this->bucket === ''
            || ! preg_match('~^arn:aws:guardduty:([a-z0-9-]+):(\d{12}):malware-protection-plan/[a-zA-Z0-9-]+$~D', $this->arn, $matches)
            || $matches[1] !== $this->region
            || ! preg_match('~^https://sqs\.([a-z0-9-]+)\.amazonaws\.com/(\d{12})/[a-zA-Z0-9_-]+$~D', $this->queue, $queue)
            || $queue[1] !== $this->region || $queue[2] !== $matches[2]) {
            throw new RuntimeException('GuardDuty requires enabled scanning, private S3 and a matching regional plan and SQS queue.');
        }
        $this->account = $matches[2];
    }

    public function identity(string $key, string $version): string
    {
        if (! str_starts_with($key, $this->prefix) || $version === 'null' || trim($version) === '') {
            throw new RuntimeException('A versioned intake object is required.');
        }

        return hash('sha256', json_encode([$this->arn, $this->bucket, $key, $version], JSON_THROW_ON_ERROR));
    }
}
