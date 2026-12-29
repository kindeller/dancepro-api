<?php

namespace App\Features\Programmes\Controllers;

use App\Features\Programmes\Requests\PairedVideoRequest;
use App\Features\Programmes\Services\PairedVideoUploads;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

class PairedVideoUploadController
{
    public function __construct(private readonly PairedVideoUploads $uploads) {}

    public function capability(PairedVideoRequest $request, SchedulingEvent $schedulingEvent): JsonResponse
    {
        return $this->reply($this->uploads->capability($schedulingEvent, $request->validated()));
    }

    public function begin(PairedVideoRequest $request, SchedulingEvent $schedulingEvent): JsonResponse
    {
        return $this->reply($this->uploads->begin($schedulingEvent, $request->user(), $request->validated()));
    }

    public function transfer(PairedVideoRequest $request, SchedulingEvent $schedulingEvent, string $batchUuid, string $fileUuid, string $kind, string $operation): JsonResponse
    {
        return $this->reply($this->uploads->transfer($schedulingEvent, $request->user(), $batchUuid, $fileUuid, $kind, $operation, $request->validated()));
    }

    public function complete(PairedVideoRequest $request, SchedulingEvent $schedulingEvent, string $batchUuid): JsonResponse
    {
        return $this->reply($this->uploads->complete($schedulingEvent, $request->user(), $batchUuid));
    }

    private function reply(array $result): JsonResponse
    {
        return ApiResponse::success('Video upload status.', $result)->header('Cache-Control', 'private, no-store');
    }
}
