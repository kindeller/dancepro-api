<?php

namespace App\Shared\Uploads\Controllers;

use App\Http\Controllers\Controller;
use App\Shared\Uploads\Models\DirectUpload;
use App\Shared\Uploads\Requests\DirectUploadPartsRequest;
use App\Shared\Uploads\Requests\StartDirectUploadRequest;
use App\Shared\Uploads\Services\DirectUploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectUploadController extends Controller
{
    public function store(StartDirectUploadRequest $request, DirectUploads $uploads): JsonResponse
    {
        return $this->respond($uploads->state($uploads->start($request->user(), $request->validated())), 201);
    }

    public function parts(DirectUploadPartsRequest $request, DirectUpload $directUpload, DirectUploads $uploads): JsonResponse
    {
        return $this->respond(['parts' => $uploads->parts($request->user(), $directUpload, $request->validated('parts'))]);
    }

    public function complete(DirectUploadPartsRequest $request, DirectUpload $directUpload, DirectUploads $uploads): JsonResponse
    {
        return $this->respond($uploads->state($uploads->complete($request->user(), $directUpload, $request->validated('parts'))));
    }

    public function show(Request $request, DirectUpload $directUpload, DirectUploads $uploads): JsonResponse
    {
        $uploads->authorize($request->user(), $directUpload);

        return $this->respond($uploads->state($directUpload));
    }

    private function respond(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => '', 'data' => $data], $status, ['Cache-Control' => 'no-store']);
    }
}
