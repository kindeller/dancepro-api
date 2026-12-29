<?php

namespace App\Features\Customers\Controllers;

use App\Features\Customers\Requests\CustomerCompetitionsRequest;
use App\Features\Customers\Resources\CustomerMobileOrderResource;
use App\Features\Customers\Services\CustomerMobileLibrary;
use App\Features\Customers\Services\CustomerOrderHistory;
use App\Features\Customers\Services\CustomerPurchasedPhotoPreview;
use App\Features\Orders\Models\Order;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerMobileLibraryController extends Controller
{
    public function index(CustomerCompetitionsRequest $request, CustomerMobileLibrary $library): JsonResponse
    {
        return ApiResponse::success('My Gallery returned.', ['groups' => $library->groups($request->user(), $request->validated('media', 'all'))])->header('Cache-Control', 'private, no-store');
    }

    public function album(CustomerCompetitionsRequest $request, string $kind, string $event, CustomerMobileLibrary $library): JsonResponse
    {
        return ApiResponse::success('Owned album returned.', $library->album($request->user(), $kind, $event,
            $request->validated('routine'), $request->validated('media', 'all'), (int) $request->validated('page', 1)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function preview(CustomerCompetitionsRequest $request, string $kind, string $event, string $asset, CustomerMobileLibrary $library, CustomerPurchasedPhotoPreview $preview): StreamedResponse
    {
        $album = $library->ownedAlbum($request->user(), $kind, $event);
        $media = $album['assets']->firstWhere('uuid', $asset);
        abort_unless($media, 404);
        $entitlement = $album['entitlementByAsset']->get($media->id);
        abort_unless($entitlement, 404);

        return $preview->response($request->user(), $entitlement, $media);
    }

    public function orders(CustomerCompetitionsRequest $request, CustomerOrderHistory $history): JsonResponse
    {
        $orders = $history->forUser($request->user());

        return ApiResponse::success('My Orders returned.', [
            'orders' => $orders->getCollection()->map(fn ($order) => (new CustomerMobileOrderResource($order))->resolve($request))->all(),
            'page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'total' => $orders->total(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function order(CustomerCompetitionsRequest $request, Order $order): JsonResponse
    {
        abort_unless($order->user_id === $request->user()->id && in_array($order->status->value, ['draft', 'pending', 'paid', 'fulfilled']), 404);
        $order->load('items.mediaCollection', 'items.mediaEntitlements');

        return ApiResponse::success('Order returned.', (new CustomerMobileOrderResource($order))->resolve($request) + ['fulfilment_url' => route('api.v1.customer.orders.fulfilment', $order)])->header('Cache-Control', 'private, no-store');
    }
}
