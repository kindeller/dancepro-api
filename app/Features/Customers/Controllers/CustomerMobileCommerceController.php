<?php

namespace App\Features\Customers\Controllers;

use App\Features\Customers\Requests\CustomerMobilePageRequest;
use App\Features\Customers\Requests\PrepareMobileCheckoutRequest;
use App\Features\Customers\Requests\SaveCustomerPhotoBatchRequest;
use App\Features\Customers\Services\CustomerCompetitionCart;
use App\Features\Customers\Services\CustomerEngagementTracker;
use App\Features\Customers\Services\CustomerMobileOrders;
use App\Features\Customers\Services\CustomerMobileShopping;
use App\Features\Media\Models\MediaAsset;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderMediaEntitlement;
use App\Features\Orders\Services\AuthorizePurchasedMediaDownload;
use App\Features\Orders\Services\CustomerOrderDownloads;
use App\Features\Orders\Services\CustomerOrderInvoice;
use App\Features\Orders\Services\PrepareCustomerOrder;
use App\Features\Payments\Controllers\CustomerPurchasedMediaDownloadController;
use App\Features\Payments\Requests\ProcessTestPaymentRequest;
use App\Features\Payments\Services\ProcessTestPayment;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\Request;

class CustomerMobileCommerceController extends Controller
{
    public function download(Request $request, OrderMediaEntitlement $entitlement, MediaAsset $asset,
        AuthorizePurchasedMediaDownload $authorize,
        CustomerPurchasedMediaDownloadController $download)
    {
        $authorize->execute($request->user(), $entitlement, $asset);

        return app()->call($download, ['request' => $request, 'entitlement' => $entitlement, 'asset' => $asset]);
    }

    public function cart(CustomerMobilePageRequest $request, CustomerMobileShopping $shopping)
    {
        return ApiResponse::success('Cart returned.', $shopping->page($request->user(), 'cart'));
    }

    public function favourites(CustomerMobilePageRequest $request, CustomerMobileShopping $shopping)
    {
        return ApiResponse::success('Favourites returned.', $shopping->page($request->user(), 'favourites'));
    }

    public function photos(SaveCustomerPhotoBatchRequest $request, SchedulingEvent $schedulingEvent, CustomerCompetitionCart $cart, CustomerEngagementTracker $engagement)
    {
        $input = $request->validated();
        $cart->savePhotos($request->user(), $schedulingEvent, $input['item_uuid'], $input['photo_uuids'], $input['action']);
        $engagement->record($request->user(), 'competition', $schedulingEvent->uuid, $input['action'], $input['item_uuid'], ['photo_count' => count($input['photo_uuids'])]);

        return ApiResponse::success('Photo selections updated.');
    }

    public function checkout(PrepareMobileCheckoutRequest $request, PrepareCustomerOrder $prepare, CustomerMobileOrders $orders)
    {
        $order = $prepare->accountCart($request->user(), $request->validated('cart_groups'), $request->validated('discount_code'), $request->boolean('use_account_credit'));

        return ApiResponse::success('Order prepared.', $orders->show($request->user(), $order), 201);
    }

    public function index(CustomerMobilePageRequest $request, CustomerMobileOrders $orders)
    {
        return ApiResponse::success('Orders returned.', $orders->index($request->user(), (int) $request->validated('per_page', 20)));
    }

    public function show(CustomerMobilePageRequest $request, Order $order, CustomerMobileOrders $orders)
    {
        return ApiResponse::success('Order returned.', $orders->show($request->user(), $order));
    }

    public function pay(ProcessTestPaymentRequest $request, Order $order, ProcessTestPayment $process, CustomerMobileOrders $orders)
    {
        abort_unless(app()->environment(['local', 'testing']) && config('payments.driver') === 'fake', 503, 'Payment is not available yet.');
        $attempt = $process->execute($request->user(), $order, $request->validated('idempotency_key'), $request->validated('outcome'));

        return $attempt->status === 'declined' ? ApiResponse::error('Payment declined.', ['payment' => [$attempt->failure_message]], 422)
            : ApiResponse::success('Test payment approved.', $orders->show($request->user(), $order->fresh()));
    }

    public function invoice(Request $request, Order $order, CustomerMobileOrders $orders, CustomerOrderInvoice $invoice)
    {
        $orders->assertOwner($request->user(), $order, true);

        return $invoice->download($order);
    }

    public function prepareZip(Request $request, Order $order, string $part, CustomerMobileOrders $orders, CustomerOrderDownloads $downloads)
    {
        $orders->assertOwner($request->user(), $order, true);
        $downloads->prepare($order, $part);

        return ApiResponse::success('Photo ZIP queued.', ['zip_parts' => $orders->parts($order)], 202);
    }

    public function zipStatus(Request $request, Order $order, CustomerMobileOrders $orders)
    {
        $orders->assertOwner($request->user(), $order, true);

        return ApiResponse::success('Photo ZIP status returned.', ['zip_parts' => $orders->parts($order)]);
    }

    public function downloadZip(Request $request, Order $order, string $part, CustomerOrderDownloads $downloads)
    {
        return $downloads->download($request, $order, $part);
    }
}
