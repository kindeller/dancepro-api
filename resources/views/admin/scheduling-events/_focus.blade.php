@php
    $focus = $filters['focus'] ?? 'all';
    $selectedEvents = collect($filters['events'] ?? []);
    $selectedStudio = $filterStudios->firstWhere('uuid', $filters['studio'] ?? null);
    $chips = collect();
    if ($focus === 'studio') {
        $chips->push(['label' => $selectedStudio?->name ?: 'Studios', 'url' => request()->fullUrlWithoutQuery(['focus', 'studio', 'page'])]);
    } elseif ($focus === 'competitions') {
        if ($selectedEvents->isEmpty()) {
            $chips->push(['label' => 'All competitions', 'url' => request()->fullUrlWithoutQuery(['focus', 'events', 'page'])]);
        }
        foreach ($filterCompetitions->whereIn('uuid', $selectedEvents) as $competition) {
            $remaining = $selectedEvents->reject(fn ($uuid) => $uuid === $competition->uuid)->values()->all();
            $chips->push(['label' => $competition->name.' · '.$competition->event_date?->format('Y'), 'url' => request()->fullUrlWithQuery(['events' => $remaining ?: null, 'page' => null])]);
        }
    }
    if (filled($filters['day'] ?? null)) {
        $chips->push(['label' => \Carbon\CarbonImmutable::parse($filters['day'])->format('D j M Y'), 'url' => request()->fullUrlWithoutQuery(['day', 'page'])]);
    }
    foreach (['search' => 'Search', 'type' => 'Type', 'status' => 'Status'] as $key => $label) {
        if (filled($filters[$key] ?? null)) {
            $value = $key === 'type' ? ($filterEventTypes->firstWhere('uuid', $filters[$key])?->name ?: $filters[$key]) : ucfirst($filters[$key]);
            $chips->push(['label' => $label.': '.$value, 'url' => request()->fullUrlWithoutQuery([$key, 'page'])]);
        }
    }
