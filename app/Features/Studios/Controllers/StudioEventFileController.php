<?php

namespace App\Features\Studios\Controllers;

use App\Features\Customers\Services\StudioCommunicationHistory;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Actions\ReviewStudioEventFile;
use App\Features\Studios\Actions\StoreStudioEventFiles;
use App\Features\Studios\Models\Studio;
use App\Features\Studios\Models\StudioEventFile;
use App\Features\Studios\Requests\ReviewStudioEventFileRequest;
use App\Features\Studios\Requests\UploadStudioEventFilesRequest;
use App\Http\Controllers\Controller;
use App\Shared\Uploads\Services\PrivateFileDownloads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StudioEventFileController extends Controller
{
    public function store(UploadStudioEventFilesRequest $request, Studio $studio, SchedulingEvent $schedulingEvent, StudioCommunicationHistory $history, StoreStudioEventFiles $store): RedirectResponse|JsonResponse
    {
        abort_unless($history->canView($request->user(), $studio) && $schedulingEvent->studio_id === $studio->id, 403);
        $store->execute($schedulingEvent, $request->user(), $request->string('kind')->toString(), $request->file('files'));
        $message = $request->input('kind') === 'programme' ? 'Programme submitted.' : count($request->file('files')).' studio video file(s) submitted.';

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $message, 'data' => []], 201)
            : back()->with('status', $message);
    }

    public function download(Request $request, StudioEventFile $studioEventFile, PrivateFileDownloads $downloads, StudioCommunicationHistory $history): Response
    {
        $file = $studioEventFile->load('event.studio');
        abort_unless($request->user()->canAccessAdmin() || $history->canView($request->user(), $file->event->studio), 403);
        abort_unless($file->isAvailable(), 409, 'The file is awaiting security scanning.');

        return $downloads->respond($file->disk, $file->storage_key, $file->original_name, $file->mime_type);
    }

    public function review(ReviewStudioEventFileRequest $request, StudioEventFile $studioEventFile, ReviewStudioEventFile $review): RedirectResponse
    {
        $review->execute($studioEventFile, $request->user(), $request->validated());

        return back()->with('status', 'Studio file review updated.');
    }
}
