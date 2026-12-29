@php($stagePhoto = config('website.heroes.home'))
<section class="web-stage" aria-labelledby="website-title">
    <div class="web-stage-frame">
        <div class="web-stage-photo">
            @if(!empty($content['image']))
                <img src="{{ Storage::disk(config('uploads.public_disk'))->url($content['image']) }}" alt="" fetchpriority="high">
            @elseif($stagePhoto === 'home-performance')
                <div class="web-stage-art">
                    <x-website.picture :photo="$stagePhoto" :priority="true" sizes="(max-width: 700px) 200vw, 100vw" />
                    @include('website._aperture')
                </div>
            @else
                <x-website.picture :photo="$stagePhoto" :priority="true" />
            @endif
        </div>
        <div class="web-stage-copy">
            <h1 id="website-title">
                <img src="{{ asset('images/brand/dancepro-logo-inverse-landscape.png') }}" width="1200" height="266" alt="{{ $content['heading'] }}">
            </h1>
            <div class="web-hero-actions">
                @if(auth()->user()?->canAccessCustomer())
                    <a class="web-button" href="{{ route('customer.media.index') }}">Open My Media <x-website.arrow /></a>
                    <a class="web-text-link" href="{{ route('customer.media.index', ['tab' => 'events']) }}#add-media-heading">Add a studio or event <x-website.arrow /></a>
                @else
                    <a class="web-button" href="{{ route('guest-galleries.index') }}">Find your event <x-website.arrow /></a>
                @endif
            </div>
        </div>
    </div>
</section>
