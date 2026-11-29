<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\PreferenceResolver;
use App\Services\SensorDataService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class DeviceHistoryController extends Controller
{
    public function __invoke(
        Request $request,
        Device $device,
        SensorDataService $sensorDataService,
        PreferenceResolver $preferenceResolver
    ): JsonResponse {
        $prefs = $preferenceResolver->resolve($request->user());
        [$fromLocal, $toLocal] = self::resolveDateWindow(
            $request->query('from'),
            $request->query('to'),
            $prefs['timezone']
        );
        $metrics = self::resolveMetrics($request->query('metrics'));
        $page = max(1, (int) $request->query('page', 1));

        return response()->json(
            $sensorDataService->getHistory($device, $fromLocal, $toLocal, $metrics, $page, $prefs),
            200
        );
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function resolveDateWindow(mixed $fromInput, mixed $toInput, string $timezone): array
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $defaultDays = (int) config('aeromonitor.history_default_days', 7);

        $defaultTo = $today;
        $defaultFrom = $today->subDays(max(0, $defaultDays - 1));

        if (! is_string($fromInput) || ! is_string($toInput) || $fromInput === '' || $toInput === '') {
            return [$defaultFrom, $defaultTo];
        }

        try {
            $from = CarbonImmutable::createFromFormat('Y-m-d', $fromInput, $timezone);
            $to = CarbonImmutable::createFromFormat('Y-m-d', $toInput, $timezone);

            if ($from === false || $to === false) {
                return [$defaultFrom, $defaultTo];
            }

            $from = $from->startOfDay();
            $to = $to->startOfDay();

            if ($from->greaterThan($to)) {
                return [$defaultFrom, $defaultTo];
            }

            if ($to->greaterThan($today)) {
                $to = $today;
            }
            if ($from->greaterThan($today)) {
                return [$defaultFrom, $defaultTo];
            }

            return [$from, $to];
        } catch (Throwable) {
            return [$defaultFrom, $defaultTo];
        }
    }

    /**
     * @return list<string>
     */
    public static function resolveMetrics(mixed $metricsInput): array
    {
        $allowed = ['temperature', 'humidity', 'gas_index'];

        if (is_string($metricsInput)) {
            $metricsInput = array_filter(explode(',', $metricsInput));
        }

        if (! is_array($metricsInput) || $metricsInput === []) {
            return $allowed;
        }

        $filtered = array_values(array_intersect($allowed, array_map('strval', $metricsInput)));

        return $filtered !== [] ? $filtered : $allowed;
    }
}
