<?php

namespace App\Features\Tracking\Controllers;

use App\Features\Tracking\Models\CompetitionMediaDelivery;
use App\Features\Tracking\Services\CompetitionOrganiserMedia;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompetitionOrganiserMediaController extends Controller
{
    public function album(CompetitionMediaDelivery $delivery, CompetitionOrganiserMedia $media): Response
    {
        return response()->view('public.competition-top-pics', $media->album($delivery))->header('Cache-Control', 'private, no-store');
    }

    public function qr(CompetitionMediaDelivery $delivery, CompetitionOrganiserMedia $media): Response
    {
        return $media->qr($delivery);
    }

    public function photo(CompetitionMediaDelivery $delivery, string $photo, CompetitionOrganiserMedia $media): StreamedResponse
    {
        return $media->photo($delivery, $photo, false);
    }

    public function download(CompetitionMediaDelivery $delivery, string $photo, CompetitionOrganiserMedia $media): StreamedResponse
    {
        return $media->photo($delivery, $photo, true);
    }

    public function archive(CompetitionMediaDelivery $delivery, CompetitionOrganiserMedia $media): BinaryFileResponse
    {
        return $media->archive($delivery);
    }
}
