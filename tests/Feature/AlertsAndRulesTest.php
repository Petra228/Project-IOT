<?php

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Device;
use App\Models\User;

it('allows authenticated users to acknowledge alerts and manage rules with unit conversion', function (): void {
    $user = User::factory()->create(['temperature_unit' => 'f']);
    $device = Device::factory()->create();
    $rule = AlertRule::factory()->create(['metric' => 'temperature', 'operator' => 'gt', 'threshold' => 32.0, 'enabled' => true]);
    $alert = Alert::factory()->create([
        'alert_rule_id' => $rule->id,
        'device_id' => $device->id,
        'status' => 'active',
    ]);

    // Guests cannot acknowledge or mutate rules
    $this->post("/alerts/{$alert->id}/acknowledge")->assertRedirect('/login');
    $this->post('/alert-rules', ['metric' => 'humidity', 'operator' => 'gt', 'threshold' => 80])->assertRedirect('/login');

    // Acknowledge alert
    $this->actingAs($user)
        ->post("/alerts/{$alert->id}/acknowledge")
        ->assertRedirect();

    expect($alert->fresh()->status)->toBe('acknowledged')
        ->and($alert->fresh()->acknowledged_by)->toBe($user->id);

    // Create rule with Fahrenheit input (86°F -> 30°C)
    $this->actingAs($user)
        ->post('/alert-rules', [
            'metric' => 'temperature',
            'operator' => 'gt',
            'threshold' => 86,
            'enabled' => '1',
        ])
        ->assertRedirect('/alerts');

    $createdRule = AlertRule::query()->latest('id')->first();
    expect($createdRule->threshold)->toBe(30.0);

    // Disabling rule resolves its open alerts immediately
    $this->actingAs($user)
        ->patch("/alert-rules/{$rule->id}/toggle")
        ->assertRedirect('/alerts');

    expect($rule->fresh()->enabled)->toBeFalse()
        ->and($alert->fresh()->status)->toBe('resolved');

    // Deleting rule leaves alert history intact with null alert_rule_id
    $this->actingAs($user)
        ->delete("/alert-rules/{$rule->id}")
        ->assertRedirect('/alerts');

    expect(AlertRule::find($rule->id))->toBeNull()
        ->and($alert->fresh()->alert_rule_id)->toBeNull();
});

it('hides mutation controls from guests in public read mode', function (): void {
    config()->set('aeromonitor.public_read', true);

    $device = Device::factory()->create();
    $rule = AlertRule::factory()->create();
    Alert::factory()->create(['alert_rule_id' => $rule->id, 'device_id' => $device->id, 'status' => 'active']);

    $this->get('/alerts')
        ->assertOk()
        ->assertDontSee('New Rule')
        ->assertDontSee('/acknowledge');
});
