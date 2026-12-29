<?php

namespace App\Features\Tracking\Jobs;

use App\Features\Customers\Models\CustomerInboxNotification;
use App\Features\Customers\Models\GuestGalleryRegistration;
use App\Features\Customers\Services\CustomerCommunicationPreferences;
use App\Features\Tracking\Mail\CompetitionMediaReady;
use App\Features\Tracking\Models\CompetitionMediaDelivery;
use App\Features\Tracking\Services\CompetitionMediaCommunications;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendCompetitionMediaDelivery implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(CompetitionMediaCommunications $communications): void
    {
        $delivery = DB::transaction(function () {
            $delivery = CompetitionMediaDelivery::whereKey($this->deliveryId)->lockForUpdate()->first();
            if (! $delivery || $delivery->status !== 'queued') {
                return null;
            }
            $delivery->update(['status' => 'sending']);

            return $delivery;
        });
        if (! $delivery) {
            return;
        }
        try {
            $readiness = $communications->readiness($delivery->event);
            if (! $readiness['ready'] || ($delivery->metadata['join'] ?? null) !== $readiness['sharing_link']) {
                throw new \RuntimeException('Media readiness changed. Review this event before retrying.');
            }
            $user = $delivery->user_id ? User::find($delivery->user_id) : null;
            $send = (bool) ($delivery->metadata['send_email'] ?? true);
            if ($delivery->audience === 'account') {
                $send = $user && $user->canAccessCustomer() && strcasecmp(trim($user->email), $delivery->email) === 0 && CustomerCommunicationPreferences::enabled($user, 'media_ready_email');
            }
            if ($delivery->audience === 'guest' && ($registration = $delivery->metadata['registration'] ?? null)) {
                $guest = GuestGalleryRegistration::where('uuid', $registration)->first();
                $send = $guest && ! $guest->unsubscribed_at;
            }
            if ($send) {
                Mail::to($delivery->email)->send(new CompetitionMediaReady($delivery));
            }
            $notified = $delivery->audience === 'account' && $user?->canAccessCustomer();
            if ($notified) {
                CustomerInboxNotification::firstOrCreate(['source_key' => 'competition-media:'.$delivery->uuid], [
                    'user_id' => $user->id, 'subject' => $delivery->subject, 'body' => $delivery->event->name.' media is ready to view and order. Open My Events to browse the full competition; purchased media is in My Gallery.',
                    'action_url' => route('customer.media.index', ['tab' => 'events']), 'action_label' => 'Open My Events', 'email_status' => $send ? 'sent' : 'disabled', 'email_sent_at' => $send ? now() : null, 'occurred_at' => now()]);
            }
            $delivery->update(['status' => $send || $notified ? 'sent' : 'skipped', 'sent_at' => $send || $notified ? now() : null, 'failed_at' => null, 'error' => null]);
        } catch (\Throwable $exception) {
            $delivery->update(['status' => 'failed', 'failed_at' => now(), 'error' => 'Delivery did not complete. Check the queue log and review before retrying.']);
            throw $exception;
        }
    }

    public function failed(?\Throwable $exception): void
    {
        CompetitionMediaDelivery::whereKey($this->deliveryId)->whereIn('status', ['queued', 'sending'])->update(['status' => 'failed', 'failed_at' => now(), 'error' => 'Delivery did not complete. Check the queue log and review before retrying.']);
    }
}
