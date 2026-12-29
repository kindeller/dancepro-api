<?php

namespace Tests\Feature\Reporting;

use App\Features\Bookings\Models\ConcertBooking;
use App\Features\Bookings\Models\ConcertBookingItem;
use App\Features\Concerts\Models\Concert;
use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderItem;
use App\Features\Reporting\Models\EventRevenueExpense;
use App\Features\Reporting\Models\EventRevenueSetting;
use App\Features\Reporting\Services\EventRevenueReport;
use App\Features\Reporting\Services\MediaSalesReport;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\StudioBilling\Models\StudioInvoice;
use App\Features\StudioBilling\Models\StudioInvoicePayment;
use App\Features\Studios\Models\Studio;
use App\Features\Timesheets\Models\CrewInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EventRevenueReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_competition_revenue_separates_products_and_uses_fractional_days_and_costs(): void
    {
        $event = SchedulingEvent::create(['name' => 'Elite', 'event_type' => 'competition', 'event_date' => '2026-04-01']);
        $concert = Concert::factory()->create();
        $order = Order::factory()->create(['status' => 'paid', 'paid_at' => now(), 'total_amount' => 10000, 'metadata' => ['source' => 'customer_cart', 'kind' => 'account_cart']]);
        foreach ([['competition', $event->uuid, 'photo', 3000], ['competition', $event->uuid, 'routine_video', 2000], ['competition', $event->uuid, 'routine_package', 1000], ['concert', $concert->uuid, 'concert_photo', 4000]] as [$kind, $uuid, $product, $cash]) {
            $this->item($order, $kind, $uuid, $product, $cash);
        }
        EventRevenueSetting::create(['kind' => 'competition', 'event_uuid' => $event->uuid, 'days' => 2.5, 'routines' => 10, 'crew_wages_cents' => 2000, 'target_per_day_cents' => 200000]);
        EventRevenueExpense::create(['kind' => 'competition', 'event_uuid' => $event->uuid, 'category' => 'accommodation', 'description' => 'Hotel', 'amount_cents' => 1000, 'expense_date' => '2026-04-01']);
        $report = app(EventRevenueReport::class)->report(['kind' => 'competition', 'date_from' => '2026-04-01', 'date_to' => '2026-04-30']);
        $row = $report['rows']->sole();
        $this->assertSame(3000, $row['photo']);
        $this->assertSame(2000, $row['video']);
        $this->assertSame(1000, $row['mixed']);
        $this->assertSame(6000, $row['actual']);
        $this->assertSame(3000, $row['profit']);
        $this->assertSame(500000, $row['target']);
        $this->assertSame(2400, $row['income_per_day']);
        $this->assertSame(300, $row['profit_per_routine']);
        $this->actingAs(User::factory()->staff()->create())->get(route('admin.media-sales.index', ['tab' => 'revenue']))->assertOk()->assertSee('Elite')->assertSee('Competitions')->assertSee('Concerts')->assertSee('Mixed / other');
        $this->assertStringContainsString('Elite', $this->get(route('admin.media-revenue.export', ['kind' => 'competition']))->assertOk()->assertDownload()->streamedContent());
    }

    public function test_concert_invoice_is_counted_once_across_group_and_reversed_or_pending_payments_are_excluded(): void
    {
        $studio = Studio::factory()->create();
        $booking = ConcertBooking::create(['studio_id' => $studio->id, 'studio_name' => $studio->name, 'status' => 'approved', 'contact_name' => 'Director', 'contact_email' => 'director@example.test', 'contact_phone' => '0400000000', 'postal_address' => 'Test address']);
        $concerts = collect(['Junior', 'Senior'])->map(function ($title) use ($booking, $studio) {
            $item = ConcertBookingItem::create(['concert_booking_id' => $booking->id, 'item_type' => 'concert', 'title' => $title, 'venue_name' => 'Test theatre', 'venue_address' => 'Test street', 'starts_at' => '18:00', 'finishes_at' => '20:00', 'event_date' => '2026-10-01', 'approval_status' => 'approved']);

            return Concert::factory()->create(['studio_id' => $studio->id, 'concert_booking_item_id' => $item->id, 'name' => $title, 'event_date' => '2026-10-01']);
        });
        $invoice = StudioInvoice::create(['studio_id' => $studio->id, 'concert_booking_id' => $booking->id, 'status' => 'issued', 'total_cents' => 20001, 'gst_cents' => 1818, 'currency' => 'AUD', 'due_date' => '2026-10-08', 'lines' => [['description' => 'Concert Video - Online Delivery - Flat Rate (per concert)', 'quantity' => 2, 'unit_cents' => 10000]], 'issuer' => [], 'bill_to' => [], 'source_hash' => str_repeat('a', 64)]);
        foreach (['succeeded' => 10001, 'submitted' => 2000, 'reversed' => 3000] as $status => $amount) {
            StudioInvoicePayment::create(['idempotency_key' => (string) Str::uuid(), 'studio_invoice_id' => $invoice->id, 'provider' => 'bank_transfer', 'status' => $status, 'amount_cents' => $amount, 'currency' => 'AUD', 'paid_at' => now()]);
        }
        $report = app(EventRevenueReport::class)->report(['kind' => 'concert']);
        $this->assertSame(10001, $report['totals']['invoice_paid']);
        $this->assertSame(10000, $report['totals']['invoice_unpaid']);
        $this->assertEqualsCanonicalizing([5000, 5001], $report['rows']->pluck('invoice_paid')->all());
        $this->assertTrue($report['rows']->every('invoice_shared'));
        $concerts->first()->delete();
        $archivedReport = app(EventRevenueReport::class)->report(['kind' => 'concert']);
        $this->assertSame(10001, $archivedReport['totals']['invoice_paid']);
        $this->assertSame(2, $archivedReport['rows']->count());
        $this->assertTrue($archivedReport['rows']->firstWhere('uuid', $concerts->first()->uuid)['archived']);
        $this->actingAs(User::factory()->staff()->create())->get(route('admin.media-sales.index', ['tab' => 'revenue', 'kind' => 'concert']))->assertOk()->assertSee('Studio invoice share')->assertSee('Junior')->assertSee('Senior')->assertSee('Provisional');
    }

    public function test_cost_entry_is_authorized_audited_and_scoped_to_event(): void
    {
        $staff = User::factory()->staff()->create();
        $event = SchedulingEvent::create(['name' => 'Cost event', 'event_type' => 'competition', 'event_date' => today()]);
        $params = ['competition', $event->uuid];
        $this->actingAs(User::factory()->customer()->create())->put(route('admin.media-revenue.update', $params), ['target_per_day' => 2000])->assertForbidden();
        $this->actingAs($staff)->get(route('admin.media-revenue.show', $params))->assertOk();
        $this->put(route('admin.media-revenue.update', $params), ['days' => 2.5, 'target_per_day' => 2000, 'crew_wages' => 3592.15, 'routines' => 540])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('admin.media-revenue.expenses.store', $params), ['category' => 'accommodation', 'description' => 'Crew hotel', 'expense_date' => today()->toDateString(), 'amount' => 1482])->assertSessionHasNoErrors()->assertRedirect();
        $expense = EventRevenueExpense::firstOrFail();
        $this->assertSame(148200, $expense->amount_cents);
        $other = SchedulingEvent::create(['name' => 'Other event', 'event_type' => 'competition', 'event_date' => today()]);
        $this->patch(route('admin.media-revenue.expenses.void', ['competition', $other->uuid, $expense]))->assertNotFound();
        $this->patch(route('admin.media-revenue.expenses.void', [...$params, $expense]))->assertRedirect();
        $this->assertNotNull($expense->fresh()->voided_at);
        $this->assertDatabaseCount('event_revenue_changes', 3);
        $this->assertSame(0, app(EventRevenueReport::class)->report(['kind' => 'competition'])['totals']['expenses']);
    }

    public function test_frozen_crew_invoice_cost_is_used_without_recalculating_new_rates(): void
    {
        $profile = CrewProfile::factory()->create();
        $role = CrewRole::firstOrCreate(['code' => 'concert-videographer'], ['name' => 'Videographer', 'event_type' => 'concert', 'is_active' => true]);
        $event = SchedulingEvent::create(['name' => 'Frozen cost competition', 'event_type' => 'competition', 'event_date' => today()]);
        $shift = $event->shifts()->create(['shift_date' => today()]);
        $assignment = $shift->assignments()->create(['crew_profile_id' => $profile->id, 'crew_role_id' => $role->id, 'status' => 'published']);
        $entry = $assignment->timeEntry()->create(['actual_clock_in_at' => now()->subHours(2), 'actual_finish_at' => now()]);
        $invoice = CrewInvoice::create(['crew_profile_id' => $profile->id, 'period_start' => today(), 'period_end' => today(), 'status' => 'paid', 'subtotal' => 250, 'allowance_total' => 20, 'total' => 270, 'superable_total' => 250]);
        $invoice->lines()->create(['assignment_time_entry_id' => $entry->id, 'snapshot' => [], 'base_amount' => 250, 'allowance_amount' => 20, 'line_total' => 270]);
        $row = app(EventRevenueReport::class)->report(['kind' => 'competition'])['rows']->sole();
        $this->assertSame(27000, $row['crew']);
        $this->assertFalse($row['cost_estimated']);
        $this->assertFalse($row['cost_missing']);
        $this->assertSame('Crew invoices', $row['cost_source']);
    }

    public function test_overview_calendar_columns_are_independent_of_detail_date_filters(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 2)->setTime(12, 0));
        foreach (['2026-10-02' => 1000, '2026-10-01' => 2000, '2026-09-28' => 3000, '2026-03-01' => 4000] as $date => $amount) {
            Order::factory()->create(['status' => 'paid', 'paid_at' => $date.' 10:00:00', 'total_amount' => $amount, 'metadata' => ['source' => 'customer_cart']]);
        }
        $result = app(MediaSalesReport::class)->report(['tab' => 'overview', 'date_from' => '2026-03-01', 'date_to' => '2026-03-01']);
        $this->assertSame([1000, 6000, 3000, 10000], array_column($result['periods'], 'sales'));
        $this->assertSame(4000, $result['summary']['sales']);
    }

    private function item(Order $order, string $kind, string $uuid, string $product, int $cash): OrderItem
    {
        return OrderItem::create(['order_id' => $order->id, 'item_type' => 'media', 'description' => $product, 'quantity' => 1, 'unit_price_amount' => $cash, 'total_price_amount' => $cash, 'tax_amount' => (int) round($cash / 11), 'metadata' => ['event_kind' => $kind, 'event_uuid' => $uuid, 'product' => $product, 'net_after_account_credit' => $cash]]);
    }
}
