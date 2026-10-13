<?php

namespace App\Features\Programmes\Controllers;

use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Programmes\Requests\DirectPhotoUploadRequest;
use App\Features\Programmes\Services\DirectPhotoUploads;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

class DirectPhotoUploadController extends Controller
{
    public function start(DirectPhotoUploadRequest $request, SchedulingEvent $schedulingEvent, ProgrammePhotoFile $photoFile, DirectPhotoUploads $uploads): JsonResponse
    {
        return ApiResponse::success('Photo upload transport.', $uploads->start($schedulingEvent, $photoFile, $request->user()))->header('Cache-Control', 'private, no-store');
    }

    public function complete(DirectPhotoUploadRequest $request, SchedulingEvent $schedulingEvent, ProgrammePhotoFile $photoFile, DirectPhotoUploads $uploads): JsonResponse
    {
        return ApiResponse::success('Photo received and verified. Gallery remains private.', $uploads->complete($schedulingEvent, $photoFile, $request->user()))->header('Cache-Control', 'private, no-store');
    }
}
