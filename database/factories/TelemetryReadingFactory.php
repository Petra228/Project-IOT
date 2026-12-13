<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\TelemetryReading;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TelemetryReading>
 */
class TelemetryReadingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $gasIndex = fake()->numberBetween(70, 260);
        $gasMv = fake()->numberBetween(420, 620);

        return [
            'device_id' => Device::factory(),
            'recorded_at' => now()->subMinutes(fake()->numberBetween(1, 60)),
            'temperature' => fake()->numberBetween(22, 28),
            'humidity' => fake()->numberBetween(45, 65),
            'gas_mv' => $gasMv,
            'gas_index' => $gasIndex,
            'reported_interval' => 60,
            'uptime_seconds' => fake()->numberBetween(600, 86400),
        ];
    }
}
