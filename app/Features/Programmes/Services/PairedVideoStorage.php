<?php

namespace App\Features\Programmes\Services;

use App\Features\Media\Services\S3MediaStorage;
use App\Features\Media\Support\MediaUploadDestination;
use App\Features\Programmes\Jobs\VerifyMultipartVideo;
use App\Features\Programmes\Models\CompetitionVideoFile;
use App\Features\Programmes\Models\ConcertVideoFile;
use Aws\Exception\AwsException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Psr\Http\Message\RequestInterface;

class PairedVideoStorage
{
    public function __construct(private readonly S3MediaStorage $storage, private readonly MediaUploadDestination $destination) {}

    public function transfer(ConcertVideoFile|CompetitionVideoFile $file, array &$variant, string $kind, string $operation, array $input): array
    {
        $disk = $file->storage_disk;
        if ($file instanceof CompetitionVideoFile) {
            $this->destination->ensureCompetitionAllowed($disk);
        } else {
            $this->destination->ensureAllowed($disk);
        }
        $key = $variant['key'];
        $size = $variant['byte_count'];
        $sha = $variant['sha256'];
        $type = $variant['content_type'];
        $expires = now()->addMinutes(30);
        if (config("filesystems.disks.$disk.driver") === 'local') {
            return $this->local($disk, $variant, $operation, $expires);
        }

        abort_unless(config("filesystems.disks.$disk.driver") === 's3' && config("filesystems.disks.$disk.visibility", 'private') === 'private', 503);
        abort_if(isset($variant['failed']), 409, 'Full video verification failed. Review this upload before continuing.');
        if (($variant['pending_until'] ?? 0) > time()) {
            return ['pending' => true];
        }

        [$adapter, $bucket, $resolved] = $this->storage->s3Context($disk, $key);
        $client = $adapter->getClient();
        $target = ['Bucket' => $bucket, 'Key' => $resolved];
        $count = isset($variant['part_size']) ? (int) ceil($size / $variant['part_size']) : 0;
        if ($operation === 'part') {
            $number = (int) $input['number'];
            abort_unless($number <= $count && isset($variant['upload_id']), 409);
            $length = min($variant['part_size'], $size - ($number - 1) * $variant['part_size']);
            $command = $client->getCommand('UploadPart', $target + [
                'UploadId' => $variant['upload_id'], 'PartNumber' => $number, 'ContentLength' => $length,
                'ChecksumSHA256' => base64_encode(hex2bin($input['sha256'])),
            ]);

            return ['upload' => $this->signed($client->createPresignedRequest($command, $expires))];
        }

        $head = $this->storage->head($disk, $key);
        if (! $head && ! isset($variant['upload_id'])) {
            abort_unless($operation === 'address', 409, 'Resume this video upload.');
            if ($size <= min(5368709120, (int) config('media.max_single_upload_bytes'))) {
                $command = $client->getCommand('PutObject', $target + [
                    'ContentType' => $type, 'ContentLength' => $size, 'IfNoneMatch' => '*',
                    'ChecksumSHA256' => base64_encode(hex2bin($sha)),
                ]);

                return ['upload' => $this->signed($client->createPresignedRequest($command, $expires))];
            }
            $variant['part_size'] = max(5242880, (int) config('media.multipart_part_size_bytes'), (int) ceil($size / 10000));
            $variant['upload_id'] = $client->createMultipartUpload($target + ['ContentType' => $type, 'ChecksumAlgorithm' => 'SHA256'])['UploadId'];

            return ['part_size' => $variant['part_size'], 'parts' => []];
        }
        if (! $head) {
            $target['UploadId'] = $variant['upload_id'];
            try {
                $parts = $this->parts($client->getPaginator('ListParts', $target), $variant);
            } catch (AwsException $exception) {
                if ($exception->getAwsErrorCode() !== 'NoSuchUpload') {
                    throw $exception;
                }
                unset($variant['upload_id'], $variant['part_size']);

                return ['restart' => true];
            }
            if ($operation === 'address') {
                return ['part_size' => $variant['part_size'], 'parts' => array_map(fn ($part) => ['number' => $part['PartNumber'], 'sha256' => bin2hex(base64_decode($part['ChecksumSHA256']))], $parts)];
            }
            abort_unless(count($parts) === $count, 409, 'Some video parts are missing. Resume the transfer.');
            $client->completeMultipartUpload($target + ['IfNoneMatch' => '*', 'MultipartUpload' => ['Parts' => $parts]]);
            $head = $this->storage->head($disk, $key);
        }

        abort_unless($head && $head['size'] === $size && $head['content_type'] === $type && $head['checksum_sha256'], 409,
            'The uploaded video size, type or checksum is invalid.');
        if (! isset($variant['upload_id'])) {
            abort_unless(hash_equals(base64_encode(hex2bin($sha)), $head['checksum_sha256']), 409, 'Video checksum failed.');
            $variant['verified'] = true;

            return [];
        }
        // S3 returns a composite SHA-256 for multipart data. Verify the actual bytes independently.
        abort_unless(str_ends_with($head['checksum_sha256'], '-'.$count), 409, 'Multipart checksum is missing.');
        $variant['provider_checksum'] = $head['checksum_sha256'];
        $variant['pending_until'] = time() + 960;
        VerifyMultipartVideo::dispatch($file, $kind)->afterCommit();

        return ['pending' => true];
    }

    private function parts(iterable $pages, array $variant): array
    {
        $parts = [];
        foreach ($pages as $page) {
            foreach ($page['Parts'] ?? [] as $part) {
                $number = (int) $part['PartNumber'];
                $remaining = $variant['byte_count'] - ($number - 1) * $variant['part_size'];
                if ($remaining > 0 && (int) $part['Size'] === min($variant['part_size'], $remaining) && isset($part['ChecksumSHA256'])) {
                    $parts[] = array_intersect_key($part, array_flip(['ETag', 'PartNumber', 'ChecksumSHA256']));
                }
            }
        }

        return $parts;
    }

    private function local(string $disk, array &$variant, string $operation, \DateTimeInterface $expires): array
    {
        $key = $variant['key'];
        $size = $variant['byte_count'];
        $sha = $variant['sha256'];
        $type = $variant['content_type'];
        abort_unless(app()->environment(['local', 'testing']), 403);
        if (Storage::disk($disk)->exists($key)) {
            $path = Storage::disk($disk)->path($key);
            abort_unless(filesize($path) === $size && hash_file('sha256', $path) === $sha, 409, 'Video verification failed.');
            $variant['verified'] = true;

            return [];
        }
        abort_unless($operation === 'address', 409, 'Resume this video upload.');

        return ['upload' => ['url' => URL::temporarySignedRoute('local-media.paired', $expires, compact('disk', 'key', 'size', 'sha')),
            'headers' => ['Content-Type' => $type]]];
    }

    private function signed(RequestInterface $request): array
    {
        return ['url' => (string) $request->getUri(), 'headers' => (object) $this->storage->clientHeaders($request->getHeaders())];
    }
}
