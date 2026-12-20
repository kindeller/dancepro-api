<?php

namespace App\Features\Operations\Services\GuardDuty;

use App\Features\Operations\Services\MalwareDetected;
use App\Features\Operations\Services\ScanLimitExceeded;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use UnexpectedValueException;

final class ScanResults
{
    public function __construct(private readonly ScanPlan $plan) {}

    public function record(string $body): void
    {
        $event = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        $detail = $event['detail'] ?? [];
        $object = $detail['s3ObjectDetails'] ?? [];
        $result = $detail['scanResultDetails'] ?? [];
        if (($event['source'] ?? null) !== 'aws.guardduty'
            || ($event['detail-type'] ?? null) !== 'GuardDuty Malware Protection Object Scan Result'
            || ($event['account'] ?? null) !== $this->plan->account
            || ($event['region'] ?? null) !== $this->plan->region
            || ($event['resources'] ?? null) !== [$this->plan->arn]
            || ($detail['resourceType'] ?? null) !== 'S3_OBJECT'
            || ($detail['schemaVersion'] ?? null) !== '1.0'
            || ($object['bucketName'] ?? null) !== $this->plan->bucket
            || ! is_string($object['objectKey'] ?? null) || ! is_string($object['versionId'] ?? null)) {
            throw new UnexpectedValueException('Unrecognised GuardDuty result envelope.');
        }

        $hash = $this->plan->identity($object['objectKey'], $object['versionId']);
        $verdict = match ($result['scanResultStatus'] ?? null) {
            'NO_THREATS_FOUND' => ($detail['scanStatus'] ?? null) === 'COMPLETED' && in_array($result['threats'] ?? null, [null, []], true) ? 'clean' : 'blocked',
            'THREATS_FOUND' => 'infected',
            'UNSUPPORTED' => 'limited',
            default => 'blocked',
        };

        // Delivery is at least once. A later clean notification must never undo a block.
        $row = ['object_hash' => $hash, 'verdict' => $verdict, 'received_at' => now()];
        $this->receipts()->upsert([$row], ['object_hash'], $verdict === 'clean' ? ['object_hash'] : ['verdict']);
    }

    public function awaitClean(string $key, string $version): void
    {
        $hash = $this->plan->identity($key, $version);
        $deadline = hrtime(true) + (float) config('operations.malware_scan.timeout_seconds') * 1e9;
        do {
            $verdict = $this->receipts()->where('object_hash', $hash)->value('verdict');
            if ($verdict === 'clean') {
                return;
            }
            if ($verdict !== null) {
                throw match ($verdict) {
                    'infected' => new MalwareDetected('The uploaded file failed its security scan.'),
                    'limited' => new ScanLimitExceeded('The scanner could not inspect the complete file.'),
                    default => new RuntimeException('The file could not be cleared by the security scanner.'),
                };
            }
            if (hrtime(true) >= $deadline) {
                throw new RuntimeException('The security scan timed out.');
            }
            usleep(250000);
        } while (true);
    }

    private function receipts(): Builder
    {
        // Use an independent writer connection outside the upload's repeatable-read snapshot.
        return DB::connection(DB::getDefaultConnection().'::write')->table('guardduty_scan_results');
    }
}
