<?php

namespace App\Features\Payments\Controllers;

use App\Features\Orders\Models\Order;
use App\Features\Orders\Services\CustomerOrderDownloads;
use App\Features\Orders\Services\CustomerOrderInvoice;
use App\Features\Orders\Services\CustomerOrderPresentation;
use App\Features\Orders\Services\PrepareCustomerOrder;
use App\Features\Orders\Support\OrderStatus;
use App\Features\Payments\Requests\PrepareCustomerCheckoutRequest;
use App\Features\Payments\Requests\ProcessTestPaymentRequest;
use App\Features\Payments\Services\ProcessTestPayment;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\Studio;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerCheckoutController extends Controller
{
    public function competition(PrepareCustomerCheckoutRequest $request, SchedulingEvent $schedulingEvent, PrepareCustomerOrder $prepare): RedirectResponse
    {
        return redirect()->route('customer.checkout.show', $prepare->competition(
            $request->user(),
            $schedulingEvent,
            $request->validated('discount_code'),
            $request->boolean('use_account_credit'),
        ));
    }

    public function concert(PrepareCustomerCheckoutRequest $request, Studio $studio, PrepareCustomerOrder $prepare): RedirectResponse
    {
        return redirect()->route('customer.checkout.show', $prepare->concertPhotos(
            $request->user(),
            $studio,
            $request->validated('discount_code'),
            $request->boolean('use_account_credit'),
        ));
    }

    public function accountCart(PrepareCustomerCheckoutRequest $request, PrepareCustomerOrder $prepare): RedirectResponse
    {
        return redirect()->route('customer.checkout.show', $prepare->accountCart(
            $request->user(),
            $request->validated('cart_groups'),
            $request->validated('discount_code'),
            $request->boolean('use_account_credit'),
        ));
    }

    public function show(Request $request, Order $order, CustomerOrderPresentation $presentation, CustomerOrderDownloads $downloads, CustomerOrderInvoice $invoice): Response
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        abort_unless(in_array($order->status, [OrderStatus::Draft, OrderStatus::Paid, OrderStatus::Fulfilled], true), 404);

        return response()->view('customers.checkout.show', [
            'order' => $order->load('items.mediaEntitlements'),
            'rows' => $presentation->paginate($order),
            'downloads' => $downloads->available($order)->paginate(50, ['*'], 'downloads_page')->withQueryString()->fragment('downloads'),
            'zipParts' => $downloads->parts($order),
            'invoice' => $invoice->snapshot($order),
            'idempotencyKey' => (string) Str::uuid(),
            'testMode' => app()->environment(['local', 'testing']) && config('payments.driver') === 'fake',
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function invoice(Request $request, Order $order, CustomerOrderInvoice $invoice, CustomerOrderDownloads $downloads): Response
    {
        abort_unless($order->user_id === $request->user()->id && $downloads->isPaid($order), 404);

        return $invoice->download($order);
    }

    public function photosZip(Request $request, Order $order, string $part, CustomerOrderDownloads $downloads): StreamedResponse
    {
        return $downloads->download($request, $order, $part);
    }

    public function prepareZip(Request $request, Order $order, string $part, CustomerOrderDownloads $downloads): JsonResponse|RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id && $downloads->isPaid($order), 404);
        $downloads->prepare($order, $part);

        return $request->expectsJson() ? response()->json(['queued' => true], 202)
            : redirect()->to(route('customer.checkout.show', $order).'#downloads')->with('status', 'Your photo ZIP is being prepared.');
    }

    public function zipStatus(Request $request, Order $order, CustomerOrderDownloads $downloads): JsonResponse
    {
        abort_unless($order->user_id === $request->user()->id && $downloads->isPaid($order), 404);

        return response()->json(collect($downloads->parts($order))->map(fn ($part) => Arr::only($part, ['key', 'state', 'message'])))->header('Cache-Control', 'private, no-store');
    }

    public function pay(ProcessTestPaymentRequest $request, Order $order, ProcessTestPayment $process): RedirectResponse
    {
        $attempt = $process->execute($request->user(), $order, $request->validated('idempotency_key'), $request->validated('outcome'));

        if ($attempt->status === 'declined') {
            return back()->withErrors(['payment' => $attempt->failure_message]);
        }

        $request->session()->forget('checkout.discount_code');

        return redirect()->route('customer.checkout.show', $order)->with('status', 'Test payment approved. Your media is ready below.');
    }
}
