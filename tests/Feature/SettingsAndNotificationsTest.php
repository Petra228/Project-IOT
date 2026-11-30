<?php

use App\Models\Alert;
use App\Models\AppSetting;
use App\Models\User;
use App\Notifications\AlertTriggered;

it('restricts settings to authenticated users and saves preferences', function (): void {
    config()->set('aeromonitor.public_read', true);

    $this->get('/settings')->assertRedirect('/login');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/settings')
        ->assertOk()
        ->assertSee('System &amp; Storage', false)
        ->assertDontSee('System &amp;amp; Storage', false);

    $this->actingAs($user)
        ->put('/settings', [
            'location_name' => 'Apartment 4B',
            'date_format' => 'YYYY-MM-DD',
            'timezone' => 'Asia/Makassar',
            'temperature_unit' => 'f',
            'email_alerts' => '0',
        ])
        ->assertRedirect('/settings');

    expect(AppSetting::current()->location_name)->toBe('Apartment 4B')
        ->and($user->fresh()->timezone)->toBe('Asia/Makassar')
        ->and($user->fresh()->temperature_unit)->toBe('f')
        ->and($user->fresh()->email_alerts)->toBeFalse();
});

it('lists and marks notifications as read via API', function (): void {
    $user = User::factory()->create(['email_alerts' => false]);
    $alert = Alert::factory()->create();
    $user->notify(new AlertTriggered($alert));

    $this->getJson('/api/notifications')->assertUnauthorized();

    $res = $this->actingAs($user)->getJson('/api/notifications')->assertOk();
    expect($res->json('unreadCount'))->toBe(1);

    $notifId = $res->json('items.0.id');

    $this->actingAs($user)
        ->postJson("/api/notifications/{$notifId}/read")
        ->assertOk()
        ->assertJson([
            'ok' => true,
            'unreadCount' => 0,
            'targetUrl' => "/alerts?highlight={$alert->id}",
        ]);

    $this->actingAs($user)
        ->getJson('/api/notifications')
        ->assertOk()
        ->assertJson([
            'unreadCount' => 0,
            'items' => [],
        ]);

    $secondAlert = Alert::factory()->create();
    $user->notify(new AlertTriggered($secondAlert));

    $this->actingAs($user)->postJson('/api/notifications/read-all')
        ->assertOk()
        ->assertJson(['ok' => true, 'unreadCount' => 0]);

    $this->actingAs($user)
        ->getJson('/api/notifications')
        ->assertOk()
        ->assertJson([
            'unreadCount' => 0,
            'items' => [],
        ]);
});
