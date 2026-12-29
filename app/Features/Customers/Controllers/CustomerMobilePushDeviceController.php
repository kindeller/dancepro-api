<?php

namespace App\Features\Customers\Controllers;

use App\Features\Notifications\Actions\RegisterMobilePushDevice;
use App\Features\Notifications\Models\MobilePushDevice;
use App\Features\Notifications\Requests\RegisterMobilePushDeviceRequest;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\Request;

class CustomerMobilePushDeviceController extends Controller
{
    public function store(RegisterMobilePushDeviceRequest $request, RegisterMobilePushDevice $register)
    {
        $device = $register->execute($request->user(), $request->validated(), 'customer');

        return ApiResponse::success('Push device registered.', ['id' => $device->uuid, 'installation_id' => $device->installation_id,
            'platform' => $device->platform, 'environment' => $device->environment, 'registered_at' => $device->last_registered_at->toIso8601String()]);
    }

    public function destroy(Request $request, MobilePushDevice $device)
    {
        abort_unless($device->user_id === $request->user()->id && $device->audience === 'customer', 404);
        $device->delete();

        return ApiResponse::success('Push device removed.');
    }
}
