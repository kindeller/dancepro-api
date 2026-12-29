@php($revenue = $results['revenue'])
<nav class="report-shortcuts" aria-label="Event revenue type">
    @foreach(['competition' => 'Competitions', 'concert' => 'Concerts'] as $kind => $label)
        <a class="button {{ $revenue['kind'] === $kind ? '' : 'secondary' }}" href="{{ route('admin.media-sales.index', ['tab' => 'revenue', 'kind' => $kind] + collect($query)->except(['kind', 'customer'])->all()) }}" @if($revenue['kind'] === $kind) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
<section class="card card-pad">
    <div class="report-shortcuts"><h2>Event revenue</h2><a class="button secondary" href="{{ route('admin.media-revenue.export', ['kind' => $revenue['kind']] + collect($query)->except(['kind', 'customer'])->all()) }}">Export event revenue CSV</a></div>
    @if($revenue['unallocated_media'])<p class="notice">Unallocated customer net receipts across all media: {{ $money($revenue['unallocated_media']) }}. These orders or refunds need event/item allocations and are excluded from event totals.</p>@endif
    <p class="muted">All amounts include GST. Dates select the event date; revenue includes all recorded sales for each event, after completed refunds and account credit. The default target is $2,000 per day.</p>
    <p class="muted">Photo and video columns show cash before refunds. Mixed packages remain separate because they have no recorded photo/video price split. Profit is a working estimate after recorded crew wages and expenses; it excludes unrecorded costs and tax adjustments.</p>
    @if($revenue['kind'] === 'concert')
        <p class="muted">Studio invoice share includes confirmed payments, including part payments. Pending and unpaid amounts are excluded from Actual. Invoices covering multiple events are split evenly, with cents allocated once across the full group.</p>
        @if($revenue['unallocated_invoices'])<p class="notice">{{ $money($revenue['unallocated_invoices']) }} in confirmed studio payments has no linked concert and is excluded from event totals. Check the invoice’s booking/event links.</p>@endif
    @endif
    <div class="report-metrics">
        @foreach(['actual' => 'Actual revenue', 'target' => 'Target', 'crew' => 'Crew wages', 'expenses' => 'Expenses', 'profit' => 'Estimated profit'] as $key => $label)
            <div class="report-metric"><span>{{ $label }}</span><strong>{{ $money($revenue['totals'][$key]) }}</strong></div>
        @endforeach
    </div>
    <div class="report-table-wrap"><table class="event-revenue-table" style="min-width:2100px"><thead><tr>
        <th>Event</th><th>Date</th><th>Days</th><th>Photos</th><th>Videos</th><th>Mixed / other</th><th>Refunds</th>
        @if($revenue['kind'] === 'concert')<th>Studio invoice share</th><th>Unpaid invoice share</th>@endif
        <th>Actual</th><th>Target</th><th>% Over / under</th><th>$ Over / under</th><th>Routines</th><th>Crew wages</th><th>Expenses</th><th>Income / routine</th><th>Profit / routine</th><th>Income / day</th><th>Profit / day</th><th>Estimated total profit</th>
    </tr></thead><tbody>
        @forelse($revenue['rows'] as $row)
        <tr>
            <td><a href="{{ route('admin.media-revenue.show', [$row['kind'], $row['uuid']]) }}"><strong>{{ $row['name'] }}</strong></a>@if($row['studio'])<br><span class="muted">{{ $row['studio'] }}</span>@endif
@if($row['archived'] ?? false)<br><small class="muted">Archived</small>@endif<br><small>Costs &amp; settings</small></td>
            <td>{{ $row['date']?->format('j M Y') ?? 'Unknown' }}</td><td>{{ number_format($row['days'], 2) }}</td>
            @foreach(['photo', 'video', 'mixed', 'refunds'] as $key)<td>{{ $money($row[$key]) }}</td>@endforeach
            @if($revenue['kind'] === 'concert')<td>{{ $money($row['invoice_paid']) }}@if($row['invoice_shared'])<br><small class="muted">Shared invoice allocation</small>@endif</td><td>{{ $money($row['invoice_unpaid']) }}</td>@endif
            <td><strong>{{ $money($row['actual']) }}</strong></td><td>{{ $money($row['target']) }}</td>
            <td class="revenue-{{ $row['over_under'] >= 0 ? 'good' : 'bad' }}">{{ $row['over_under_percent'] === null ? '—' : number_format($row['over_under_percent'], 2).'%' }}</td>
            <td class="revenue-{{ $row['over_under'] >= 0 ? 'good' : 'bad' }}">{{ $money($row['over_under']) }}</td>
            <td>{{ $row['routines'] === null ? '—' : number_format($row['routines']) }}</td>
            <td>{{ $money($row['crew']) }}<br><small class="muted">{{ $row['cost_source'] }}</small>@if($row['cost_missing'])<br><span class="badge attention">Costs incomplete</span>@endif</td>
            <td>{{ $money($row['expenses']) }}</td>
            @foreach(['income_per_routine', 'profit_per_routine', 'income_per_day', 'profit_per_day', 'profit'] as $key)
                <td @if(str_starts_with($key, 'profit')) class="{{ $row['cost_missing'] ? '' : 'revenue-'.($row[$key] >= 0 ? 'good' : 'bad') }}" @endif>{{ $row[$key] === null ? '—' : $money($row[$key]) }}@if(str_starts_with($key, 'profit') && ($row['cost_missing'] || $row['cost_estimated']))<br><small class="muted">Provisional</small>@endif</td>
            @endforeach
        </tr>
        @empty<tr><td colspan="21" class="report-empty">No events match these dates.</td></tr>@endforelse
    </tbody></table></div>
</section>
