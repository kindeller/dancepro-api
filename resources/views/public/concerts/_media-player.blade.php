@php($canDownload = $canDownload ?? true)
@if($assets->isEmpty())
    <div class="empty"><h3>Media is not available yet</h3><p class="muted">This concert has been released, but its playable media is still being prepared.</p></div>
@else
    @php($first = $assets->first())
    <div class="section-head"><div><div class="eyebrow">Concert media</div><h2>{{ $canStream ? 'Watch the performance' : 'Download the performance' }}</h2></div><div class="meta">{{ $assets->count() }} items</div></div>
    @if($canStream)
    <div class="player-grid">
        <section class="card player"><video id="concert-player" controls preload="metadata" @unless($playerScriptAvailable) src="{{ $streamUrls[$first->uuid] }}" @endunless></video><div class="player-info"><h3 id="player-title">{{ $first->display_name ?? $first->original_filename }}</h3><div class="meta" id="player-status" style="color:#a9bec8">{{ $playerScriptAvailable ? 'Preparing playback…' : 'MP4 playback' }}</div><div class="actions"><label style="margin:0;color:#d9e8ee">Quality <select id="player-quality" disabled><option value="-1">Auto</option></select></label>@if($canDownload)<a id="player-download" class="button" href="{{ $downloadUrls[$first->uuid] }}">Download original</a>@else<button id="player-download" class="button" type="button" disabled>Downloads available after release</button>@endif</div></div></section>
        <aside class="card playlist" aria-label="Concert playlist">
        @foreach($collections as $collection)
            @php($collectionVideos = $collection->assets->filter(fn ($asset) => $asset->media_type === \App\Features\Media\Support\MediaType::Video))
            @if($collectionVideos->isNotEmpty())
                @unless(strtolower(trim($collection->name)) === 'edited videos')<div class="meta" style="padding:14px 16px 6px;font-weight:700">{{ $collection->name }}</div>@endunless
                @foreach($collectionVideos as $asset)
                    <button class="playlist-item @if($asset->is($first)) active @endif" type="button" data-playback="{{ $playbackUrls[$asset->uuid] }}" @if($canDownload) data-concert-download="{{ $downloadUrls[$asset->uuid] }}" data-download="{{ $downloadUrls[$asset->uuid] }}" @endif data-title="{{ $asset->display_name ?? $asset->original_filename }}"><span class="playlist-thumb">▶</span><span><strong>{{ $asset->display_name ?? $asset->original_filename }}</strong>@if($asset->duration_seconds)<br><span class="meta">{{ gmdate('i:s', $asset->duration_seconds) }}</span>@endif</span></button>
                @endforeach
            @endif
        @endforeach
        </aside>
    </div>
    @else
        <div class="card card-body"><p>Streaming access has ended. Your downloads remain available until the download access period ends.</p>
            @foreach($assets as $asset)<p><a class="button secondary" data-concert-download="{{ $downloadUrls[$asset->uuid] }}" href="{{ $downloadUrls[$asset->uuid] }}">Download {{ $asset->display_name ?? $asset->original_filename }}</a></p>@endforeach
        </div>
    @endif
@endif
