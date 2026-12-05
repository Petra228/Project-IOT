<?php

use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\TelemetryReading;
use App\Services\TalkBackService;
use Illuminate\Support\Facades\Http;

it('rejects unsupported TalkBack commands such as RECONNECT', function (): void {
    $device = Device::factory()->create();
    $service = app(TalkBackService::class);

    expect($service->isValidCommand('RESTART'))->toBeTrue()
        ->and($service->isValidCommand('PAUSE'))->toBeTrue()
        ->and($service->isValidCommand('RESUME'))->toBeTrue()
        ->and($service->isValidCommand('INTERVAL_120'))->toBeTrue()
        ->and($service->isValidCommand('INTERVAL_10'))->toBeFalse()
        ->and($service->isValidCommand('RECONNECT'))->toBeFalse();

    expect(fn () => $service->queueCommand($device, 'RECONNECT'))
        ->toThrow(InvalidArgumentException::class);
});

it('supersedes prior pending command of same type and confirms RESTART and INTERVAL via telemetry', function (): void {
    Http::fake([
        'https://api.thingspeak.com/talkbacks/*/commands.json' => Http::response(['id' => 1], 200),
    ]);

    $device = Device::factory()->create();
    $service = app(TalkBackService::class);

    $first = $service->queueCommand($device, 'INTERVAL_120');
    $second = $service->queueCommand($device, 'INTERVAL_300');

    expect($first->fresh()->status)->toBe('superseded')
        ->and($second->status)->toBe('queued');

    $restart = $service->queueCommand($device, 'RESTART');
    $restart->update(['queued_at' => now()->subMinutes(3)]);
    $second->update(['queued_at' => now()->subMinutes(3)]);

    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinutes(1),
        'reported_interval' => 300,
        'uptime_seconds' => 30,
    ]);

    $service->reconcileCommands($device);

    expect($second->fresh()->status)->toBe('confirmed')
        ->and($restart->fresh()->status)->toBe('confirmed');
});

it('expires unconfirmed commands older than 10 minutes', function (): void {
    $device = Device::factory()->create();
    $cmd = DeviceCommand::factory()->create([
        'device_id' => $device->id,
        'command' => 'RESTART',
        'status' => 'queued',
        'queued_at' => now()->subMinutes(11),
    ]);

    app(TalkBackService::class)->reconcileCommands($device);

    expect($cmd->fresh()->status)->toBe('expired');
});

it('supersedes and reconciles PAUSE and RESUME TalkBack commands', function (): void {
    Http::fake([
        'https://api.thingspeak.com/talkbacks/*/commands.json' => Http::response(['id' => 2], 200),
    ]);

    $device = Device::factory()->create(['publish_interval' => 60]);
    $service = app(TalkBackService::class);

    $pause = $service->queueCommand($device, 'PAUSE');
    $resume = $service->queueCommand($device, 'RESUME');

    expect($pause->fresh()->status)->toBe('superseded')
        ->and($resume->status)->toBe('queued')
        ->and($resume->humanLabel())->toContain('Resume queued');

    $resume->update(['queued_at' => now()->subMinutes(2)]);
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinute(),
    ]);

    $service->reconcileCommands($device);
    expect($resume->fresh()->status)->toBe('confirmed')
        ->and($resume->fresh()->humanLabel())->toBe('Resume confirmed');

    // PAUSE confirms once max(2 * publish_interval, 120) elapses with no reading past publish_interval + 30
    $pauseDevice = Device::factory()->create(['publish_interval' => 60]);
    $confirmedPause = $service->queueCommand($pauseDevice, 'PAUSE');
    $confirmedPause->update(['queued_at' => now()->subMinutes(3)]);
    $service->reconcileCommands($pauseDevice);
    expect($confirmedPause->fresh()->status)->toBe('confirmed')
        ->and($confirmedPause->fresh()->humanLabel())->toBe('Pause confirmed');

    // PAUSE expires if readings keep arriving past the grace period and expiry window
    $expiredPause = $service->queueCommand($device, 'PAUSE');
    $expiredPause->update(['queued_at' => now()->subMinutes(12)]);
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinutes(8),
    ]);
    $service->reconcileCommands($device);
    expect($expiredPause->fresh()->status)->toBe('expired');
});
