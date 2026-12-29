@props(['href' => null])
@php($notificationCount = auth()->user() ? app(\App\Features\Customers\Services\StudioHubNavigationIndicators::class)->count(auth()->user()) : 0)
<a class="app-switch-link studio-hub-link" href="{{ $href ?? route('customer.studio-hub') }}" @if(request()->routeIs('customer.studio-communications.*', 'customer.studio-invoices.*', 'customer.studio-bookings.*', 'customer.studio-timeline.*')) aria-current="page" @endif>
    @if($notificationCount)<span class="app-switch-badge" data-unread-count="studio_hub" aria-label="{{ $notificationCount }} studio items needing attention">{{ $notificationCount }}</span>@endif
    <svg viewBox="0 0 24 24" aria-hidden="true" style="width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.8"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6M8 9h2m4 0h2"/></svg><span>Studio Hub</span></a>
