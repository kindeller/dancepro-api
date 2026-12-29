<?php

namespace App\Features\Tracking\Services;

use App\Features\Concerts\Services\ConcertDirectorReviews;
use App\Features\Concerts\Support\ConcertAccessDeadline;
use App\Features\Customers\Services\StudioHubLoginCodes;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\Studio;
use App\Features\Tracking\Jobs\SendConcertFamilyHandover;
use App\Features\Tracking\Models\ConcertTrackerEmailDelivery;
use App\Features\Tracking\Models\ConcertTrackerEmailTemplate;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ConcertFamilyHandoverEmails
{
    public function queueForEvent(SchedulingEvent $event, User $actor): void
    {
        DB::transaction(function () use ($event, $actor): void {
            Studio::whereKey($event->studio_id)->lockForUpdate()->firstOrFail();
            $approvals = app(ConcertApprovalEmails::class)->history($event)->where('status', 'sent')->get();
            $template = ConcertTrackerEmailTemplate::where('task_key', 'family_handover_email')->where('is_active', true)->first();
            if (! $template) {
                return;
            }
            foreach ($approvals as $approval) {
                $handover = ConcertTrackerEmailDelivery::where('initial_approval_delivery_id', $approval->id)->first();
                if ($handover?->status === 'sent') {
                    continue;
                }
                $content = $this->content($approval);
                if (! $content || ($handover && in_array($handover->status, ['queued', 'scheduled', 'failed'], true))) {
                    continue;
                }
                $task = ConcertTrackerTask::firstOrCreate(['scope_type' => 'event', 'scope_id' => $approval->scheduling_event_id,
                    'task_key' => 'family_handover_email'], ['status' => 'not_started']);
                $tokens = $content['tokens'];
                $render = fn (string $text): string => preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn ($match) => $tokens[$match[1]] ?? $match[0], $text);
                $body = $render($template->body);
                if (! str_contains($template->body, '{{ concert_details }}') && ! str_contains($template->body, '{{concert_details}}')) {
                    $body .= "\n\n**Concerts, access codes and deadlines**\n\n".$tokens['concert_details'];
                }
                $values = ['scheduling_event_id' => $approval->scheduling_event_id, 'concert_tracker_task_id' => $task->id,
                    'concert_tracker_email_template_id' => $template->id, 'initial_approval_delivery_id' => $approval->id,
                    'created_by_user_id' => $actor->id, 'recipient_email' => $approval->recipient_email,
                    'recipient_name' => $approval->recipient_name, 'subject' => $render($template->subject), 'body' => $body,
                    'workflow_context' => ['fingerprint' => $content['fingerprint'], 'event_ids' => $content['event_ids']],
                    'status' => 'queued', 'queued_at' => now(), 'cancelled_at' => null, 'cancellation_reason' => null,
                    'invalidated_at' => null, 'failure_message' => null, 'failed_at' => null,
                    'is_simulated' => app(ConcertEmailRehearsal::class)->simulated()];
                if ($handover) {
                    $handover->update($values);
                } else {
                    $handover = ConcertTrackerEmailDelivery::create($values);
                }
                SendConcertFamilyHandover::dispatch($handover->id)->afterCommit();
            }
        });
    }

    public function deliveryCurrent(ConcertTrackerEmailDelivery $delivery): bool
    {
        $approval = ConcertTrackerEmailDelivery::find($delivery->initial_approval_delivery_id);
        $content = $approval ? $this->content($approval) : null;

        return $content && hash_equals($content['fingerprint'], $delivery->workflow_context['fingerprint'] ?? '');
    }

    private function content(ConcertTrackerEmailDelivery $approval): ?array
    {
        if ($approval->status !== 'sent' || $approval->task->task_key !== 'approval_link_email' || ! $approval->event) {
            return null;
        }
        $ids = $approval->workflow_context['event_ids'] ?? [$approval->scheduling_event_id];
        if (! is_array($ids) || ! $ids || count(array_unique($ids)) !== count($ids)) {
            return null;
        }
        $events = SchedulingEvent::with('concertBookingItem.concert.codeGroup', 'studio')->whereIn('id', $ids)->get()->keyBy('id');
        if ($events->count() !== count($ids)) {
            return null;
        }
        $details = [];
        $snapshot = [];
        $codes = app(StudioHubLoginCodes::class);
        foreach ($ids as $id) {
            $event = $events->get($id);
            $concert = $event->concertBookingItem?->concert;
            if ($event->studio_id !== $approval->event->studio_id || $event->cancelled_at || $event->concertBookingItem?->cancelled_at
                || ! $concert || ! $concert->isPubliclyAvailable() || ! app(ConcertDirectorReviews::class)->page($event)['released']) {
                return null;
            }
            $code = $codes->video($concert, $event->studio)['value'] ?? null;
            $streamEnd = $concert->codeGroup?->postedStreamEndsAt();
            $downloadEnd = $concert->codeGroup?->postedDownloadEndsAt();
            if ($concert->available_until) {
                $streamEnd = $streamEnd?->min($concert->available_until) ?? $concert->available_until;
                $downloadEnd = $downloadEnd?->min($concert->available_until) ?? $concert->available_until;
            }
            if (ConcertAccessDeadline::effective($downloadEnd)?->isPast()) {
                return null;
            }
            $date = fn ($end): string => $end ? $end->copy()->timezone(config('app.timezone'))->format('j F Y') : 'Check the concert page for current availability; no end date has been set.';
            $details[] = '**'.$this->escape($concert->eventName()).'** - '.$event->event_date->format('j F Y')."\n"
                .'Concert year: '.$concert->event_date->year."\n"
                .'Video access code: '.($code ? '**'.$this->escape($code).'**' : 'Your studio will provide this separately.')."\n"
                .'Streaming ends: '.$date($streamEnd)."\n"
                .'Downloads end: '.$date($downloadEnd)."\n"
                .'[Open concert]('.route('concerts.show', $concert).')';
            $review = app(ConcertDirectorReviews::class)->page($event)['review'];
            $snapshot[] = [$event->id, $concert->id, $concert->eventName(), $event->event_date->toDateString(),
                $review->released_batch_id, $review->revision, $concert->concert_code_group_id, $concert->codeGroup?->version,
                hash('sha256', $code ?? ''), $streamEnd?->toIso8601String(), $downloadEnd?->toIso8601String()];
        }
        $studio = $approval->event->studio;
        $familySharing = $studio->family_sharing_enabled
            ? 'Use **Share with family** on the concert stream/download page to invite up to **three family members per concert** by email and choose which videos they can access. They open their private invitation and verify their email; do not share your account password. Invitations must be accepted within **14 days**. Accepted invitations last **30 days**, or until the applicable concert deadline if earlier. '.($studio->family_downloads_enabled ? 'Each invited recipient can request up to **three downloads per selected video**; renewing an invitation does not reset this allowance.' : 'These invitations allow streaming only; downloads through family invitations are disabled for this studio.')
            : 'Online family invitations are not enabled for this studio. You can watch your downloaded copies privately with your family; keep your account password and access codes private.';
        $photoCode = $codes->photo($studio)['value'] ?? null;
        $concertDetails = implode("\n\n", $details);
        if ($photoCode) {
            $concertDetails = 'Studio gallery access code (for adding your studio in My Profile): **'.$this->escape($photoCode)."**\n\n".$concertDetails;
        }

        return ['event_ids' => $ids, 'fingerprint' => hash('sha256', json_encode([$snapshot, $studio->family_sharing_enabled, $studio->family_downloads_enabled, hash('sha256', $photoCode ?? '')], JSON_THROW_ON_ERROR)),
            'tokens' => ['studio_name' => $this->escape($studio->name), 'contact_name' => $this->escape($approval->recipient_name ?: 'there'),
                'released_event_count' => (string) count($ids), 'concert_details' => $concertDetails,
                'media_url' => route('customer.media.index'), 'family_sharing' => $familySharing]];
    }

    private function escape(string $text): string
    {
        return preg_replace('/([\\\\`*_{}\[\]()<>#!|])/', '\\\\$1', $text);
    }
}
