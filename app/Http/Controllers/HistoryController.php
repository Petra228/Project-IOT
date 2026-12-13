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
        $section = $request->query('section') === 'alerts' ? 'alerts' : 'readings';

        $history = $activeDevice !== null && $section === 'readings'
            ? $sensorDataService->getHistory($activeDevice, $fromLocal, $toLocal, $metrics, $page, $prefs)
            : null;
        $alertHistory = $activeDevice !== null && $section === 'alerts'
            ? $activeDevice->alerts()
                ->whereBetween('triggered_at', [$fromLocal->utc(), $toLocal->endOfDay()->utc()])
                ->latest('triggered_at')
                ->paginate(20)
                ->withQueryString()
            : null;

        return view('history.index', [
            'activeDevice' => $activeDevice,
            'from' => $fromLocal->format('Y-m-d'),
            'to' => $toLocal->format('Y-m-d'),
            'metrics' => $metrics,
            'history' => $history,
            'alertHistory' => $alertHistory,
            'section' => $section,
            'prefs' => $prefs,
        ]);
    }
}
