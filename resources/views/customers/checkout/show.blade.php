@extends('layouts.public', ['title' => 'Checkout · DancePro', 'footerLabel' => 'DancePro Media'])
@section('headerParentUrl', $order->status->value === 'draft' ? route('customer.media.cart') : route('customer.media.orders.index'))

@push('styles')
<style>
    .checkout-grid { display:grid; grid-template-columns:minmax(0,1fr) minmax(280px,380px); gap:24px; align-items:start; }
    .checkout-card { padding:22px; }
    @include('customers.media._item-styles')
    .checkout-items { display:grid; gap:10px; margin-top:18px; }
    .checkout-event { margin:22px 0 10px; }
    .checkout-event h3 { font-size:18px; margin:0; }
    .checkout-event p { margin:4px 0; color:var(--muted); font-size:14px; }
    .checkout-item-price { white-space:nowrap; }
    .checkout-return { margin-bottom:24px; display:flex; align-items:center; flex-wrap:wrap; gap:16px; }
    .checkout-return p { margin:0; }
    .checkout-sidebar { display:grid; gap:24px; min-width:0; }
    .checkout-downloads [hidden] { display:none !important; }
    .checkout-downloads a { overflow-wrap:anywhere; }
    .checkout-downloads summary { cursor:pointer; font-weight:750; }
    @media(max-width:600px){.checkout-card{padding:14px}.event-selection-thumb{width:80px;height:60px}.event-selection-item{align-items:flex-start;gap:10px;flex-wrap:wrap}.checkout-item-price{margin-left:auto}.event-selection-copy strong{overflow-wrap:anywhere}}
    .test-banner { border:2px solid #0b8abd; background:#e6f7fd; padding:16px; border-radius:10px; font-weight:750; }
    .test-actions { display:grid; gap:10px; margin-top:18px; }
    .test-actions form { margin:0; }
    .test-actions button { width:100%; }
    .download-list { display:grid; gap:8px; margin-top:12px; }
    @media(max-width:760px){.checkout-grid{grid-template-columns:1fr}}
</style>
@endpush

@section('content')
@php($priceBreakdown = app(\App\Features\Orders\Services\CustomerOrderPresentation::class)->totals($order))
<section class="hero" style="padding:38px 0"><div class="container"><h1>{{ $order->status->value === 'draft' ? 'Review your order' : 'Order complete' }}</h1><p class="lead">Order {{ $order->displayNumber() }}</p></div></section>
<section class="section"><div class="container">
    @if(session('status'))<p class="test-banner" role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="card checkout-card" role="alert"><strong>Payment was not completed.</strong><p>{{ $errors->first() }}</p></div>@endif
    @if(in_array($order->status->value, ['paid', 'fulfilled'], true) && $order->items->contains(fn($item) => $item->item_type === 'video' && ($item->metadata['media_pending'] ?? false)))
        <div class="card checkout-card" style="margin-bottom:24px" role="status">
            <h2>Your routine video is being prepared</h2>
            <p>Your video order is saved to your account. Any videos still being prepared will appear automatically in <a href="{{ route('customer.media.index', ['tab' => 'gallery']) }}">My Gallery</a> as soon as they’re ready. We’ll notify you when they’re available.</p>
            <p>You can download any purchased photos immediately. Your video download period starts when the video becomes available.</p>
        </div>
    @endif
    @if($order->status->value === 'draft')
        <div class="checkout-return"><a class="button secondary" href="{{ route('customer.media.cart') }}">← Back to cart</a><p>Forgot to add your discount code? Head back to the cart.</p></div>
    @endif
    @if($order->status->value !== 'draft')
        <div class="card checkout-card" style="margin-bottom:24px" role="status">
            <h2>Your purchased media has been added to My Media</h2>
            <p>Download it now below, or return to <a href="{{ route('customer.media.index', ['tab' => 'gallery']) }}">My Media → My Gallery</a> later. Your order and invoice are also saved in My Orders.</p>
            <p>Download and save your files before the deadlines shown below. Photos are available for 12 months and competition videos for 60 days from when each becomes ready. Media still being prepared has not started its download period.</p>
            @foreach($order->items->flatMap->mediaEntitlements->filter(fn($access) => $access->ready_at && !$access->revoked_at && $access->expires_at)->groupBy(fn($access) => $access->media_type.'|'.$access->expires_at->toDateString()) as $deadlines)
                @php($deadline = $deadlines->first())
                <p><strong>{{ $deadline->media_type === 'photo' ? 'Photos' : 'Videos' }}:</strong> {{ $deadline->expires_at->isFuture() ? 'Download before' : 'Download period ended' }} {{ $deadline->expires_at->timezone(config('app.timezone'))->format('j M Y, g:i a T') }}.</p>
            @endforeach
            <a class="button secondary" href="{{ route('customer.media.index', ['tab' => 'gallery']) }}">Go to My Media</a> <a class="button" href="#downloads">Download now ↓</a>
        </div>
    @endif
    <div class="checkout-grid">
        <div class="card checkout-card" id="order-items"><h2>Media</h2>
            @foreach($rows->groupBy(fn($row) => $row['display']['studio'] ?: $row['display']['event'] ?: 'Media') as $groupTitle => $groupRows)
                <div class="checkout-event"><h3>{{ $groupTitle }}</h3></div>
                @foreach($groupRows->groupBy(fn($row) => ($row['display']['event'] ?? '').'|'.($row['display']['date'] ?? '')) as $eventRows)
                    @php($eventDisplay = $eventRows->first()['display'])
                    <div class="checkout-event">@if($eventDisplay['studio'])<h3>{{ $eventDisplay['event'] }}</h3>@endif @if($eventDisplay['date'])<p>{{ $eventDisplay['date'] }}</p>@endif</div>
                    <div class="checkout-items">
                    @foreach($eventRows as $row)
                        <article class="event-selection-item">
                            @if($row['preview'])<a href="{{ $row['preview'] }}" data-gallery-preview aria-label="Preview photo"><img class="event-selection-thumb" src="{{ $row['preview'] }}" alt="{{ $row['display']['filename'] ?: $row['display']['title'] }}" loading="lazy"></a>@else<span class="event-selection-thumb" aria-hidden="true"></span>@endif
                            <div class="event-selection-copy">
                                @if($row['display']['section'])<span>{{ $row['display']['section'] }}</span>@endif
                                <strong>{{ $row['display']['title'] }}</strong><span>{{ $row['display']['product'] }}</span>
                                @if($row['display']['filename'])<x-cart-photo-filename :filename="$row['display']['filename']" />@endif
                                @if($row['quantity'] > 1)<span>Quantity: {{ $row['quantity'] }}</span>@endif
                                @if($row['pending'] && in_array($order->status->value, ['paid', 'fulfilled'], true))<span>Your routine video will appear in My Gallery as soon as it’s ready.</span>@endif
                            </div>
                            <strong class="checkout-item-price">${{ number_format($row['amount']/100, 2) }}</strong>
                        </article>
                    @endforeach
                    </div>
                @endforeach
            @endforeach
        {{ $rows->links() }}
        <p style="display:flex;justify-content:space-between"><span>Subtotal including GST</span><strong>${{ number_format($priceBreakdown['subtotal']/100, 2) }}</strong></p>
        @if($priceBreakdown['director_discount'] > 0)<p style="display:flex;justify-content:space-between"><span>Studio director discount</span><strong>−${{ number_format($priceBreakdown['director_discount']/100, 2) }}</strong></p>@endif
        @if($order->metadata['discount_code'] ?? null)<p style="display:flex;justify-content:space-between"><span>Code {{ $order->metadata['discount_code'] }} @if(($order->metadata['discount_code_type'] ?? 'percent') === 'percent')({{ $order->metadata['discount_code_percent'] }}%)@endif</span><strong>−${{ number_format($order->metadata['discount_code_amount'] / 100, 2) }}</strong></p>@endif
        @if(($order->metadata['bulk_discount_amount'] ?? 0) > 0)<p style="display:flex;justify-content:space-between"><span>Bulk discount</span><strong>−${{ number_format($order->metadata['bulk_discount_amount'] / 100, 2) }}</strong></p>@endif
        @if(($order->metadata['account_credit_amount'] ?? 0) > 0)
            <p style="display:flex;justify-content:space-between"><span>Account credit</span><strong>−${{ number_format($order->metadata['account_credit_amount'] / 100, 2) }}</strong></p>
        @endif
        <p style="display:flex;justify-content:space-between;font-size:20px"><strong>Total including GST</strong><strong>${{ number_format($order->total_amount / 100, 2) }} AUD</strong></p>
        <p class="meta" style="display:flex;justify-content:space-between"><span>Included GST</span><span>${{ number_format($order->tax_amount / 100, 2) }}</span></p></div>
        <div class="checkout-sidebar">
            <aside class="card checkout-card">
                @if($order->status->value === 'draft')
                    @if($testMode)<div class="test-banner">Test checkout<br><span style="font-weight:500">No money will be charged and no payment details are collected.</span></div>
                    <div class="test-actions">
                        <form method="post" action="{{ route('customer.checkout.pay', $order) }}">@csrf<input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}"><input type="hidden" name="outcome" value="approved"><button class="button" type="submit">Approve test payment</button></form>
                        <form method="post" action="{{ route('customer.checkout.pay', $order) }}">@csrf<input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}"><input type="hidden" name="outcome" value="declined"><button class="button secondary" type="submit">Try a declined payment</button></form>
                    </div>@else<div class="test-banner">Checkout is currently unavailable.</div>@endif
                @else
                    <h2>Order documents</h2>
                    @if($invoice)<a class="button secondary" href="{{ route('customer.checkout.invoice', $order) }}">Download {{ $invoice['test'] ? 'sample tax invoice' : 'tax invoice' }} (PDF)</a>
                    @else<p>Your invoice is being prepared. Please contact us through My Messages if you need it.</p>@endif
                    <p>Your purchased files are listed below.</p>
                    <p><a href="{{ route('customer.media.orders.index') }}">View all orders →</a></p>
                @endif
            </aside>
            @if($order->status->value !== 'draft')
            <section class="card checkout-card checkout-downloads" id="downloads">
                <h2>Downloads</h2>
                @if(count($zipParts))
                    <h3>Photo ZIP downloads</h3>
                    <p>{{ count($zipParts) > 1 ? 'Your photos are split into numbered ZIP parts. Download each part to get all included photos.' : 'Download your photos together in one ZIP.' }} ZIPs are prepared on request; the first download may take a little longer.</p>
                    <p class="meta">Each ZIP is no larger than 1 GB. Large orders are split into numbered parts. Videos, oversized photos and photos without a recorded file size are available individually below. You can leave this page: we’ll notify you when your ZIP is ready, and email you if media-ready emails are enabled.</p>
                    <div class="download-list">
                    @foreach($zipParts as $index => $part)
                        <div data-zip-part="{{ $part['key'] }}">
                            <strong>{{ count($zipParts) === 1 ? 'Photos (ZIP)' : 'Photo ZIP part '.($index + 1).' of '.count($zipParts) }} · {{ count($part['ids']) }} photos · {{ number_format($part['bytes']/1000000, 1) }} MB</strong>
                            <p data-zip-status role="status">{{ $part['message'] }}</p>
                            <a class="button secondary" data-zip-download href="{{ route('customer.checkout.photos-zip', [$order, $part['key']]) }}" @if($part['state'] !== 'ready')hidden @endif>Download photo ZIP</a>
                            <form data-zip-prepare method="post" action="{{ route('customer.checkout.prepare-zip', [$order, $part['key']]) }}" @if(in_array($part['state'], ['queued','processing','ready']))hidden @endif>@csrf<button class="button secondary" type="submit">{{ $part['state'] === 'failed' ? 'Try preparing ZIP again' : 'Prepare photo ZIP' }}</button></form>
                        </div>
                    @endforeach
                    </div>
                @endif
                <details @if(!count($zipParts) || request()->has('downloads_page'))open @endif style="margin-top:20px"><summary>Individual files ({{ $downloads->total() }})</summary>
                    <div class="download-list">@forelse($downloads as $asset)<a href="{{ route('customer.purchases.download', [$asset->entitlement_id, $asset]) }}">Download {{ $asset->original_filename ?: $asset->display_name }} @if($asset->size_bytes)<span class="meta">· {{ number_format($asset->size_bytes/1024/1024,1) }} MB</span>@endif</a>@empty<p>Your ready files will appear here.</p>@endforelse</div>
                    {{ $downloads->links() }}
                </details>
                @foreach($order->items as $item)@foreach($item->mediaEntitlements as $entitlement)
                    @if($entitlement->revoked_at)<p>{{ $item->snapshot_display_name }}: download access removed.</p>
                    @elseif(!$entitlement->ready_at)<p>{{ $item->snapshot_display_name }}: preparing — its download clock has not started.</p>
                    @elseif(!$entitlement->expires_at?->isFuture())<p>{{ $item->snapshot_display_name }}: download period ended.</p>@endif
                @endforeach @endforeach
            </section>
            @endif
        </div>
    </div>
    <x-gallery-photo-viewer />
