@php($priceBreakdown = app(\App\Features\Orders\Services\CustomerOrderPresentation::class)->totals($order))
<!doctype html><html lang="en"><head><meta charset="utf-8"><style>
@page { margin:35px 38px 50px; }
body { font-family:'DejaVu Sans',sans-serif; font-size:10px; line-height:1.5; color:#101820; }
h1 { font-size:24px; margin:16px 0 4px; } p { margin:4px 0; } .muted { color:#627681; }
.logo { width:220px; } .paid { color:#147b4d; font-weight:bold; } .test { padding:10px; border:1px solid #09a2cf; background:#e9f8fd; }
table { width:100%; border-collapse:collapse; table-layout:fixed; } td,th { vertical-align:top; padding:9px 7px; word-wrap:break-word; }
.details { margin:20px 0; } .details td { padding:0; } .lines th { text-align:left; background:#101820; color:#fff; }
.lines td { border-bottom:1px solid #d7e1e6; } thead { display:table-header-group; } tr { page-break-inside:avoid; }
.amount { text-align:right; } .totals { page-break-inside:avoid; width:65%; margin:20px 0 0 auto; } .totals td { padding:5px; } .total td { border-top:2px solid #00a3d1; font-weight:bold; font-size:12px; }
</style></head><body>
<img class="logo" src="{{ $logo }}" alt="DancePro">
<h1>{{ $invoice['test'] ? 'Sample tax invoice' : 'Tax invoice' }}</h1>
<p>Invoice {{ $order->displayNumber() }} · {{ \Illuminate\Support\Carbon::parse($invoice['issued_at'])->timezone(config('app.timezone'))->format('j M Y') }}</p>
<p class="paid">{{ $invoice['test'] ? 'TEST PAYMENT — no money charged' : 'PAID' }}</p>
@if($invoice['test'])<p class="test">Test checkout only. This sample is not a valid tax invoice.</p>@endif
<table class="details"><tr><td><strong>{{ $invoice['issuer']['business_name'] }}</strong><br>ABN {{ $invoice['issuer']['abn'] }}<br>{!! nl2br(e($invoice['issuer']['address'] ?? '')) !!}<br>{{ $invoice['issuer']['email'] }}</td><td><strong>Bill to</strong><br>{{ $order->customer_name }}<br>{{ $order->customer_email }}</td></tr></table>
<table class="lines"><thead><tr><th style="width:63%">Item</th><th style="width:15%">Quantity</th><th style="width:22%;text-align:right">Price ({{ $order->currency }})</th></tr></thead><tbody>
@foreach($rows as $row)<tr><td>{{ $row['item'] }}</td><td>{{ $row['quantity'] }}</td><td class="amount">${{ number_format($row['amount']/100,2) }}</td></tr>@endforeach
</tbody></table>
<table class="totals"><tr><td>Subtotal including GST</td><td class="amount">${{ number_format($priceBreakdown['subtotal']/100,2) }}</td></tr>
@if($priceBreakdown['director_discount'] > 0)<tr><td>Studio director discount</td><td class="amount">−${{ number_format($priceBreakdown['director_discount']/100,2) }}</td></tr>@endif
@if(($order->metadata['discount_code_amount'] ?? 0)>0)<tr><td>Discount code {{ $order->metadata['discount_code'] ?? '' }}</td><td class="amount">−${{ number_format($order->metadata['discount_code_amount']/100,2) }}</td></tr>@endif
@if(($order->metadata['bulk_discount_amount'] ?? 0)>0)<tr><td>Bulk discount</td><td class="amount">−${{ number_format($order->metadata['bulk_discount_amount']/100,2) }}</td></tr>@endif
@if(($order->metadata['account_credit_amount'] ?? 0)>0)<tr><td>Account credit</td><td class="amount">−${{ number_format($order->metadata['account_credit_amount']/100,2) }}</td></tr>@endif
<tr class="total"><td>Total paid including GST</td><td class="amount">${{ number_format($order->total_amount/100,2) }} {{ $order->currency }}</td></tr>
<tr><td>Included GST</td><td class="amount">${{ number_format($order->tax_amount/100,2) }}</td></tr></table>
<p class="muted">Thank you for your order. Your media and download availability are in My Media → My Orders.</p>
</body></html>
