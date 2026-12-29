<?php

namespace App\Features\Tracking\Services;

use App\Features\Concerts\Services\ConcertDirectorReviews;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\StudioBilling\Models\StudioInvoice;
use App\Features\Studios\Models\Studio;
use App\Features\Tracking\Models\ConcertTrackerEmailDelivery;
use App\Features\Tracking\Models\ConcertTrackerTask;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConcertApprovalEmails
{
    public function __construct(private readonly ConcertDirectorReviews $reviews, private readonly TrackerEmailContext $context) {}

    public function history(SchedulingEvent $event): Builder
    {
        return ConcertTrackerEmailDelivery::whereHas('task', fn ($query) => $query->where('task_key', 'approval_link_email'))
            ->where(fn ($query) => $query->where(fn ($legacy) => $legacy->where('scheduling_event_id', $event->id)
                ->whereNull('workflow_context->event_ids'))
                ->orWhereJsonContains('workflow_context->event_ids', $event->id));
    }

    public function page(SchedulingEvent $anchor): array
    {
        $events = $anchor->studio_id ? SchedulingEvent::where('studio_id', $anchor->studio_id)
            ->where('event_type', 'concert')->whereNull('cancelled_at')->with('concertBookingItem.booking')
            ->orderBy('event_date')->orderBy('name')->orderBy('id')->get() : collect();
        $events = $events->filter(function ($event): bool {
            if ($event->concertBookingItem?->cancelled_at || ! $event->concertBookingItem?->booking?->wants_concert_videography) {
                return false;
            }
            if ($this->history($event)->whereIn('status', ['sent', 'queued', 'scheduled'])->exists()) {
                return false;
            }
            $review = $this->reviews->page($event);

            return $review['uploads']['ready'] && ! $review['released'];
        })->values();
        $snapshots = $events->map(function ($event): array {
            $review = $this->reviews->page($event);

            return ['event_id' => $event->id, 'revision' => (int) $review['review']->revision,
                'batch_uuid' => $review['uploads']['batch']->uuid, 'batch_id' => $review['uploads']['batch']->id,
                'context_hash' => $this->context->hash($event)];
        })->all();
        $context = ['event_ids' => $events->pluck('id')->all(), 'events' => $snapshots];

        $blockers = $events->isEmpty() ? array_merge(['No concert events for this studio are ready for review and release with an unsent review link.'], $this->reviews->page($anchor)['uploads']['blockers']) : [];

        return ['events' => $events, 'context' => $context,
            'fingerprint' => hash('sha256', json_encode($context, JSON_THROW_ON_ERROR)),
            'blockers' => $blockers, 'invoiceWarnings' => $this->invoiceWarnings($events)];
    }

    private function invoiceWarnings(Collection $events): array
    {
        $warnings = [];
        foreach ($events->groupBy(fn ($event) => $event->concertBookingItem?->concert_booking_id) as $bookingId => $bookingEvents) {
            $invoice = StudioInvoice::with('payments')->where('active_booking_id', $bookingId)->first();
            $messages = [];
            if (! $invoice || $invoice->status !== 'issued') {
                $messages[] = 'Invoice has not been issued or sent.';
            } else {
                if (! $invoice->sent_at) {
                    $messages[] = 'Invoice email has not been sent.';
                }
                if ($invoice->balanceCents() > 0) {
                    $messages[] = 'Invoice is not paid in full: $'.number_format($invoice->balanceCents() / 100, 2).' AUD outstanding.';
                }
                if ($invoice->hasPendingPayment()) {
                    $messages[] = 'An online payment is awaiting settlement; payment is not confirmed.';
                }
            }
            if ($messages) {
                $warnings[] = ['events' => $bookingEvents->pluck('name')->join(', '), 'messages' => $messages,
                    'url' => $bookingId ? route('admin.concert-bookings.show', [$bookingEvents->first()->concertBookingItem->booking, 'tab' => 'invoice']) : null];
            }
        }

        return $warnings;
    }

    public function prepare(SchedulingEvent $anchor, ?string $fingerprint): array
    {
        abort_unless($anchor->studio_id, 422, 'Link this event to its studio before emailing review links.');
        Studio::whereKey($anchor->studio_id)->lockForUpdate()->firstOrFail();
        $group = $this->page($anchor);
        if ($group['blockers']) {
            throw ValidationException::withMessages(['email' => $group['blockers']]);
        }
        abort_if($fingerprint && ! hash_equals($group['fingerprint'], $fingerprint), 409, 'The ready event list changed. Reload and review the current email before sending.');

        foreach ($group['events'] as $event) {
            ConcertTrackerTask::firstOrCreate(['scope_type' => 'event', 'scope_id' => $event->id, 'task_key' => 'approval_link_email'], ['status' => 'not_started']);
        }

        return $group;
    }

    public function listing(Collection $events): string
    {
        return "## Events ready for review and release\n\n".$events->map(fn ($event): string => '- **'.$this->escape($event->name).'** · '.$event->event_date?->format('l j F Y')
            .' · [Review and release concert video]('.route('customer.concert-review.show', $event).')')->implode("\n");
    }

    public function includeListing(string $body, Collection $events): string
    {
        // The ready list is mandatory, including when the administrator edits the message.
        if (str_contains($body, $this->listing($events))) {
            return $body;
        }

        return rtrim($body)."\n\n".$this->listing($events);
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', '[', ']', '*', '_', '`', "\r", "\n"], ['\\\\', '\\[', '\\]', '\\*', '\\_', '\\`', ' ', ' '], $value);
    }

    public function deliveryCurrent(ConcertTrackerEmailDelivery $delivery): bool
    {
        if (isset($delivery->workflow_context['code_groups']) && ! app(ConcertApprovalCodes::class)->current($delivery->workflow_context['code_groups'])) {
            return false;
        }
        foreach ($delivery->workflow_context['events'] ?? [] as $snapshot) {
            $event = SchedulingEvent::with('concertBookingItem.booking')->find($snapshot['event_id']);
            if (! $event || $event->studio_id !== $delivery->event->studio_id || $event->cancelled_at || $event->concertBookingItem?->cancelled_at
                || $this->context->hash($event) !== $snapshot['context_hash']) {
                return false;
            }
            $review = $this->reviews->page($event);
            if (! $review['uploads']['ready'] || $review['released'] || (int) $review['review']->revision !== $snapshot['revision']
                || $review['uploads']['batch']?->uuid !== $snapshot['batch_uuid']) {
                return false;
            }
            if ($this->history($event)->where('id', '!=', $delivery->id)->where('status', 'sent')->exists()) {
                return false;
            }
        }

        return ! empty($delivery->workflow_context['events']);
    }

    public function sent(ConcertTrackerEmailDelivery $delivery): void
    {
        foreach ($delivery->workflow_context['event_ids'] as $eventId) {
            $task = ConcertTrackerTask::firstOrCreate(['scope_type' => 'event', 'scope_id' => $eventId, 'task_key' => 'approval_link_email'], ['status' => 'not_started']);
            $before = $task->only(['status', 'status_override', 'assignee_user_id', 'completed_by_user_id', 'completed_at']);
            $task->update(['status' => 'complete', 'status_override' => null, 'completed_by_user_id' => $delivery->created_by_user_id, 'completed_at' => $delivery->sent_at]);
            DB::table('concert_tracker_task_changes')->insert(['concert_tracker_task_id' => $task->id,
                'user_id' => $delivery->created_by_user_id, 'action' => 'email_sent',
                'before' => json_encode($before, JSON_THROW_ON_ERROR),
                'after' => json_encode($task->only(array_keys($before)), JSON_THROW_ON_ERROR), 'created_at' => now()]);
        }
    }
}
