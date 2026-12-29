<details class="card card-pad" style="margin-bottom:16px"><summary>Event revenue for this booking</summary><p class="muted">Sales and recorded expenses are separate from this invoice's payment status.</p>
@foreach($booking->items->whereNotNull('scheduling_event_id')->whereNull('cancelled_at') as $revenueItem)@if($revenueItem->concert)<p><a href="{{ route('admin.media-revenue.show', ['concert', $revenueItem->concert->uuid]) }}">{{ $revenueItem->title ?: $revenueItem->schedulingEvent->name }} · Event revenue →</a></p>@endif @endforeach
</details>
<div class="booking-invoice-workspace">
    @if($invoice)
        @include('admin.studio-invoices._editor')
    @else
        @include('admin.studio-invoices._prepare')
    @endif
    @if($invoiceHistory->contains(fn ($record) => $record->id !== $invoice?->id))
        <details class="card card-pad" style="margin-top:20px">
            <summary>Other invoices for this booking</summary>
            @foreach($invoiceHistory as $record)
                @if($record->id !== $invoice?->id)
                    <p><a href="{{ route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice', 'invoice' => $record->uuid]) }}">Invoice {{ $record->number() }}</a> · {{ $record->paymentLabel() }}</p>
                @endif
            @endforeach
            @if($invoice && !$invoice->active_booking_id)
                <a class="button secondary" href="{{ route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']) }}">Current invoice workspace</a>
            @endif
        </details>
    @elseif($invoice && !$invoice->active_booking_id)
        <a class="button secondary" href="{{ route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']) }}">Create replacement invoice</a>
    @endif
</div>
