<?php

namespace App\Features\Tracking\Support;

use Illuminate\Support\Collection;

class CompetitionTrackerTaskCatalog
{
    public const PHASES = ['booking' => '1. Preparation', 'preparation' => '2. Crew', 'editing' => '3. Media availability', 'completion' => '4. Follow-ups & finance'];

    public function forPhase(string $phase): Collection
    {
        return collect([
            ['key' => 'event_details', 'phase' => 'booking', 'number' => '1.1', 'label' => 'Event details', 'description' => 'Event dates, venue, organiser, event code and required media roles. Uses the existing event record.'],
            ['key' => 'programme', 'phase' => 'booking', 'number' => '1.2', 'label' => 'Programme', 'description' => 'Programme received, prepared and confirmed. Later draft changes require confirmation again.'],
            ['key' => 'crew', 'phase' => 'preparation', 'number' => '2.1', 'label' => 'Crew ready', 'description' => 'Required quantities filled for every shift, times recorded, roster published and crew acknowledgements received.'],
            ['key' => 'photos', 'phase' => 'editing', 'number' => '3.1', 'label' => 'Photos', 'description' => 'Sections ready only when every required contribution is complete and verified, or explicitly waived. No second release tick.'],
            ['key' => 'videos', 'phase' => 'editing', 'number' => '3.2', 'label' => 'Videos', 'description' => 'Customer-available routines from completed verified batches or linked existing media. HOLDs and unmatched files remain separate. No manual release step.'],
            ['key' => 'follow_ups', 'phase' => 'completion', 'number' => '4.1', 'label' => 'Follow-ups', 'description' => 'Recorded media exceptions and open operational task follow-ups. Includes HOLDs, unmatched/failed files, batches ready to complete and programme reconciliation. Ordinary work waiting to upload is not an exception.'],
            ['key' => 'finance', 'phase' => 'completion', 'number' => '4.2', 'label' => 'Finance', 'description' => 'Live GST-inclusive photo, video and mixed sales, refunds and recorded costs. Estimates and missing costs are labelled. External expenses still need entering; this summary does not certify financial completion.'],
            ['key' => 'media_ready_email', 'phase' => 'completion', 'number' => '4.3', 'label' => 'Media-ready messages', 'description' => 'Review and send guest, account and organiser messages after the competition concludes and all required media is available.'],
        ])->map(fn (array $task): array => $task + ['numbered_label' => $task['number'].' '.$task['label'], 'scope' => 'event', 'instructions' => match ($task['key']) {
            'event_details' => ['Check the organiser, venue and event code.', 'Use Edit days and roles to confirm every competition date, shift and required role.'],
            'programme' => ['Upload or re-read the current programme PDF.', 'Check day dates, section numbers and routine entries against the PDF.', 'Approve the checked programme. Later draft changes require approval again.'],
            'crew' => ['Fill the required role quantities for every shift.', 'Record arrival, start and finish times and check crew availability.', 'Publish the roster, then check the waiting crew list until all current assignments are acknowledged.'],
            'photos' => ['Check each section and its required photographer roles.', 'Resolve missing or unverified contributions in Photo uploads.', 'Use audited exceptions only where work is intentionally waived. Sections become ready automatically.'],
            'videos' => ['Upload and verify competition videos through the uploader.', 'Match every file to its routine and complete verified batches.', 'Resolve HOLDs and unmatched files. Customer availability updates automatically.'],
            'follow_ups' => ['Open each recorded media issue and resolve it at its source.', 'Review open task follow-ups and their notes.', 'Mark administrative follow-ups resolved when finished. Media issues clear automatically when their source is corrected.'],
            'media_ready_email' => ['Check that the competition has concluded and all required media is ready.', 'Review the guest, account and organiser messages and event wording.', 'Send the saved recipient group, then check delivery status and retry failed messages if needed.'],
            'finance' => ['Review GST-inclusive event sales in Event revenue.', 'Check recorded crew costs and enter external expenses.', 'Use an optional follow-up for unresolved financial questions. These figures do not automatically certify financial completion.'],
        }])
            ->when($phase !== 'all', fn (Collection $tasks) => $tasks->where('phase', $phase))->values();
    }
}
