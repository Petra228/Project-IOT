<?php

namespace Database\Seeders;

use App\Models\AlertRule;
use Illuminate\Database\Seeder;

class AlertRuleSeeder extends Seeder
{
    /**
     * Seed the five default household alert rules (PRD FR-3.4).
     */
    public function run(): void
    {
        $defaults = [
            ['metric' => 'temperature', 'operator' => 'gt', 'threshold' => 32.0, 'device_id' => null, 'enabled' => true],
            ['metric' => 'temperature', 'operator' => 'lt', 'threshold' => 10.0, 'device_id' => null, 'enabled' => true],
            ['metric' => 'humidity', 'operator' => 'gt', 'threshold' => 75.0, 'device_id' => null, 'enabled' => true],
            ['metric' => 'gas_index', 'operator' => 'gt', 'threshold' => 250.0, 'device_id' => null, 'enabled' => true],
            ['metric' => 'device_offline', 'operator' => null, 'threshold' => null, 'device_id' => null, 'enabled' => true],
        ];

        foreach ($defaults as $rule) {
            AlertRule::query()->firstOrCreate(
                [
                    'metric' => $rule['metric'],
                    'operator' => $rule['operator'],
                    'device_id' => $rule['device_id'],
                ],
                [
                    'threshold' => $rule['threshold'],
                    'enabled' => $rule['enabled'],
                ]
            );
        }
    }
}
