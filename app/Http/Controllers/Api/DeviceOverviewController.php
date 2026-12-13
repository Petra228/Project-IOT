<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\AlertEvaluator;
use App\Services\PreferenceResolver;
use App\Services\SensorDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceOverviewController extends Controller
{
    public function __invoke(
        Request $request,
        Device $device,
        SensorDataService $sensorDataService,
        AlertEvaluator $alertEvaluator,
        PreferenceResolver $preferenceResolver
    ): JsonResponse {
        $prefs = $preferenceResolver->resolve($request->user());
        $range = (string) $request->query('range', 'live');
        $overview = $sensorDataService->getOverview(
            $device,
            $range,
            $prefs,
            $request->boolean('calibration')
        );

        $alertEvaluator->evaluateDevice($device->refresh());

        return response()->json($overview, 200);
    }
}