</div></section>
@endsection

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(() => {
    const parts = [...document.querySelectorAll('[data-zip-part]')];
    if (!parts.length) return;
    let timer;
    const refresh = async () => {
        try {
            const response = await fetch(@json(route('customer.checkout.zip-status', $order)), {headers:{Accept:'application/json'}});
            if (!response.ok) throw new Error();
            const states = await response.json();
            let pending = false;
            parts.forEach(element => {
                const state = states.find(part => part.key === element.dataset.zipPart);
                if (!state) { element.querySelector('[data-zip-status]').textContent = 'Download availability changed. Reload this page to see your current files.'; element.querySelector('[data-zip-download]').hidden = true; element.querySelector('[data-zip-prepare]').hidden = true; return; }
                element.querySelector('[data-zip-status]').textContent = state.message;
                element.querySelector('[data-zip-download]').hidden = state.state !== 'ready';
                element.querySelector('[data-zip-prepare]').hidden = ['queued','processing','ready'].includes(state.state);
                element.querySelector('button').disabled = false;
                pending ||= ['queued','processing'].includes(state.state);
            });
            if (pending) timer = setTimeout(refresh, 5000);
        } catch (_) {
            parts.forEach(element => { element.querySelector('[data-zip-status]').textContent = 'Unable to check ZIP progress. Reload the page to check again; individual files are still available below.'; });
        }
    };
    parts.forEach(element => element.querySelector('form').addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget;
        form.querySelector('button').disabled = true;
        element.querySelector('[data-zip-status]').textContent = 'Requesting your ZIP…';
        try {
            const response = await fetch(form.action, {method:'POST',body:new FormData(form),headers:{Accept:'application/json'}});
            if (!response.ok) throw new Error();
            clearTimeout(timer); await refresh();
        } catch (_) { element.querySelector('[data-zip-status]').textContent = 'Unable to prepare this ZIP. Please try again, or download individual files below.'; form.querySelector('button').disabled = false; }
    }));
    refresh();
})();
</script>
@endpush
