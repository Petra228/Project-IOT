<?php

use App\Models\AlertRule;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Notifications\AlertTriggered;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

it('creates and notifies a temperature alert when the dashboard refreshes', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create([
        'last_seen_at' => now(),
        'last_synced_at' => now(),
        'last_evaluated_at' => null,
    ]);
    AlertRule::factory()->create([
        'metric' => 'temperature',
        'operator' => 'gt',
        'threshold' => 32.0,
        'enabled' => true,
    ]);
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinute(),
        'temperature' => 33.0,
    ]);
    Notification::fake();

    $this->actingAs($user)
        ->getJson("/api/devices/{$device->id}/overview")
        ->assertOk();

    $this->assertDatabaseHas('alerts', [
        'device_id' => $device->id,
        'metric' => 'temperature',
        'value' => 33.0,
        'threshold' => 32.0,
    ]);
    Notification::assertSentTo($user, AlertTriggered::class);
});

it('creates an offline alert when the dashboard refreshes after the offline window', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create([
        'last_seen_at' => now()->subMinutes(10),
        'last_synced_at' => now(),
        'last_evaluated_at' => null,
    ]);
    AlertRule::factory()->create([
        'metric' => 'device_offline',
        'operator' => null,
        'threshold' => null,
        'enabled' => true,
    ]);
    Notification::fake();

    $this->actingAs($user)
        ->getJson("/api/devices/{$device->id}/overview")
        ->assertOk()
        ->assertJsonPath('online', false);

    $this->assertDatabaseHas('alerts', [
        'device_id' => $device->id,
        'metric' => 'device_offline',
        'status' => 'active',
    ]);
    Notification::assertSentTo($user, AlertTriggered::class);
});

it('keeps the devices page private and redacts device credentials from guests in public read mode', function (): void {
    config()->set('aeromonitor.public_read', true);

    $device = Device::factory()->create([
        'thingspeak_channel_id' => '9876543',
        'thingspeak_read_api_key' => 'SECRET_TS_KEY',
        'talkback_app_id' => '55544',
        'talkback_api_key' => 'SECRET_TB_KEY',
    ]);

    DeviceCommand::factory()->create([
        'device_id' => $device->id,
        'command' => 'RESTART',
        'status' => 'queued',
    ]);

    $this->get('/devices')->assertRedirect('/login');

    $this->getJson('/api/devices')
        ->assertOk()
        ->assertJsonMissingPath('usage')
        ->assertJsonMissingPath('devices.0.latestCommand')
        ->assertJsonMissing(['thingspeak_channel_id' => '9876543'])
        ->assertDontSee('SECRET_TS_KEY')
        ->assertDontSee('55544')
        ->assertDontSee('SECRET_TB_KEY');
});

it('updates the ThingSpeak retrieval interval without queuing an INTERVAL command', function (): void {
    Http::fake([
        'https://api.thingspeak.com/talkbacks/*/commands.json' => Http::response(['id' => 99], 200),
    ]);

    $user = User::factory()->create();
    $device1 = Device::factory()->create(['name' => 'Alpha', 'publish_interval' => 60, 'last_seen_at' => now()]);
    $device2 = Device::factory()->create(['name' => 'Beta', 'publish_interval' => 60, 'last_seen_at' => now()->subMinutes(15)]);

    // Updating the retrieval interval must not clear blank write-only keys or queue a device command
    $this->actingAs($user)
        ->put("/devices/{$device1->id}", [
            'name' => 'Alpha Updated',
            'location_label' => 'Living Room',
            'model' => 'ESP32 + DHT11 + MQ-135',
            'thingspeak_channel_id' => $device1->thingspeak_channel_id,
            'thingspeak_read_api_key' => '',
            'talkback_app_id' => $device1->talkback_app_id,
            'talkback_api_key' => '',
            'publish_interval' => 120,
        ])
        ->assertRedirect('/devices');

    expect($device1->fresh()->thingspeak_read_api_key)->not->toBeNull()
        ->and($device1->fresh()->publish_interval)->toBe(120)
        ->and(DeviceCommand::query()->where('device_id', $device1->id)->where('command', 'INTERVAL_120')->exists())->toBeFalse();

    $this->get('/devices')
        ->assertOk()
        ->assertSee('interval 120s applied');

    // Restart online device succeeds, offline device rejected
    $this->actingAs($user)->post("/devices/{$device1->id}/restart")->assertRedirect('/devices')->assertSessionHas('status');
    $this->actingAs($user)->post("/devices/{$device2->id}/restart")->assertRedirect('/devices')->assertSessionHas('error');

    // Setting the MQ-135 clean-air baseline queues a TalkBack BASELINE command
    $this->actingAs($user)
        ->postJson("/devices/{$device1->id}/calibrate", ['baseline' => 380])
        ->assertOk()
        ->assertJson([
            'ok' => true,
            'baseline' => 380,
        ]);

    expect(DeviceCommand::query()
        ->where('device_id', $device1->id)
        ->where('command', 'BASELINE_380')
        ->exists())->toBeTrue();

    $this->actingAs($user)
        ->postJson("/devices/{$device1->id}/calibrate", ['baseline' => 2001])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('baseline');

    expect(DeviceCommand::query()
        ->where('device_id', $device1->id)
        ->where('command', 'BASELINE_2001')
        ->exists())->toBeFalse();

    // Deleting active device switches session to next device
    $this->actingAs($user)
        ->withSession(['selected_device_id' => $device1->id])
        ->delete("/devices/{$device1->id}")
        ->assertRedirect('/devices')
        ->assertSessionHas('selected_device_id', $device2->id);
});
