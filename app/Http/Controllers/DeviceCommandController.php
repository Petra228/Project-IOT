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
        if ($device->isPaused()) {
            return redirect()->route('devices.index')->with('error', "Resume {$device->name} before restarting.");
        }

        if (! $device->isOnline()) {
            return redirect()->route('devices.index')->with('error', "{$device->name} is offline and cannot fetch TalkBack commands.");
        }

        $command = $talkBackService->queueCommand($device, 'RESTART', $request->user());

        if ($command->status === 'failed') {
            return redirect()->route('devices.index')->with('error', "Could not queue restart command for {$device->name}. Check TalkBack credentials.");
        }

        return redirect()->route('devices.index')->with('status', "Restart queued for {$device->name}.");
    }

    public function pause(Request $request, Device $device, TalkBackService $talkBackService): RedirectResponse
    {
        if ($device->isPaused()) {
            return redirect()->route('devices.index')->with('status', "{$device->name} is already paused.");
        }

        if (! $device->isOnline()) {
            return redirect()->route('devices.index')->with('error', "{$device->name} is offline and cannot fetch TalkBack commands.");
        }

        $command = $talkBackService->queueCommand($device, 'PAUSE', $request->user());

        if ($command->status === 'failed') {
            return redirect()->route('devices.index')->with('error', "Could not queue pause command for {$device->name}. Check TalkBack credentials.");
        }

        $device->update([
            'is_paused' => true,
            'paused_at' => now(),
        ]);

        return redirect()->route('devices.index')->with('status', "Pause queued for {$device->name}.");
    }

    public function resume(Request $request, Device $device, TalkBackService $talkBackService): RedirectResponse
    {
        if (! $device->isPaused()) {
            return redirect()->route('devices.index')->with('status', "{$device->name} is already active.");
        }

        $command = $talkBackService->queueCommand($device, 'RESUME', $request->user());

        if ($command->status === 'failed') {
            return redirect()->route('devices.index')->with('error', "Could not queue resume command for {$device->name}. Check TalkBack credentials.");
        }

        $device->update([
            'is_paused' => false,
            'paused_at' => null,
        ]);

        return redirect()->route('devices.index')->with('status', "Resume queued for {$device->name}.");
    }
}
