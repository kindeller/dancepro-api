@extends('layouts.admin',['title'=>'Studio invoices','heading'=>'Studio invoices','subheading'=>'Booking invoices, balances and payments'])
@section('content')
@include('studio-invoices._styles')
<div class="studio-billing-actions"><a class="button secondary" href="{{ route('admin.concert-bookings.index') }}">Event management</a><a class="button secondary" href="{{ route('admin.studio-invoices.settings') }}">Invoice settings</a></div><p>Create an invoice from an approved event booking. Drafts stay private until issued.</p>
@forelse($invoices as $invoice)<article class="studio-billing-sheet"><div class="studio-billing-heading studio-invoice-list-heading"><div><a href="{{ route('admin.studio-invoices.show',$invoice) }}"><strong>Invoice {{ $invoice->number() }} · {{ $invoice->studio->name }}</strong></a><p>Due {{ $invoice->due_date?->format('j M Y') ?? 'not set' }}</p></div><div class="studio-billing-summary"><div class="studio-billing-statuses" aria-label="Invoice status">
@if($invoice->is_test)<span class="studio-billing-status neutral">Test</span>@endif
@foreach(\App\Features\StudioBilling\Support\StudioInvoiceStatus::tags($invoice) as $tag)
<span class="studio-billing-status {{ $tag['tone'] }}">{{ $tag['label'] }}</span>
@endforeach
</div><p>${{ number_format($invoice->balanceCents()/100,2) }} outstanding</p></div></div></article>@empty<div class="studio-billing-notice">No studio invoices yet.</div>@endforelse
{{ $invoices->links() }}
@endsection
