<?php

namespace App\Features\Customers\Controllers;

use App\Features\Concerts\Services\ConcertDirectorReviews;
use App\Features\Customers\Requests\CustomerMobilePageRequest;
use App\Features\Customers\Requests\MobileDirectorReviewRequest;
use App\Features\Customers\Services\CustomerMobileProfile;
use App\Features\Customers\Services\CustomerMobileStudioHub;
use App\Features\Customers\Services\StudioCommunicationHistory;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\StudioBilling\Models\StudioInvoice;
use App\Features\StudioBilling\Requests\ReportBankTransferRequest;
use App\Features\StudioBilling\Services\StudioBankTransfers;
use App\Features\Studios\Actions\CreateStudioBookingChange;
use App\Features\Studios\Actions\SaveStudioEventRequirements;
use App\Features\Studios\Models\Studio;
use App\Features\Studios\Requests\SaveStudioEventRequirementsRequest;
use App\Features\Studios\Requests\StoreStudioBookingChangeRequest;
use App\Features\Studios\Services\StudioMemberships;
use App\Features\Tracking\Requests\SendStudioConversationMessageRequest;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;

class CustomerMobileStudioController extends Controller
{
    public function profile(CustomerMobilePageRequest $request, CustomerMobileProfile $profile)
    {
        return ApiResponse::success('Profile returned.', $profile->page($request->user()));
    }

    public function search(CustomerMobilePageRequest $request, StudioMemberships $studios)
    {
        return ApiResponse::success('Studios returned.', ['studios' => $studios->search($request->validated('q', ''))]);
    }

    public function hub(CustomerMobilePageRequest $request, Studio $studio, CustomerMobileStudioHub $hub)
    {
        return ApiResponse::success('Studio Hub returned.', $hub->page($request->user(), $studio));
    }

    public function event(CustomerMobilePageRequest $request, Studio $studio, SchedulingEvent $schedulingEvent, CustomerMobileStudioHub $hub)
    {
        return ApiResponse::success('Event returned.', $hub->event($request->user(), $studio, $schedulingEvent));
    }

    public function message(SendStudioConversationMessageRequest $request, Studio $studio, StudioCommunicationHistory $history)
    {
        $message = $history->reply($request->user(), $studio, $request->validated());

        return ApiResponse::success('Message sent to DancePro.', ['uuid' => $message->uuid], 201);
    }

    public function requirements(SaveStudioEventRequirementsRequest $request, Studio $studio, SchedulingEvent $schedulingEvent, StudioCommunicationHistory $history, SaveStudioEventRequirements $save)
    {
        abort_unless($history->canView($request->user(), $studio) && $schedulingEvent->studio_id === $studio->id, 403);
        $save->execute($schedulingEvent, $request->user(), $request->validated('requirements', []), $request->validated('group', 'portrait'));

        return ApiResponse::success('Event requirements updated.');
    }

    public function change(StoreStudioBookingChangeRequest $request, Studio $studio, SchedulingEvent $schedulingEvent, StudioCommunicationHistory $history, CreateStudioBookingChange $create)
    {
        abort_unless($history->canView($request->user(), $studio) && $schedulingEvent->studio_id === $studio->id, 403);
        $create->execute($schedulingEvent, $request->user(), $request->validated());

        return ApiResponse::success('Change request sent to DancePro.', null, 201);
    }

    public function review(MobileDirectorReviewRequest $request, SchedulingEvent $schedulingEvent, CustomerMobileStudioHub $hub)
    {
        return ApiResponse::success('Concert review returned.', $hub->review($schedulingEvent));
    }

    public function feedback(MobileDirectorReviewRequest $request, SchedulingEvent $schedulingEvent, ConcertDirectorReviews $reviews)
    {
        $reviews->feedback($schedulingEvent, $request->user(), $request->validated());

        return ApiResponse::success('Corrections sent to DancePro.');
    }

    public function release(MobileDirectorReviewRequest $request, SchedulingEvent $schedulingEvent, ConcertDirectorReviews $reviews)
    {
        $reviews->release($schedulingEvent, $request->user(), $request->validated());

        return ApiResponse::success('Concert released and available in My Gallery.');
    }

    public function invoices(CustomerMobilePageRequest $request, Studio $studio, CustomerMobileStudioHub $hub)
    {
        return ApiResponse::success('Invoices returned.', $hub->invoices($request->user(), $studio));
    }

    public function invoice(CustomerMobilePageRequest $request, Studio $studio, StudioInvoice $studioInvoice, CustomerMobileStudioHub $hub)
    {
        return ApiResponse::success('Invoice returned.', $hub->invoice($request->user(), $studio, $studioInvoice));
    }

    public function transfer(ReportBankTransferRequest $request, Studio $studio, StudioInvoice $studioInvoice, StudioBankTransfers $transfers)
    {
        $transfers->report($studioInvoice, $request->user(), $request->validated());

        return ApiResponse::success('Transfer report updated. Payment must still be confirmed by DancePro.');
    }
}
