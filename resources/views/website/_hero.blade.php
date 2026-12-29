<section class="web-hero" aria-labelledby="website-title">
    <div class="web-hero-visual">
        @if(!empty($heroImage))
            <img src="{{ Storage::disk(config('uploads.public_disk'))->url($heroImage) }}" alt="" fetchpriority="high">
        @else
            <x-website.picture :photo="$heroPhoto" :priority="true" sizes="(max-width: 700px) 100vw, 55vw" />
        @endif
    </div>
    <div class="container web-hero-content">
        @if(!empty($heroEyebrow) && $heroEyebrow !== $heroHeading)
            <span class="web-kicker">{{ $heroEyebrow }}</span>
        @endif
        <h1 id="website-title">{{ $heroHeading }}</h1>
        <p>{{ $heroDescription }}</p>
    </div>
</section>
