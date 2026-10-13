<?php

namespace App\Shared\Uploads\Controllers;

use App\Features\Media\Services\LocalMediaStorage;
use App\Http\Controllers\Controller;
use App\Shared\Uploads\Models\DirectUpload;
use App\Shared\Uploads\Services\DirectUploads;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LocalDirectUploadController extends Controller
{
    public function __invoke(Request $request, string $uploadId, int $partNumber, LocalMediaStorage $storage): Response
    {
        abort_unless(app()->environment('local') && $request->hasValidSignature(), 404);
        $upload = DirectUpload::where('provider_upload_id', $uploadId)->where('status', 'uploading')->where('expires_at', '>', now())->firstOrFail();
        abort_unless($storage->enabled($upload->disk) && $upload->storage_key === $request->query('key') && $partNumber >= 1
            && $partNumber <= ceil($upload->size_bytes / DirectUploads::PART_SIZE), 404);
        $etag = $storage->uploadPart($upload->storage_key, $uploadId, $partNumber, (string) $request->query('checksum'), $request->getContent(true), $upload->disk);

        return response('', 200, ['ETag' => $etag, 'Cache-Control' => 'no-store']);
    }
}
