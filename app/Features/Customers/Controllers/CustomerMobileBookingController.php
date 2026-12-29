<?php

namespace App\Features\Customers\Controllers;

use App\Features\Bookings\Actions\ConfirmBookingFamilies;
use App\Features\Bookings\Actions\CreateConcertBooking;
use App\Features\Bookings\Models\ConcertBooking;
use App\Features\Bookings\Requests\ConfirmBookingFamiliesRequest;
use App\Features\Bookings\Services\BookingSubmissionAcknowledgements;
use App\Features\Bookings\Services\StudioBookingDrafts;
use App\Features\Customers\Requests\CustomerMobilePageRequest;
use App\Features\Customers\Requests\SaveMobileStudioBookingDraftRequest;
use App\Features\Customers\Requests\StoreMobileStudioBookingRequest;
use App\Features\Customers\Services\CustomerMobileBookings;
use App\Features\Studios\Models\Studio;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;

class CustomerMobileBookingController extends Controller
{
    public function index(CustomerMobilePageRequest $request, Studio $studio, CustomerMobileBookings $bookings)
    {
        return ApiResponse::success('Studio bookings returned.', $bookings->page($request->user(), $studio));
    }

    public function show(CustomerMobilePageRequest $request, Studio $studio, ConcertBooking $concertBooking, CustomerMobileBookings $bookings)
    {
        return ApiResponse::success('Booking returned.', $bookings->show($request->user(), $studio, $concertBooking));
    }

    public function draft(SaveMobileStudioBookingDraftRequest $request, Studio $studio, StudioBookingDrafts $drafts, CustomerMobileBookings $bookings)
    {
        $drafts->save($request->user(), $studio, $request->validated());

        return ApiResponse::success('Draft saved. Booking has not been submitted.', $bookings->page($request->user(), $studio));
    }

    public function store(StoreMobileStudioBookingRequest $request, Studio $studio, CreateConcertBooking $create, BookingSubmissionAcknowledgements $acknowledgements, StudioBookingDrafts $drafts, CustomerMobileBookings $bookings)
    {
        $booking = $create->execute($request->validated(), $request->bookingStudio());
        $drafts->submitted($studio, $request->validated());
        $acknowledgements->send($booking, $request->user());

        return ApiResponse::success('Booking submitted.', $bookings->show($request->user(), $studio, $booking), 201);
    }

    public function families(ConfirmBookingFamiliesRequest $request, Studio $studio, ConcertBooking $concertBooking, ConfirmBookingFamilies $confirm)
    {
        $confirm->execute($concertBooking, (int) $request->validated('final_family_count'), $request->user());

        return ApiResponse::success('Final family numbers confirmed.');
    }
}
