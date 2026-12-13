<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Services\TalkBackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeviceCommandController extends Controller
{
    public function restart(Request $request, Device $device, TalkBackService $talkBackService): RedirectResponse
    {
        if (! $device->isOnline()) {
            return redirect()->route('devices.index')->with('error', "{$device->name} is offline and cannot fetch TalkBack commands.");
        }

        $command = $talkBackService->queueCommand($device, 'RESTART', $request->user());

        if ($command->status === 'failed') {
            return redirect()->route('devices.index')->with('error', "Could not queue restart command for {$device->name}. Check TalkBack credentials.");
        }

        return redirect()->route('devices.index')->with('status', "Restart queued for {$device->name}.");
    }
}
