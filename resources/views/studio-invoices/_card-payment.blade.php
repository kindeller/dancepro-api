<form class="studio-billing-form" id="invoice-payment" method="POST" action="{{ route('customer.studio-invoices.pay',[$studio,$invoice]) }}" data-token-url="{{ route('customer.studio-invoices.token',[$studio,$invoice]) }}" data-mode="{{ $gateway->mode() }}">@csrf<input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}"><input type="hidden" name="balance_cents" value="{{ $invoice->balanceCents() }}"><input type="hidden" name="nonce" id="payment-nonce">
<h2>{{ $invoice->is_test ? 'Test payment' : 'Pay securely by card' }}</h2>
@if($invoice->is_test)<p class="studio-billing-notice">Rehearsal invoice. No real money will be charged.</p>@endif
@if($gateway->mode()==='braintree')<label>Card number<div class="studio-billing-card-field" id="card-number"></div></label><label>Expiry<div class="studio-billing-card-field" id="card-expiry"></div></label><label>Security code<div class="studio-billing-card-field" id="card-cvv"></div></label>@endif
<p id="payment-error" role="alert"></p><button class="button" id="pay-invoice" @disabled($gateway->mode()==='braintree')>{{ $invoice->is_test ? 'Simulate payment' : 'Pay' }} ${{ number_format($invoice->balanceCents()/100,2) }} AUD</button></form>
@if($gateway->mode()==='braintree')
@foreach(['client','hosted-fields','three-d-secure'] as $library)<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="https://js.braintreegateway.com/web/3.146.0/js/{{ $library }}.min.js"></script>@endforeach
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/studio-invoice-payment.js') }}"></script>
@endif
