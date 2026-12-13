<?php

use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Facades\Http;

it('redirects root to dashboard and renders zero-device empty states cleanly', function (): void {
    $user = User::factory()->create();

    $this->get('/')->assertRedirect('/dashboard');

    $this->actingAs($user)->get('/dashboard')
        ->assertOk()
        ->assertSee('No devices configured');

    $this->actingAs($user)->get('/history')
        ->assertOk()
        ->assertSee('No devices available');

    $this->actingAs($user)->get('/devices')
        ->assertOk()
        ->assertSee('No devices found');
});

it('renders all 5 operator pages for an authenticated user with devices', function (): void {
    Http::fake([
        'https://api.thingspeak.com/*' => Http::response(['feeds' => []], 200),
    ]);

    $user = User::factory()->create();
    Device::factory()->create(['name' => 'Living Room', 'last_synced_at' => now()]);

    $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Living Room');
    $this->actingAs($user)->get('/history')->assertOk()->assertSee('Hourly Averages');
    $this->actingAs($user)->get('/alerts')->assertOk()->assertSee('Alert Rules');
    $this->actingAs($user)->get('/devices')->assertOk()->assertSee('Device Summary');
    $this->actingAs($user)->get('/settings')->assertOk()->assertSee('Location Name');
});

it('allows guests read-only access to dashboard, history, and alerts only', function (): void {
    config()->set('aeromonitor.public_read', true);
    Http::fake([
        'https://api.thingspeak.com/*' => Http::response(['feeds' => []], 200),
    ]);

    $device = Device::factory()->create(['name' => 'Guest Visible Monitor']);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertSee('Guest Visible Monitor')
        ->assertDontSee('>Devices</span>');

    $this->get('/history')
        ->assertOk()
        ->assertSee('Historical Data');

    $this->get('/alerts')
        ->assertOk()
        ->assertSee('Alerts')
        ->assertDontSee('New Rule')
        ->assertDontSee('Save Rule');

    $this->get('/devices')->assertRedirect('/login');
    $this->post('/alert-rules', ['metric' => 'humidity', 'operator' => 'gt', 'threshold' => 80])
        ->assertRedirect('/login');
});
