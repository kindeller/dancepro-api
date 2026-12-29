@extends('layouts.admin', ['title' => 'Event revenue settings', 'heading' => $event['name'], 'subheading' => 'Event revenue · days, target, wages and expenses'])
@section('content')
@include('admin.tracking._competition-return', ['trackerEvent' => $event['scheduling_event']])
<p><a href="{{ route('admin.media-sales.index', ['tab' => 'revenue', 'kind' => $event['kind']]) }}">← Event revenue</a></p>
@if($event['studio'])<p><strong>{{ $event['studio'] }}</strong> · {{ $event['date']?->format('j M Y') }}</p>@endif
@if(session('status'))<p class="notice">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if($summary)
<section class="card card-pad" style="margin-bottom:16px"><h2>Event revenue</h2>
<div class="grid">@foreach(['actual' => 'Actual', 'target' => 'Target', 'over_under' => 'Over / under', 'profit' => 'Recorded profit'] as $figure => $label)<div><small>{{ $label }}</small><strong style="display:block;font-size:22px;{{ in_array($figure, ['over_under', 'profit']) ? 'color:'.($summary[$figure] < 0 ? '#b42331' : '#126236') : '' }}">${{ number_format($summary[$figure] / 100, 2) }}</strong></div>@endforeach</div>
<p class="muted">GST included. Photos ${{ number_format($summary['photo'] / 100, 2) }} · Videos ${{ number_format($summary['video'] / 100, 2) }} · Mixed ${{ number_format($summary['mixed'] / 100, 2) }} · Refunds ${{ number_format($summary['refunds'] / 100, 2) }}.</p>
@if($event['kind'] === 'concert')<p class="muted">Paid studio invoices ${{ number_format($summary['invoice_paid'] / 100, 2) }} included in Actual. Unpaid invoice balance ${{ number_format($summary['invoice_unpaid'] / 100, 2) }} is excluded.</p>@endif
<p>{{ $calculated['cost_source'] }}. External expenses must still be entered.</p><a href="{{ route('admin.timesheets.index') }}">Review crew timesheets and recorded costs →</a> · <a href="#add-expense">Add expense →</a>
</section>
@endif
<div class="grid two-col">
<section class="card card-pad"><h2>Days and target</h2><p class="muted">All amounts include GST. Leave overrides blank to use programme, roster and crew records. Historical figures can be entered here; changes are recorded.</p>
<form method="POST" action="{{ route('admin.media-revenue.update', [$event['kind'], $event['uuid']]) }}">@csrf @method('PUT')
<p><label>Days <input type="number" name="days" min="0.25" max="365" step="0.01" value="{{ old('days', $setting?->days) }}" placeholder="{{ $calculated['days'] }}"></label></p>
<p><label>Target per day ($) <input type="number" name="target_per_day" min="0" step="0.01" required value="{{ old('target_per_day', ($setting?->target_per_day_cents ?? 200000) / 100) }}"></label></p>
<p><label>Routine count override <input type="number" name="routines" min="0" step="1" value="{{ old('routines', $setting?->routines) }}" placeholder="{{ $calculated['routines'] ?? 'Not available' }}"></label></p>
<p><label>Crew wages override ($) <input type="number" name="crew_wages" min="0" step="0.01" value="{{ old('crew_wages', $setting?->crew_wages_cents === null ? null : $setting->crew_wages_cents / 100) }}"></label></p>
<p class="muted">Current crew total: ${{ number_format($calculated['crew'] / 100, 2) }} · {{ $calculated['cost_source'] }}. Crew allowances are already included; avoid recording the same allowance again as an expense.</p>
<button type="submit">Save settings</button></form></section>
<section class="card card-pad" id="add-expense"><h2>Add an expense</h2><form method="POST" action="{{ route('admin.media-revenue.expenses.store', [$event['kind'], $event['uuid']]) }}">@csrf
<p><label>Category <select name="category">@foreach(['accommodation', 'travel', 'equipment', 'other'] as $category)<option @selected(old('category', 'accommodation') === $category) value="{{ $category }}">{{ ucfirst($category) }}</option>@endforeach</select></label></p>
<p><label>Description <input name="description" required maxlength="255" value="{{ old('description') }}" placeholder="e.g. Crew accommodation"></label></p>
<p><label>Date <input type="date" name="expense_date" required value="{{ old('expense_date', $event['date']?->toDateString() ?? today()->toDateString()) }}"></label></p>
<p><label>Amount including GST ($) <input type="number" name="amount" required min="0.01" step="0.01" value="{{ old('amount') }}"></label></p><button>Add expense</button></form></section>
</div>
<section class="card card-pad" style="margin-top:20px"><h2>Expense entries</h2><div style="overflow-x:auto"><table><thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Amount</th><th></th></tr></thead><tbody>
@forelse($expenses as $expense)<tr><td>{{ $expense->expense_date->format('j M Y') }}</td><td>{{ ucfirst($expense->category) }}</td><td>{{ $expense->description }}</td><td>${{ number_format($expense->amount_cents / 100, 2) }}</td><td>@if($expense->voided_at)<span class="muted">Voided</span>@else<form method="POST" action="{{ route('admin.media-revenue.expenses.void', [$event['kind'], $event['uuid'], $expense]) }}">@csrf @method('PATCH')<button class="secondary" type="submit">Void incorrect entry</button></form>@endif</td></tr>@empty<tr><td colspan="5">No expenses recorded yet.</td></tr>@endforelse
</tbody></table></div><p class="muted">Incorrect entries can be voided and replaced. Their original values and change history are retained.</p></section>
@endsection
