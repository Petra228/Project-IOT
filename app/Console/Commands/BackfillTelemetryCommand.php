<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\SensorDataService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class BackfillTelemetryCommand extends Command
{
    protected $signature = 'aeromonitor:backfill
                            {--device= : Backfill a single device ID}
                            {--from= : Optional start date (YYYY-MM-DD UTC)}
                            {--raw-hours=24 : Hours of full-resolution raw readings}';

    protected $description = 'Backfill ThingSpeak history (hourly averages back to earliest reading + recent raw window)';

    public function handle(SensorDataService $sensorDataService): int
    {
        $query = Device::query()->orderBy('id');

        if ($this->option('device') !== null) {
            $query->where('id', (int) $this->option('device'));
        }

        $devices = $query->get();

        if ($devices->isEmpty()) {
            $this->warn('No matching devices found.');

            return self::SUCCESS;
        }

        $fromUtc = null;
        if (is_string($this->option('from')) && $this->option('from') !== '') {
            $fromUtc = CarbonImmutable::createFromFormat('Y-m-d', $this->option('from'), 'UTC')->startOfDay();
        }

        $rawHours = max(1, (int) $this->option('raw-hours'));

        foreach ($devices as $device) {
            $result = $sensorDataService->backfillDevice($device, $fromUtc, $rawHours);
            $min = $device->readings()->min('recorded_at') ?? 'none';
            $max = $device->readings()->max('recorded_at') ?? 'none';
            $total = $device->readings()->count();

            if ($result['apiError']) {
                $this->error("Device #{$device->id} ({$device->name}): backfill failed [api_error].");

                continue;
            }

            $this->info("Device #{$device->id} ({$device->name}): backfilled {$result['hourlySynced']} hourly + {$result['rawSynced']} raw rows (total {$total}, {$min} to {$max}).");
        }

        return self::SUCCESS;
    }
}
