<?php

namespace Database\Seeders;

use App\Models\Device;
use App\Models\TelemetryReading;
use Illuminate\Database\Seeder;

class DeviceSeeder extends Seeder
{
    /**
     * Seed the primary real ThingSpeak device when configured, or demo monitors otherwise.
     */
    public function run(): void
    {
        $channelId = config('services.thingspeak.channel_id');

        if (is_string($channelId) && $channelId !== '') {
            Device::query()->updateOrCreate(
                ['thingspeak_channel_id' => $channelId],
                [
                    'name' => 'Living Room',
                    'location_label' => 'Main Room',
                    'model' => 'ESP32 + DHT11 + MQ-135',
                    'firmware_version' => '1.0.0',
                    'thingspeak_read_api_key' => config('services.thingspeak.read_api_key') ?: null,
                    'talkback_app_id' => config('services.talkback.app_id') ?: null,
                    'talkback_api_key' => config('services.talkback.api_key') ?: null,
                    'publish_interval' => (int) config('aeromonitor.default_publish_interval', 60),
                    'gas_baseline_mv' => null,
                    'calibrated_at' => null,
                    'last_seen_at' => null,
                    'last_synced_at' => null,
                    'last_evaluated_at' => null,
                ]
            );

            return;
        }

        $livingRoom = Device::query()->firstOrCreate(
            ['thingspeak_channel_id' => '2400001'],
            [
                'name' => 'Living Room',
                'location_label' => 'Ground Floor',
                'model' => 'ESP32 + DHT11 + MQ-135',
                'firmware_version' => '1.0.0',
                'publish_interval' => 60,
                'gas_baseline_mv' => null,
                'calibrated_at' => null,
                'last_seen_at' => now()->subSeconds(30),
                'last_synced_at' => now()->subSeconds(10),
                'last_evaluated_at' => now()->subMinutes(1),
            ]
        );

        $bedroom = Device::query()->firstOrCreate(
            ['thingspeak_channel_id' => '2400002'],
            [
                'name' => 'Bedroom',
                'location_label' => 'Second Floor',
                'model' => 'ESP32 + DHT11 + MQ-135',
                'firmware_version' => '1.0.0',
                'publish_interval' => 60,
                'gas_baseline_mv' => null,
                'calibrated_at' => null,
                'last_seen_at' => now()->subMinutes(12),
                'last_synced_at' => now()->subMinutes(1),
                'last_evaluated_at' => now()->subMinutes(1),
            ]
        );

        if ($livingRoom->readings()->count() === 0) {
            $now = now()->startOfMinute();
            $rows = [];

            for ($hoursAgo = 168; $hoursAgo >= 1; $hoursAgo--) {
                $recordedAt = $now->copy()->subHours($hoursAgo);
                $temp = 24 + (int) round(sin($hoursAgo / 6) * 3);
                $hum = 52 + (int) round(cos($hoursAgo / 8) * 8);
                $gasIndex = 100 + (int) round(sin($hoursAgo / 4) * 25 + 20);
                $gasMv = 380 + (int) round(sin($hoursAgo / 4) * 55 + 40);

                $rows[] = [
                    'device_id' => $livingRoom->id,
                    'recorded_at' => $recordedAt,
                    'temperature' => $temp,
                    'humidity' => $hum,
                    'gas_mv' => $gasMv,
                    'gas_index' => $gasIndex,
                    'reported_interval' => 60,
                    'uptime_seconds' => 36000 + $hoursAgo * 10,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            for ($minutesAgo = 55; $minutesAgo >= 1; $minutesAgo -= 2) {
                $recordedAt = $now->copy()->subMinutes($minutesAgo);
                $gasIndex = 100 + ($minutesAgo % 7) * 12;
                $gasMv = 450 + ($minutesAgo % 7) * 12;

                $rows[] = [
                    'device_id' => $livingRoom->id,
                    'recorded_at' => $recordedAt,
                    'temperature' => 25,
                    'humidity' => 54,
                    'gas_mv' => $gasMv,
                    'gas_index' => $gasIndex,
                    'reported_interval' => 60,
                    'uptime_seconds' => 86400 - $minutesAgo * 60,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            TelemetryReading::query()->upsert($rows, ['device_id', 'recorded_at']);
        }

        if ($bedroom->readings()->count() === 0) {
            $now = now()->startOfMinute();
            TelemetryReading::query()->create([
                'device_id' => $bedroom->id,
                'recorded_at' => $now->copy()->subMinutes(12),
                'temperature' => 23,
                'humidity' => 58,
                'gas_mv' => 390,
                'gas_index' => null,
                'reported_interval' => 60,
                'uptime_seconds' => 14200,
            ]);
        }
    }
}
