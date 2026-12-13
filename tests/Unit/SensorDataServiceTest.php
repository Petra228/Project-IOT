<?php

use App\Models\Device;
use App\Models\TelemetryReading;
use App\Services\SensorDataService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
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

it('heals internal multi-day gaps in 30-day historical coverage using 1-day chunks without refetching covered days', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));
    $nowUtc = CarbonImmutable::now('UTC');
    $coveredOldDay = $nowUtc->startOfDay()->subDays(29);
    $channelCreatedAt = $nowUtc->startOfDay()->subDays(35)->format('Y-m-d\TH:i:s\Z');

    $device = Device::factory()->create([
        'thingspeak_channel_id' => '999004',
        'last_seen_at' => $nowUtc,
    ]);

    // Seed an old reading on day -29 (trapping naive min(recorded_at) <= now-29d checks)
    // and a reading today, leaving days -28..-1 completely blank.
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => $coveredOldDay->addHours(12),
        'temperature' => 24.0,
    ]);
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => $nowUtc->subMinutes(5),
        'temperature' => 26.0,
    ]);

    $dailyRequests = [];
    $hourlyRequests = [];

    Http::fake(function (Request $request) use ($channelCreatedAt, &$dailyRequests, &$hourlyRequests) {
        $data = $request->data();
        $average = $data['average'] ?? null;
        $start = CarbonImmutable::parse((string) $data['start'], 'UTC');
        $end = CarbonImmutable::parse((string) $data['end'], 'UTC');

        if ($average === 'daily') {
            $dailyRequests[] = [$start, $end];

            return Http::response([
                'channel' => ['created_at' => $channelCreatedAt],
                'feeds' => [[
                    'created_at' => $start->addHours(12)->format('Y-m-d\TH:i:s\Z'),
                    'field1' => '25.5',
                    'field2' => '60',
                    'field3' => '110',
                    'field4' => '410',
                ]],
            ], 200);
        }

        if ($average === 60 || $average === '60') {
            $hourlyRequests[] = [$start, $end];

            return Http::response([
                'channel' => ['created_at' => $channelCreatedAt],
                'feeds' => [[
                    'created_at' => $start->addHours(6)->format('Y-m-d\TH:i:s\Z'),
                    'field1' => '27.0',
                    'field2' => '62',
                    'field3' => '125',
                    'field4' => '430',
                ]],
            ], 200);
        }

        return Http::response([
            'channel' => ['created_at' => $channelCreatedAt],
            'feeds' => [[
                'created_at' => $start->addMinutes(30)->format('Y-m-d\TH:i:s\Z'),
                'field1' => '28.0',
                'field2' => '64',
                'field3' => '130',
                'field4' => '440',
            ]],
        ], 200);
    });

    app(SensorDataService::class)->ensureHistoricalCoverage($device);

    expect($dailyRequests)->not->toBeEmpty()
        ->and($hourlyRequests)->not->toBeEmpty();

    foreach ($dailyRequests as [$start, $end]) {
        expect($start->diffInSeconds($end))->toBeLessThanOrEqual(86400)
            ->and($start->format('Y-m-d'))->not->toBe($coveredOldDay->format('Y-m-d'));
    }

    foreach ($hourlyRequests as [$start, $end]) {
        expect($start->diffInSeconds($end))->toBeLessThanOrEqual(86400);
    }

    // Internal gap days (e.g., 15 days ago and 3 days ago) should now be populated.
    expect($device->readings()->whereDate('recorded_at', $nowUtc->subDays(15)->format('Y-m-d'))->exists())->toBeTrue()
        ->and($device->readings()->whereDate('recorded_at', $nowUtc->subDays(3)->format('Y-m-d'))->exists())->toBeTrue();
});

it('retries failed historical hydration chunks on transient errors', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));
    $nowUtc = CarbonImmutable::now('UTC');
    $channelCreatedAt = $nowUtc->startOfDay()->subDays(30)->format('Y-m-d\TH:i:s\Z');

    $device1 = Device::factory()->create(['thingspeak_channel_id' => '999005']);
    $transientTargetDay = $nowUtc->startOfDay()->subDays(10)->format('Y-m-d');
    $attemptsByDay = [];

    Http::fake(function (Request $request) use ($channelCreatedAt, $transientTargetDay, &$attemptsByDay) {
        $data = $request->data();
        $start = CarbonImmutable::parse((string) $data['start'], 'UTC');
        $dayKey = $start->format('Y-m-d');
        $attemptsByDay[$dayKey] = ($attemptsByDay[$dayKey] ?? 0) + 1;

        if (($data['average'] ?? null) === 'daily' && $dayKey === $transientTargetDay && $attemptsByDay[$dayKey] === 1) {
            return Http::response('Temporarily Unavailable', 503);
        }

        return Http::response([
            'channel' => ['created_at' => $channelCreatedAt],
            'feeds' => [[
                'created_at' => $start->addHours(12)->format('Y-m-d\TH:i:s\Z'),
                'field1' => '25.0',
                'field2' => '55',
                'field3' => '100',
            ]],
        ], 200);
    });

    app(SensorDataService::class)->ensureHistoricalCoverage($device1);

    expect($attemptsByDay[$transientTargetDay])->toBeGreaterThanOrEqual(2)
        ->and($device1->readings()->whereDate('recorded_at', $transientTargetDay)->exists())->toBeTrue();
});

it('uses a short cooldown when a historical hydration chunk remains unavailable', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));
    $nowUtc = CarbonImmutable::now('UTC');
    $channelCreatedAt = $nowUtc->startOfDay()->subDays(30)->format('Y-m-d\TH:i:s\Z');

    $device2 = Device::factory()->create(['thingspeak_channel_id' => '999006']);
    $failingDay = $nowUtc->startOfDay()->subDays(12)->format('Y-m-d');
    $failPhase = true;

    Http::fake(function (Request $request) use ($channelCreatedAt, $failingDay, &$failPhase) {
        $data = $request->data();
        $start = CarbonImmutable::parse((string) $data['start'], 'UTC');
        $dayKey = $start->format('Y-m-d');

        if ($failPhase && ($data['average'] ?? null) === 'daily' && $dayKey === $failingDay) {
            return Http::response('Gateway Timeout', 504);
        }

        return Http::response([
            'channel' => ['created_at' => $channelCreatedAt],
            'feeds' => [[
                'created_at' => $start->addHours(12)->format('Y-m-d\TH:i:s\Z'),
                'field1' => '25.0',
                'field2' => '55',
                'field3' => '100',
            ]],
        ], 200);
    });

    $service = app(SensorDataService::class);
    $service->ensureHistoricalCoverage($device2);
    expect($device2->readings()->whereDate('recorded_at', $failingDay)->exists())->toBeFalse()
        ->and(Cache::has("thingspeak:history_hydrated:v2:{$device2->id}"))->toBeTrue();

    // After 3 minutes the short cooldown expires and re-hydration heals the missed day.
    $failPhase = false;
    $this->travel(3)->minutes();
    $service->ensureHistoricalCoverage($device2);

    expect($device2->readings()->whereDate('recorded_at', $failingDay)->exists())->toBeTrue();
});
