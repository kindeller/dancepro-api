@foreach(['favourites' => 'Favourites', 'cart' => 'Cart'] as $kind => $label)
<a class="app-switch-link saved-media-link" data-account-selection="{{ $kind }}" href="{{ route('customer.media.'.$kind) }}" @if(request()->routeIs('customer.media.'.$kind)) aria-current="page" @endif @if(!$publicSelectionCounts[$kind]) hidden @endif>
    <span class="app-switch-badge saved-media-count" aria-label="{{ $publicSelectionCounts[$kind] }} {{ $kind === 'cart' ? 'items in cart' : 'favourites' }}">{{ $publicSelectionCounts[$kind] }}</span>
    <svg viewBox="0 0 24 24" aria-hidden="true">@if($kind === 'favourites')<path d="M20.8 8.5c0 5-8.8 11-8.8 11s-8.8-6-8.8-11a4.6 4.6 0 0 1 8.8-1.8 4.6 4.6 0 0 1 8.8 1.8Z"/>@else<path d="M3 4h2l2.1 11h11.5l2-8H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>@endif</svg>
    <span>{{ $label }}</span>
</a>
@endforeach
@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(() => {
    const row = document.querySelector('[data-account-shortcuts]');
    if (!row) return;
    window.addEventListener('dancepro:selection-counts', event => {
        for (const [kind, key] of [['favourites', 'favourite_count'], ['cart', 'cart_count']]) {
            const link = row.querySelector(`[data-account-selection="${kind}"]`);
            const value = Number(event.detail?.[key]);
            if (!link || !Number.isFinite(value) || value < 0) continue;
            link.hidden = value === 0;
            const badge = link.querySelector('.saved-media-count');
            badge.textContent = value;
            badge.setAttribute('aria-label', `${value} ${kind === 'cart' ? 'items in cart' : 'favourites'}`);
        }
        row.hidden = !Array.from(row.querySelectorAll('nav > a')).some(link => !link.hidden);
    });
})();
</script>
@endpush
