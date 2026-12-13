<?php

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Device;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Notifications\AlertTriggered;
use App\Services\AlertEvaluator;
use Illuminate\Support\Facades\Notification;

it('deduplicates open alerts and resolves after 2 consecutive in-range readings', function (): void {
    Notification::fake();
    $user = User::factory()->create();

    $device = Device::factory()->create([
        'last_seen_at' => now()->subSeconds(10),
        'last_evaluated_at' => now()->subMinutes(10),
    ]);

    $rule = AlertRule::factory()->create([
        'metric' => 'temperature',
        'operator' => 'gt',
        'threshold' => 32.0,
        'enabled' => true,
    ]);

    // Two consecutive out-of-range readings should trigger only 1 alert
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinutes(5),
        'temperature' => 34.0,
    ]);
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinutes(4),
        'temperature' => 35.0,
    ]);

    $evaluator = app(AlertEvaluator::class);
    $evaluator->evaluateDevice($device);

    expect(Alert::query()->where('device_id', $device->id)->count())->toBe(1);
    Notification::assertSentTo($user, AlertTriggered::class);

    // One in-range reading increments in_range_count to 1 (still active)
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinutes(3),
        'temperature' => 28.0,
    ]);
    $evaluator->evaluateDevice($device->fresh());

    $alert = Alert::query()->first();
    expect($alert->status)->toBe('active')
        ->and($alert->in_range_count)->toBe(1);

    // Second in-range reading resolves the alert
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinutes(2),
        'temperature' => 27.0,
    ]);
    $evaluator->evaluateDevice($device->fresh());

    expect($alert->fresh()->status)->toBe('resolved')
        ->and($alert->fresh()->resolved_at)->not->toBeNull();
});

it('skips null metric values and evaluates device_offline rules', function (): void {
    Notification::fake();
    User::factory()->create();

    $device = Device::factory()->offline()->create([
        'last_evaluated_at' => now()->subMinutes(20),
    ]);

    AlertRule::factory()->create([
        'metric' => 'gas_index',
        'operator' => 'gt',
        'threshold' => 250.0,
        'enabled' => true,
    ]);

    $offlineRule = AlertRule::factory()->create([
        'metric' => 'device_offline',
        'operator' => null,
        'threshold' => null,
        'enabled' => true,
    ]);

    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinutes(15),
        'gas_index' => null,
    ]);

    $evaluator = app(AlertEvaluator::class);
    $evaluator->evaluateDevice($device);

    expect(Alert::query()->where('metric', 'gas_index')->count())->toBe(0)
        ->and(Alert::query()->where('alert_rule_id', $offlineRule->id)->where('status', 'active')->count())->toBe(1);

    // Coming back online resolves the offline alert
    $device->update(['last_seen_at' => now()]);
    $evaluator->evaluateDevice($device->fresh());

    expect(Alert::query()->where('alert_rule_id', $offlineRule->id)->first()->status)->toBe('resolved');
});

it('creates a room-too-cold alert below the default 10 degree threshold', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create([
        'last_seen_at' => now()->subSeconds(10),
        'last_evaluated_at' => null,
    ]);
    $rule = AlertRule::query()
        ->where('metric', 'temperature')
        ->where('operator', 'lt')
        ->whereNull('device_id')
        ->firstOrFail();
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinute(),
        'temperature' => 9.0,
    ]);
    Notification::fake();

    app(AlertEvaluator::class)->evaluateDevice($device);

    $alert = Alert::query()->where('device_id', $device->id)->firstOrFail();

    expect($alert->title)->toBe('Room Too Cold')
        ->and($alert->threshold)->toBe(10.0)
        ->and($alert->value)->toBe(9.0);
    Notification::assertSentTo($user, AlertTriggered::class);
});
