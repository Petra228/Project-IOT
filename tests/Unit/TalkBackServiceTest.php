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
        ->and($service->isValidCommand('INTERVAL_120'))->toBeTrue()
        ->and($service->isValidCommand('INTERVAL_10'))->toBeFalse()
        ->and($service->isValidCommand('BASELINE_380'))->toBeTrue()
        ->and($service->isValidCommand('BASELINE_49'))->toBeFalse()
        ->and($service->isValidCommand('BASELINE_2001'))->toBeFalse()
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
