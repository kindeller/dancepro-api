@once
@push('styles')
<style>
    [data-photo-load-frame]:not(.is-image-ready) [data-photo-load-actions] { visibility:hidden; }
    .gallery-photo-tile [data-photo-load-frame]:not(.is-image-ready) .gallery-photo-check,
    .concert-photo-tile [data-photo-load-frame]:not(.is-image-ready) .concert-photo-check { visibility:hidden; }
    .gallery-photo-tile [data-photo-load-frame]:not(.is-image-ready) > a,
    .concert-photo-tile [data-photo-load-frame]:not(.is-image-ready) > a { min-height:120px; background:var(--paper); }
</style>
@endpush
@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(() => {
    document.querySelectorAll('[data-photo-load-frame]').forEach(frame => {
        const image = frame.querySelector('img');
        if (!image) return;
        const update = () => frame.classList.toggle('is-image-ready', image.complete && image.naturalWidth > 0);
        image.addEventListener('load', update);
        image.addEventListener('error', update);
        new MutationObserver(update).observe(image, {attributes:true, attributeFilter:['src', 'srcset']});
        update();
    });
})();
</script>
@endpush
@endonce
