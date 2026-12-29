{{-- The mask follows the soloist in home-performance. Keep the image and overlay in the same frame. --}}
<svg aria-hidden="true" viewBox="0 0 1440 840" fill="none">
    <defs>
        <mask id="stage-soloist">
            <rect width="1440" height="840" fill="white"/>
            <path d="M367 73 L380 69 L383 53 L389 58 L389 79 L455 109 Q466 81 493 97 L498 115 L526 102 L542 99 L554 90 L603 73 L602 52 L608 51 L615 71 L625 74 L607 81 L591 93 L545 122 L546 173 L519 152 L518 192 L560 325 L581 354 L550 355 L535 306 L496 235 L489 235 L451 295 L427 354 L405 354 L421 322 L445 271 L471 196 L454 136 L395 97 L390 87Z" transform="translate(13 37) scale(2.23)" fill="black"/>
        </mask>
        <linearGradient id="stage-shade">
            <stop stop-color="black" offset=".32"/>
            <stop offset=".405" stop-color="black" stop-opacity=".94"/>
            <stop offset=".58" stop-color="black" stop-opacity="0"/>
        </linearGradient>
        <linearGradient id="stage-top" x2="0" y2="1">
            <stop stop-color="black" offset=".05"/>
            <stop offset=".23" stop-color="black" stop-opacity="0"/>
        </linearGradient>
    </defs>
    <rect width="1440" height="840" fill="url(#stage-shade)"/>
    <rect width="1440" height="840" fill="url(#stage-top)"/>
    <g mask="url(#stage-soloist)">
        <g transform="translate(1086 466)">
            <g class="web-aperture">
                <circle r="294" stroke="var(--highlight)" stroke-width="1.1" opacity=".65"/>
                <circle r="312" stroke="var(--highlight)" stroke-dasharray="1 9.9" opacity=".6"/>
                <path d="M-270 156A312 312 0 0 0 296 97" stroke="var(--brand)" stroke-width="3"/>
                <path d="M-310 -34A312 312 0 0 1 -35 -310" stroke="var(--highlight)" stroke-width="2"/>
                @for ($angle = 0; $angle < 360; $angle += 45)
                    <g transform="rotate({{ $angle }})">
                        <path d="M0 -306V-322" stroke="white"/>
                        <path d="M0 -294L149 -52" opacity=".2" stroke="var(--outline)"/>
                    </g>
                @endfor
                <circle cx="-270" cy="156" r="5" fill="var(--highlight)"/>
            </g>
        </g>
    </g>
</svg>
