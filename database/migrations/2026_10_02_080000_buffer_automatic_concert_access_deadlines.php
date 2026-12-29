<?php

use App\Features\Concerts\Models\ConcertAccessGrant;
use App\Features\Concerts\Support\ConcertAccessDeadline;
use App\Features\Tracking\Models\ConcertTrackerEmailDelivery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Refresh only generated deadline lines in unsent emails; retain sent history.
        ConcertTrackerEmailDelivery::whereIn('status', ['queued', 'scheduled', 'failed'])
            ->whereNotNull('initial_approval_delivery_id')->chunkById(200, function ($deliveries): void {
                foreach ($deliveries as $delivery) {
                    $body = preg_replace('/((?:Streaming ends|Downloads end): \d{1,2} [A-Za-z]+ \d{4}), \d{1,2}:\d{2} [ap]m [^\r\n]+/', '$1', $delivery->body);
                    if ($body !== $delivery->body) {
                        $delivery->update(['body' => $body]);
                    }
                }
            });
        ConcertAccessGrant::whereIn('source', ['password', 'studio_hub'])
            ->whereIn('status', ['active', 'claimed'])->whereNull('revoked_at')->whereNotNull('expires_at')
            ->with('concert', 'codeGroup')->chunkById(200, function ($grants): void {
                foreach ($grants as $grant) {
                    $concert = $grant->concert;
                    if (! $concert || ($grant->concert_code_group_id && $grant->concert_code_group_id !== $concert->concert_code_group_id)) {
                        continue;
                    }
                    $groupEnd = $grant->codeGroup?->postedDownloadEndsAt();
                    $posted = $groupEnd;
                    if ($concert->available_until) {
                        $posted = $posted?->min($concert->available_until) ?? $concert->available_until;
                    }
                    // Preserve manual limits, revoked grants and historical periods outside the buffer.
                    $effective = ConcertAccessDeadline::effective($posted);
                    if (! $posted || (! $grant->expires_at->equalTo($posted) && ! ($groupEnd && $grant->expires_at->equalTo($groupEnd))) || ! $effective->isFuture()) {
                        continue;
                    }
                    $grant->update(['expires_at' => $effective, 'metadata' => [...($grant->metadata ?? []),
                        'deadline_buffer' => ['previous' => $grant->expires_at->toIso8601String(), 'effective' => $effective->startOfSecond()->toIso8601String()]]]);
                }
            });
    }

    public function down(): void
    {
        ConcertAccessGrant::whereNotNull('metadata->deadline_buffer')->chunkById(200, function ($grants): void {
            foreach ($grants as $grant) {
                $metadata = $grant->metadata;
                $buffer = $metadata['deadline_buffer'];
                if ($grant->expires_at?->equalTo(CarbonImmutable::parse($buffer['effective']))) {
                    unset($metadata['deadline_buffer']);
                    $grant->update(['expires_at' => CarbonImmutable::parse($buffer['previous']), 'metadata' => $metadata]);
                }
            }
        });
    }
};
