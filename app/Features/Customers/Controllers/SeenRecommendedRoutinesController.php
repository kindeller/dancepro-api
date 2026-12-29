<?php

namespace App\Features\Customers\Controllers;

use App\Features\Customers\Requests\SeenRecommendedRoutinesRequest;
use App\Features\Customers\Services\RecommendationUnread;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class SeenRecommendedRoutinesController extends Controller
{
    public function __invoke(SeenRecommendedRoutinesRequest $request, SchedulingEvent $schedulingEvent, RecommendationUnread $unread): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Viewed routines updated.', 'data' => $unread->markSeen($request->user(), $schedulingEvent, $request->validated('routines'))]);
    }
}
