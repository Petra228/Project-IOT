<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\DeviceCommand;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeviceCommand>
 */
class DeviceCommandFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'device_id' => Device::factory(),
            'command' => 'RESTART',
            'status' => 'queued',
            'queued_by' => null,
            'queued_at' => now(),
            'confirmed_at' => null,
        ];
    }
}
