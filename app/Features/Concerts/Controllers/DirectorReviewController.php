<?php

namespace App\Features\Concerts\Controllers;

use App\Features\Concerts\Requests\DirectorReviewRequest;
use App\Features\Concerts\Services\ConcertDirectorReviews;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;

class DirectorReviewController extends Controller
{
    public function show(DirectorReviewRequest $request, SchedulingEvent $schedulingEvent, ConcertDirectorReviews $reviews)
    {
        $data = $reviews->page($schedulingEvent);

        return response()->view('customers.studios.concert-review', $data + $reviews->player($schedulingEvent, $data) + ['event' => $schedulingEvent])
            ->header('Cache-Control', 'private, no-store');
    }

    public function feedback(DirectorReviewRequest $request, SchedulingEvent $schedulingEvent, ConcertDirectorReviews $reviews)
    {
        $reviews->feedback($schedulingEvent, $request->user(), $request->validated());

        return back()->with('status', 'Your corrections have been sent to DancePro. We will email you when the revised concert is ready.');
    }

    public function release(DirectorReviewRequest $request, SchedulingEvent $schedulingEvent, ConcertDirectorReviews $reviews)
    {
        $reviews->release($schedulingEvent, $request->user(), $request->validated());

        return back()->with('status', 'Your concert is released and available in My Gallery. Use the email template provided by DancePro to send access instructions to your dancers and families.');
    }

    public function programme(DirectorReviewRequest $request, SchedulingEvent $schedulingEvent, ConcertDirectorReviews $reviews)
    {
        return $reviews->programme($schedulingEvent);
    }

    public function playback(DirectorReviewRequest $request, SchedulingEvent $schedulingEvent, string $file, ConcertDirectorReviews $reviews)
    {
        return ApiResponse::success('Director playback ready.', $reviews->playback($schedulingEvent, $file))
            ->header('Cache-Control', 'private, no-store');
    }

    public function download(DirectorReviewRequest $request, SchedulingEvent $schedulingEvent, string $file, ConcertDirectorReviews $reviews)
    {
        return $reviews->video($schedulingEvent, $file, download: true);
    }

    public function video(DirectorReviewRequest $request, SchedulingEvent $schedulingEvent, string $file, ConcertDirectorReviews $reviews)
    {
        return $reviews->video($schedulingEvent, $file);
    }
}
