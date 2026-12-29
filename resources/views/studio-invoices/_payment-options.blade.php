<section class="studio-invoice-payment-options" aria-label="Invoice payment options">
@if($invoice->hasPendingPayment())
    <p class="studio-billing-notice" role="status">Your card payment is being verified. Please do not pay again.</p>
    @if(isset($gateway))<form method="POST" action="{{ route('customer.studio-invoices.reconcile',[$studio,$invoice]) }}">@csrf<button class="button">Check payment status</button></form>@endif
@elseif($invoice->hasReportedBankTransfer())
    <p class="studio-billing-notice" role="status">Waiting for payment to be received and recorded. Reporting a transfer does not mark this invoice paid. Please do not pay again.</p>
    @if(isset($gateway))<form method="POST" action="{{ route('customer.studio-invoices.bank-transfer',[$studio,$invoice]) }}">@csrf<input type="hidden" name="action" value="cancel"><button class="button secondary">I did not complete the transfer</button></form>@endif
@else
    <h3>Choose how to pay</h3>
    @if(!empty($invoice->issuer['bank_account']))
    <details class="studio-payment-choice" name="studio-invoice-payment" data-payment-method="bank" open>
        <summary>Bank transfer (preferred)</summary>
        <div class="studio-payment-panel"><h4>Pay by bank transfer</h4>
        @if($invoice->is_test)<p class="studio-billing-notice">Test invoice — do not transfer real money.</p>
        @else
            <div class="studio-bank-fields">
                @foreach(app(\App\Features\StudioBilling\Services\StudioInvoicePaymentInstructions::class)->fields($invoice) as $label => $value)
                    <div class="studio-bank-field" data-bank-copy-field @if($label === 'Account name') data-account-name @endif>
                        <label><span>{{ $label }}</span><input readonly type="text" aria-label="{{ $label }}" value="{{ $value }}"></label>
                        <button type="button" class="button secondary studio-bank-copy" data-bank-copy aria-label="Copy {{ $label }}">Copy</button>
                        <span class="studio-bank-copy-status" role="status" aria-live="polite"></span>
                    </div>
                @endforeach
            </div>
            <p>Use the exact invoice number as your payment reference. Your payment appears after it has been received and recorded.</p>
            @if(isset($gateway))<form method="POST" action="{{ route('customer.studio-invoices.bank-transfer',[$studio,$invoice]) }}">@csrf<input type="hidden" name="action" value="report"><input type="hidden" name="balance_cents" value="{{ $invoice->balanceCents() }}"><button class="button secondary">I have made this bank transfer</button><p class="muted">Only select this after completing the transfer in your banking app. It tells us to await confirmation; it does not mark the invoice paid.</p></form>@endif
        @endif
        </div>
    </details>
    @once<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/studio-invoice-copy.js') }}" defer></script>@endonce
    @endif
    @if(isset($gateway))
    <details class="studio-payment-choice" name="studio-invoice-payment" data-payment-method="card" @if(empty($invoice->issuer['bank_account'])) open @endif>
        <summary>Card</summary><div class="studio-payment-panel">
        @if($gateway->available($invoice))@include('studio-invoices._card-payment')
        @else<p>Online card payments are not available for this invoice yet. Pay by bank transfer, or contact {{ $invoice->issuer['email'] ?? 'DancePro' }}.</p>@endif
        </div>
    </details>
    @endif
@endif
</section>
