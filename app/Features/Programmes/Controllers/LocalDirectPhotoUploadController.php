<?php

namespace App\Features\Programmes\Controllers;

use App\Features\Media\Services\LocalMediaStorage;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LocalDirectPhotoUploadController extends Controller
{
    public function __invoke(Request $request, LocalMediaStorage $storage): Response
    {
        abort_unless(app()->environment('local') && $request->hasValidSignature(), 404);
        $file = ProgrammePhotoFile::where('direct_upload_key', $request->query('key'))->where('direct_upload_status', 'uploading')->where('direct_upload_expires_at', '>', now())->firstOrFail();
        abort_unless($storage->enabled($file->direct_upload_disk) && hash_equals(base64_encode(hex2bin($file->sha256)), (string) $request->query('checksum')), 404);
        $storage->uploadObject($file->direct_upload_key, (string) $request->query('checksum'), $file->byte_count, $request->getContent(true), $file->direct_upload_disk);

        return response('', 200, ['Cache-Control' => 'no-store']);
    }
}
