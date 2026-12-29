<?php

namespace App\Features\Customers\Controllers;

use App\Features\Concerts\Models\Concert;
use App\Features\Customers\Requests\CustomerConcertGalleryRequest;
use App\Features\Customers\Services\CustomerMobileConcertGallery;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

class CustomerMobileConcertGalleryController extends Controller
{
    public function __invoke(CustomerConcertGalleryRequest $request, Concert $concert, CustomerMobileConcertGallery $gallery): JsonResponse
    {
        return ApiResponse::success('Concert photo gallery returned.', $gallery->browse($request->user(), $concert,
            $request->validated('folder'), $request->validated('group')))->header('Cache-Control', 'private, no-store');
    }
}
