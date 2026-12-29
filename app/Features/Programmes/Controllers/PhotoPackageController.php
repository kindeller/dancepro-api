<?php

namespace App\Features\Programmes\Controllers;

use App\Features\Media\Services\MediaWatermarks;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Programmes\Requests\PreparePhotoPackageRequest;
use App\Features\Programmes\Requests\ReadPhotoProcessingRequest;
use App\Features\Programmes\Requests\UploadProgrammePhotoRequest;
use App\Features\Programmes\Services\PhotoProcessingProfiles;
use App\Features\Programmes\Services\PhotoUploadContext;
use App\Features\Programmes\Services\PreparedPhotoVariants;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class PhotoPackageController extends Controller
{
    public function profile(ReadPhotoProcessingRequest $request, SchedulingEvent $schedulingEvent, ProgrammePhotoFile $photoFile, PhotoUploadContext $context, PhotoProcessingProfiles $profiles): JsonResponse
    {
        $context->validate($schedulingEvent, $photoFile, $request->user());

        return ApiResponse::success('Current photo processing profile.', $profiles->describe($schedulingEvent, $photoFile))
            ->header('Cache-Control', 'private, no-store');
    }

    public function artwork(ReadPhotoProcessingRequest $request, SchedulingEvent $schedulingEvent, ProgrammePhotoFile $photoFile, string $kind, PhotoUploadContext $context, PhotoProcessingProfiles $profiles, MediaWatermarks $watermarks): Response
    {
        $context->validate($schedulingEvent, $photoFile, $request->user());
        abort_unless(in_array($kind, ['preview', 'cover'], true), 404);
        $watermark = $kind === 'cover' ? $watermarks->galleryCover() : $profiles->watermark($schedulingEvent, $photoFile);

        return response($profiles->artwork($watermark), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    public function reserve(PreparePhotoPackageRequest $request, SchedulingEvent $schedulingEvent, ProgrammePhotoFile $photoFile, PreparedPhotoVariants $variants): JsonResponse
    {
        return ApiResponse::success('Prepared photo package reserved.', $variants->reserve($schedulingEvent, $photoFile, $request->user(), $request->validated()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function content(UploadProgrammePhotoRequest $request, SchedulingEvent $schedulingEvent, ProgrammePhotoFile $photoFile, string $kind, PreparedPhotoVariants $variants): JsonResponse
    {
        return ApiResponse::success('Prepared derivative verified.', $variants->receive($schedulingEvent, $photoFile, $request->user(), $kind, $request->getContent(true)))
            ->header('Cache-Control', 'private, no-store');
    }
}
