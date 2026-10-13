<?php

namespace App\Shared\Uploads\Services;

use App\Features\Media\Services\S3MediaStorage;
use App\Shared\Uploads\Models\DirectUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** A verified internal S3 submission, adapted to existing Form Requests and actions. */
class S3UploadedFile extends UploadedFile
{
    private ?string $scratch = null;

    private ?string $detectedMime = null;

    public function __construct(public readonly DirectUpload $upload)
    {
        // The parent requires a real path; all content access below uses the verified S3 object.
        parent::__construct(__FILE__, $upload->original_name, $upload->content_type, UPLOAD_ERR_OK, true);
    }

    public function isValid(): bool
    {
        return $this->upload->status === 'complete';
    }

    public function getSize(): int
    {
        return $this->upload->size_bytes;
    }

    public function getMimeType(): ?string
    {
        if ($this->detectedMime === null) {
            $stream = $this->readStream();
            try {
                $bytes = fread($stream, 65536);
                if ($bytes === false) {
                    throw new RuntimeException('Unable to inspect uploaded content.');
                }
                $this->detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream';
            } finally {
                fclose($stream);
            }
        }

        if ($this->detectedMime === 'application/zip' && in_array(strtolower($this->getClientOriginalExtension()), ['docx', 'xlsx', 'pptx'], true)) {
            // Office MIME detection may require the ZIP directory beyond the header window.
            $this->detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->file($this->getRealPath()) ?: 'application/zip';
        }

        return $this->detectedMime;
    }

    /** @return resource */
    public function readStream()
    {
        $stream = Storage::disk($this->upload->disk)->readStream($this->upload->storage_key);
        if (! is_resource($stream)) {
            throw new RuntimeException('Unable to read the S3 submission.');
        }

        return $stream;
    }

    public function storeAs($path, $name = null, $options = [])
    {
        if (is_null($name) || is_array($name)) {
            [$path, $name, $options] = ['', $path, $name ?? []];
        }
        $options = $this->parseOptions($options);
        $disk = $options['disk'] ?? config('filesystems.default');
        $key = trim($path.'/'.$name, '/');
        app(S3MediaStorage::class)->copy($this->upload->disk, $this->upload->storage_key, $disk, $key, $this->getMimeType());

        return $key;
    }

    public function getRealPath(): string|false
    {
        if ($this->scratch !== null) {
            return $this->scratch;
        }
        // Only processors/validators requiring a pathname use scratch, never the upload transport.
        if ($this->getSize() > 256 * 1024 * 1024) {
            throw new RuntimeException('This processor requires a file smaller than 256 MiB.');
        }
        $path = tempnam(sys_get_temp_dir(), 'dancepro-processing-');
        if ($path === false) {
            throw new RuntimeException('Unable to create a processing workspace.');
        }
        $this->scratch = $path;
        $input = $this->readStream();
        $output = fopen($path, 'wb');
        try {
            if (! is_resource($output) || stream_copy_to_stream($input, $output, $this->getSize() + 1) !== $this->getSize()) {
                throw new RuntimeException('Unable to prepare the S3 file for processing.');
            }
        } finally {
            fclose($input);
            if (is_resource($output)) {
                fclose($output);
            }
        }

        return $path;
    }

    public function getPathname(): string
    {
        return $this->getRealPath();
    }

    public function __destruct()
    {
        if ($this->scratch !== null && is_file($this->scratch)) {
            unlink($this->scratch);
        }
    }
}
