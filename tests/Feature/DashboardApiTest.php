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

    $this->actingAs($user)
        ->getJson("/api/devices/{$device->id}/overview?range=unknown_value")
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
});

it('plots raw mV on uncalibrated devices', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->uncalibrated()->create([
        'last_synced_at' => now(),
        'last_seen_at' => now()->subSeconds(10),
    ]);

    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinutes(5),
        'gas_mv' => 380.0,
        'gas_index' => null,
    ]);

    $this->actingAs($user)
        ->getJson("/api/devices/{$device->id}/overview?range=live")
        ->assertOk()
        ->assertJsonPath('gasIndex', null)
        ->assertJsonPath('gasMv', 380)
        ->assertJsonPath('status.gas.label', 'Uncalibrated')
        ->assertJsonPath('series.gasUnit', 'mv');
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
        ->and(count($r30d->json('series.labels')))->toBe(4);
});

it('shows Sync unavailable badge instead of Offline on dashboard when ThingSpeak fails', function (): void {
    Http::fake([
        'https://api.thingspeak.com/*' => Http::response('Upstream Down', 500),
    ]);

    $user = User::factory()->create();
    Device::factory()->offline()->create([
        'thingspeak_channel_id' => '998877',
        'last_synced_at' => now()->subMinutes(5),
    ]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Sync unavailable');
});
