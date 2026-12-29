<?php

namespace App\Features\Programmes\Controllers;

use App\Features\Programmes\Actions\ReceiveLocalPairedVideo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LocalPairedVideoController
{
    public function __invoke(Request $request, ReceiveLocalPairedVideo $receive): Response
    {
        $receive->execute($request->query(), $request->getContent(true));

        return response()->noContent();
    }
}
