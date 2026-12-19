<?php

namespace App\Features\Media\Controllers;

use App\Features\Media\Actions\SaveConcertMediaOrder;
use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Requests\SaveConcertMediaOrderRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

class AdminConcertMediaOrderController extends Controller
{
    public function __invoke(SaveConcertMediaOrderRequest $request, MediaCollection $collection, SaveConcertMediaOrder $save): RedirectResponse
    {
        $save->execute($collection, $request->validated('mode'), $request->validated('assets', []));

        return redirect()->route('admin.concerts.edit', $collection->concert)
            ->withFragment('order-'.$collection->uuid)
            ->with('status', 'Video order saved.');
    }
}
