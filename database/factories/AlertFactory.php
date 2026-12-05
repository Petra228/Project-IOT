<?php

namespace Database\Factories;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Alert>
 */
class AlertFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'alert_rule_id' => AlertRule::factory(),
            'device_id' => Device::factory(),
            'metric' => 'temperature',
            'value' => 34.0,
            'threshold' => 32.0,
            'title' => 'High Temperature',
            'message' => 'Temperature reached 34 °C (threshold > 32 °C).',
            'status' => 'active',
            'triggered_at' => now()->subMinutes(5),
            'acknowledged_at' => null,
            'acknowledged_by' => null,
            'resolved_at' => null,
            'in_range_count' => 0,
        ];
    }
}
