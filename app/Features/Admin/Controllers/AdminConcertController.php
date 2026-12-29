<?php

namespace App\Features\Admin\Controllers;

use App\Features\Admin\Requests\ConcertVideoListRequest;
use App\Features\Admin\Requests\SaveConcertRequest;
use App\Features\Admin\Requests\UpdateConcertVideoRequest;
use App\Features\Admin\Services\ConcertVideos;
use App\Features\Bookings\Actions\PrepareBookingConcert;
use App\Features\Bookings\Models\ConcertBookingItem;
use App\Features\Concerts\Actions\SaveConcert;
use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Services\ConcertStoredFiles;
use App\Features\Media\Models\MediaAsset;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminConcertController extends Controller
{
    public function index(ConcertVideoListRequest $request, ConcertVideos $videos): View
    {
        return view('admin.concerts.index', $videos->listing($request->validated()));
    }

    public function history(ConcertVideoListRequest $request, ConcertVideos $videos): View
    {
        return view('admin.concerts.history', $videos->history($request->validated()));
    }

    public function prepare(Request $request, ConcertBookingItem $concertBookingItem, PrepareBookingConcert $prepare): RedirectResponse
    {
        Gate::authorize('manageConcerts');
        $prepare->repair($concertBookingItem, $request->user());

        return back()->with('status', 'The event is linked to its concert record.');
    }

    public function edit(Concert $concert, ConcertVideos $videos): View|RedirectResponse
    {
        Gate::authorize('manageConcerts');
        $item = $concert->bookingItem;
        if ($item?->schedulingEvent) {
            if ($concert->isDressRehearsal() || ! $item->booking?->wants_concert_videography) {
                return redirect()->route('admin.concert-photo-gallery.show', $item->schedulingEvent);
            }

            return view('admin.concerts.videos', $videos->detail($concert));
        }

        return view('admin.concerts.edit', $videos->legacyEditor($concert));
    }

    public function update(SaveConcertRequest $request, Concert $concert, SaveConcert $saveConcert): RedirectResponse
    {
        $saveConcert->execute($request->validated(), $request->user(), $concert);

        return back()->with('status', 'Concert updated.');
    }

    public function availability(UpdateConcertVideoRequest $request, Concert $concert, ConcertVideos $videos): RedirectResponse
    {
        $videos->availability($concert, $request->validated(), $request->user());

        return back()->with('status', 'Availability updated.');
    }

    public function video(UpdateConcertVideoRequest $request, Concert $concert, MediaAsset $asset, ConcertVideos $videos): RedirectResponse
    {
        $videos->update($concert, $asset, $request->validated(), $request->user());

        return back()->with('status', 'Video updated.');
    }

    public function playlist(Concert $concert, ConcertVideos $videos): View
    {
        Gate::authorize('manageConcerts');

        return view('admin.concerts.playlist', $videos->playlist($concert));
    }

    public function preview(Request $request, Concert $concert, MediaAsset $asset, ConcertVideos $videos, ConcertStoredFiles $files): BinaryFileResponse|RedirectResponse|JsonResponse
    {
        Gate::authorize('manageConcerts');
        $videos->checkVideo($videos->detail($concert), $asset);
        $files->assertStudioFileAvailable($asset);

        if ($request->wantsJson()) {
            return ApiResponse::success('Concert preview ready.', $files->playback($asset, route('admin.concerts.preview', [$concert, $asset])))
                ->header('Cache-Control', 'private, no-store');
        }

        return $files->response($asset);
    }
}
