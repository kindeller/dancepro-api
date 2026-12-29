<div class="container" id="website-content">
    <section class="web-account" aria-labelledby="account-heading">
        <div class="web-account-intro">
            <div>
                <h2 id="account-heading">{{ $content['eyebrow'] ?: 'Your DancePro account' }}</h2>
                @if(!empty($content['body']))
                    <p>{{ $content['body'] }}</p>
                @endif
            </div>
            @guest
                <div class="web-account-actions">
                    <a class="web-button" href="{{ route('customer.register') }}">Create an account</a>
                    <a class="web-text-link" href="{{ route('login') }}">Sign in <x-website.arrow /></a>
                </div>
            @endguest
        </div>
        <ol class="web-account-steps">
            @foreach($sections as $section)
                <li>
                    <h3>{{ $section['title'] }}</h3>
                    <p>{{ $section['body'] ?? '' }}</p>
                    @if(!empty($section['link_url']) && !empty($section['link_label']))
                        <a class="web-text-link" href="{{ $section['link_url'] }}">{{ $section['link_label'] }} <x-website.arrow /></a>
                    @endif
                </li>
            @endforeach
        </ol>
        <a class="web-text-link" href="{{ route('website.help') }}#article-guide-media-account-guide">Account help <x-website.arrow /></a>
    </section>
    <section class="web-home-galleries" aria-label="Media galleries">
        @foreach(['concert' => 'concert-finale', 'competition' => 'competition-leap'] as $type => $photo)
            <a href="{{ route('guest-galleries.index', ['type' => $type]) }}" data-reveal>
                <x-website.picture :photo="$photo" sizes="(max-width: 700px) 100vw, 50vw" />
                <h2>Browse {{ $type }} galleries <x-website.arrow /></h2>
            </a>
        @endforeach
    </section>
    <div class="web-calendar">
        @include('website._events')
    </div>
</div>
<section class="web-home-organisers" aria-labelledby="organiser-heading">
    <div class="container">
        <x-website.picture photo="curtain-call" sizes="(max-width: 700px) 100vw, 50vw" />
        <div>
            <h2 id="organiser-heading">For studios and event organisers</h2>
            <p>We photograph and film concerts and competitions in Perth. Get in touch with your date and venue to check availability.</p>
            <div class="web-organiser-actions">
                <a class="web-text-link" href="{{ route('website.services') }}">Our services <x-website.arrow /></a>
                <a class="web-text-link" href="{{ route('website.help') }}#contact">Contact DancePro <x-website.arrow /></a>
            </div>
        </div>
    </div>
</section>
