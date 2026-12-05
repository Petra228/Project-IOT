<?php

use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\User;
use Illuminate\Support\Facades\Http;

it('redacts credentials and commands from guests in public read mode', function (): void {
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

    $this->get('/devices')
        ->assertOk()
        ->assertDontSee('9876543')
        ->assertDontSee('SECRET_TS_KEY')
        ->assertDontSee('55544')
        ->assertDontSee('SECRET_TB_KEY')
        ->assertDontSee('ThingSpeak Usage')
        ->assertDontSee('New Device');

    $this->getJson('/api/devices')
        ->assertOk()
        ->assertJsonMissingPath('usage')
        ->assertJsonMissingPath('devices.0.latestCommand')
        ->assertJsonMissing(['thingspeak_channel_id' => '9876543']);
});

it('queues INTERVAL and RESTART commands and updates session when deleting active device', function (): void {
    Http::fake([
        'https://api.thingspeak.com/talkbacks/*/commands.json' => Http::response(['id' => 99], 200),
    ]);

    $user = User::factory()->create();
    $device1 = Device::factory()->create(['name' => 'Alpha', 'publish_interval' => 60, 'last_seen_at' => now()]);
    $device2 = Device::factory()->create(['name' => 'Beta', 'publish_interval' => 60, 'last_seen_at' => now()->subMinutes(15)]);

    // Updating interval queues INTERVAL_120 without clearing blank write-only keys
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
        ->and(DeviceCommand::query()->where('device_id', $device1->id)->where('command', 'INTERVAL_120')->exists())->toBeTrue();

    // Restart online device succeeds, offline device rejected
    $this->actingAs($user)->post("/devices/{$device1->id}/restart")->assertRedirect('/devices')->assertSessionHas('status');
    $this->actingAs($user)->post("/devices/{$device2->id}/restart")->assertRedirect('/devices')->assertSessionHas('error');

    // Deleting active device switches session to next device
    $this->actingAs($user)
        ->withSession(['selected_device_id' => $device1->id])
        ->delete("/devices/{$device1->id}")
        ->assertRedirect('/devices')
        ->assertSessionHas('selected_device_id', $device2->id);
});

it('limits devices UI to controllable fields and prevents password autofill on API keys', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create([
        'name' => 'Living Room',
        'location_label' => 'Main Room',
        'model' => 'ESP32 + DHT11 + MQ-135',
        'firmware_version' => '1.0.0',
    ]);

    $this->actingAs($user)
        ->get('/devices')
        ->assertOk()
        ->assertSee('Reads field1 Temp, field2 Humidity, field3 MQ-135 mV.')
        ->assertSee('autocomplete="new-password"', false)
        ->assertDontSee('add-model', false)
        ->assertDontSee('add-firmware', false)
        ->assertDontSee('edit-model', false)
        ->assertDontSee('edit-firmware', false)
        ->assertDontSee('Firmware Version');

    $this->actingAs($user)
        ->put("/devices/{$device->id}", [
            'name' => 'Living Room Updated',
            'location_label' => 'Study',
            'thingspeak_channel_id' => $device->thingspeak_channel_id,
            'thingspeak_read_api_key' => '',
            'talkback_app_id' => $device->talkback_app_id,
            'talkback_api_key' => '',
            'publish_interval' => 60,
        ])
        ->assertRedirect('/devices');

    expect($device->fresh()->name)->toBe('Living Room Updated');
});

it('supports pausing and resuming devices across TalkBack, filters, and API payloads', function (): void {
    Http::fake([
        'https://api.thingspeak.com/talkbacks/*/commands.json' => Http::response(['id' => 55], 200),
    ]);

    $user = User::factory()->create();
    $online = Device::factory()->create(['name' => 'Alpha Unit', 'last_seen_at' => now()]);
    $offline = Device::factory()->offline()->create(['name' => 'Beta Offline']);

    // Offline device cannot pause
    $this->actingAs($user)
        ->post("/devices/{$offline->id}/pause")
        ->assertRedirect('/devices')
        ->assertSessionHas('error');

    // Online device can pause
    $this->actingAs($user)
        ->post("/devices/{$online->id}/pause")
        ->assertRedirect('/devices')
        ->assertSessionHas('status');

    $online->refresh();
    expect($online->isPaused())->toBeTrue()
        ->and($online->paused_at)->not->toBeNull()
        ->and($online->isOnline())->toBeFalse()
        ->and($online->dailyMessagesEstimate())->toBe(0)
        ->and(DeviceCommand::query()->where('device_id', $online->id)->where('command', 'PAUSE')->exists())->toBeTrue();

    // Restart is blocked while paused
    $this->actingAs($user)
        ->post("/devices/{$online->id}/restart")
        ->assertRedirect('/devices')
        ->assertSessionHas('error');

    // Filter and API endpoints expose paused state
    $this->actingAs($user)
        ->get('/devices?status=paused')
        ->assertOk()
        ->assertSee('Alpha Unit')
        ->assertDontSee('<h3 class="truncate text-sm font-semibold text-text-primary">Beta Offline</h3>', false);

    $this->actingAs($user)
        ->getJson('/api/devices')
        ->assertOk()
        ->assertJsonPath('summary.paused', 1)
        ->assertJsonPath('summary.offline', 1)
        ->assertJsonPath('devices.0.paused', true)
        ->assertJsonPath('devices.0.status', 'paused');

    $online->update(['last_synced_at' => now(), 'last_seen_at' => now()->subHours(2)]);

    $this->actingAs($user)
        ->getJson("/api/devices/{$online->id}/overview")
        ->assertOk()
        ->assertJsonPath('paused', true)
        ->assertJsonPath('online', false);

    // Resuming works even while last_seen_at is stale
    $this->actingAs($user)
        ->post("/devices/{$online->id}/resume")
        ->assertRedirect('/devices')
        ->assertSessionHas('status');

    $online->refresh();
    expect($online->isPaused())->toBeFalse()
        ->and($online->paused_at)->toBeNull()
        ->and(DeviceCommand::query()->where('device_id', $online->id)->where('command', 'RESUME')->exists())->toBeTrue();
});

it('syncs stale devices when visiting the devices page', function (): void {
    Http::fake([
        'https://api.thingspeak.com/channels/3404075/feeds.json*' => Http::response([
            'feeds' => [
                [
                    'created_at' => now()->subSeconds(10)->utc()->format('Y-m-d\TH:i:s\Z'),
                    'field1' => '26.2',
                    'field2' => '52',
                    'field3' => '240',
                    'field4' => '60',
                    'field5' => '180',
                ],
            ],
        ], 200),
    ]);

    $user = User::factory()->create();
    $device = Device::factory()->create([
        'thingspeak_channel_id' => '3404075',
        'last_seen_at' => now()->subMinutes(10),
        'last_synced_at' => now()->subMinutes(5),
    ]);

    $this->actingAs($user)
        ->get('/devices')
        ->assertOk()
        ->assertSee('Online')
        ->assertSee('26 °C', false);

    expect($device->fresh()->isOnline())->toBeTrue();
});
