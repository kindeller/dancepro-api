<nav class="section-tabs" aria-label="My Media sections"><div class="container">
    <a href="{{ route('customer.media.index', ['tab' => 'events']) }}" @if($mediaTab === 'events') aria-current="page" @endif>My Events <x-recommendation-badge :count="$recommendationUnread['total'] ?? app(\App\Features\Customers\Services\RecommendationUnread::class)->counts(auth()->user())['total']" /></a>
    <a href="{{ route('customer.media.index', ['tab' => 'gallery']) }}" @if($mediaTab === 'gallery') aria-current="page" @endif>My Gallery</a>
    <a href="{{ route('customer.media.orders.index') }}" @if($mediaTab === 'orders') aria-current="page" @endif>My Orders</a>
</div></nav>