@endphp
<section class="card card-pad availability-focus" aria-labelledby="availability-focus-heading">
    <div class="toolbar focus-heading">
        <h2 id="availability-focus-heading">Focus</h2>
        <a class="button secondary" href="{{ route('admin.scheduling-events.create') }}">Add event</a>
    </div>
    <form method="GET" id="availability-focus-form">
        @if(request()->boolean('fullscreen'))<input type="hidden" name="fullscreen" value="1">@endif
        <div class="focus-controls">
            <label>View<select name="focus" id="availability-focus-view">
                <option value="all" @selected($focus === 'all')>All events</option>
                <option value="studio" @selected($focus === 'studio')>Studio</option>
                <option value="competitions" @selected($focus === 'competitions')>Competitions</option>
            </select></label>
            <fieldset class="focus-selection" data-focus-panel="studio" @disabled($focus !== 'studio') @if($focus !== 'studio') hidden @endif>
                <legend class="sr-only">Studio selection</legend>
                <span class="focus-label">Studio</span>
                <details class="focus-picker">
                    <summary>{{ $selectedStudio?->name ?: 'All studios' }}</summary>
                    <div class="focus-options">
                        <input type="search" data-focus-search placeholder="Find a studio" aria-label="Find a studio">
                        <label data-focus-option><input type="radio" name="studio" value="" @checked(!$selectedStudio)>All studios</label>
                        @foreach($filterStudios as $studio)
                            <label data-focus-option><input type="radio" name="studio" value="{{ $studio->uuid }}" @checked($selectedStudio?->uuid === $studio->uuid)><span>{{ $studio->name }}</span></label>
                        @endforeach
                        <p class="muted focus-no-matches" hidden>No studios match.</p>
                    </div>
                </details>
            </fieldset>
            <fieldset class="focus-selection" data-focus-panel="competitions" @disabled($focus !== 'competitions') @if($focus !== 'competitions') hidden @endif>
                <legend class="sr-only">Competition selection</legend>
                <span class="focus-label">Competition events</span>
                <details class="focus-picker">
                    <summary>{{ $selectedEvents->isEmpty() ? 'All competitions' : $selectedEvents->count().' selected' }}</summary>
                    <div class="focus-options">
                        <div class="focus-picker-tools"><input type="search" data-focus-search placeholder="Find a competition" aria-label="Find a competition"><button type="button" class="secondary" data-close-focus-picker>Done</button></div>
                        <p class="muted">Tick one or more events. Leave empty to show all competitions.</p>
                        @foreach($filterCompetitions as $competition)
                            <label data-focus-option><input type="checkbox" name="events[]" value="{{ $competition->uuid }}" @checked($selectedEvents->contains($competition->uuid))><span>{{ $competition->name }}<small>{{ $competition->displayDateRange() }}</small></span></label>
                        @endforeach
                        <p class="muted focus-no-matches" @if($filterCompetitions->isNotEmpty()) hidden @endif>No competitions match.</p>
                    </div>
                </details>
            </fieldset>
            <label>Day<input type="date" name="day" value="{{ $filters['day'] ?? '' }}"></label>
            <button type="submit">Apply focus</button>
            <a class="button secondary" href="{{ request()->fullUrlWithoutQuery(['focus', 'studio', 'events', 'day', 'page']) }}">Clear focus</a>
        </div>
        <details class="focus-more" @if(collect($filters)->only(['search', 'type', 'status'])->filter()->isNotEmpty()) open @endif>
            <summary>More filters</summary>
            <div class="filters">
                <label>Search<input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Event name"></label>
                <label>Type<select name="type"><option value="">All types</option>@foreach($filterEventTypes as $eventType)<option value="{{ $eventType->uuid }}" @selected(($filters['type'] ?? '') === $eventType->uuid)>{{ $eventType->name }}</option>@endforeach</select></label>
                <label>Status<select name="status"><option value="">All statuses</option><option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Pending approval</option><option value="draft" @selected(($filters['status'] ?? '') === 'draft')>Draft</option><option value="open" @selected(($filters['status'] ?? '') === 'open')>Open</option><option value="closed" @selected(($filters['status'] ?? '') === 'closed')>Closed</option></select></label>
                <a class="button secondary" href="{{ request()->fullUrlWithoutQuery(['focus', 'studio', 'events', 'day', 'search', 'type', 'status', 'page']) }}">Clear all filters</a>
            </div>
        </details>
    </form>
    <div class="focus-summary" aria-label="Current filters">
        @foreach($chips as $chip)<a class="focus-chip" href="{{ $chip['url'] }}" aria-label="Remove {{ $chip['label'] }} filter">{{ $chip['label'] }} <span aria-hidden="true">×</span></a>@endforeach
        <span class="muted">{{ number_format($rows->total()) }} {{ $rows->total() === 1 ? 'result' : 'results' }}{{ $chips->isEmpty() ? ' · All events' : '' }}</span>
    </div>
