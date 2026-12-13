<?php

namespace App\Console\Commands;

use App\Models\DeviceCommand;
use App\Models\TelemetryReading;
use Illuminate\Console\Command;

class PruneTelemetryCommand extends Command
{
    protected $signature = 'aeromonitor:prune';

    protected $description = 'Prune old telemetry readings and expired device command history';

    public function handle(): int
    {
        $telemetryDays = (int) config('aeromonitor.retention_days', 0);
        $commandDays = (int) config('aeromonitor.command_retention_days', 30);

        $deletedReadings = 0;
        if ($telemetryDays > 0) {
            $deletedReadings = TelemetryReading::query()
                ->where('recorded_at', '<', now()->subDays($telemetryDays))
                ->delete();
        }

        $deletedCommands = DeviceCommand::query()
            ->where('queued_at', '<', now()->subDays($commandDays))
            ->delete();

        $this->info("Pruned {$deletedReadings} telemetry readings and {$deletedCommands} device commands.");

        return self::SUCCESS;
    }
}
