<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\AlertEvaluator;
use App\Services\SensorDataService;
use Illuminate\Console\Command;

class SyncDevicesCommand extends Command
{
    protected $signature = 'aeromonitor:sync';

    protected $description = 'Sync ThingSpeak telemetry, reconcile TalkBack commands, and evaluate alert rules';

    public function handle(SensorDataService $sensorDataService, AlertEvaluator $alertEvaluator): int
    {
        $devices = Device::query()->orderBy('id')->get();

        foreach ($devices as $device) {
            $result = $sensorDataService->syncDevice($device);
            $device->refresh();
            $alertEvaluator->evaluateDevice($device);

            $status = $result['apiError'] ? 'api_error' : 'ok';
            $this->line("Device #{$device->id} ({$device->name}): synced {$result['synced']} readings [{$status}].");
        }

        return self::SUCCESS;
    }
}
