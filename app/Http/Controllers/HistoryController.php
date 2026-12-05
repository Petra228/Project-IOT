<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\DeviceHistoryController;
use App\Models\Device;
use App\Services\PreferenceResolver;
use App\Services\SensorDataService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HistoryController extends Controller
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

        [$fromLocal, $toLocal] = DeviceHistoryController::resolveDateWindow(
            $request->query('from'),
            $request->query('to'),
            $prefs['timezone']
        );
        $metrics = DeviceHistoryController::resolveMetrics($request->query('metrics'));
        $page = max(1, (int) $request->query('page', 1));

        $history = $activeDevice !== null
            ? $sensorDataService->getHistory($activeDevice, $fromLocal, $toLocal, $metrics, $page, $prefs)
            : null;

        return view('history.index', [
            'activeDevice' => $activeDevice,
            'from' => $fromLocal->format('Y-m-d'),
            'to' => $toLocal->format('Y-m-d'),
            'metrics' => $metrics,
            'history' => $history,
            'prefs' => $prefs,
        ]);
    }
}
