<?php

namespace App\Features\Tracking\Services;

use App\Features\Customers\Models\CustomerCompetitionRegistration;
use App\Features\Customers\Models\GuestGalleryRegistration;
use App\Features\Customers\Services\CustomerCommunicationPreferences;
use App\Features\Customers\Services\GuestGalleryCatalogue;
use App\Features\Programmes\Models\Programme;
use App\Features\Publicity\Services\PublicityEventAccess;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Jobs\SendCompetitionMediaDelivery;
use App\Features\Tracking\Models\CompetitionMediaDelivery;
use App\Features\Tracking\Support\CompetitionTrackerStatus;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class CompetitionMediaCommunications
{
    public function readiness(SchedulingEvent $event): array
    {
        abort_unless($event->event_type->value === 'competition' && ! $event->cancelled_at, 404);
        $programme = Programme::with('latestRevision')->where('scheduling_event_id', $event->id)->first();
        $media = app(CompetitionTrackerMedia::class)->forEvent($event, $programme);
        $end = $event->shifts()->whereNull('estimated_finish_at')->exists() ? null : $event->shifts()->max('estimated_finish_at');
        $lastDay = $event->shifts()->max('shift_date') ?? $event->event_date?->toDateString();
        $ended = $end ? now()->gte(Carbon::parse($end)) : ($lastDay && now()->gt(Carbon::parse($lastDay)->endOfDay()));
        $blockers = [];
        if (! $ended) {
            $blockers[] = 'Wait until the competition has concluded.';
        }
        if (! $programme?->latestRevision?->confirmed_at || $programme->latestRevision->version !== $programme->draft_version) {
            $blockers[] = 'Confirm the current programme.';
        }
        foreach (['photos' => 'Photos', 'videos' => 'Videos'] as $key => $label) {
            if (! in_array($media[$key]['key'], ['complete', 'not_required'], true)) {
                $blockers[] = $label.': '.$media[$key]['detail'];
            }
        }
        if (in_array($media['photos']['key'], ['complete', 'not_required'], true)
            && $media['videos']['key'] === 'not_required'
            && ! app(GuestGalleryCatalogue::class)->competitionIsReleased($event)) {
            $blockers[] = 'No customer media is available to order yet.';
        }
        if (! app(PublicityEventAccess::class)->link($event)) {
            $blockers[] = 'Configure the event gallery access code before sharing its link.';
        }

        return ['ready' => ! $blockers, 'blockers' => $blockers, 'sharing_link' => app(PublicityEventAccess::class)->link($event)];
    }

    public function recipients(SchedulingEvent $event): Collection
    {
        $entries = collect();
        $accounts = CustomerCompetitionRegistration::where('scheduling_event_id', $event->id)->whereNotNull('access_verified_at')->with('user')->get();
        foreach ($accounts as $registration) {
            if ($registration->user?->canAccessCustomer()) {
                $entries->push($this->recipient('account', $registration->user->email, $registration->user));
            }
        }
        foreach (GuestGalleryRegistration::where('scheduling_event_id', $event->id)->whereNull('unsubscribed_at')->whereNotNull('consent_at')->get() as $registration) {
            $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower($registration->email)])->first();
            $entries->push($this->recipient($user?->canAccessCustomer() ? 'account' : 'guest', $registration->email, $user?->canAccessCustomer() ? $user : null, $registration->uuid));
        }
        $email = $event->competitionContact?->organiser_email ?: $event->organiser_email;
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $entries->push($this->recipient('organiser', $email));
        }

        return $entries->unique(fn ($entry) => $entry['audience'].':'.$entry['email_hash'])->values();
    }

    private function recipient(string $audience, string $email, ?User $user = null, ?string $registration = null): array
    {
        $email = mb_strtolower(trim($email));

        return ['audience' => $audience, 'email' => $email, 'email_hash' => hash('sha256', $email), 'user_id' => $user?->id, 'registration' => $registration,
            'send_email' => $audience !== 'account' || ($user && CustomerCommunicationPreferences::enabled($user, 'media_ready_email'))];
    }

    public function status(SchedulingEvent $event): array
    {
        $deliveries = CompetitionMediaDelivery::where('scheduling_event_id', $event->id)->get();
        $complete = $deliveries->isNotEmpty() && $deliveries->every(fn ($delivery) => in_array($delivery->status, ['sent', 'skipped'], true));
        $failed = $deliveries->contains('status', 'failed');

        return CompetitionTrackerStatus::make($complete ? 'complete' : ($failed ? 'failed' : ($deliveries->isNotEmpty() ? 'in_progress' : 'waiting')),
            $complete ? 'Sent' : ($failed ? 'Delivery needs attention' : ($deliveries->isNotEmpty() ? 'Sending' : 'Review & send')),
            $complete ? 'Final media-ready messages completed for the saved recipient group. Unsubscribed recipients are shown as skipped.' : 'Review the guest, account and organiser versions. Send once the event has concluded and all required media is available.',
            route('admin.competition-media-communications.show', $event), $failed) + ['completedAt' => $complete ? $deliveries->max('sent_at') ?? $deliveries->max('updated_at') : null];
    }

    public function page(SchedulingEvent $event): array
    {
        $deliveries = CompetitionMediaDelivery::where('scheduling_event_id', $event->id)->latest()->get();
        $recipients = $deliveries->isEmpty() ? $this->recipients($event) : $deliveries->map(fn ($delivery) => $delivery->metadata);

        return ['event' => $event, 'readiness' => $this->readiness($event), 'recipients' => $recipients,
            'deliveries' => $deliveries, 'join' => app(PublicityEventAccess::class)->link($event)];
    }

    public function content(SchedulingEvent $event, string $audience, ?CompetitionMediaDelivery $delivery = null): array
    {
        $join = $delivery?->metadata['join'] ?? app(PublicityEventAccess::class)->link($event) ?? route('guest-galleries.index');
        $organiser = ['join' => $join, 'qr' => $delivery ? URL::temporarySignedRoute('competition-organiser.qr', $delivery->expires_at, [$delivery]) : '#',
            'top_pics' => $delivery ? URL::temporarySignedRoute('competition-organiser.top-pics', $delivery->expires_at, [$delivery]) : '#',
            'spiel' => $delivery?->metadata['spiel'] ?? $event->name.' photos and videos are ready! View your routines, choose your favourite photos or a competition package, and download your purchased media. Visit '.$join.' to create a DancePro account, add the event to My Events or browse as a guest.'];
        $open = $audience === 'account' ? route('customer.media.index', ['tab' => 'events']) : $join;
        $unsubscribe = ($delivery?->metadata['registration'] ?? null) ? URL::temporarySignedRoute('guest-galleries.notifications.unsubscribe', $delivery->expires_at, ['registration' => $delivery->metadata['registration']]) : null;

        return app(CompetitionEmailContent::class)->data($event, $audience, false, $open, $unsubscribe, $organiser);
    }

    public function send(SchedulingEvent $event, User $actor, string $spiel, string $digest): int
    {
        return DB::transaction(function () use ($event, $actor, $spiel, $digest): int {
            $event = SchedulingEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->readiness($event)['ready'], 409, 'The event or its media is not ready. Refresh the preview.');
            $existing = CompetitionMediaDelivery::where('scheduling_event_id', $event->id)->get();
            $recipients = $existing->isEmpty() ? $this->recipients($event) : collect();
            abort_unless(hash_equals($this->digest($event), $digest), 409, 'The recipient list or readiness changed. Refresh the preview before sending.');
            abort_if($existing->isEmpty() && $recipients->isEmpty(), 409, 'No recipients are available.');
            $count = 0;
            foreach ($recipients as $recipient) {
                $metadata = $recipient + ['join' => app(PublicityEventAccess::class)->link($event), 'spiel' => $spiel];
                $existing->push(CompetitionMediaDelivery::create(collect($recipient)->except(['registration', 'send_email'])->all() + [
                    'scheduling_event_id' => $event->id, 'sent_by_user_id' => $actor->id, 'subject' => app(CompetitionEmailContent::class)->subject($event, false),
                    'metadata' => $metadata, 'expires_at' => now()->addMonths(3)]));
            }
            foreach ($existing as $delivery) {
                if (in_array($delivery->status, ['sent', 'skipped', 'sending'], true)) {
                    continue;
                }
                if ($delivery->status === 'queued' && ! $delivery->wasRecentlyCreated) {
                    continue;
                }
                $delivery->update(['status' => 'queued', 'failed_at' => null, 'error' => null,
                    'metadata' => array_replace($delivery->metadata, ['join' => app(PublicityEventAccess::class)->link($event), 'spiel' => $spiel])]);
                if (app(ConcertEmailRehearsal::class)->capturesLocally()) {
                    DB::afterCommit(fn () => SendCompetitionMediaDelivery::dispatchSync($delivery->id));
                } else {
                    SendCompetitionMediaDelivery::dispatch($delivery->id)->afterCommit();
                }
                $count++;
            }

            return $count;
        });
    }

    public function digest(SchedulingEvent $event): string
    {
        $existing = CompetitionMediaDelivery::where('scheduling_event_id', $event->id)->orderBy('id')->get(['uuid', 'audience', 'email_hash', 'status']);

        return hash('sha256', json_encode([$this->readiness($event), $existing->isEmpty() ? $this->recipients($event)->all() : $existing->toArray()]));
    }
}
