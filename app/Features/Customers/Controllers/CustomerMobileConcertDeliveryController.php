<?php

namespace App\Features\Customers\Controllers;

use App\Features\Concerts\Controllers\PublicConcertController;
use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Services\ConcertProgrammes;
use App\Features\Customers\Services\CustomerConcertAccess;
use App\Features\Media\Models\MediaAsset;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class CustomerMobileConcertDeliveryController extends Controller
{
    public function playback(Request $request, Concert $concert, MediaAsset $asset, CustomerConcertAccess $access, PublicConcertController $delivery)
    {
        abort_unless($access->allowsStreaming($request->user(), $concert), 403);

        return app()->call([$delivery, 'playback'], ['request' => $request, 'concert' => $concert, 'asset' => $asset]);
    }

    public function download(Request $request, Concert $concert, MediaAsset $asset, CustomerConcertAccess $access, PublicConcertController $delivery)
    {
        abort_unless($access->allows($request->user(), $concert), 403);

        return app()->call([$delivery, 'download'], ['request' => $request, 'concert' => $concert, 'asset' => $asset]);
    }

    public function programme(Request $request, Concert $concert, CustomerConcertAccess $access, ConcertProgrammes $programmes)
    {
        abort_unless($access->allows($request->user(), $concert), 403);
        $source = $programmes->source($concert);
        abort_unless($source, 404);

        return $programmes->response($source);
    }
}
