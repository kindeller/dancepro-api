@extends('layouts.admin', ['title' => $definition['numbered_label'], 'heading' => $event->studio?->name ?? $event->name, 'subheading' => $event->name])
@section('content')
@include('admin.tracking._task-bar', ['bar' => $trackerBar])
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<section class="card card-pad">
<h2>Concert video uploads</h2>
@if($status['key'] === 'not_required')
<p>{{ $status['detail'] }}</p>
@else
<p><strong>{{ $uploads['verified'] }} of {{ $uploads['queued'] }} videos verified · {{ $uploads['percent'] }}%</strong></p>
<progress value="{{ $uploads['verified'] }}" max="{{ max(1, $uploads['queued']) }}" style="width:100%;height:20px" aria-label="Verified concert videos"></progress>
<p>Progress counts complete, verified files. The laptop uploader registers its entire queue before transferring videos.</p>
@if($uploads['batch']?->completed_at)
<p><strong>Finished Uploading</strong> · {{ $uploads['batch']->completedBy?->name ?? 'Former staff member' }} · {{ $uploads['batch']->completed_at->format('j M Y, g:i a') }}</p>
@else
<p>Waiting for the uploader to confirm <strong>Finished Uploading</strong>.</p>
@endif
@if($uploads['ready'])
<p style="color:var(--ok)"><strong>Ready to send to the studio.</strong> Sending the approval request and releasing videos remain separate steps.</p>
<p><a class="button" href="{{ route('admin.concert-tracker.tasks.show', [$event, 'approval_link_email']) }}">Review approval email</a></p>
@else
@include('admin.tracking._action-blockers', ['blockers' => $uploads['blockers'], 'blockerLinks' => $uploads['blockerLinks'], 'blockerHeading' => 'Concert video is not ready for studio review'])
@endif
<div style="display:flex;gap:12px;flex-wrap:wrap;margin:18px 0">
<a class="button secondary" href="{{ route('admin.concert-tracker.tasks.show', [$event, 'concert_edited']) }}">3.2 Concert editing</a>
<a class="button secondary" href="{{ route('admin.concert-tracker.tasks.show', [$event, 'quality_check']) }}">3.3 Final quality check</a>
@if($event->concertBookingItem?->concert)<a class="button secondary" href="{{ route('admin.concerts.edit', $event->concertBookingItem->concert) }}">Open concert video</a>@endif
</div>
@foreach($uploads['files'] as $file)
<div style="display:flex;justify-content:space-between;gap:16px;padding:12px 0;border-bottom:1px solid var(--line)"><span style="overflow-wrap:anywhere">{{ $file->original_filename }}</span><strong>{{ $file->verified_at ? 'Verified' : 'Waiting for upload' }}</strong></div>
@endforeach
<h3 style="margin-top:28px">Studio videos &amp; slideshows</h3>
<p><a href="{{ route('admin.concert-tracker.tasks.show', [$event, 'slideshow_received']) }}">2.5 Review and approve studio files →</a></p>
<p>Studio videos are included as separate files alongside the edited concert videos. Files are ordered by filename, using numeric and alphabetical order.</p>
@if($uploads['studioFiles']->isEmpty())<p>No current studio videos or slideshows have been supplied.</p>
@elseif($uploads['batch']?->completed_at)
@php
    $deliverySettings = $uploads['batch']->studio_delivery ?? [];
    $keepNames = (bool) old('keep_original_names', $deliverySettings['keep_original_names'] ?? true);
@endphp
<form method="POST" action="{{ route('admin.concert-tracker.video-inclusions.update', $event) }}" data-studio-delivery>@csrf @method('PATCH')
<input type="hidden" name="batch_uuid" value="{{ $uploads['batch']->uuid }}">
<input type="hidden" name="keep_original_names" value="0">
<label style="display:flex;align-items:center;gap:10px;margin:18px 0">
<input type="checkbox" name="keep_original_names" value="1" style="width:auto;flex-shrink:0" @checked($keepNames) data-keep-names>
<strong>Insert studio videos as supplied (no position prefixes)</strong>
</label>
<p class="muted">Ticked by default. Unnumbered names will usually follow numbered concert items. Untick to place a file after a particular item, for example 18a. after item 18, Waiting for tonight. Optional professional names below override the original names.</p>
@foreach($uploads['studioFiles'] as $file)
@php
    $fields = old('studio_files.'.$file->uuid, $deliverySettings['files'][$file->uuid] ?? []);
    $downloadName = app(\App\Features\Tracking\Services\ConcertStudioDelivery::class)->filename($file, $keepNames, $fields);
@endphp
<fieldset style="min-width:0;margin:18px 0;padding:16px;border:1px solid var(--line);border-radius:10px" data-studio-file data-original="{{ $file->original_name }}" data-extension="{{ pathinfo($file->original_name, PATHINFO_EXTENSION) }}" @disabled($file->status !== 'approved')>
<legend style="overflow-wrap:anywhere">{{ $file->original_name }} · {{ ucfirst($file->status) }}</legend>
<div style="display:flex;flex-wrap:wrap;gap:16px">
<label style="flex:1;min-width:180px">Professional name (optional, without .{{ pathinfo($file->original_name, PATHINFO_EXTENSION) }})
<input name="studio_files[{{ $file->uuid }}][name]" value="{{ $fields['name'] ?? '' }}" maxlength="220" placeholder="Keep original name" data-video-name></label>
<label style="flex:0 1 180px" data-prefix-label @if($keepNames) hidden @endif>Position prefix
<input name="studio_files[{{ $file->uuid }}][prefix]" value="{{ $fields['prefix'] ?? '' }}" maxlength="20" placeholder="e.g. 18a." data-video-prefix @disabled($keepNames)></label>
</div>
<p style="overflow-wrap:anywhere">Download filename: <strong data-filename-preview>{{ $downloadName }}</strong></p>
@if($file->status !== 'approved')<p class="muted">Approve this file in Studio videos &amp; slideshows (2.5) before including it.</p>@endif
</fieldset>
@endforeach
<button>Save studio video names &amp; order</button>
</form>
<h4>Concert file order</h4>
<ol>@foreach($uploads['deliveryFiles'] as $file)<li style="overflow-wrap:anywhere">{{ $file->original_filename }}</li>@endforeach</ol>
@else
<p>Finish uploading the concert videos from the laptop uploader before setting studio file names and positions.</p>
@endif

@endif
</section>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.querySelector('[data-studio-delivery]');
    if (!form) return;
    const checkbox = form.querySelector('[data-keep-names]');
    const update = () => {
        form.querySelectorAll('[data-studio-file]').forEach(row => {
            const prefix = row.querySelector('[data-video-prefix]');
            row.querySelector('[data-prefix-label]').hidden = checkbox.checked;
            prefix.disabled = checkbox.checked;
            const name = row.querySelector('[data-video-name]').value.trim();
            const filename = name ? `${name}.${row.dataset.extension}` : row.dataset.original;
            const position = checkbox.checked ? '' : prefix.value.trim().replace(/\.$/, '');
            row.querySelector('[data-filename-preview]').textContent = position ? `${position}. ${filename}` : filename;
        });
    };
    form.addEventListener('input', update);
    update();
})();
</script>
@endpush
