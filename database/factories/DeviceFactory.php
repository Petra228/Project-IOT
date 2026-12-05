<?php

namespace Database\Factories;

use App\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true).' Monitor',
            'location_label' => fake()->randomElement(['Living Room', 'Bedroom', 'Kitchen', 'Study']),
            'model' => 'ESP32 + DHT11 + MQ-135',
            'firmware_version' => '1.0.0',
            'thingspeak_channel_id' => (string) fake()->numberBetween(1000000, 9999999),
            'thingspeak_read_api_key' => 'TSREAD'.strtoupper(fake()->bothify('????####')),
            'talkback_app_id' => (string) fake()->numberBetween(10000, 99999),
            'talkback_api_key' => 'TBKEY'.strtoupper(fake()->bothify('????####')),
            'publish_interval' => 60,
            'is_paused' => false,
            'paused_at' => null,
            'gas_baseline_mv' => 450.0,
            'calibrated_at' => now()->subDays(5),
            'last_seen_at' => now()->subSeconds(30),
            'last_synced_at' => now()->subSeconds(10),
            'last_evaluated_at' => now()->subMinutes(1),
        ];
    }

    public function offline(): static
    {
        return $this->state(fn (): array => [
            'last_seen_at' => now()->subMinutes(15),
        ]);
    }

    public function paused(): static
    {
        return $this->state(fn (): array => [
            'is_paused' => true,
            'paused_at' => now()->subMinutes(5),
        ]);
    }

    public function uncalibrated(): static
    {
        return $this->state(fn (): array => [
            'gas_baseline_mv' => null,
            'calibrated_at' => null,
        ]);
    }
}
