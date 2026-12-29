<?php

namespace App\Features\Customers\Controllers;

use App\Features\Customers\Requests\CustomerCompetitionsRequest;
use App\Features\Customers\Services\CustomerPurchasedPhotoPreview;
use App\Features\Media\Models\MediaAsset;
use App\Features\Orders\Models\OrderMediaEntitlement;
use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerPurchasedPhotoPreviewController extends Controller
{
    public function __invoke(CustomerCompetitionsRequest $request, OrderMediaEntitlement $entitlement, MediaAsset $asset, CustomerPurchasedPhotoPreview $preview): StreamedResponse
    {
        return $preview->response($request->user(), $entitlement, $asset);
    }
}
