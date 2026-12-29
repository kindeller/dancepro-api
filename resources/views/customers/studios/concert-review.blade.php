@extends('layouts.public', ['title' => 'Review concert video'])
@section('content')
<section class="director-approval-bar" aria-label="Concert approval requirements">
<div class="container director-approval-inner">
<div class="director-approval-requirements">
<strong>Studio review &amp; release · {{ $concert?->eventName() ?? $event->name }}</strong>
<p>Watch every item. Check the running order, titles, picture, sound/music and studio videos or slideshows.</p>
<div class="director-approval-links"><a href="{{ route('customer.studio-communications.index', $event->studio) }}">← Studio Hub</a><a href="{{ route('customer.media.help') }}#article-guide-studio-review-guide">Review requirements &amp; help</a>@if(!$released && $reviewAvailable)<a href="#review-corrections">Request corrections</a>@endif</div>
</div>
@if($released)<strong class="director-approval-complete">Concert released</strong>
@elseif($canRelease)
<form method="post" action="{{ route('customer.concert-review.release', $event) }}" class="director-approval-action">@csrf
<input type="hidden" name="revision" value="{{ $review->revision }}"><input type="hidden" name="batch_uuid" value="{{ $uploads['batch']->uuid }}">
<label><input type="checkbox" name="confirm_release" value="1" required> I have reviewed all concert videos and approve their release to families.</label>
<button class="button">Release concert video</button>
</form>
@else<p class="director-approval-waiting">{{ $review->revision ? 'DancePro is working through your corrections. Release becomes available after the corrections email is sent.' : 'Your concert video is still being prepared. DancePro will email you when it is ready.' }}</p>
@endif
</div>
</section>
<section class="hero"><div class="container">
@include('customers._heading', ['headingImageUrl' => $event->studio->logoUrl(), 'eyebrow' => $event->studio->name, 'heading' => $concert?->eventName() ?? $event->name, 'description' => 'Stream or download every item, then request corrections or approve and release your concert.'])
<div class="meta" style="color:#d9e8ee">{{ $event->event_date?->format('j F Y') }} @if($concert?->venue_name) · {{ $concert->venue_name }} @endif</div>
</div></section>
<section class="section"><div class="container concert-review-page">
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($released)
<section class="card card-pad" style="margin-bottom:24px"><h2>Concert released</h2>
<p>Your concert is available in My Gallery. DancePro will provide the email template to send to your dancers and families.</p>
</section>
@endif
@if($reviewAvailable || $released)
@php($playerScriptAvailable = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
@include('public.concerts._media-player')
@include('public.concerts._resources', ['studioReview' => true])
@endif
@if(!$released && $reviewAvailable)
<form method="post" action="{{ route('customer.concert-review.feedback', $event) }}" class="card card-pad review-corrections" id="review-corrections">@csrf
<h2>Request corrections</h2><p>Include the video filename, time in the video and what needs changing. DancePro will email you when the updated videos are ready.</p>
<input type="hidden" name="revision" value="{{ $review->revision }}"><input type="hidden" name="batch_uuid" value="{{ $uploads['batch']->uuid }}">
<label>Corrections requested<textarea name="feedback" rows="6" maxlength="8000" required placeholder="Include the video filename, time in the video, and what needs changing."></textarea></label>
<button class="button">Send corrections to DancePro</button></form>
@endif
@if($review->feedback)<section class="card card-pad" style="margin-top:18px"><h2>Your feedback</h2>@foreach($review->feedback as $feedback)<p><strong>{{ $feedback['name'] }}</strong> · {{ \Carbon\Carbon::parse($feedback['created_at'])->format('j M Y, g:i a') }}</p><p style="white-space:pre-wrap">{{ $feedback['body'] }}</p>@endforeach</section>@endif
</div></section>
@endsection
@push('styles')
<style>
.director-approval-bar{position:sticky;top:0;z-index:40;background:var(--soft);border-block:1px solid #b8dce8;box-shadow:0 4px 16px rgba(16,32,44,.12)}
.director-approval-inner{display:flex;align-items:center;justify-content:space-between;gap:24px;padding-block:14px}
.director-approval-requirements{flex:1;min-width:0}.director-approval-requirements strong{display:block;overflow-wrap:anywhere}
.director-approval-requirements p{margin:6px 0;font-size:14px;line-height:1.5}
.director-approval-links{display:flex;flex-wrap:wrap;gap:6px 16px;font-size:13px}
.director-approval-action{display:grid;gap:8px;max-width:390px;flex:0 1 390px}
.director-approval-action label{display:flex;align-items:flex-start;gap:10px;margin:0;font-size:13px;line-height:1.4}
.director-approval-action input[type=checkbox]{width:auto;flex-shrink:0;margin-top:3px}.director-approval-action button{justify-self:start}
.director-approval-complete{color:var(--ok)}.director-approval-waiting{max-width:390px;font-size:14px;line-height:1.5}
.concert-review-page .card-pad{padding:24px}.review-corrections{margin-top:24px;scroll-margin-top:220px}
.concert-review-page textarea{width:100%;min-height:160px;margin-top:10px}.concert-review-page .button{white-space:normal;text-align:center}
@media(max-width:700px){.director-approval-inner{display:block;padding-block:10px}.director-approval-requirements p{font-size:12px;line-height:1.4}.director-approval-action{max-width:none;margin-top:10px;grid-template-columns:minmax(0,1fr) auto;align-items:center}.director-approval-action label{font-size:11px}.director-approval-action button{font-size:12px;padding:10px}.concert-review-page .card-pad{padding:16px}.review-corrections{scroll-margin-top:270px}}
</style>
@endpush
@push('scripts')
@if(($reviewAvailable || $released) && $assets->isNotEmpty() && $playerScriptAvailable)
@vite('resources/js/concert-player.js')
@endif
@endpush
