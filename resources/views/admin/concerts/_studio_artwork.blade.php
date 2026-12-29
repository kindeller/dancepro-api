@php($cover = $studio?->coverImageForDisplay())
@if($artwork = $cover ?: $studio?->logoUrl())
    <img class="concert-studio-artwork" src="{{ $artwork }}" alt="{{ $studio->name }} {{ $cover ? 'cover' : 'logo' }}" loading="lazy"
         width="84" height="56" style="flex:none;border:1px solid var(--line);border-radius:4px;background:white;object-fit:{{ $cover ? 'cover' : 'contain' }}">
@endif
