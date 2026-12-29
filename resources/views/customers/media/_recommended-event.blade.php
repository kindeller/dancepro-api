@php($event = $suggestion['event'])
@if($suggestion['registered'])
<a class="card media-card compact-media-card gallery-navigation-card" data-recommended-event="{{ $event->uuid }}" href="{{ route('customer.competitions.recommended', ['schedulingEvent' => $event, 'filter' => $filter]) }}">
@else
<button class="card media-card compact-media-card gallery-navigation-card" type="button" data-recommended-event="{{ $event->uuid }}" data-open-event-access data-event-uuid="{{ $event->uuid }}" data-event-title="{{ $event->name }}" data-recommendation-filter="{{ $filter }}">
@endif
    <div class="media-card-image gallery-nav-image {{ !$suggestion['photo'] ? 'is-logo' : '' }}">
        <x-recommendation-badge :count="count($recommendationUnread['events'][$event->uuid] ?? [])" :event="$event->uuid" :overlay="true" />
        @if($suggestion['photo'])<img loading="lazy" src="{{ route('customer.media.recommendations.thumbnail', ['schedulingEvent' => $event, 'item' => $suggestion['coverRoutine'], 'photo' => $suggestion['photo'], 'size' => 'cover']) }}" alt="">
        @elseif($event->crewLogoUrl())<img loading="lazy" src="{{ $event->crewLogoUrl() }}" alt="">
        @else<span>Competition media</span>@endif
    </div>
    <div class="media-card-body gallery-nav-body"><h3 class="gallery-nav-title">{{ $event->name }}</h3><p class="gallery-nav-subtitle">{{ $event->event_date?->format('j M Y') ?? 'Date to be confirmed' }}</p></div>
    <div class="gallery-nav-footer"><span class="gallery-nav-action">{{ $suggestion['registered'] ? 'View recommended routines →' : 'Add event login to view →' }}</span></div>
@if($suggestion['registered'])</a>@else</button>@endif
