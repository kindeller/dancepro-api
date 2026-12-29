@php($canDownload = $canDownload ?? true)
@if($assets->isNotEmpty())
<article class="card utility"><h3>Download manager</h3>
<p class="muted" id="download-status" role="status" aria-live="polite">{{ $canDownload ? 'Ready to request '.$assets->count().' originals. Your browser may ask permission for multiple files.' : 'Video downloads become available after studio release.' }}</p>
@if($canDownload)<p class="muted">Pause stops the next files being requested; downloads already started continue in your browser. If your browser blocks multiple downloads, use the individual links below.</p>@endif
<div class="actions"><button class="button secondary" id="download-all" type="button" @disabled(!$canDownload)>Start</button><button class="button secondary" id="download-pause" type="button" disabled>Pause</button><button class="button secondary" id="download-reset" type="button" @disabled(!$canDownload)>Reset</button></div>
@if($canDownload)<details style="margin-top:16px"><summary>Individual video downloads ({{ $assets->count() }})</summary><ul>@foreach($assets as $asset)<li><a data-concert-download="{{ $downloadUrls[$asset->uuid] }}" href="{{ $downloadUrls[$asset->uuid] }}">{{ $asset->display_name ?? $asset->original_filename }}</a></li>@endforeach</ul></details>@endif
</article>
@endif
