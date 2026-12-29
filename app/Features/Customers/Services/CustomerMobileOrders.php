<?php

namespace App\Features\Customers\Services;

use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderMediaEntitlement;
use App\Features\Orders\Services\CustomerOrderDownloads;
use App\Features\Orders\Services\CustomerOrderPresentation;
use App\Models\User;

class CustomerMobileOrders
{
    public function __construct(private readonly CustomerOrderHistory $history, private readonly CustomerOrderPresentation $presentation,
        private readonly CustomerOrderDownloads $downloads) {}

    public function index(User $user, int $perPage): array
    {
        return CustomerMobilePagination::page($this->history->forUser($user, $perPage), $this->summary(...));
    }

    public function assertOwner(User $user, Order $order, bool $paid = false): void
    {
        abort_unless($order->user_id === $user->id && in_array($order->status->value, ['draft', 'pending', 'paid', 'fulfilled']) && (! $paid || $this->downloads->isPaid($order)), 404);
    }

    public function summary(Order $order): array
    {
        return ['uuid' => $order->uuid, 'number' => $order->displayNumber(), 'status' => $order->status->value,
            'currency' => $order->currency, 'subtotal_amount' => $order->subtotal_amount, 'total_amount' => $order->total_amount,
            'tax_amount' => $order->tax_amount, 'payment_amount' => $order->paymentAmount(), 'placed_at' => $order->placed_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(), 'fulfilled_at' => $order->fulfilled_at?->toIso8601String()];
    }

    public function show(User $user, Order $order): array
    {
        $this->assertOwner($user, $order);
        $paid = $this->downloads->isPaid($order);
        $rows = CustomerMobilePagination::page($this->presentation->paginate($order), fn ($row) => [
            'products' => $row['items']->pluck('item_type')->unique()->values()->all(), 'display' => $row['display'], 'quantity' => $row['quantity'],
            'amount' => $row['amount'], ...($paid ? ['pending' => $row['pending']] : [])]);
        $files = $this->downloads->available($order)->paginate(50, ['*'], 'downloads_page');
        $entitlements = OrderMediaEntitlement::whereIn('id', collect($files->items())->pluck('entitlement_id'))->get()->keyBy('id');

        return $this->summary($order) + ['items' => $rows,
            'downloads' => CustomerMobilePagination::page($files, fn ($asset) => [
                'uuid' => $asset->uuid, 'type' => $asset->media_type->value, 'title' => $asset->display_name ?? $asset->original_filename,
                'download_url' => route('api.v1.customer.gallery.download', [$entitlements[$asset->entitlement_id]->uuid, $asset->uuid])]),
            'zip_parts' => $this->parts($order), 'invoice_url' => $paid ? route('api.v1.customer.orders.invoice', $order) : null,
            'test_payment_enabled' => app()->environment(['local', 'testing']) && config('payments.driver') === 'fake',
            ...($paid ? ['delivery_message' => 'Your available media is in My Gallery. Any videos still being prepared will be added automatically when available.'] : [])];
    }

    public function parts(Order $order): array
    {
        return collect($this->downloads->parts($order))->map(fn ($part) => [
            'key' => $part['key'], 'state' => $part['state'], 'message' => $part['message'], 'file_count' => count($part['ids']),
            'size_bytes' => $part['bytes'], 'download_url' => $part['state'] === 'ready' ? route('api.v1.customer.orders.zip.download', [$order, $part['key']]) : null])->all();
    }
}
