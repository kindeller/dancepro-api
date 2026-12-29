@php
    $studioReview = $studioReview ?? false;
    $programmeUrl = $programmeUrl ?? $concert->programForDisplay();
    $photoGalleryUrl = $concert->photoGalleryForDisplay();
@endphp
<div class="concert-utilities">
@include('public.concerts._download-manager')
<article class="card utility concert-resources">
<h3>Concert resources</h3>
<div class="concert-resource-links">
    @if($programmeUrl)<a class="button secondary" href="{{ $programmeUrl }}" target="_blank" rel="noopener">Open programme</a>@else<span class="muted">Programme not available yet</span>@endif
    @if($photoGalleryUrl)<a class="button secondary" href="{{ $photoGalleryUrl }}">Open photo gallery</a>@else<span class="muted">Photo gallery not released yet</span>@endif
</div>
@if(!$studioReview && auth()->check() && app(\App\Features\Concerts\Services\ConcertFamilyAccess::class)->canShare(auth()->user(), $concert))
<div class="concert-resource-section"><h4>Share with family</h4><p class="muted">Invite up to three family members with private, time-limited access.</p><a class="button secondary" href="{{ route('customer.concert-family.index', $concert) }}">Family sharing</a></div>
@endif
<div class="concert-resource-section"><h4>Help &amp; guides</h4><div class="concert-help-links"><a href="{{ route('website.help') }}#article-website-downloading-several-concert-videos">Downloading your concert</a>
@if($studioReview)<a href="{{ route('customer.media.help') }}#article-guide-studio-review-guide">Studio review &amp; release</a>@else<a href="{{ route('website.help') }}#article-website-sharing-concert-videos-with-family">Family invitations</a>@endif</div></div>
</article>
</div>
@once
@push('styles')
<style>
.concert-utilities{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:20px;margin-top:24px;align-items:start}
.concert-utilities>.card{min-width:0;padding:24px}.concert-utilities h3{margin:0 0 12px}.concert-utilities p{line-height:1.6}
.concert-resource-links,.concert-help-links{display:flex;flex-wrap:wrap;align-items:center;gap:12px}.concert-resource-links .button{white-space:normal;text-align:center}
.concert-resource-section{border-top:1px solid var(--line);padding-top:18px;margin-top:20px}.concert-resource-section h4{margin:0 0 8px}.concert-resource-section p{margin:0 0 14px}
.concert-utilities details li{margin-block:8px;overflow-wrap:anywhere}
@media(max-width:900px){.concert-utilities{grid-template-columns:1fr}.concert-utilities>.card{padding:18px}}
</style>
@endpush
@endonce
