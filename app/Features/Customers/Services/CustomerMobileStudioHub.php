<?php

namespace App\Features\Customers\Services;

use App\Features\Concerts\Services\ConcertDirectorReviews;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\StudioBilling\Models\StudioInvoice;
use App\Features\StudioBilling\Services\StudioInvoiceAccess;
use App\Features\Studios\Models\Studio;
use App\Models\User;

class CustomerMobileStudioHub
{
    public function __construct(private readonly StudioCommunicationHistory $history, private readonly ConcertDirectorReviews $reviews, private readonly StudioInvoiceAccess $invoiceAccess) {}

    public function page(User $user, Studio $studio): array
    {
        $page = $this->history->forUser($user, $studio);
        $hub = $page['hub'];

        return ['studio' => ['uuid' => $studio->uuid, 'name' => $studio->name, 'logo_url' => $studio->logoUrl()],
            'counts' => ['actions' => $hub['actionCount'], 'overdue' => $hub['overdueCount'], 'messages' => $hub['messageCount'], 'invoices' => $hub['invoiceCount']],
            'events' => $hub['events']->map(fn ($c) => $this->card($c))->all(),
            'messages' => $page['communications']->map(fn ($m) => ['uuid' => $m['uuid'], 'source' => $m['source'], 'direction' => $m['direction'],
                'subject' => $m['subject'], 'body' => $m['body'], 'event_uuid' => $m['event_uuid'], 'read_at' => $m['read_at']?->toIso8601String(),
                'occurred_at' => $m['occurred_at']?->toIso8601String(), 'attachments' => $m['attachments']->map(fn ($a) => ['uuid' => $a->uuid, 'name' => $a->original_name, 'url' => route('api.v1.customer.studio-hub.attachment', [$studio, $a])])->all()])->all()];
    }

    private function card(array $c): array
    {
        return ['uuid' => $c['event']->uuid, 'title' => $c['title'], 'date' => $c['event']->event_date?->toDateString(),
            'is_concert' => $c['isConcert'], 'services' => $c['services']->all(), 'checklist' => $c['checklist']->map(fn ($t) => [
                'key' => $t['key'], 'label' => $t['label'], 'complete' => $t['complete'], 'overdue' => $t['overdue'], 'instruction' => $t['instruction'],
                'due_date' => $t['dueDate']?->toDateString()])->all(),
            'booking_uuid' => $c['booking']?->uuid,
            'family_count' => $c['booking']?->final_family_count,
            'requirements_confirmed' => $c['portraitAcknowledgements']->all(),
            'roles' => $c['seatedRoles']->map(fn ($r) => ['code' => $r->crewRole->code, 'name' => $r->crewRole->name, 'seats' => $c['savedSeats']->get($r->crew_role_id)?->seats ?? []])->values()->all(),
            'production' => $c['production']->map(fn ($step) => ['label' => $step['label'], 'status' => $step['status'], 'detail' => $step['detail'], 'access_code' => $step['loginCode'] ?? null])->all(),
            'can_request_changes' => $c['canRequestBookingChanges'], 'arrival_at' => $c['arrival']?->toIso8601String(),
            'event_url' => route('api.v1.customer.studio-hub.event', [$c['event']->studio, $c['event']]),
            'review_url' => route('api.v1.customer.studio-review.show', $c['event'])];
    }

    public function event(User $user, Studio $studio, SchedulingEvent $event): array
    {
        abort_unless($event->studio_id === $studio->id, 404);
        $page = $this->page($user, $studio);
        $card = collect($page['events'])->firstWhere('uuid', $event->uuid);
        abort_unless($card, 404);

        return $card + ['venue' => $event->venue?->name, 'starts_at' => $event->shifts->sortBy('starts_at')->first()?->starts_at?->toIso8601String(), 'finishes_at' => $event->shifts->sortByDesc('estimated_finish_at')->first()?->estimated_finish_at?->toIso8601String(),
            'files' => $event->studioFiles
                ->filter(fn ($file) => $file->is_current || ! in_array($file->status, ['superseded', 'replacement_conflict', 'withdrawn'], true))
                ->map(fn ($file) => [
                    'uuid' => $file->uuid, 'kind' => $file->kind, 'name' => $file->original_name, 'status' => $file->status,
                    'upload_status' => $file->upload_status, 'scan_status' => $file->scan_status, 'available' => $file->isAvailable(),
                    'download_url' => $file->isAvailable() ? route('api.v1.customer.studio-files.download', $file) : null,
                ])->values()->all()];
    }

    public function review(SchedulingEvent $event): array
    {
        $p = $this->reviews->page($event);
        $available = $p['reviewAvailable'] || $p['released'];

        return ['event_uuid' => $event->uuid, 'title' => $event->name, 'revision' => (int) $p['review']->revision,
            'batch_uuid' => $p['uploads']['batch']?->uuid, 'review_available' => (bool) $p['reviewAvailable'], 'can_release' => (bool) $p['canRelease'],
            'released' => (bool) $p['released'], 'can_download' => (bool) $p['released'], 'blockers' => $p['uploads']['blockers'],
            'programme_url' => $available ? route('api.v1.customer.studio-review.programme', $event) : null,
            'videos' => $available ? $p['uploads']['deliveryFiles']->filter(fn ($f) => $f->asset)->map(fn ($f) => [
                'uuid' => $f->uuid, 'name' => $f->original_filename, 'stream_url' => route('api.v1.customer.studio-review.video', [$event, $f->uuid]),
                'download_url' => $p['released'] ? route('api.v1.customer.studio-review.download', [$event, $f->uuid]) : null])->values()->all() : []];
    }

    public function invoices(User $user, Studio $studio): array
    {
        $this->invoiceAccess->studio($user, $studio);

        return CustomerMobilePagination::page(StudioInvoice::with('payments')->where('studio_id', $studio->id)->where('status', '!=', 'draft')->latest('id')->paginate(20), fn ($i) => $this->invoice($user, $studio, $i));
    }

    public function invoice(User $user, Studio $studio, StudioInvoice $invoice): array
    {
        $this->invoiceAccess->invoice($user, $studio, $invoice);
        $invoice->loadMissing('payments');

        return ['uuid' => $invoice->uuid, 'number' => $invoice->number(), 'status' => $invoice->status, 'payment_label' => $invoice->paymentLabel(),
            'currency' => $invoice->currency, 'total_amount' => $invoice->total_cents, 'tax_amount' => $invoice->gst_cents,
            'paid_amount' => $invoice->paidCents(), 'balance_amount' => $invoice->balanceCents(), 'due_date' => $invoice->due_date?->toDateString(),
            'transfer_reported' => $invoice->hasReportedBankTransfer(), 'pdf_url' => route('api.v1.customer.studio-invoices.pdf', [$studio, $invoice]),
            'bank_transfer' => array_intersect_key($invoice->issuer ?? [], array_flip(['bank_name', 'bank_account_name', 'bank_bsb', 'bank_account'])),
            'browser_payment_url' => route('customer.studio-invoices.show', [$studio, $invoice])];
    }
}
