<?php

namespace App\Http\Controllers;

use App\Models\Device;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeviceSelectionController extends Controller
{
    public function __invoke(Request $request, Device $device): RedirectResponse
    {
        session(['selected_device_id' => $device->id]);

        return back();
    }
}
