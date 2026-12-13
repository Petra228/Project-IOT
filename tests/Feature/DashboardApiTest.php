<?php

use App\Models\Device;
use App\Models\TelemetryReading;
use App\Models\User;
use Illuminate\Support\Facades\Http;

it('returns dashboard overview JSON with apiError fallback on upstream outage', function (): void {
    Http::fake([
        'https://api.thingspeak.com/*' => Http::response('Down', 500),
    ]);

    $user = User::factory()->create();
    $device = Device::factory()->create([
        'thingspeak_channel_id' => '123456',
        'gas_baseline_mv' => 450.0,
        'calibrated_at' => now()->subDay(),
        'last_synced_at' => now()->subMinutes(5),
        'last_seen_at' => now()->subSeconds(20),
    ]);

    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subSeconds(20),
        'temperature' => 25.0,
        'humidity' => 50.0,
        'gas_mv' => 450.0,
        'gas_index' => 100,
        'uptime_seconds' => 600,
    ]);

    $response = $this->actingAs($user)
        ->getJson("/api/devices/{$device->id}/overview?range=unknown_value&calibration=1")
        ->assertOk()
        ->assertJson([
            'temperature' => 25,
            'humidity' => 50,
            'gasIndex' => 100,
            'gasMv' => 450,
            'online' => true,
            'apiError' => true,
            'series' => [
                'gasUnit' => 'index',
            ],
        ]);

    expect($response->json('gasRecordedAt'))->not->toBeNull()
        ->and($response->json('calibrationReadings.0.gasStatus'))->toBe('Good')
        ->and($response->json('calibrationReadings.0.gasMv'))->toBe(450);
});

it('plots the firmware-calculated gas index regardless of legacy baseline fields', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->uncalibrated()->create([
        'last_synced_at' => now(),
        'last_seen_at' => now()->subSeconds(10),
    ]);

    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinutes(5),
        'gas_mv' => 380.0,
        'gas_index' => 100,
    ]);

    $response = $this->actingAs($user)
        ->getJson("/api/devices/{$device->id}/overview?range=live")
        ->assertOk()
        ->assertJsonPath('gasIndex', 100)
        ->assertJsonPath('status.gas.label', 'Good')
        ->assertJsonPath('series.gasUnit', 'index');

    expect($response->json('series.labels.0'))->toMatch('/^\d{2}:\d{2}:\d{2}$/')
        ->and($response->json('series.timestamps.0'))->toMatch('/\d{2}:\d{2}:\d{2}$/')
        ->and($response->json('series.isoTimestamps.0'))->not->toBeNull();
});

it('filters live chart points by the configured retrieval interval', function (): void {
    $this->travelTo('2026-01-01 01:00:00');

    $user = User::factory()->create();
    $device = Device::factory()->create([
        'publish_interval' => 60,
        'last_synced_at' => now(),
        'last_seen_at' => now(),
    ]);

    foreach ([
        '2026-01-01 00:25:15',
        '2026-01-01 00:25:45',
        '2026-01-01 00:26:14',
        '2026-01-01 00:26:15',
        '2026-01-01 00:27:30',
    ] as $index => $recordedAt) {
        TelemetryReading::factory()->create([
            'device_id' => $device->id,
            'recorded_at' => $recordedAt,
            'temperature' => 25 + $index,
            'humidity' => 50 + $index,
            'gas_index' => 100 + $index,
        ]);
    }

    $response = $this->actingAs($user)
        ->getJson("/api/devices/{$device->id}/overview?range=live")
        ->assertOk();

    expect($response->json('series.timestamps'))->toHaveCount(3)
        ->and($response->json('series.timestamps.0'))->toEndWith(':25:15')
        ->and($response->json('series.timestamps.1'))->toEndWith(':26:15')
        ->and($response->json('series.timestamps.2'))->toEndWith(':27:30');
});

it('returns distinct time-windowed series for 1d, 3d, 7d, and 30d ranges', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create([
        'last_synced_at' => now(),
        'last_seen_at' => now()->subSeconds(10),
    ]);

    foreach ([2, 36, 96, 240] as $hoursAgo) {
        TelemetryReading::factory()->create([
            'device_id' => $device->id,
            'recorded_at' => now()->subHours($hoursAgo),
            'temperature' => 25.0,
            'humidity' => 55.0,
            'gas_mv' => 450.0,
            'gas_index' => 100,
        ]);
    }

    $r1d = $this->actingAs($user)->getJson("/api/devices/{$device->id}/overview?range=1d")->assertOk();
    $r3d = $this->actingAs($user)->getJson("/api/devices/{$device->id}/overview?range=3d")->assertOk();
    $r7d = $this->actingAs($user)->getJson("/api/devices/{$device->id}/overview?range=7d")->assertOk();
    $r30d = $this->actingAs($user)->getJson("/api/devices/{$device->id}/overview?range=30d")->assertOk();

    expect(count($r1d->json('series.labels')))->toBe(1)
        ->and(count($r3d->json('series.labels')))->toBe(2)
        ->and(count($r7d->json('series.labels')))->toBe(3)
        ->and(count($r30d->json('series.labels')))->toBe(30)
        ->and($r30d->json('series.labels.0'))->not->toBeNull()
        ->and($r30d->json('series.labels.29'))->not->toBeNull();
});
