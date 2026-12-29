<?php

namespace App\Features\Orders\Services;

use App\Features\Orders\Models\Order;
use App\Features\StudioBilling\Models\StudioBillingSetting;
use App\Shared\Pdf\PdfOptions;
use Dompdf\Dompdf;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CustomerOrderInvoice
{
    public function __construct(private readonly PdfOptions $pdfOptions) {}

    public function snapshot(Order $order): ?array
    {
        if (! app(CustomerOrderDownloads::class)->isPaid($order)) {
            return null;
        }

        return DB::transaction(function () use ($order): ?array {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($existing = $locked->metadata['invoice'] ?? null) {
                return $existing;
            }
            $issuer = StudioBillingSetting::first()?->only(['business_name', 'abn', 'address', 'email']);
            if (! ($issuer['business_name'] ?? null) || ! ($issuer['abn'] ?? null) || ! ($issuer['email'] ?? null)) {
                return null;
            }
            app(CustomerOrderPresentation::class)->snapshot($locked);
            $invoice = ['issuer' => $issuer, 'issued_at' => $locked->paid_at->toIso8601String(),
                'test' => $locked->paymentAttempts()->where('status', 'approved')->where('metadata->mode', 'test')->exists()];
            $locked->update(['metadata' => ($locked->metadata ?? []) + ['invoice' => $invoice]]);

            return $invoice;
        });
    }

    public function download(Order $order): Response
    {
        $invoice = $this->snapshot($order);
        abort_unless($invoice, 409, 'Your invoice is being prepared. Please contact DancePro through My Messages.');

        return response($this->bytes($order, $invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="DancePro-Tax-Invoice-'.$order->displayNumber().'.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function lines(Order $order): Collection
    {
        return app(CustomerOrderPresentation::class)->rows($order)->map(function (array $row): array {
            $product = $row['items']->first()->metadata['product'] ?? null;

            return [
                'item' => match ($product) {
                    'concert_photo' => 'Individual concert photo',
                    'photo' => 'Individual competition photo',
                    'routine_photos' => 'Competition photo package',
                    'routine_video' => 'Competition video',
                    'routine_package' => 'Competition package',
                    default => $row['display']['product'],
                },
                'quantity' => max(1, (int) $row['quantity']),
                'amount' => $row['amount'],
                'tax_rates' => $row['items']->pluck('tax_rate_basis_points')->unique()->sort()->values()->all(),
            ];
        })->groupBy(fn (array $line): string => json_encode([
            $line['item'], $line['amount'] / $line['quantity'], $line['tax_rates'],
        ]))->map(fn (Collection $lines): array => [
            'item' => $lines->first()['item'],
            'quantity' => $lines->sum('quantity'),
            'amount' => $lines->sum('amount'),
        ])->values();
    }

    public function bytes(Order $order, array $invoice): string
    {
        $rows = $this->lines($order);
        $logo = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/brand/dancepro-logo-colour-landscape.png')));
        $pdf = new Dompdf($this->pdfOptions->create(['isRemoteEnabled' => false, 'isPhpEnabled' => false,
            'defaultFont' => 'DejaVu Sans', 'chroot' => public_path()]));
        $pdf->loadHtml(view('customers.checkout.invoice', compact('order', 'invoice', 'rows', 'logo'))->render());
        $pdf->setPaper('A4');
        $pdf->render();
        $pdf->getCanvas()->page_text(470, 815, 'Page {PAGE_NUM} of {PAGE_COUNT}', null, 8, [0.4, 0.45, 0.5]);

        return $pdf->output();
    }
}
