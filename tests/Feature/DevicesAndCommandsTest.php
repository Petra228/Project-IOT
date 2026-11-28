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
