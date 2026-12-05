<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\DeviceHistoryController;
use App\Models\Device;
use App\Services\PreferenceResolver;
use App\Services\SensorDataService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HistoryExportController extends Controller
{
    public function __invoke(
        Request $request,
        SensorDataService $sensorDataService,
        PreferenceResolver $preferenceResolver
    ): StreamedResponse {
        $prefs = $preferenceResolver->resolve($request->user());
        $devices = Device::query()->orderBy('name')->get();
        $selectedId = session('selected_device_id');
        $activeDevice = $devices->firstWhere('id', $selectedId) ?? $devices->first();

        abort_if($activeDevice === null, 404, 'No device available for export.');

        [$fromLocal, $toLocal] = DeviceHistoryController::resolveDateWindow(
            $request->query('from'),
            $request->query('to'),
            $prefs['timezone']
        );
        $metrics = DeviceHistoryController::resolveMetrics($request->query('metrics'));
        $buckets = $sensorDataService->getHistoryHourlyBuckets($activeDevice, $fromLocal, $toLocal, $prefs);
        $hasBaseline = $activeDevice->gas_baseline_mv !== null && $activeDevice->gas_baseline_mv > 0;
        $tempLabel = $prefs['temperature_unit'] === 'f' ? 'Temperature (F)' : 'Temperature (C)';

        $filename = Str::slug($activeDevice->name)."-history-{$fromLocal->format('Y-m-d')}-to-{$toLocal->format('Y-m-d')}.csv";

        return response()->streamDownload(function () use ($buckets, $metrics, $tempLabel, $hasBaseline, $prefs): void {
            $handle = fopen('php://output', 'w');

            $header = ["Timestamp ({$prefs['timezone']})"];
            if (in_array('temperature', $metrics, true)) {
                $header[] = $tempLabel;
            }
            if (in_array('humidity', $metrics, true)) {
                $header[] = 'Humidity (%)';
            }
            if (in_array('gas_index', $metrics, true)) {
                $header[] = $hasBaseline ? 'Gas Index' : 'Gas Voltage (mV)';
                $header[] = 'Gas Status';
            }

            fputcsv($handle, $header);

            foreach ($buckets as $bucket) {
                $row = [$bucket['label']];
                if (in_array('temperature', $metrics, true)) {
                    $row[] = $bucket['temperature'] ?? '';
                }
                if (in_array('humidity', $metrics, true)) {
                    $row[] = $bucket['humidity'] ?? '';
                }
                if (in_array('gas_index', $metrics, true)) {
                    $row[] = $hasBaseline ? ($bucket['gas_index'] ?? '') : ($bucket['gas_mv'] ?? '');
                    $row[] = $bucket['gas_status']['label'] ?? '';
                }

                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
