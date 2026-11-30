<?php

namespace App\Services;

use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class TalkBackService
{
    public function isValidCommand(string $command): bool
    {
        if (in_array($command, ['RESTART', 'PAUSE', 'RESUME'], true)) {
            return true;
        }

        if (preg_match('/^INTERVAL_(\d+)$/', $command, $matches) === 1) {
            $seconds = (int) $matches[1];
            $min = (int) config('aeromonitor.min_publish_interval', 20);
            $max = (int) config('aeromonitor.max_publish_interval', 3600);

            return $seconds >= $min && $seconds <= $max;
        }

        return false;
    }

    public function queueCommand(Device $device, string $command, ?User $user = null): DeviceCommand
    {
        if (! $this->isValidCommand($command)) {
            throw new InvalidArgumentException("Unsupported TalkBack command: {$command}");
        }

        $type = match (true) {
            str_starts_with($command, 'INTERVAL_') => 'interval',
            in_array($command, ['PAUSE', 'RESUME'], true) => 'power',
            default => 'restart',
        };

        $device->commands()
            ->where('status', 'queued')
            ->get()
            ->filter(fn (DeviceCommand $pending): bool => $pending->commandType() === $type)
            ->each(function (DeviceCommand $pending): void {
                $pending->update(['status' => 'superseded']);
            });

        $now = now();

        if (! $device->isTalkbackConfigured()) {
            Log::warning('TalkBack command failed: TalkBack credentials not configured for device.', [
                'device_id' => $device->id,
                'command' => $command,
            ]);

            return $device->commands()->create([
                'command' => $command,
                'status' => 'failed',
                'queued_by' => $user?->id,
                'queued_at' => $now,
            ]);
        }

        $baseUrl = rtrim((string) config('services.thingspeak.base_url', 'https://api.thingspeak.com'), '/');
        $timeout = (int) config('aeromonitor.http_timeout', 8);

        try {
            $response = Http::timeout($timeout)
                ->withOptions(self::httpOptions())
                ->asForm()
                ->post("{$baseUrl}/talkbacks/{$device->talkback_app_id}/commands.json", [
                    'api_key' => $device->talkback_api_key,
                    'command_string' => $command,
                ]);

            if ($response->successful()) {
                Log::info('TalkBack command queued.', [
                    'device_id' => $device->id,
                    'command' => $command,
                ]);

                return $device->commands()->create([
                    'command' => $command,
                    'status' => 'queued',
                    'queued_by' => $user?->id,
                    'queued_at' => $now,
                ]);
            }

            Log::error('TalkBack command rejected by upstream.', [
                'device_id' => $device->id,
                'command' => $command,
                'status_code' => $response->status(),
            ]);
        } catch (Throwable $exception) {
            Log::error('TalkBack command request failed.', [
                'device_id' => $device->id,
                'command' => $command,
                'error' => $exception->getMessage(),
            ]);
        }

        return $device->commands()->create([
            'command' => $command,
            'status' => 'failed',
            'queued_by' => $user?->id,
            'queued_at' => $now,
        ]);
    }

    public function reconcileCommands(Device $device): void
    {
        $pending = $device->commands()
            ->where('status', 'queued')
            ->orderBy('queued_at')
            ->get();

        if ($pending->isEmpty()) {
            return;
        }

        $expiryCutoff = now()->subMinutes((int) config('aeromonitor.command_expiry_minutes', 10));

        foreach ($pending as $command) {
            $readings = $device->readings()
                ->where('recorded_at', '>', $command->queued_at)
                ->orderBy('recorded_at')
                ->get();

            if ($command->command === 'PAUSE') {
                $graceSeconds = max(1, (int) $device->publish_interval) + 30;
                $confirmAfterSeconds = max((int) $device->publish_interval * 2, 120);

                if (now()->greaterThanOrEqualTo($command->queued_at->copy()->addSeconds($confirmAfterSeconds))) {
                    $latestAfterQueue = $readings->last();

                    if ($latestAfterQueue === null || $latestAfterQueue->recorded_at->lte($command->queued_at->copy()->addSeconds($graceSeconds))) {
                        $command->update([
                            'status' => 'confirmed',
                            'confirmed_at' => now(),
                        ]);

                        continue;
                    }

                    if ($command->queued_at->lte($expiryCutoff)) {
                        $command->update([
                            'status' => 'expired',
                        ]);
                    }
                }

                continue;
            }

            $confirmedAt = null;

            foreach ($readings as $reading) {
                if ($command->command === 'RESTART') {
                    $elapsed = $command->queued_at->diffInSeconds($reading->recorded_at, false);

                    if ($reading->uptime_seconds !== null && $elapsed > 0 && $reading->uptime_seconds < $elapsed) {
                        $confirmedAt = $reading->recorded_at;
                        break;
                    }
                } elseif (str_starts_with($command->command, 'INTERVAL_')) {
                    $expectedInterval = $command->intervalValue();

                    if ($reading->reported_interval !== null && $reading->reported_interval === $expectedInterval) {
                        $confirmedAt = $reading->recorded_at;
                        break;
                    }
                } elseif ($command->command === 'RESUME') {
                    $confirmedAt = $reading->recorded_at;
                    break;
                }
            }

            if ($confirmedAt !== null) {
                $command->update([
                    'status' => 'confirmed',
                    'confirmed_at' => $confirmedAt,
                ]);

                continue;
            }

            if ($command->queued_at->lte($expiryCutoff)) {
                $command->update([
                    'status' => 'expired',
                ]);
            }
        }
    }

    /**
     * Build Guzzle HTTP client options for ThingSpeak/TalkBack TLS verification and IPv4 resolution.
     *
     * @return array<string, mixed>
     */
    public static function httpOptions(): array
    {
        $options = [
            'force_ip_resolve' => 'v4',
        ];

        $caBundle = config('services.thingspeak.ca_bundle');
        if (is_string($caBundle) && $caBundle !== '' && is_file($caBundle)) {
            $options['verify'] = $caBundle;
        }

        return $options;
    }
}
