<script id="direct-upload-config" type="application/json" nonce="{{ request()->attributes->get('csp_nonce') }}">{!! json_encode(['base' => url('/direct-uploads'), 'enabled' => (bool) config('uploads.direct_enabled'), 'internal' => (bool) (auth()->user()?->canAccessAdmin() || auth()->user()?->canAccessCrew()), 'user' => auth()->user()?->uuid, 'csrf' => csrf_token()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<script src="{{ asset('js/direct-upload-transport.js') }}"></script>
<script src="{{ asset('js/direct-upload-forms.js') }}" defer></script>
