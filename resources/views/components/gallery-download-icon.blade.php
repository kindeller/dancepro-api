@props(['href', 'label' => 'Download', 'downloaded' => false])
<a href="{{ $href }}" {{ $attributes->class(['gallery-download-icon', 'is-downloaded' => $downloaded]) }} aria-label="{{ $label }}" title="{{ $label }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M5 17v4h14v-4"/></svg></a>