</section>
@push('styles')
<style>
    .availability-focus { position:relative; margin-bottom:16px; overflow:visible; }
    .availability-focus:has(.focus-picker[open]) { z-index:500; }
    .availability-focus .sr-only { position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; border:0; }
    .focus-heading { margin-bottom:12px; }
    .focus-controls { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)) auto auto; gap:12px; align-items:end; }
    .focus-controls:has([data-focus-panel]:not([hidden])) { grid-template-columns:repeat(3,minmax(0,1fr)) auto auto; }
    .focus-controls select, .focus-controls input[type="date"], .focus-picker > summary, .focus-controls > button, .focus-controls > .button { height:44px; min-height:44px; box-sizing:border-box; padding:10px 12px; font-size:14px; }
    .focus-controls > label { min-width:0; }
    .focus-selection { min-width:0; margin:0; padding:0; border:0; }
    .availability-focus [hidden] { display:none!important; }
    .focus-label { display:block; margin-bottom:6px; color:var(--muted); font-size:13px; font-weight:700; }
    .focus-picker { position:relative; }
    .focus-picker > summary { padding:12px; border:1px solid var(--line); border-radius:6px; background:white; cursor:pointer; }
    .focus-options { position:absolute; z-index:200; top:calc(100% + 5px); left:0; width:100%; min-width:250px; max-height:330px; overflow:auto; box-sizing:border-box; padding:12px; border:1px solid var(--line); border-radius:8px; background:white; box-shadow:0 8px 24px #07162024; }
    .focus-picker-tools { display:flex; gap:8px; align-items:flex-start; }
    .focus-picker-tools input { min-width:0; flex:1; }
    .focus-picker-tools button { min-height:38px; padding:8px 10px; font-size:13px; }
    .focus-options input[type="search"] { width:100%; box-sizing:border-box; margin-bottom:8px; }
    .focus-options label { display:flex; align-items:flex-start; gap:8px; padding:8px 0; cursor:pointer; }
    .focus-options input[type="checkbox"], .focus-options input[type="radio"] { width:auto; min-height:0; margin:3px 0 0; flex-shrink:0; }
    .focus-options small { display:block; color:var(--muted); margin-top:3px; }
    .focus-more { margin-top:12px; }
    .focus-more > summary { color:#087eaa; font-weight:700; cursor:pointer; }
    .focus-more .filters { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)) auto; align-items:end; margin-top:12px; }
    .focus-more .filters > label { min-width:0; }
    .focus-more .filters input, .focus-more .filters select, .focus-more .filters > .button { height:44px; min-height:44px; box-sizing:border-box; padding:10px 12px; font-size:14px; }
    .focus-summary { display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin-top:14px; }
    .focus-chip { display:inline-flex; align-items:center; gap:10px; padding:6px 10px; border:1px solid #a4d8eb; border-radius:20px; background:#e8f6fc; color:#075a7c; font-size:13px; text-decoration:none; }
    .focus-chip span { font-size:18px; line-height:1; }
    @media(max-width:1000px) { .focus-controls, .focus-controls:has([data-focus-panel]:not([hidden])) { grid-template-columns:repeat(2,minmax(0,1fr)); } .focus-selection { grid-column:1 / -1; grid-row:2; } .focus-options { min-width:0; } }
    @media(max-width:500px) { .focus-controls, .focus-controls:has([data-focus-panel]:not([hidden])) { grid-template-columns:minmax(0,1fr); } .focus-selection { grid-column:auto; grid-row:auto; } .focus-more .filters { grid-template-columns:minmax(0,1fr); } }
</style>
@endpush
@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(() => {
    const form = document.getElementById('availability-focus-form');
    const view = form.querySelector('[name="focus"]');
    const panels = form.querySelectorAll('[data-focus-panel]');
    view.addEventListener('change', () => panels.forEach(panel => {
        panel.hidden = panel.dataset.focusPanel !== view.value;
        panel.disabled = panel.hidden;
    }));
    form.querySelectorAll('.focus-picker').forEach(picker => {
        const search = picker.querySelector('[data-focus-search]');
        search.addEventListener('input', () => {
            const term = search.value.trim().toLocaleLowerCase();
            const options = [...picker.querySelectorAll('[data-focus-option]')];
            options.forEach(option => option.hidden = !option.textContent.toLocaleLowerCase().includes(term));
            picker.querySelector('.focus-no-matches').hidden = options.some(option => !option.hidden);
        });
        picker.querySelector('[data-close-focus-picker]')?.addEventListener('click', () => { picker.open = false; picker.querySelector('summary').focus(); });
        picker.addEventListener('change', event => {
            const summary = picker.querySelector('summary');
            if (event.target.type === 'radio') {
                summary.textContent = event.target.closest('label').textContent.trim();
                picker.open = false;
            } else if (event.target.type === 'checkbox') {
                const count = picker.querySelectorAll('input[type="checkbox"]:checked').length;
                summary.textContent = count ? `${count} selected` : 'All competitions';
            }
        });
        picker.addEventListener('toggle', () => {
            if (picker.open) {
                form.querySelectorAll('.focus-picker').forEach(other => { if (other !== picker) other.open = false; });
                search.focus();
            }
        });
        picker.addEventListener('keydown', event => { if (event.key === 'Escape') { picker.open = false; picker.querySelector('summary').focus(); } });
        document.addEventListener('click', event => { if (!picker.contains(event.target)) picker.open = false; });
    });
})();
</script>
@endpush
