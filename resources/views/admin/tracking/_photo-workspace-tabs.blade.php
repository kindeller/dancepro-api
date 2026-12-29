@php
    $photoCompetition = $photoEvent->event_type->value === 'competition';
    $photoFolder = request()->query('folder') ?: request()->query('section') ?: request()->query('day');
    $selectedPhotoNode = $selected ?? null;
    if ($photoCompetition && $selectedPhotoNode) {
        $photoContextSection = $selectedPhotoNode['kind'] === 'section' ? $selectedPhotoNode['uuid'] : ($selectedPhotoNode['kind'] === 'item' ? $selectedPhotoNode['parent_uuid'] : null);
        $photoContextDay = $selectedPhotoNode['kind'] === 'day' ? $selectedPhotoNode['uuid'] : null;
    }
    $photoContext = array_filter(['day' => $photoContextDay ?? request()->query('day'), 'section' => $photoContextSection ?? request()->query('section')]);
@endphp
<nav aria-label="Photo workspace" class="contact-tabs" style="margin-bottom:16px;overflow-x:auto">
<a href="{{ route('admin.photo-uploads.show', ['schedulingEvent' => $photoEvent] + $photoContext) }}" @if($photoTab === 'progress') aria-current="page" @endif>Upload progress</a>
<a href="{{ route($photoCompetition ? 'admin.competition-gallery.show' : 'admin.concert-photo-gallery.show', ['schedulingEvent' => $photoEvent, 'folder' => $photoFolder]) }}" @if($photoTab === 'gallery') aria-current="page" @endif>Gallery</a>
@if($photoCompetition)<a href="{{ route('admin.competition-gallery.customer-preview', ['schedulingEvent' => $photoEvent, 'folder' => $photoFolder]) }}">Customer preview</a>
<a href="{{ route('admin.competition-videos.index', ['schedulingEvent' => $photoEvent] + $photoContext) }}">Videos</a>
@else<a href="{{ route('admin.concert-tracker.tasks.show', [$photoEvent, 'photo_release']) }}">Customer preview &amp; release</a>@endif
</nav>
@if(!$photoCompetition)<p class="muted">Uploaded and verified photos remain private until the separate 4.1 Photo release action.</p>@endif
