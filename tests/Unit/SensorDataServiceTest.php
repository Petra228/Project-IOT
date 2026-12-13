<?php

use App\Models\Device;
use App\Models\TelemetryReading;
use App\Services\SensorDataService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('maps ThingSpeak field3 directly to the air-quality index', function (): void {
    Http::fake([
        'https://api.thingspeak.com/channels/999001/feeds.json*' => Http::response([
            'feeds' => [
                [
                    'created_at' => now()->subMinutes(4)->utc()->format('Y-m-d\TH:i:s\Z'),
                    'field1' => '25',
                    'field2' => '55',
                    'field3' => '119',
                    'field4' => '420.5',
                ],
                [
                    'created_at' => now()->subMinutes(1)->utc()->format('Y-m-d\TH:i:s\Z'),
                    'field1' => '26',
                    'field2' => '58',
                    'field3' => '220',
                    'field4' => '510.2',
                ],
            ],
        ], 200),
    ]);

    $device = Device::factory()->create([
        'thingspeak_channel_id' => '999001',
        'last_synced_at' => null,
    ]);

    $result = app(SensorDataService::class)->syncDevice($device);

    expect($result)->toBe(['synced' => 2, 'apiError' => false]);

    $readings = TelemetryReading::query()->where('device_id', $device->id)->orderBy('recorded_at')->get();
    expect($readings)->toHaveCount(2)
        ->and($readings[0]->gas_index)->toBe(119)
        ->and($readings[0]->gas_mv)->toBe(420.5)
        ->and($readings[1]->gas_index)->toBe(220)
        ->and($readings[1]->gas_mv)->toBe(510.2);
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

it('retrieves ThingSpeak data according to the device retrieval interval', function (): void {
    Http::fake([
        'https://api.thingspeak.com/channels/999003/feeds.json*' => Http::response([
            'feeds' => [],
        ], 200),
    ]);

    $now = now();
    $device = Device::factory()->create([
        'thingspeak_channel_id' => '999003',
        'publish_interval' => 120,
        'last_synced_at' => $now,
    ]);

    $this->travelTo($now->copy()->addSeconds(119));
    $service = app(SensorDataService::class);
    expect($service->ensureFresh($device))->toBeFalse();
    Http::assertNothingSent();

    $this->travelTo($now->copy()->addSeconds(120));
    expect($service->ensureFresh($device))->toBeFalse();
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/channels/999003/feeds.json'));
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

it('does not recalibrate an index already calculated by the ESP32 firmware', function (): void {
    $device = Device::factory()->uncalibrated()->create();

    $res = app(SensorDataService::class)->calibrateBaseline($device);

    expect($res['ok'])->toBeFalse()
        ->and($res['message'])->toContain('Field 3');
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
