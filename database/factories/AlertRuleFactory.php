<?php

namespace Database\Factories;

use App\Models\AlertRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlertRule>
 */
class AlertRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'metric' => 'temperature',
            'operator' => 'gt',
            'threshold' => 32.0,
            'device_id' => null,
            'enabled' => true,
        ];
    }
}
