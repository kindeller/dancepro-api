<?php

namespace Tests\Feature\StudioBilling;

use App\Features\Bookings\Actions\ApproveConcertBooking;
use App\Features\Bookings\Actions\CreateConcertBooking;
use App\Features\Bookings\Models\ConcertBooking;
use App\Features\Customers\Models\CustomerAccountEmail;
use App\Features\Customers\Models\CustomerInboxNotification;
use App\Features\Customers\Services\CustomerInboxSources;
use App\Features\Scheduling\Models\EventTypeDefinition;
use App\Features\StudioBilling\Actions\CorrectBankAccountName;
use App\Features\StudioBilling\Jobs\SendStudioPaymentReceipt;
use App\Features\StudioBilling\Mail\StudioPaymentReceived;
use App\Features\StudioBilling\Models\StudioBillingSetting;
use App\Features\StudioBilling\Models\StudioInvoice;
use App\Features\StudioBilling\Models\StudioInvoicePayment;
use App\Features\StudioBilling\Services\StudioInvoiceGateway;
use App\Features\StudioBilling\Services\StudioInvoicePdf;
use App\Features\StudioBilling\Services\StudioInvoices;
use App\Features\StudioBilling\Services\StudioPaymentReceipts;
use App\Features\Studios\Models\Studio;
use App\Features\Studios\Models\StudioAccountAccess;
use App\Features\Tracking\Jobs\SendConcertTrackerEmail;
use App\Features\Tracking\Models\ConcertTrackerEmailDelivery;
use App\Features\Tracking\Models\StudioConversationMessage;
use App\Features\Tracking\Services\ConcertTracker;
use App\Features\Venues\Models\Venue;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudioInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_invoice_tags_show_confirmed_balance_and_overdue_priority(): void
    {
        [$booking, $studio, $staff] = $this->fixture();
        $cases = [
            ['issued', today(), 0, null, [['Pending', 'warning']]],
            ['issued', today()->subDay(), 0, null, [['Overdue', 'danger']]],
            ['issued', today()->addDay(), 5000, null, [['Partial', 'warning']]],
            ['issued', today()->subDay(), 5000, null, [['Overdue', 'danger'], ['Partial', 'warning']]],
            ['issued', today()->subDay(), 10000, null, [['Paid', 'success']]],
            ['issued', today()->subDay(), 0, 'processing', [['Overdue', 'danger'], ['Payment processing', 'warning']]],
            ['draft', today()->subDay(), 0, null, [['Draft', 'neutral']]],
            ['void', today()->subDay(), 0, null, [['Void', 'neutral']]],
        ];
        $expected = [];
        foreach ($cases as [$status, $due, $paid, $processing, $tags]) {
            $invoice = StudioInvoice::create(['studio_id' => $studio->id, 'concert_booking_id' => $booking->id,
                'created_by_user_id' => $staff->id, 'status' => $status, 'is_test' => true,
                'issuer' => [], 'bill_to' => [], 'lines' => [], 'total_cents' => 10000, 'gst_cents' => 909,
                'currency' => 'AUD', 'source_hash' => 'test', 'due_date' => $due]);
            if ($paid || $processing) {
                $invoice->payments()->create(['idempotency_key' => (string) Str::uuid(), 'provider' => 'manual',
                    'status' => $processing ?? 'succeeded', 'is_test' => true, 'amount_cents' => $paid ?: 10000, 'currency' => 'AUD']);
            }
            $expected[$invoice->number()] = $tags;
        }
        $response = $this->actingAs($staff)->get(route('admin.studio-invoices.index'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        foreach ($expected as $number => $tags) {
            $article = $xpath->query('//article[.//strong[contains(.,"Invoice '.$number.' ")]]')->item(0);
            $this->assertNotNull($article);
            $actual = [];
            foreach ($xpath->query('.//span[contains(@class,"studio-billing-status ")]', $article) as $badge) {
                if (trim($badge->textContent) !== 'Test') {
                    $actual[] = [trim($badge->textContent), explode(' ', $badge->getAttribute('class'))[1]];
                }
            }
            $this->assertSame($tags, $actual);
        }
        File::ensureDirectoryExists(storage_path('app/browser-qa'));
        File::put(storage_path('app/browser-qa/studio-invoice-statuses.html'), $response->getContent());
    }

    public function test_draft_issue_hub_payment_and_pdf_journey(): void
    {
        [$booking,$studio,$staff,$customer] = $this->fixture();
        $this->actingAs($staff)->post(route('admin.studio-invoices.store', $booking), ['kind' => 'video', 'is_test' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $invoice = StudioInvoice::sole();
        $this->assertSame(300000, $invoice->total_cents);
        $this->assertSame((string) (100000 + $invoice->id), $invoice->number());
        $this->get(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']))->assertOk()->assertSee('Send invoice');
        $this->get(route('admin.studio-invoices.index'))->assertOk();
        $this->get(route('admin.studio-invoices.settings'))->assertOk();
        $this->actingAs($customer)->get(route('customer.studio-invoices.show', [$studio, $invoice]))->assertNotFound();
        $this->actingAs($staff)->post(route('admin.studio-invoices.issue', $invoice))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($customer)->get(route('customer.studio-invoices.index', $studio))->assertOk()->assertSee($invoice->number());
        $this->get(route('customer.studio-invoices.show', [$studio, $invoice]))->assertOk()->assertSee('Simulate payment');
        $pdf = $this->get(route('customer.studio-invoices.pdf', [$studio, $invoice]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $data = ['idempotency_key' => (string) Str::uuid(), 'balance_cents' => 300000];
        $this->post(route('customer.studio-invoices.pay', [$studio, $invoice]), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('customer.studio-invoices.pay', [$studio, $invoice]), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $invoice->payments()->count());
        $this->assertSame(0, $invoice->fresh()->balanceCents());
        $this->get(route('customer.studio-invoices.show', [$studio, $invoice]))->assertOk()->assertSee('Paid')->assertDontSee('id="invoice-payment"', false);
    }

    public function test_invoice_badge_and_receipts_follow_confirmed_payments_without_duplicates(): void
    {
        [$booking, $studio, $staff, $customer] = $this->fixture();
        Mail::fake();
        $invoice = $this->issued($booking, $staff);
        $index = route('customer.studio-invoices.index', $studio);
        $show = route('customer.studio-invoices.show', [$studio, $invoice]);
        $this->actingAs($customer)->get($index)->assertSee('data-unpaid-invoices', false)->assertDontSee('✓ Invoice paid');
        $input = ['idempotency_key' => (string) Str::uuid(), 'amount' => '1000.00', 'reference' => 'Bank transfer', 'paid_at' => today()->toDateString()];
        app(StudioInvoices::class)->recordPayment($invoice, $staff, $input);
        app(StudioInvoices::class)->recordPayment($invoice, $staff, $input);
        $payment = $invoice->payments()->sole();
        $this->assertFalse($payment->receipt['paid_in_full']);
        $this->assertStringContainsString('$2,000.00 AUD', $payment->receipt['body']);
        $this->assertSame($customer->email, $payment->receipt['recipient']);
        Queue::assertPushed(SendStudioPaymentReceipt::class, 1);
        $this->get($index)->assertSee('data-unpaid-invoices', false);
        $receipts = app(StudioPaymentReceipts::class);
        $receipts->send($payment->id);
        $receipts->send($payment->id);
        Mail::assertSent(StudioPaymentReceived::class, 1);
        $html = (new StudioPaymentReceived($payment->fresh()->receipt))->render();
        $this->assertStringContainsString('View invoice &amp; payment history', $html);
        $this->assertStringContainsString('DancePro Photography', $html);
        $this->assertDatabaseMissing('customer_inbox_notifications', ['user_id' => $customer->id, 'subject' => $payment->receipt['subject']]);
        $this->assertDatabaseMissing('customer_account_emails', ['subject' => $payment->receipt['subject']]);
        $this->assertDatabaseHas('studio_conversation_messages', ['studio_id' => $studio->id, 'channel' => 'payment_receipt', 'subject' => $payment->receipt['subject']]);
        app(StudioInvoices::class)->recordPayment($invoice, $staff, array_replace($input, ['idempotency_key' => (string) Str::uuid(), 'amount' => '2000.00']));
        $finalPayment = $invoice->payments()->latest('id')->first();
        $this->assertTrue($finalPayment->receipt['paid_in_full']);
        $this->get($index)->assertDontSee('data-unpaid-invoices', false)->assertSee('✓ Invoice paid');
        $this->get($show)->assertSee('✓ Invoice paid')->assertSee('Paid in full')->assertDontSee('Direct transfer (preferred)');
        $this->assertStringContainsString('Invoice paid in full', (new StudioPaymentReceived($finalPayment->receipt))->render());
        app(StudioInvoices::class)->reverse($invoice, $finalPayment, $staff, 'Wrong allocation');
        $this->get($index)->assertSee('data-unpaid-invoices', false)->assertDontSee('✓ Invoice paid');
        $receipts->send($finalPayment->id);
        Mail::assertSent(StudioPaymentReceived::class, 1);
        $this->assertSame('cancelled', $finalPayment->fresh()->receipt['status']);
    }

    public function test_old_studio_payment_emails_cannot_reappear_in_the_personal_inbox(): void
    {
        $customer = User::factory()->customer()->create();
        $email = CustomerAccountEmail::create([
            'user_id' => $customer->id, 'recipient_email' => $customer->email,
            'subject' => 'Payment received', 'body' => 'Invoice paid.', 'status' => 'sent',
            'metadata' => ['kind' => 'studio_payment_received'],
        ]);
        $this->assertDatabaseMissing('customer_inbox_notifications', ['source_key' => 'account:'.$email->id]);
        CustomerInboxNotification::create([
            'user_id' => $customer->id, 'source_key' => 'account:'.$email->id,
            'subject' => 'Payment received', 'body' => 'Invoice paid.', 'occurred_at' => now(),
        ]);
        app(CustomerInboxSources::class)->sync($email);
        $this->assertDatabaseMissing('customer_inbox_notifications', ['source_key' => 'account:'.$email->id]);
        $this->assertDatabaseHas('customer_account_emails', ['id' => $email->id]);
    }

    public function test_receipt_mail_failure_preserves_payment_and_can_be_retried(): void
    {
        [$booking, $studio, $staff] = $this->fixture();
        $invoice = $this->issued($booking, $staff);
        app(StudioInvoices::class)->recordPayment($invoice, $staff, ['idempotency_key' => (string) Str::uuid(), 'amount' => '3000', 'reference' => 'Transfer', 'paid_at' => today()->toDateString()]);
        $payment = $invoice->payments()->sole();
        $mailer = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Mail unavailable'));
        try {
            app(StudioPaymentReceipts::class)->send($payment->id);
            $this->fail('Expected transport failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Mail unavailable', $exception->getMessage());
        }
        $this->assertSame(0, $invoice->fresh()->balanceCents());
        $this->assertSame('failed', $payment->fresh()->receipt['status']);
        Mail::swap($mailer);
        Mail::fake();
        app(StudioPaymentReceipts::class)->send($payment->id);
        Mail::assertSent(StudioPaymentReceived::class, 1);
        $this->assertSame('sent', $payment->fresh()->receipt['status']);
    }

    #[DataProvider('videoRates')]
    public function test_video_invoice_shows_rate_quantity_and_correct_total(int $concerts, int $families, string $rate, int $quantity, int $unit, int $total): void
    {
        [$booking, , $staff] = $this->fixture();
        if ($concerts === 1) {
            $booking->items()->latest('id')->first()->update(['cancelled_at' => now()]);
        }
        // Portrait sessions do not count towards video charges.
        $portrait = $booking->items()->whereNull('cancelled_at')->first()->replicate();
        $portrait->fill(['uuid' => (string) Str::uuid(), 'item_type' => 'dress_rehearsal', 'title' => 'Portraits'])->save();
        $booking->update(['final_family_count' => $families]);
        $service = app(StudioInvoices::class);
        $invoice = $service->create($booking, $staff, true, 'video');
        $line = $invoice->lines[0];
        $this->assertStringContainsString($rate.' Rate', $line['description']);
        $this->assertSame($quantity, $line['quantity']);
        $this->assertSame($unit, $line['unit_cents']);
        $this->assertSame($total, $invoice->total_cents);
        $this->assertSame((int) round($total / 11), $invoice->gst_cents);
        if ($rate === 'Family') {
            $this->assertStringContainsString($concerts.' '.($concerts === 1 ? 'concert)' : 'concerts)'), $line['description']);
            $this->assertStringNotContainsString('per unique family', $line['description']);
        }
        $this->actingAs($staff)->get(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']))
            ->assertOk()->assertSee($line['description'])
            ->assertSee('value="'.$quantity.'"', false)->assertSee(number_format($total / 100, 2));
        $service->refresh($invoice, $staff);
        $this->assertEquals($line, $invoice->fresh()->lines[0]);
        $this->assertSame($total, $invoice->fresh()->total_cents);
    }

    public static function videoRates(): array
    {
        return [
            'one concert flat rate' => [1, 80, 'Flat', 1, 150000, 150000],
            'two concerts flat rate' => [2, 80, 'Flat', 2, 150000, 300000],
            'equal totals use flat rate' => [2, 200, 'Flat', 2, 150000, 300000],
            '584 unique families across concerts' => [2, 584, 'Family', 584, 1500, 876000],
            '151 families' => [1, 151, 'Family', 151, 1500, 226500],
        ];
    }

    public function test_other_studios_customers_and_revoked_directors_cannot_access_invoice_or_pay(): void
    {
        [$booking,$studio,$staff,$customer] = $this->fixture();
        $invoice = $this->issued($booking, $staff);
        $outsider = User::factory()->customer()->create();
        foreach (['show', 'pdf', 'token'] as $action) {
            $this->actingAs($outsider)->get(route('customer.studio-invoices.'.$action, [$studio, $invoice]))->assertForbidden();
        }
        $this->post(route('customer.studio-invoices.pay', [$studio, $invoice]), ['idempotency_key' => (string) Str::uuid(), 'balance_cents' => 300000])->assertForbidden();
        $this->get(route('admin.studio-invoices.index'))->assertForbidden();
        $other = Studio::factory()->create();
        StudioAccountAccess::create(['studio_id' => $other->id, 'user_id' => $customer->id, 'email' => $customer->email, 'status' => 'active', 'role' => 'director']);
        $this->actingAs($customer)->get(route('customer.studio-invoices.pdf', [$other, $invoice]))->assertNotFound();
        StudioAccountAccess::where('studio_id', $studio->id)->update(['status' => 'revoked']);
        $this->get(route('customer.studio-invoices.show', [$studio, $invoice]))->assertForbidden();
    }

    public function test_quote_changes_require_refresh_and_issued_amounts_cannot_be_edited(): void
    {
        [$booking,$studio,$staff] = $this->fixture();
        $invoice = app(StudioInvoices::class)->create($booking, $staff, true, 'video');
        $booking->update(['final_family_count' => 250]);
        $this->actingAs($staff)->post(route('admin.studio-invoices.issue', $invoice))->assertSessionHasErrors('invoice');
        $this->post(route('admin.studio-invoices.refresh', $invoice))->assertSessionHasNoErrors();
        $this->assertSame(375000, $invoice->fresh()->total_cents);
        $this->assertSame(250, $invoice->fresh()->lines[0]['quantity']);
        $this->assertSame(1500, $invoice->fresh()->lines[0]['unit_cents']);
        $this->post(route('admin.studio-invoices.issue', $invoice))->assertSessionHasNoErrors();
        $this->patch(route('admin.studio-invoices.update', $invoice), ['lines' => [['description' => 'Tamper', 'quantity' => 1, 'unit_amount' => '1']], 'due_date' => '2026-11-01'])->assertSessionHasErrors('invoice');
        $booking->update(['final_family_count' => 500]);
        $this->assertSame(375000, $invoice->fresh()->total_cents);
    }

    public function test_partial_manual_payments_and_reversals_are_audited_and_do_not_refund_money(): void
    {
        [$booking,$studio,$staff] = $this->fixture();
        $invoice = $this->issued($booking, $staff);
        $data = ['idempotency_key' => (string) Str::uuid(), 'amount' => '1000.00', 'reference' => 'Bank transfer', 'paid_at' => today()->toDateString()];
        $this->actingAs($staff)->post(route('admin.studio-invoices.record-payment', $invoice), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.studio-invoices.record-payment', $invoice), $data)->assertSessionHasNoErrors();
        $this->assertSame(200000, $invoice->fresh()->balanceCents());
        $this->post(route('admin.studio-invoices.record-payment', $invoice), array_merge($data, ['idempotency_key' => (string) Str::uuid(), 'amount' => '2000.01']))->assertSessionHasErrors('invoice');
        $this->post(route('admin.studio-invoices.void', $invoice), ['reason' => 'Wrong booking'])->assertSessionHasErrors('invoice');
        $payment = $invoice->payments()->sole();
        $this->post(route('admin.studio-invoices.reverse', [$invoice, $payment]), ['reason' => 'Transfer allocated to wrong invoice'])->assertSessionHasNoErrors();
        $this->assertSame(300000, $invoice->fresh()->balanceCents());
        $this->assertDatabaseHas('studio_invoice_events', ['studio_invoice_id' => $invoice->id, 'action' => 'manual_payment_reversed']);
    }

    public function test_unknown_gateway_result_blocks_duplicate_charges_and_reconciliation_clears_balance_only_when_settled(): void
    {
        [$booking,$studio,$staff,$customer] = $this->fixture();
        $invoice = $this->issued($booking, $staff);
        $gateway = \Mockery::mock(StudioInvoiceGateway::class);
        $gateway->shouldReceive('available')->once()->andReturn(true);
        $gateway->shouldReceive('mode')->andReturn('braintree');
        $gateway->shouldReceive('charge')->once()->andThrow(new \RuntimeException('timeout'));
        $gateway->shouldReceive('reconcile')->once()->andReturn(['status' => 'submitted', 'transaction' => 'tx1', 'message' => 'Pending']);
        $this->app->instance(StudioInvoiceGateway::class, $gateway);
        $data = ['idempotency_key' => (string) Str::uuid(), 'balance_cents' => 300000, 'nonce' => 'test-nonce'];
        $this->actingAs($customer)->post(route('customer.studio-invoices.pay', [$studio, $invoice]), $data)->assertSessionHasNoErrors();
        $this->assertSame('unknown', $invoice->payments()->sole()->status);
        $this->assertNull($invoice->payments()->sole()->receipt);
        $this->post(route('customer.studio-invoices.pay', [$studio, $invoice]), array_merge($data, ['idempotency_key' => (string) Str::uuid()]))->assertSessionHasErrors('invoice');
        $this->post(route('customer.studio-invoices.reconcile', [$studio, $invoice]))->assertSessionHasNoErrors();
        $this->assertSame(300000, $invoice->fresh()->balanceCents());
        $this->assertNull($invoice->payments()->sole()->receipt);
        $gateway2 = \Mockery::mock(StudioInvoiceGateway::class);
        $gateway2->shouldReceive('reconcile')->once()->andReturn(['status' => 'succeeded', 'transaction' => 'tx1', 'message' => 'Settled']);
        $this->app->instance(StudioInvoiceGateway::class, $gateway2);
        $this->post(route('customer.studio-invoices.reconcile', [$studio, $invoice]))->assertSessionHasNoErrors();
        $this->assertSame(0, $invoice->fresh()->balanceCents());
        $this->assertTrue($invoice->payments()->sole()->receipt['paid_in_full']);
    }

    public function test_fake_gateway_never_pays_live_invoice_and_amount_is_server_validated(): void
    {
        [$booking,$studio,$staff,$customer] = $this->fixture();
        $invoice = $this->issued($booking, $staff);
        $data = ['idempotency_key' => (string) Str::uuid(), 'balance_cents' => 1];
        $this->actingAs($customer)->post(route('customer.studio-invoices.pay', [$studio, $invoice]), $data)->assertSessionHasErrors('invoice');
        $invoice->update(['is_test' => false]);
        $data['balance_cents'] = 300000;
        $this->post(route('customer.studio-invoices.pay', [$studio, $invoice]), $data)->assertSessionHasErrors('invoice');
        $this->assertSame(0, $invoice->payments()->count());
    }

    public function test_tracker_invoice_links_describe_creation_draft_and_issued_destinations(): void
    {
        [$booking, , $staff] = $this->fixture();
        $event = $booking->items()->where('item_type', 'concert')->first()->schedulingEvent;
        $this->actingAs($staff);

        $this->get(route('admin.concert-tracker.tasks.show', [$event, 'invoice_sent']))
            ->assertRedirect(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']));
        $this->get(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']))
            ->assertOk()->assertSee('Create draft invoice')->assertSee('Tracker task controls');
        $this->get(route('admin.concert-tracker.tasks.show', [$event, 'payment_received']))
            ->assertRedirect(route('admin.concert-tracker.tasks.show', [$event, 'invoice_sent']));
        $this->assertDatabaseCount('studio_invoices', 0);
        $invoice = app(StudioInvoices::class)->create($booking, $staff, true, 'video');
        $this->get(route('admin.concert-tracker.tasks.show', [$event, 'invoice_sent']))
            ->assertRedirect(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']));
        $this->get(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']))->assertOk()->assertSee('Tracker task controls')->assertSee('Discount (AUD');
        $this->post(route('admin.studio-invoices.issue', $invoice))->assertRedirect(route('admin.studio-invoices.email', $invoice));
        $this->get(route('admin.studio-invoices.email', $invoice))->assertOk()->assertSee('VIEW AND PAY INVOICE')->assertSee('Tracker task controls');
    }

    public function test_tracker_requires_booking_review_before_offering_invoice_creation(): void
    {
        [$booking, , $staff] = $this->fixture();
        $event = $booking->items()->where('item_type', 'concert')->first()->schedulingEvent;
        $booking->update(['status' => 'pending']);
        $this->actingAs($staff)->get(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']))
            ->assertOk()->assertSee('Review booking')->assertDontSee('Create draft invoice');

        $booking->update(['status' => 'approved', 'studio_id' => null]);
        $this->get(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']))
            ->assertOk()->assertSee('Review booking')->assertDontSee('Create draft invoice');
    }

    public function test_tracker_reads_invoice_and_settled_balance_not_manual_completion(): void
    {
        [$booking,$studio,$staff] = $this->fixture();
        $invoice = $this->issued($booking, $staff);
        $event = $booking->items()->where('item_type', 'concert')->first()->schedulingEvent;
        $tracker = app(ConcertTracker::class);
        $task = $tracker->detail($event, 'invoice_sent');
        $this->assertSame('Not invoiced', $task['status']['label']);
        app(StudioInvoices::class)->recordPayment($invoice, $staff, ['idempotency_key' => (string) Str::uuid(), 'amount' => '3000', 'reference' => 'Received', 'paid_at' => today()->toDateString()]);
        $task = $tracker->detail($event, 'invoice_sent');
        $this->assertSame('complete', $task['status']['key']);
    }

    public function test_custom_invoice_settings_snapshot_void_and_replacement(): void
    {
        [$booking, $studio, $staff] = $this->fixture();
        $service = app(StudioInvoices::class);
        $invoice = $service->create($booking, $staff, true, 'custom');
        $this->actingAs($staff)->post(route('admin.studio-invoices.issue', $invoice))->assertSessionHasErrors('invoice');
        $this->patch(route('admin.studio-invoices.update', $invoice), ['lines' => [['description' => 'Reviewed additional services', 'quantity' => 2, 'unit_amount' => '55.00']], 'due_date' => '2026-11-10'])->assertSessionHasNoErrors();
        $this->post(route('admin.studio-invoices.issue', $invoice))->assertSessionHasNoErrors();
        $this->assertSame(11000, $invoice->fresh()->total_cents);
        $this->assertSame(1000, $invoice->fresh()->gst_cents);
        $this->put(route('admin.studio-invoices.settings.save'), ['business_name' => 'Changed business', 'abn' => '77221718867', 'email' => 'billing@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('DancePro Photography & Video', $invoice->fresh()->issuer['business_name']);
        $this->post(route('admin.studio-invoices.void', $invoice), ['reason' => 'Replace incorrect invoice'])->assertSessionHasNoErrors();
        $replacement = $service->create($booking, $staff, true, 'video');
        $this->assertNotSame($invoice->id, $replacement->id);
        $this->assertNull($invoice->fresh()->active_booking_id);
        $this->assertSame('void', $invoice->fresh()->status);
    }

    public function test_braintree_results_require_matching_invoice_amount_currency_and_settlement(): void
    {
        $payment = new StudioInvoicePayment(['uuid' => (string) Str::uuid(), 'amount_cents' => 150000]);
        $gateway = new StudioInvoiceGateway;
        $transaction = (object) ['orderId' => $payment->uuid, 'currencyIsoCode' => 'AUD', 'amount' => '1500.00', 'id' => 'test-tx', 'status' => 'submitted_for_settlement'];
        $this->assertSame('submitted', $gateway->normalise($transaction, $payment)['status']);
        $transaction->status = 'settled';
        $this->assertSame('succeeded', $gateway->normalise($transaction, $payment)['status']);
        $transaction->status = 'settlement_declined';
        $this->assertSame('failed', $gateway->normalise($transaction, $payment)['status']);
        $transaction->currencyIsoCode = 'USD';
        $this->expectException(\RuntimeException::class);
        $gateway->normalise($transaction, $payment);
    }

    public function test_unconfirmed_family_numbers_do_not_create_video_invoice(): void
    {
        [$booking, , $staff] = $this->fixture();
        $booking->update(['family_count_confirmed_at' => null]);
        $this->actingAs($staff)->post(route('admin.studio-invoices.store', $booking), ['kind' => 'video'])->assertSessionHasErrors('invoice');
        $this->assertDatabaseCount('studio_invoices', 0);
    }

    public function test_pending_invoice_cannot_be_voided_manually_paid_or_recharged(): void
    {
        [$booking, $studio, $staff, $customer] = $this->fixture();
        $invoice = $this->issued($booking, $staff);
        $invoice->payments()->create(['idempotency_key' => (string) Str::uuid(), 'user_id' => $customer->id, 'provider' => 'braintree', 'status' => 'submitted', 'is_test' => true, 'amount_cents' => 300000, 'currency' => 'AUD']);
        $this->actingAs($staff)->post(route('admin.studio-invoices.void', $invoice), ['reason' => 'Cancel'])->assertSessionHasErrors('invoice');
        $this->post(route('admin.studio-invoices.record-payment', $invoice), ['idempotency_key' => (string) Str::uuid(), 'amount' => '3000', 'reference' => 'Transfer', 'paid_at' => today()->toDateString()])->assertSessionHasErrors('invoice');
        $this->actingAs($customer)->post(route('customer.studio-invoices.pay', [$studio, $invoice]), ['idempotency_key' => (string) Str::uuid(), 'balance_cents' => 300000])->assertSessionHasErrors('invoice');
        $this->assertSame(300000, $invoice->fresh()->balanceCents());
    }

    public function test_invoice_task_tracks_numbers_sending_deadlines_discount_and_payment(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-10-01 10:00'));
        [$booking, $studio, $staff, $customer] = $this->fixture();
        $event = $booking->items()->first()->schedulingEvent;
        $tracker = app(ConcertTracker::class);
        $booking->update(['family_count_confirmed_at' => null]);
        $status = $tracker->detail($event->fresh(), 'invoice_sent')['status'];
        $this->assertSame('Pending', $status['label']);
        $this->assertNull($status['dueDate']);
        $booking->update(['family_count_confirmed_at' => now()]);
        $status = $tracker->detail($event->fresh(), 'invoice_sent')['status'];
        $this->assertSame('Not invoiced', $status['label']);
        $this->assertSame('2026-10-14', $status['dueDate']->toDateString());
        $invoice = app(StudioInvoices::class)->create($booking, $staff, true, 'video');
        $this->actingAs($staff)->patch(route('admin.studio-invoices.update', $invoice), [
            'lines' => [['description' => 'Two concerts', 'quantity' => 1, 'unit_amount' => '3000.00']],
            'discount_amount' => '100.00', 'notes' => 'Thank you for returning.', 'send_invoice' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.studio-invoices.email', $invoice));
        $this->assertSame(290000, $invoice->fresh()->total_cents);
        $this->assertSame(26364, $invoice->fresh()->gst_cents);
        $this->assertNull($invoice->fresh()->sent_at);
        $this->get(route('admin.studio-invoices.pdf', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $emailUrl = route('admin.concert-tracker.tasks.email.send', [$event, 'invoice_sent']);
        $this->get(route('admin.studio-invoices.email', $invoice))->assertOk()->assertSee('data-email-send-editor', false);
        $payload = ['recipient_email' => $customer->email, 'studio_invoice_uuid' => $invoice->uuid, 'email_subject' => 'Your discounted invoice'];
        $this->post($emailUrl, $payload)->assertSessionHasNoErrors();
        $delivery = ConcertTrackerEmailDelivery::latest('id')->firstOrFail();
        $this->assertSame('Your discounted invoice', $delivery->subject);
        $this->assertStringContainsString(route('customer.studio-invoices.show', [$studio, $invoice]), $delivery->body);
        $this->assertSame('Not invoiced', $tracker->detail($event->fresh(), 'invoice_sent')['status']['label']);
        (new SendConcertTrackerEmail($delivery->id))->handle();
        $this->assertSame('sent', $delivery->fresh()->status);
        $this->assertSame('2026-10-15', $invoice->fresh()->due_date->toDateString());
        $status = $tracker->detail($event->fresh(), 'invoice_sent')['status'];
        $this->assertSame('Not paid', $status['label']);
        $this->assertSame('near-due', $status['tone']);
        $this->assertStringContainsString($staff->name, $status['activity']);
        $this->post($emailUrl, $payload)->assertSessionHasErrors('email');
        $this->travel(15)->days();
        $this->assertSame('overdue', $tracker->detail($event->fresh(), 'invoice_sent')['status']['tone']);
        $this->post($emailUrl, $payload + ['confirm_resend' => true, 'previous_delivery_id' => $delivery->id])->assertSessionHasNoErrors();
        (new SendConcertTrackerEmail(ConcertTrackerEmailDelivery::latest('id')->value('id')))->handle();
        $this->assertSame('2026-10-15', $invoice->fresh()->due_date->toDateString());
        app(StudioInvoices::class)->recordPayment($invoice, $staff, ['idempotency_key' => (string) Str::uuid(), 'amount' => '2900', 'reference' => 'Transfer', 'paid_at' => today()->toDateString()]);
        $status = $tracker->detail($event->fresh(), 'invoice_sent')['status'];
        $this->assertSame('Paid', $status['label']);
        $this->assertSame('complete', $status['tone']);
        $this->assertStringStartsWith('Paid 16 Oct 2026', $status['activity']);
        $this->assertStringNotContainsString('Sent', $status['activity']);
        $this->assertNull($status['dueDate']);
        $this->get(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']))->assertOk()->assertSee('Transfer')->assertSee('Download PDF');
        $this->actingAs($customer)->get(route('admin.studio-invoices.email', $invoice))->assertForbidden();
    }

    public function test_voiding_an_invoice_cancels_its_queued_email(): void
    {
        Mail::fake();
        [$booking, , $staff, $customer] = $this->fixture();
        $invoice = $this->issued($booking, $staff);
        $event = $booking->items()->first()->schedulingEvent;
        $this->actingAs($staff)->post(route('admin.concert-tracker.tasks.email.send', [$event, 'invoice_sent']),
            ['recipient_email' => $customer->email, 'studio_invoice_uuid' => $invoice->uuid])->assertSessionHasNoErrors();
        $delivery = ConcertTrackerEmailDelivery::latest('id')->firstOrFail();
        app(StudioInvoices::class)->void($invoice, $staff, 'Replaced');
        (new SendConcertTrackerEmail($delivery->id))->handle();
        $this->assertSame('cancelled', $delivery->fresh()->status);
        $this->assertNull($invoice->fresh()->sent_at);
        Mail::assertNothingSent();
    }

    public function test_draft_explains_the_same_business_detail_blocker_as_issuing(): void
    {
        [$booking, , $staff] = $this->fixture();
        $service = app(StudioInvoices::class);
        $invoice = $service->create($booking, $staff, true, 'video');
        StudioBillingSetting::query()->update(['abn' => null]);
        $this->actingAs($staff)->get(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']))->assertOk()
            ->assertSee('Resolve these requirements before sending the invoice')
            ->assertSee('Set all invoice business details before issuing.')
            ->assertSee('Task navigation')->assertSee('Back to event');
        $this->assertContains('Set all invoice business details before issuing.', $service->issueBlockers($invoice));
    }

    public function test_invoice_tab_is_the_single_draft_workspace_and_preserves_tracker_context(): void
    {
        [$booking, , $staff] = $this->fixture();
        $url = route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']);
        $this->actingAs($staff)->get(route('admin.concert-bookings.show', $booking))
            ->assertOk()->assertSee('4.2 Invoice &amp; payment', false)->assertDontSee('Create draft invoice');
        $this->post(route('admin.studio-invoices.store', $booking), ['kind' => 'video', 'is_test' => true])
            ->assertSessionHasNoErrors()->assertRedirect($url);
        $invoice = $booking->fresh()->activeStudioInvoice;
        $context = ['view' => 'studio', 'year' => 2026, 'phase' => 'completion'];
        $this->withSession(['concert_tracker_context' => $context])->get($url)
            ->assertOk()->assertSeeInOrder(['Booking tasks', '4.2 Invoice &amp; payment', 'Tracker task controls', 'Edit draft'], false)
            ->assertSee(route('admin.concert-tracker.index', $context))
            ->assertDontSee('action="'.route('admin.concert-bookings.update', $booking).'"', false);
        $this->get(route('admin.studio-invoices.show', $invoice))
            ->assertRedirect(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice', 'invoice' => $invoice->uuid]));
        $this->from($url)->patch(route('admin.studio-invoices.update', $invoice), [
            'lines' => [['description' => 'Concert video', 'quantity' => 1, 'unit_amount' => '3000.00']],
            'discount_amount' => '50.00', 'notes' => 'Reviewed in booking',
        ])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('Reviewed in booking')->assertSee('50.00');
        $this->assertDatabaseCount('studio_invoices', 1);
    }

    public function test_invoice_tab_restricts_invoice_selection_to_the_booking_and_keeps_void_history(): void
    {
        [$booking, , $staff, $customer] = $this->fixture();
        $service = app(StudioInvoices::class);
        $invoice = $service->create($booking, $staff, true, 'video');
        $service->void($invoice, $staff, 'Replace draft');
        $url = route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice']);
        $this->actingAs($staff)->get($url)->assertOk()->assertSee('Create draft invoice')->assertSee('Other invoices for this booking');
        $this->get(route('admin.concert-bookings.show', [$booking, 'tab' => 'invoice', 'invoice' => $invoice->uuid]))
            ->assertOk()->assertSee('Replace draft')->assertSee('Create replacement invoice')->assertDontSee('Edit draft');
        $otherBooking = $booking->replicate();
        $otherBooking->uuid = (string) Str::uuid();
        $otherBooking->save();
        $this->get(route('admin.concert-bookings.show', [$otherBooking, 'tab' => 'invoice', 'invoice' => $invoice->uuid]))->assertNotFound();
        $this->actingAs($customer)->get($url)->assertForbidden();
    }

    private function issued(ConcertBooking $booking, User $staff): StudioInvoice
    {
        $service = app(StudioInvoices::class);
        $invoice = $service->create($booking, $staff, true, 'video');
        $service->issue($invoice, $staff);

        return $invoice->fresh();
    }

    public function test_invoice_pages_show_linked_hub_summary_without_marking_messages_read(): void
    {
        [$booking, $studio, $staff, $customer] = $this->fixture();
        $message = StudioConversationMessage::create([
            'studio_id' => $studio->id, 'direction' => 'from_dancepro', 'channel' => 'web',
            'subject' => 'Booking update', 'body' => 'Please check your event details.', 'sent_at' => now(),
        ]);
        $this->actingAs($staff)->post(route('admin.studio-invoices.store', $booking), ['kind' => 'video', 'is_test' => 1]);
        $invoice = StudioInvoice::sole();
        $this->post(route('admin.studio-invoices.issue', $invoice))->assertSessionHasNoErrors();

        $eventsUrl = route('customer.studio-communications.index', [$studio, 'tab' => 'events']);
        $actionsUrl = route('customer.studio-communications.index', [$studio, 'tab' => 'events', 'actions' => 1]);
        $messagesUrl = route('customer.studio-communications.index', [$studio, 'tab' => 'messages']);
        foreach ([route('customer.studio-invoices.index', $studio), route('customer.studio-invoices.show', [$studio, $invoice])] as $url) {
            $response = $this->actingAs($customer)->get($url)->assertOk()
                ->assertSee('Studio Hub summary')->assertSee('actions remaining');
            $doc = new \DOMDocument;
            @$doc->loadHTML($response->getContent());
            $links = (new \DOMXPath($doc))->query('//a[contains(concat(" ",normalize-space(@class)," ")," hub-stat ")]');
            $this->assertCount(3, $links);
            $this->assertSame([$eventsUrl.'#events', $actionsUrl.'#events', $messagesUrl.'#messages'], array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($links)));
            $this->assertNull($message->fresh()->studio_read_at);
        }

        $actions = $this->get($actionsUrl)->assertOk();
        $doc = new \DOMDocument;
        @$doc->loadHTML($actions->getContent());
        $this->assertGreaterThan(0, (new \DOMXPath($doc))->query('//details[contains(@class,"hub-card")][@open]')->length);
        $this->get($messagesUrl)->assertOk()->assertSee('Booking update');
    }

    public function test_reported_bank_transfer_never_marks_paid_or_permits_a_second_payment(): void
    {
        [$booking, $studio, $staff, $customer] = $this->fixture();
        $invoices = app(StudioInvoices::class);
        $invoice = $invoices->create($booking, $staff, false, 'video');
        $invoices->issue($invoice, $staff);
        $invoice->refresh();
        $url = route('customer.studio-invoices.bank-transfer', [$studio, $invoice]);
        $this->actingAs($customer);
        $show = $this->get(route('customer.studio-invoices.show', [$studio, $invoice]))->assertOk()->assertSee('Pay by bank transfer')->assertSee('Payment reference');
        File::ensureDirectoryExists(storage_path('app/browser-qa'));
        file_put_contents(storage_path('app/browser-qa/invoice-review.html'), $show->getContent());
        file_put_contents(storage_path('app/browser-qa/invoice-review.pdf'), app(StudioInvoicePdf::class)->bytes($invoice));
        $input = ['action' => 'report', 'balance_cents' => $invoice->balanceCents()];
        $this->post($url, $input)->assertSessionHasNoErrors();
        $this->post($url, $input)->assertSessionHasNoErrors();
        $this->assertSame(1, $invoice->events()->where('action', 'bank_transfer_reported')->count());
        $this->assertSame(0, $invoice->payments()->count());
        $this->assertFalse($invoice->fresh()->isPaid());
        $this->get(route('customer.studio-invoices.show', [$studio, $invoice]))->assertSee('Waiting for payment to be received and recorded')->assertDontSee('data-bank-copy', false);
        $this->get(route('customer.studio-invoices.token', [$studio, $invoice]))->assertStatus(422);
        $this->post(route('customer.studio-invoices.pay', [$studio, $invoice]), ['idempotency_key' => (string) Str::uuid(), 'balance_cents' => $invoice->balanceCents()])->assertSessionHasErrors('invoice');
        $data = ['idempotency_key' => (string) Str::uuid(), 'amount' => '1000.00', 'reference' => $invoice->number(), 'paid_at' => today()->toDateString()];
        $invoices->recordPayment($invoice, $staff, $data);
        $this->assertTrue($invoice->fresh()->hasReportedBankTransfer());
        $invoices->recordPayment($invoice, $staff, [...$data, 'idempotency_key' => (string) Str::uuid(), 'amount' => '2000.00']);
        $this->assertFalse($invoice->fresh()->hasReportedBankTransfer());
        $this->assertTrue($invoice->fresh()->isPaid());
    }

    public function test_bank_report_permissions_stale_balance_and_pending_card_are_checked(): void
    {
        [$booking, $studio, $staff, $customer] = $this->fixture();
        $invoices = app(StudioInvoices::class);
        $invoice = $invoices->create($booking, $staff, false, 'video');
        $invoices->issue($invoice, $staff);
        $invoice->refresh();
        $url = route('customer.studio-invoices.bank-transfer', [$studio, $invoice]);
        $input = ['action' => 'report', 'balance_cents' => $invoice->balanceCents()];
        $this->actingAs(User::factory()->customer()->create())->post($url, $input)->assertForbidden();
        $this->actingAs($customer)->post($url, [...$input, 'balance_cents' => 1])->assertSessionHasErrors('invoice');
        $this->post($url, $input)->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'cancel'])->assertSessionHasNoErrors();
        $this->assertFalse($invoice->fresh()->hasReportedBankTransfer());
        $invoice->payments()->create(['idempotency_key' => (string) Str::uuid(), 'user_id' => $customer->id, 'provider' => 'braintree', 'status' => 'processing', 'is_test' => false, 'amount_cents' => $invoice->balanceCents(), 'currency' => 'AUD']);
        $this->post($url, $input)->assertSessionHasErrors('invoice');
        $this->get(route('customer.studio-invoices.show', [$studio, $invoice]))->assertSee('Please do not pay again')->assertDontSee('data-bank-copy', false);
        $this->assertSame(1, $invoice->events()->where('action', 'bank_transfer_reported')->count());
    }

    public function test_account_name_correction_preserves_the_bank_destination_and_ledger(): void
    {
        [$booking, $studio, $staff] = $this->fixture();
        $invoices = app(StudioInvoices::class);
        $invoice = $invoices->create($booking, $staff, false, 'video');
        $invoices->issue($invoice, $staff);
        $before = $invoice->fresh();
        app(CorrectBankAccountName::class)->execute('DancePro Photo & Video', $staff);
        $after = $invoice->fresh();
        $this->assertSame('DancePro Photo & Video', $after->issuer['bank_name']);
        $this->assertSame($before->issuer['bank_bsb'], $after->issuer['bank_bsb']);
        $this->assertSame($before->issuer['bank_account'], $after->issuer['bank_account']);
        $this->assertSame($before->total_cents, $after->total_cents);
        $this->assertSame(0, $after->payments()->count());
        $this->assertSame(1, $after->events()->where('action', 'bank_account_name_corrected')->count());
    }

    private function fixture(): array
    {
        Queue::fake();
        config(['studio-billing.driver' => 'fake']);
        $studio = Studio::factory()->create();
        $staff = User::factory()->staff()->create();
        $customer = User::factory()->customer()->create();
        StudioAccountAccess::create(['studio_id' => $studio->id, 'user_id' => $customer->id, 'email' => $customer->email, 'status' => 'active', 'role' => 'director']);
        StudioBillingSetting::create(['business_name' => 'DancePro Photography & Video', 'abn' => '77221718867', 'email' => 'info@dancepro.com.au', 'bank_name' => 'DancePro Photography & Video', 'bank_bsb' => '066202', 'bank_account' => '10387626']);
        $venue = Venue::create(['name' => 'Test theatre', 'address_line_1' => '1 Example Road']);
        $type = EventTypeDefinition::firstOrCreate(['name' => 'Test concert'], ['code' => 'test-concert', 'system_category' => 'concert', 'is_active' => true]);
        $data = ['studio_name' => $studio->name, 'contact_name' => 'Test Director', 'contact_email' => $customer->email, 'contact_phone' => '0400000000', 'wants_portrait_photography' => false, 'wants_concert_photography' => true, 'wants_concert_videography' => true, 'approximate_family_count' => 80, 'accepted_requirements' => ['accurate'], 'items' => []];
        foreach ([20, 21] as $day) {
            $data['items'][] = ['item_type' => 'concert', 'event_type_definition_id' => $type->id, 'title' => 'Concert '.$day, 'venue_uuid' => $venue->uuid, 'event_date' => '2026-10-'.$day, 'starts_at' => '18:00', 'finishes_at' => '20:00'];
        }
        $booking = app(CreateConcertBooking::class)->execute($data, $studio);
        app(ApproveConcertBooking::class)->execute($booking, $staff, null);
        $booking->refresh()->update(['final_family_count' => 80, 'family_count_confirmed_at' => now()]);

        return [$booking->fresh(), $studio, $staff, $customer];
    }
}
