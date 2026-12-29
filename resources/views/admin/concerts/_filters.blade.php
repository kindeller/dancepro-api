@php($route = $history ? 'admin.concerts.history' : 'admin.concerts.index')
<div class="toolbar">
    <form class="filters" method="get" action="{{ route($route) }}" style="align-items:end">
        <label>Search<input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ $history ? 'Concert or venue' : 'Studio, concert or venue' }}"></label>
        <label>Studio<select name="studio">
            <option value="">All studios</option>
            @foreach($studios as $studio)
                <option value="{{ $studio->uuid }}" @selected(($filters['studio'] ?? '') === $studio->uuid)>{{ $studio->name }}</option>
            @endforeach
        </select></label>
        @unless($history)
            <label>Upload<select name="upload">
                @foreach(['' => 'All uploads', 'waiting' => 'Not started', 'started' => 'In progress', 'complete' => 'Complete', 'missing' => 'Missing record'] as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['upload'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select></label>
        @endunless
        <button>Apply</button>
        <a class="button secondary" href="{{ route($route) }}">Clear</a>
    </form>
    <a href="{{ route($history ? 'admin.concerts.index' : 'admin.concerts.history', array_filter(['studio' => $filters['studio'] ?? null])) }}">{{ $history ? 'Concert videos' : 'Standalone concerts' }}</a>
</div>
