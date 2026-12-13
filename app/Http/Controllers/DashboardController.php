<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Services\PreferenceResolver;
use App\Services\SensorDataService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        SensorDataService $sensorDataService,
        PreferenceResolver $preferenceResolver
    ): View {
        $prefs = $preferenceResolver->resolve($request->user());
        $devices = Device::query()->orderBy('name')->get();
        $selectedId = session('selected_device_id');
        $activeDevice = $devices->firstWhere('id', $selectedId) ?? $devices->first();

        if ($activeDevice !== null && $selectedId !== $activeDevice->id) {
            session(['selected_device_id' => $activeDevice->id]);
        }

        $range = (string) $request->query('range', 'live');
        if (! in_array($range, ['live', '1d', '3d', '7d', '30d'], true)) {
            $range = 'live';
        }

        $overview = $activeDevice !== null
            ? $sensorDataService->getOverview($activeDevice, $range, $prefs)
            : null;

        return view('dashboard', [
            'activeDevice' => $activeDevice,
            'overview' => $overview,
            'range' => $range,
            'prefs' => $prefs,
        ]);
    }
}
