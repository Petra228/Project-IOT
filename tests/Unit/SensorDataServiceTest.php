<?php

use App\Models\Device;
use App\Models\TelemetryReading;
use App\Services\SensorDataService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('incrementally syncs ThingSpeak field1-5 feeds and skips gas_index during warm-up', function (): void {
    Http::fake([
        'https://api.thingspeak.com/channels/999001/feeds.json*' => Http::response([
            'feeds' => [
                [
                    'created_at' => now()->subMinutes(4)->utc()->format('Y-m-d\TH:i:s\Z'),
                    'field1' => '25',
                    'field2' => '55',
                    'field3' => '500',
                    'field4' => '60',
                    'field5' => '120',
                ],
                [
                    'created_at' => now()->subMinutes(1)->utc()->format('Y-m-d\TH:i:s\Z'),
                    'field1' => '26',
                    'field2' => '58',
                    'field3' => '600',
                    'field4' => '60',
                    'field5' => '300',
                ],
            ],
        ], 200),
    ]);

    $device = Device::factory()->create([
        'thingspeak_channel_id' => '999001',
        'gas_baseline_mv' => 400.0,
        'calibrated_at' => now()->subDay(),
        'last_synced_at' => null,
    ]);

    $result = app(SensorDataService::class)->syncDevice($device);

    expect($result)->toBe(['synced' => 2, 'apiError' => false]);

    $readings = TelemetryReading::query()->where('device_id', $device->id)->orderBy('recorded_at')->get();
    expect($readings)->toHaveCount(2)
        ->and($readings[0]->gas_index)->toBeNull()
        ->and($readings[1]->gas_index)->toBe(150);
});

it('falls back safely with apiError true when ThingSpeak fails', function (): void {
    Http::fake([
        'https://api.thingspeak.com/*' => Http::response('Service Unavailable', 503),
    ]);

    $device = Device::factory()->create([
        'thingspeak_channel_id' => '999002',
        'last_synced_at' => null,
    ]);

    $result = app(SensorDataService::class)->syncDevice($device);

    expect($result)->toBe(['synced' => 0, 'apiError' => true]);
});

it('builds all four dashboard chart windows with nulls for missing intervals', function (): void {
    $device = Device::factory()->create();

    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinutes(2),
        'temperature' => 25.0,
        'humidity' => 55.0,
        'gas_mv' => 500.0,
        'gas_index' => null,
    ]);

    $charts = app(SensorDataService::class)->buildDashboardCharts($device, [
        'date_format' => 'DMY',
        'timezone' => 'Asia/Jakarta',
        'temperature_unit' => 'c',
    ], 'mv');

    expect(array_keys($charts))->toBe(['weekly', 'monthly', 'daily', 'hourly'])
        ->and($charts['weekly']['totalIntervals'])->toBe(28)
        ->and($charts['monthly']['totalIntervals'])->toBe(30)
        ->and($charts['daily']['totalIntervals'])->toBe(24)
        ->and($charts['hourly']['totalIntervals'])->toBe(60)
        ->and(count($charts['hourly']['isoTimestamps']))->toBe(60)
        ->and($charts['hourly']['hasData'])->toBeTrue();

    $emptyValues = collect($charts['hourly']['temperatures'])->filter(fn ($value): bool => $value === null);
    expect($emptyValues->isNotEmpty())->toBeTrue();
});

it('calibrates clean-air baseline using median of post-warmup readings in last 15 minutes', function (): void {
    $device = Device::factory()->uncalibrated()->create([
        'last_seen_at' => now()->subSeconds(15),
    ]);

    // 1 warm-up reading (excluded) + 5 valid readings (median of 400, 410, 420, 430, 500 = 420)
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => now()->subMinutes(10),
        'gas_mv' => 999,
        'uptime_seconds' => 60,
    ]);

    foreach ([500, 410, 430, 400, 420] as $idx => $mv) {
        TelemetryReading::factory()->create([
            'device_id' => $device->id,
            'recorded_at' => now()->subMinutes(8 - $idx),
            'gas_mv' => $mv,
            'uptime_seconds' => 500,
        ]);
    }

    $res = app(SensorDataService::class)->calibrateBaseline($device);

    expect($res['ok'])->toBeTrue()
        ->and($res['baseline_mv'])->toBe(420.0);

    $device->refresh();
    expect($device->gas_baseline_mv)->toBe(420.0)
        ->and($device->calibrated_at)->not->toBeNull();
});

it('performs hybrid backfill of hourly averages and recent raw readings without triggering historical alerts', function (): void {
    Http::fake(function (Request $request) {
        $data = $request->data();

        if (($data['results'] ?? null) === 1) {
            return Http::response([
                'channel' => [
                    'created_at' => now()->subDays(2)->utc()->format('Y-m-d\TH:i:s\Z'),
                ],
                'feeds' => [],
            ], 200);
        }

        if (($data['average'] ?? null) === 60) {
            return Http::response([
                'feeds' => [
                    [
                        'created_at' => now()->subDays(5)->utc()->format('Y-m-d\TH:00:00\Z'),
                        'field1' => '25',
                        'field2' => '55',
                        'field3' => '420',
                    ],
                    [
                        'created_at' => now()->subDays(4)->utc()->format('Y-m-d\TH:00:00\Z'),
                        'field1' => null,
                        'field2' => null,
                        'field3' => null,
                    ],
                ],
            ], 200);
        }

        return Http::response([
            'feeds' => [
                [
                    'created_at' => now()->subMinutes(10)->utc()->format('Y-m-d\TH:i:s\Z'),
                    'field1' => '26',
                    'field2' => '58',
                    'field3' => '450',
                    'field4' => '60',
                    'field5' => '900',
                ],
            ],
        ], 200);
    });

    $device = Device::factory()->create([
        'thingspeak_channel_id' => '999003',
        'last_seen_at' => null,
        'last_evaluated_at' => null,
    ]);

    $result = app(SensorDataService::class)->backfillDevice($device);

    expect($result)->toBe(['hourlySynced' => 1, 'rawSynced' => 1, 'apiError' => false])
        ->and($device->readings()->count())->toBe(2)
        ->and($device->fresh()->last_evaluated_at)->not->toBeNull();
});
