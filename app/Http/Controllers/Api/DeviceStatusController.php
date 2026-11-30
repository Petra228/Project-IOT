<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\PreferenceResolver;
use App\Services\UnitConverter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceStatusController extends Controller
{
    public function __invoke(Request $request, PreferenceResolver $preferenceResolver): JsonResponse
    {
        $isAuthenticated = $request->user() !== null;
        $prefs = $preferenceResolver->resolve($request->user());

        $devices = Device::query()
            ->with(['latestReading', 'latestCommand'])
            ->orderBy('name')
            ->get();

        $onlineCount = 0;
        $pausedCount = 0;
        $offlineCount = 0;
        $needsCalibrationCount = 0;
        $messagesPerDay = 0;

        $items = $devices->map(function (Device $device) use (
            $isAuthenticated,
            $prefs,
            &$onlineCount,
            &$pausedCount,
            &$offlineCount,
            &$needsCalibrationCount,
            &$messagesPerDay
        ): array {
            $paused = $device->isPaused();
            $online = $device->isOnline();
            $calState = $device->calibrationState();

            if ($paused) {
                $pausedCount++;
            } elseif ($online) {
                $onlineCount++;
            } else {
                $offlineCount++;
            }

            if ($calState !== 'calibrated') {
                $needsCalibrationCount++;
            }

            $messagesPerDay += $device->dailyMessagesEstimate();

            $latest = $device->latestReading;
            $hasBaseline = $device->gas_baseline_mv !== null && $device->gas_baseline_mv > 0;

            $payload = [
                'id' => $device->id,
                'name' => $device->name,
                'locationLabel' => $device->location_label,
                'online' => $online,
                'paused' => $paused,
                'status' => $device->connectionStatus(),
                'lastSeenAt' => UnitConverter::formatDate($device->last_seen_at, $prefs['date_format'], $prefs['timezone']),
                'calibration' => [
                    'state' => $calState,
                    'calibratedAt' => UnitConverter::formatDate($device->calibrated_at, $prefs['date_format'], $prefs['timezone'], false),
                ],
                'live' => $latest !== null ? [
                    'temperature' => UnitConverter::displayTemperature($latest->temperature, $prefs['temperature_unit']),
                    'humidity' => UnitConverter::displayHumidity($latest->humidity),
                    'gasIndex' => $latest->gas_index,
                    'gasMv' => $latest->gas_mv !== null ? (int) round($latest->gas_mv) : null,
                    'hasBaseline' => $hasBaseline,
                ] : null,
            ];

            if ($isAuthenticated) {
                $cmd = $device->latestCommand;
                $payload['latestCommand'] = $cmd !== null ? [
                    'id' => $cmd->id,
                    'command' => $cmd->command,
                    'status' => $cmd->status,
                    'label' => $cmd->humanLabel(),
                    'queuedAt' => UnitConverter::formatDate($cmd->queued_at, $prefs['date_format'], $prefs['timezone']),
                    'confirmedAt' => UnitConverter::formatDate($cmd->confirmed_at, $prefs['date_format'], $prefs['timezone']),
                ] : null;
            }

            return $payload;
        })->values()->all();

        $response = [
            'devices' => $items,
            'summary' => [
                'total' => $devices->count(),
                'online' => $onlineCount,
                'paused' => $pausedCount,
                'offline' => $offlineCount,
                'needsCalibration' => $needsCalibrationCount,
            ],
        ];

        if ($isAuthenticated) {
            $response['usage'] = [
                'messagesPerDay' => $messagesPerDay,
                'budget' => (int) config('aeromonitor.thingspeak_daily_budget', 8200),
            ];
        }

        return response()->json($response, 200);
    }
}
