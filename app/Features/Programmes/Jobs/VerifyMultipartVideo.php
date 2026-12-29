<?php

namespace App\Features\Programmes\Jobs;

use App\Features\Media\Services\S3MediaStorage;
use App\Features\Programmes\Models\CompetitionVideoFile;
use App\Features\Programmes\Models\ConcertVideoFile;
use App\Features\Programmes\Services\PairedVideoReceipt;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

class VerifyMultipartVideo implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 3;

    public function __construct(public ConcertVideoFile|CompetitionVideoFile $file, public string $kind) {}

    public function handle(S3MediaStorage $storage): void
    {
        $variant = $this->file->paired_upload[$this->kind];
        if ($variant['verified']) {
            return;
        }
        // Stream the provider response directly. A full concert can be larger than worker scratch space.
        [$adapter, $bucket, $key] = $storage->s3Context($this->file->storage_disk, $variant['key']);
        $body = $adapter->getClient()->getObject([
            'Bucket' => $bucket, 'Key' => $key, '@http' => ['stream' => true],
        ])['Body'];
        try {
            $verified = $this->verifyBytes($body, $variant);
        } finally {
            $body->close();
        }
        DB::transaction(function () use ($verified, $variant) {
            $file = $this->file->newQuery()->whereKey($this->file->id)->lockForUpdate()->firstOrFail();
            $pair = $file->paired_upload;
            if ($pair[$this->kind]['verified'] || $pair[$this->kind]['uuid'] !== $variant['uuid']) {
                return;
            }
            unset($pair[$this->kind]['pending_until']);
            if ($verified) {
                $pair[$this->kind]['verified'] = true;
            } else {
                $pair[$this->kind]['failed'] = true;
            }
            PairedVideoReceipt::saveState($file, $pair);
        });
    }

    private function verifyBytes(StreamInterface $body, array $variant): bool
    {
        $full = hash_init('sha256');
        $composite = hash_init('sha256');
        $parts = 0;
        $remaining = $variant['byte_count'];
        while ($remaining > 0) {
            $part = hash_init('sha256');
            $length = min($remaining, $variant['part_size']);
            $remaining -= $length;
            while ($length > 0) {
                $bytes = $body->read(min(1048576, $length));
                if ($bytes === '') {
                    throw new RuntimeException('Video verification interrupted.');
                }
                hash_update($part, $bytes);
                hash_update($full, $bytes);
                $length -= strlen($bytes);
            }
            hash_update($composite, hash_final($part, true));
            $parts++;
        }

        return hash_equals($variant['sha256'], hash_final($full))
            && hash_equals($variant['provider_checksum'], base64_encode(hash_final($composite, true)).'-'.$parts)
            && $body->read(1) === '';
    }
}
