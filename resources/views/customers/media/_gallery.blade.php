<section class="media-section" aria-labelledby="purchased-heading" data-media-tabs>
    <div class="media-section-head"><h2 id="purchased-heading">My Gallery</h2>
        <div class="media-tabs" role="tablist" aria-label="My Gallery media">
            @foreach(['all' => 'All', 'photos' => 'Photos', 'videos' => 'Videos'] as $filter => $label)
                <button type="button" role="tab" id="purchased-{{ $filter }}-tab" aria-controls="purchased-{{ $filter }}" aria-selected="{{ $filter === 'all' ? 'true' : 'false' }}" @if($filter !== 'all')tabindex="-1"@endif data-media-tab="purchased-{{ $filter }}">{{ $label }}</button>
            @endforeach
        </div>
    </div>
    <p class="meta">Your purchased media and added concert videos, together in one gallery. <a href="{{ route('customer.media.help') }}#article-guide-download-history">Downloads and access dates</a></p>
    @foreach(['all' => 'media', 'photos' => 'photos', 'videos' => 'videos'] as $filter => $label)
        <div id="purchased-{{ $filter }}" role="tabpanel" aria-labelledby="purchased-{{ $filter }}-tab" @if($filter !== 'all')hidden @endif>
            <div class="owned-gallery-groups">
            @php($visibleGroups = $galleryGroups->filter(fn($group) => $filter === 'all' || $group['albums']->contains(fn($album) => in_array($filter, $album['types']))))
            @forelse($visibleGroups as $group)
                <details class="card owned-gallery-group" data-gallery-group="{{ $group['key'] }}">
                    <summary>@if($group['logo'])<img src="{{ $group['logo'] }}" alt="">@endif<div><strong>{{ $group['title'] }}</strong>@if($group['date'])<small>{{ $group['date'] }}</small>@endif</div><svg class="owned-gallery-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
                    <div class="gallery-navigation-grid owned-gallery-albums">
                        @foreach($group['albums']->filter(fn($album) => $filter === 'all' || in_array($filter, $album['types'])) as $album)
                            @include('customers.media._owned-album')
                        @endforeach
                    </div>
                </details>
            @empty<div class="empty"><p>No {{ $label }} are linked to My Gallery yet.</p></div>@endforelse
            </div>
        </div>
    @endforeach
</section>
