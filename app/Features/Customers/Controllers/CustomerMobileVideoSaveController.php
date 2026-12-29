<?php

namespace App\Features\Customers\Controllers;

use App\Features\Concerts\Models\Concert;
use App\Features\Customers\Requests\CustomerMobileVideoVersionRequest;
use App\Features\Customers\Requests\SaveCustomerMobileVersionRequest;
use App\Features\Customers\Services\CustomerMobileVideoSaves;
use App\Features\Media\Models\MediaAsset;
use App\Features\Orders\Models\OrderMediaEntitlement;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;

class CustomerMobileVideoSaveController extends Controller
{
    public function concert(CustomerMobileVideoVersionRequest $request, Concert $concert, MediaAsset $asset, CustomerMobileVideoSaves $saves)
    {
        return ApiResponse::success('Mobile version returned.', $saves->describe($request->user(), $concert, $asset, $request->validated('intent', 'stream')));
    }

    public function concertContent(CustomerMobileVideoVersionRequest $request, Concert $concert, MediaAsset $asset, CustomerMobileVideoSaves $saves)
    {
        return $saves->content($request->user(), $concert, $asset, $request->validated('intent', 'stream'));
    }

    public function concertSave(SaveCustomerMobileVersionRequest $request, Concert $concert, MediaAsset $asset, CustomerMobileVideoSaves $saves)
    {
        $result = $saves->save($request->user(), $concert, $asset, $request->validated());

        return ApiResponse::success('Mobile version save authorised.', $result['data'], $result['created'] ? 201 : 200);
    }

    public function purchase(CustomerMobileVideoVersionRequest $request, OrderMediaEntitlement $entitlement, MediaAsset $asset, CustomerMobileVideoSaves $saves)
    {
        return ApiResponse::success('Mobile version returned.', $saves->describe($request->user(), $entitlement, $asset, $request->validated('intent', 'stream')));
    }

    public function purchaseContent(CustomerMobileVideoVersionRequest $request, OrderMediaEntitlement $entitlement, MediaAsset $asset, CustomerMobileVideoSaves $saves)
    {
        return $saves->content($request->user(), $entitlement, $asset, $request->validated('intent', 'stream'));
    }

    public function purchaseSave(SaveCustomerMobileVersionRequest $request, OrderMediaEntitlement $entitlement, MediaAsset $asset, CustomerMobileVideoSaves $saves)
    {
        $result = $saves->save($request->user(), $entitlement, $asset, $request->validated());

        return ApiResponse::success('Mobile version save authorised.', $result['data'], $result['created'] ? 201 : 200);
    }
}
