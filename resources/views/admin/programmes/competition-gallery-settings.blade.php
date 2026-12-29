@extends('layouts.admin', ['title' => 'Gallery settings', 'heading' => 'Gallery settings', 'subheading' => $presentation['title']])

@section('content')
<div class="toolbar" style="margin-bottom:20px">
    <a class="button secondary" href="{{ route('admin.competition-gallery.show', $event) }}">← Back to gallery</a>
</div>
<section class="card card-pad" style="margin-bottom:20px">
    <h2>{{ $presentation['franchise_code'] ? 'Franchise media access code' : 'Media access code' }}</h2>
    @if($presentation['franchise_code'])<p class="muted">Shared by every event for {{ $event->competitionContact->name }}, including future events. Changing it here changes access for the whole franchise; existing verified registrations remain valid.</p>@endif
    <p class="muted">{{ $presentation['login_code_configured'] ? 'A media access code is set for this event.' : 'Set a media access code so customers can access this event after selecting it.' }} Customers enter the short access code, e.g. EDC. The competition code adds the month and year, e.g. EDC1126, to identify media internally.</p>
    <p class="muted">Competition code: <strong>{{ $event->eventCode() ?: 'Not set' }}</strong> · Internal event reference.</p>
    <form method="POST" action="{{ route('admin.competition-gallery.settings.update', $event) }}" class="grid">
        @csrf
        <input type="hidden" name="action" value="login_code">
        @if($presentation['code_version'])<input type="hidden" name="code_version" value="{{ $presentation['code_version'] }}">@endif
        <input type="hidden" name="version" value="{{ $presentation['version'] }}">
        <label>New media access code<input type="password" name="login_code" required minlength="3" maxlength="64" autocomplete="new-password"></label>
        <p class="muted">Use 3–64 letters, numbers or hyphens. Codes are not case-sensitive. Keep a copy to share with customers; saved codes cannot be displayed. Changing the code keeps existing verified registrations.</p>
        <div><button>Save access code</button></div>
    </form>
</section>
<div class="grid two-col">
    <section class="card card-pad">
        <h2>Gallery title</h2>
        <form method="POST" action="{{ route('admin.competition-gallery.settings.update', $event) }}" class="grid">
            @csrf
            <input type="hidden" name="action" value="title">
            <input type="hidden" name="version" value="{{ $presentation['version'] }}">
            <label>Display title<input name="display_title" maxlength="255" value="{{ old('display_title', $presentation['display_title']) }}" placeholder="{{ $event->name }}"></label>
            <p class="muted">Leave blank to use the event name. The event’s planning details stay unchanged.</p>
            <div><button>Save title</button></div>
        </form>
    </section>
    <section class="card card-pad">
        <h2>Gallery cover</h2>
        <x-event-artwork :url="$presentation['cover_url']" :name="$presentation['title']" size="large" />
        <p class="muted">{{ $presentation['cover_uuid'] ? 'Using your selected gallery photo.' : 'Using the event logo.' }} To choose a photo, open a competitor album and click Use as cover.</p>
        @if($presentation['cover_uuid'])
            <form method="POST" action="{{ route('admin.competition-gallery.settings.update', $event) }}">
                @csrf
                <input type="hidden" name="action" value="reset_cover">
                <input type="hidden" name="version" value="{{ $presentation['version'] }}">
                <button class="secondary">Use event logo</button>
            </form>
        @endif
    </section>
    <section class="card card-pad">
        <h2>Watermark</h2>
        <p class="muted">Current: {{ $presentation['watermark_name'] }}. Changing this creates new preview URLs; originals remain unchanged.</p>
        <form method="POST" action="{{ route('admin.competition-gallery.settings.update', $event) }}" class="grid">@csrf
            <input type="hidden" name="action" value="watermark"><input type="hidden" name="version" value="{{ $presentation['version'] }}">
            <label>Gallery watermark<select name="watermark_uuid"><option value="">Default competition watermark</option>@foreach($watermarks as $watermark)<option value="{{ $watermark->uuid }}" @selected($presentation['watermark_uuid'] === $watermark->uuid)>{{ $watermark->name }}</option>@endforeach</select></label>
            <div><button>Save watermark</button></div>
        </form>
    </section>
</div>
<section class="card card-pad" style="margin-top:20px">
    <h2>Recent changes</h2>
    @forelse($history as $change)
        @php($before = json_decode($change->before, true))
        @php($after = json_decode($change->after, true))
        <div style="border-top:1px solid var(--line);padding:10px 0">
            <strong>{{ $change->actor_name ?? 'Former administrator' }}</strong> · {{ $change->created_at }}
            @if($after['login_code_changed'] ?? false)<div>{{ ($after['code_scope'] ?? 'event') === 'franchise' ? 'Changed the shared franchise media access code.' : 'Changed the media access code.' }}</div>@endif
            @if(($before['display_title'] ?? null) !== ($after['display_title'] ?? null))
                <div>Title: {{ $before['display_title'] ?? 'Event name' }} → {{ $after['display_title'] ?? 'Event name' }}</div>
            @endif
            @if(($before['cover_photo_uuid'] ?? null) !== ($after['cover_photo_uuid'] ?? null))
                <div>{{ ($after['cover_photo_uuid'] ?? null) ? 'Selected a gallery photo as the cover.' : 'Restored the event logo.' }}</div>
            @endif
        </div>
    @empty<p class="muted">No gallery settings changed yet.</p>@endforelse
</section>
@endsection
