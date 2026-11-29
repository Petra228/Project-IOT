<?php

namespace App\Services;

use App\Models\Device;
use App\Models\TelemetryReading;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SensorDataService
{
    public function __construct(
        private readonly TalkBackService $talkBackService,
    ) {}

    /**
     * Incrementally sync ThingSpeak channel feeds into telemetry_readings.
     *
     * @return array{synced: int, apiError: bool}
     */
    public function syncDevice(Device $device): array
    {
        if (empty($device->thingspeak_channel_id)) {
            $this->talkBackService->reconcileCommands($device);

            return ['synced' => 0, 'apiError' => false];
        }

        $baseUrl = rtrim((string) config('services.thingspeak.base_url', 'https://api.thingspeak.com'), '/');
        $timeout = (int) config('aeromonitor.http_timeout', 8);
        $readApiKey = $this->resolveReadApiKey($device);

        $latestRecordedAt = $device->readings()->max('recorded_at');
        $query = [];

        if ($latestRecordedAt !== null) {
            $query['start'] = CarbonImmutable::parse($latestRecordedAt, 'UTC')
                ->addSecond()
                ->format('Y-m-d\TH:i:s\Z');
            $query['results'] = 8000;
        } else {
            // Pull up to the last 24 hours on initial sync so hourly/daily charts populate immediately.
            $query['start'] = CarbonImmutable::now('UTC')
                ->subDay()
                ->format('Y-m-d\TH:i:s\Z');
            $query['results'] = 8000;
        }

        if ($readApiKey !== null) {
            $query['api_key'] = $readApiKey;
        }

        try {
            $feedsUrl = "{$baseUrl}/channels/{$device->thingspeak_channel_id}/feeds.json";
            $response = Http::timeout($timeout)
                ->withOptions(TalkBackService::httpOptions())
                ->get($feedsUrl, $query);

            if (! $response->successful()) {
                Log::warning('ThingSpeak feed sync returned non-2xx response.', [
                    'device_id' => $device->id,
                    'status_code' => $response->status(),
                ]);

                $this->talkBackService->reconcileCommands($device);

                return ['synced' => 0, 'apiError' => true];
            }

            $channelMeta = $response->json('channel', []);
            if (! is_array($channelMeta)) {
                $channelMeta = [];
            }

            $feeds = $response->json('feeds', []);
            if (! is_array($feeds)) {
                $feeds = [];
            }

            // If initial 24h window was empty (inactive channel), fall back to latest 200 entries.
            if ($latestRecordedAt === null && $feeds === []) {
                $fallbackQuery = ['results' => 200];
                if ($readApiKey !== null) {
                    $fallbackQuery['api_key'] = $readApiKey;
                }

                $fallbackResponse = Http::timeout($timeout)
                    ->withOptions(TalkBackService::httpOptions())
                    ->get($feedsUrl, $fallbackQuery);

                if ($fallbackResponse->successful()) {
                    $channelMeta = is_array($fallbackResponse->json('channel', [])) ? $fallbackResponse->json('channel', []) : $channelMeta;
                    $feeds = is_array($fallbackResponse->json('feeds', [])) ? $fallbackResponse->json('feeds', []) : [];
                }
            }

            $now = now();
            $parsed = $this->parseFeedRows($device, $feeds, $now, false, $channelMeta);
            $rows = $parsed['rows'];
            $maxRecordedAt = $this->laterTimestamp(
                $device->last_seen_at ? CarbonImmutable::instance($device->last_seen_at)->utc() : null,
                $parsed['maxRecordedAt']
            );

            $this->upsertReadings($rows);

            $device->forceFill([
                'last_synced_at' => $now,
                'last_seen_at' => $maxRecordedAt ?? $device->last_seen_at,
            ])->save();

            $this->talkBackService->reconcileCommands($device);

            return ['synced' => count($rows), 'apiError' => false];
        } catch (Throwable $exception) {
            Log::warning('ThingSpeak feed sync failed.', [
                'device_id' => $device->id,
                'error' => $exception->getMessage(),
            ]);

            $this->talkBackService->reconcileCommands($device);

            return ['synced' => 0, 'apiError' => true];
        }
    }

    public function ensureFresh(Device $device): bool
    {
        $freshness = (int) config('aeromonitor.sync_freshness_seconds', 15);

        if ($device->last_synced_at === null || $device->last_synced_at->lte(now()->subSeconds($freshness))) {
            $syncResult = $this->syncDevice($device);

            if (! $syncResult['apiError']) {
                $this->ensureHistoricalCoverage($device);
            }

            return $syncResult['apiError'];
        }

        return false;
    }

    /**
     * Build the Dashboard overview payload matching PRD §9.
     *
     * @param  array{date_format: string, timezone: string, temperature_unit: string}  $prefs
     * @return array{
     *     temperature: int|null,
     *     humidity: int|null,
     *     gasIndex: int|null,
     *     gasMv: int|null,
     *     status: array{
     *         temperature: array{label: string, tone: string},
     *         humidity: array{label: string, tone: string},
     *         gas: array{label: string, tone: string}
     *     },
     *     online: bool,
     *     lastSeenAt: string|null,
     *     lastSyncedAt: string|null,
     *     publishInterval: int,
     *     apiError: bool,
     *     series: array{
     *         labels: list<string>,
     *         temperatures: list<int|null>,
     *         humidities: list<int|null>,
     *         gas: list<int|null>,
     *         gasUnit: string
     *     },
     *     charts: array<string, mixed>
     * }
     */
    public function getOverview(Device $device, string $range, array $prefs): array
    {
        $apiError = $this->ensureFresh($device);
        $range = in_array($range, ['live', '1d', '3d', '7d', '30d'], true) ? $range : 'live';

        $latest = $device->readings()->latest('recorded_at')->first();
        $hasBaseline = $device->gas_baseline_mv !== null && $device->gas_baseline_mv > 0;
        $gasUnit = $hasBaseline ? 'index' : 'mv';

        $series = $this->buildOverviewSeries($device, $range, $prefs, $gasUnit);
        $charts = $this->buildDashboardCharts($device, $prefs, $gasUnit);

        return [
            'temperature' => UnitConverter::displayTemperature($latest?->temperature, $prefs['temperature_unit']),
            'humidity' => UnitConverter::displayHumidity($latest?->humidity),
            'gasIndex' => $latest?->gas_index,
            'gasMv' => $latest?->gas_mv !== null ? (int) round($latest->gas_mv) : null,
            'status' => [
                'temperature' => UnitConverter::temperatureStatus($latest?->temperature),
                'humidity' => UnitConverter::humidityStatus($latest?->humidity),
                'gas' => UnitConverter::gasStatus($latest?->gas_index, $hasBaseline, $latest?->uptime_seconds),
            ],
            'online' => $device->isOnline(),
            'lastSeenAt' => UnitConverter::formatDate($device->last_seen_at, $prefs['date_format'], $prefs['timezone']),
            'lastSyncedAt' => UnitConverter::formatDate($device->last_synced_at, $prefs['date_format'], $prefs['timezone']),
            'publishInterval' => (int) $device->publish_interval,
            'apiError' => $apiError,
            'series' => $series,
            'charts' => $charts,
        ];
    }

    /**
     * Build Historical Data payload (hourly table, summary, daily chart) matching PRD §9 & FR-2.
     *
     * @param  list<string>  $metrics
     * @param  array{date_format: string, timezone: string, temperature_unit: string}  $prefs
     * @return array<string, mixed>
     */
    public function getHistory(
        Device $device,
        CarbonImmutable $fromLocal,
        CarbonImmutable $toLocal,
        array $metrics,
        int $page,
        array $prefs
    ): array {
        $tz = $prefs['timezone'];
        $unit = $prefs['temperature_unit'];
        $hasBaseline = $device->gas_baseline_mv !== null && $device->gas_baseline_mv > 0;
        $gasUnit = $hasBaseline ? 'index' : 'mv';

        $fromUtc = CarbonImmutable::parse($fromLocal->format('Y-m-d'), $tz)->startOfDay()->utc();
        $toUtc = CarbonImmutable::parse($toLocal->format('Y-m-d'), $tz)->endOfDay()->utc();

        $this->ensureHistoryRangeCoverage($device, $fromUtc, $toUtc);

        $startUtc = $fromUtc;
        $endUtc = CarbonImmutable::parse($toLocal->format('Y-m-d'), $tz)->endOfDay()->utc();

        $readings = $device->readings()
            ->whereBetween('recorded_at', [$startUtc, $endUtc])
            ->orderBy('recorded_at')
            ->get();

        $allHourly = $this->aggregateHourlyBuckets($readings, $prefs, $gasUnit);
        $perPage = (int) config('aeromonitor.history_per_page', 24);
        $total = $allHourly->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $lastPage));

        $rows = $allHourly
            ->slice(($page - 1) * $perPage, $perPage)
            ->values()
            ->map(function (array $bucket) use ($metrics): array {
                $row = [
                    'timestamp' => $bucket['timestamp'],
                    'label' => $bucket['label'],
                ];

                if (in_array('temperature', $metrics, true)) {
                    $row['temperature'] = $bucket['temperature'];
                }

                if (in_array('humidity', $metrics, true)) {
                    $row['humidity'] = $bucket['humidity'];
                }

                if (in_array('gas_index', $metrics, true)) {
                    $row['gasIndex'] = $bucket['gas_index'];
                    $row['gasMv'] = $bucket['gas_mv'];
                    $row['gasStatus'] = $bucket['gas_status'];
                }

                return $row;
            })
            ->all();

        $summary = [];
        if (in_array('temperature', $metrics, true)) {
            $summary['temperature'] = $this->computeSummaryMetric(
                $readings->pluck('temperature')->filter(fn ($v): bool => $v !== null)
                    ->map(fn (float $v): int => (int) UnitConverter::displayTemperature($v, $unit))
            );
        }
        if (in_array('humidity', $metrics, true)) {
            $summary['humidity'] = $this->computeSummaryMetric(
                $readings->pluck('humidity')->filter(fn ($v): bool => $v !== null)
                    ->map(fn (float $v): int => (int) UnitConverter::displayHumidity($v))
            );
        }
        if (in_array('gas_index', $metrics, true)) {
            $summary['gas_index'] = $this->computeSummaryMetric(
                $readings->pluck($gasUnit === 'index' ? 'gas_index' : 'gas_mv')
                    ->filter(fn ($v): bool => $v !== null)
                    ->map(fn ($v): int => (int) round((float) $v))
            );
        }

        $daily = $this->buildDailySeries($readings, $fromLocal, $toLocal, $prefs, $gasUnit);

        return [
            'rows' => $rows,
            'pagination' => [
                'page' => $page,
                'lastPage' => $lastPage,
                'total' => $total,
            ],
            'summary' => $summary,
            'daily' => $daily,
            'gasUnit' => $gasUnit,
        ];
    }

    /**
     * Return all hourly buckets (newest first) for CSV export.
     *
     * @param  array{date_format: string, timezone: string, temperature_unit: string}  $prefs
     * @return Collection<int, array<string, mixed>>
     */
    public function getHistoryHourlyBuckets(
        Device $device,
        CarbonImmutable $fromLocal,
        CarbonImmutable $toLocal,
        array $prefs
    ): Collection {
        $tz = $prefs['timezone'];
        $hasBaseline = $device->gas_baseline_mv !== null && $device->gas_baseline_mv > 0;
        $gasUnit = $hasBaseline ? 'index' : 'mv';

        $startUtc = CarbonImmutable::parse($fromLocal->format('Y-m-d'), $tz)->startOfDay()->utc();
        $endUtc = CarbonImmutable::parse($toLocal->format('Y-m-d'), $tz)->endOfDay()->utc();

        $readings = $device->readings()
            ->whereBetween('recorded_at', [$startUtc, $endUtc])
            ->orderBy('recorded_at')
            ->get();

        return $this->aggregateHourlyBuckets($readings, $prefs, $gasUnit);
    }

    /**
     * Capture the clean-air MQ-135 baseline from the last 15 minutes of post-warmup readings (PRD §5.3).
     *
     * @return array{ok: bool, message: string, baseline_mv?: float}
     */
    public function calibrateBaseline(Device $device): array
    {
        if (! $device->isOnline()) {
            return [
                'ok' => false,
                'message' => 'Device is offline. Bring the unit online in fresh air before calibrating.',
            ];
        }

        $windowMinutes = (int) config('aeromonitor.calibration_window_minutes', 15);
        $minReadings = (int) config('aeromonitor.calibration_min_readings', 5);
        $warmupSeconds = (int) config('aeromonitor.warmup_seconds', 180);

        $recent = $device->readings()
            ->where('recorded_at', '>=', now()->subMinutes($windowMinutes))
            ->whereNotNull('gas_mv')
            ->get();

        $eligible = $recent->filter(function (TelemetryReading $reading) use ($warmupSeconds): bool {
            return $reading->uptime_seconds === null || $reading->uptime_seconds >= $warmupSeconds;
        });

        if ($eligible->count() < $minReadings) {
            $reason = $recent->count() >= $minReadings
                ? 'Sensor is still warming up (readings with uptime under 3 minutes are excluded).'
                : "At least {$minReadings} readings from the last {$windowMinutes} minutes are required (found {$eligible->count()}).";

            return [
                'ok' => false,
                'message' => $reason,
            ];
        }

        $values = $eligible->pluck('gas_mv')
            ->map(fn ($v): float => (float) $v)
            ->sort()
            ->values();

        $count = $values->count();
        $mid = intdiv($count, 2);
        $median = $count % 2 === 1
            ? $values[$mid]
            : ($values[$mid - 1] + $values[$mid]) / 2.0;

        if ($median <= 0) {
            return [
                'ok' => false,
                'message' => 'Captured gas voltage median must be greater than 0 mV.',
            ];
        }

        $baseline = round($median, 2);

        $device->forceFill([
            'gas_baseline_mv' => $baseline,
            'calibrated_at' => now(),
        ])->save();

        return [
            'ok' => true,
            'message' => "Clean-air baseline calibrated at {$baseline} mV.",
            'baseline_mv' => $baseline,
        ];
    }

    /**
     * @param  array{date_format: string, timezone: string, temperature_unit: string}  $prefs
     * @return array{
     *     labels: list<string>,
     *     temperatures: list<int|null>,
     *     humidities: list<int|null>,
     *     gas: list<int|null>,
     *     gasUnit: string
     * }
     */
    private function buildOverviewSeries(Device $device, string $range, array $prefs, string $gasUnit): array
    {
        $tz = $prefs['timezone'];
        $unit = $prefs['temperature_unit'];
        $nowUtc = CarbonImmutable::now('UTC');

        $cutoff = match ($range) {
            '1d' => $nowUtc->subDay(),
            '3d' => $nowUtc->subDays(3),
            '7d' => $nowUtc->subDays(7),
            '30d' => $nowUtc->subDays(30),
            default => $nowUtc->subMinutes(60),
        };

        $readings = $device->readings()
            ->where('recorded_at', '>=', $cutoff)
            ->orderBy('recorded_at')
            ->get();

        if ($range === 'live') {
            $labels = [];
            $temperatures = [];
            $humidities = [];
            $gas = [];

            foreach ($readings as $reading) {
                $local = CarbonImmutable::instance($reading->recorded_at)->setTimezone($tz);
                $labels[] = $local->format('H:i');
                $temperatures[] = UnitConverter::displayTemperature($reading->temperature, $unit);
                $humidities[] = UnitConverter::displayHumidity($reading->humidity);
                $gas[] = $gasUnit === 'index'
                    ? $reading->gas_index
                    : ($reading->gas_mv !== null ? (int) round($reading->gas_mv) : null);
            }

            return [
                'labels' => $labels,
                'temperatures' => $temperatures,
                'humidities' => $humidities,
                'gas' => $gas,
                'gasUnit' => $gasUnit,
            ];
        }

        if ($range === '30d') {
            $nowLocal = CarbonImmutable::now($tz);
            $monthStart = $nowLocal->startOfDay()->subDays(29);
            $bucketsByDay = [];

            foreach ($readings as $reading) {
                $local = CarbonImmutable::instance($reading->recorded_at)->setTimezone($tz);
                $bucketsByDay[$local->format('Y-m-d')][] = $reading;
            }

            $labels = [];
            $temperatures = [];
            $humidities = [];
            $gas = [];

            for ($dayIndex = 0; $dayIndex < 30; $dayIndex++) {
                $day = $monthStart->addDays($dayIndex);
                $items = $bucketsByDay[$day->format('Y-m-d')] ?? [];

                $labels[] = $day->format('d M');

                if ($items === []) {
                    $temperatures[] = null;
                    $humidities[] = null;
                    $gas[] = null;
                    continue;
                }

                $collection = collect($items);
                $tempAvg = $collection->pluck('temperature')->filter(fn ($v): bool => $v !== null)->avg();
                $humAvg = $collection->pluck('humidity')->filter(fn ($v): bool => $v !== null)->avg();
                $gasAvg = $collection->pluck($gasUnit === 'index' ? 'gas_index' : 'gas_mv')
                    ->filter(fn ($v): bool => $v !== null)
                    ->avg();

                $temperatures[] = $tempAvg !== null ? UnitConverter::displayTemperature((float) $tempAvg, $unit) : null;
                $humidities[] = $humAvg !== null ? UnitConverter::displayHumidity((float) $humAvg) : null;
                $gas[] = $gasAvg !== null ? (int) round((float) $gasAvg) : null;
            }

            return [
                'labels' => $labels,
                'temperatures' => $temperatures,
                'humidities' => $humidities,
                'gas' => $gas,
                'gasUnit' => $gasUnit,
            ];
        }

        $bucketMinutes = match ($range) {
            '1d' => 15,
            '3d' => 30,
            '7d' => 60,
            default => 15,
        };

        $bucketSeconds = $bucketMinutes * 60;
        $buckets = [];
        foreach ($readings as $reading) {
            $local = CarbonImmutable::instance($reading->recorded_at)->setTimezone($tz);
            $offset = $local->getOffset();
            $localEpoch = $local->getTimestamp() + $offset;
            $alignedLocalEpoch = intdiv($localEpoch, $bucketSeconds) * $bucketSeconds;
            $utcEpoch = $alignedLocalEpoch - $offset;
            $buckets[$utcEpoch][] = $reading;
        }

        ksort($buckets);

        $labels = [];
        $temperatures = [];
        $humidities = [];
        $gas = [];

        foreach ($buckets as $epoch => $items) {
            $bucketTime = CarbonImmutable::createFromTimestamp($epoch, $tz);
            $labels[] = $range === '1d' ? $bucketTime->format('H:i') : $bucketTime->format('d M H:i');

            $collection = collect($items);
            $tempAvg = $collection->pluck('temperature')->filter(fn ($v): bool => $v !== null)->avg();
            $humAvg = $collection->pluck('humidity')->filter(fn ($v): bool => $v !== null)->avg();
            $gasAvg = $collection->pluck($gasUnit === 'index' ? 'gas_index' : 'gas_mv')
                ->filter(fn ($v): bool => $v !== null)
                ->avg();

            $temperatures[] = $tempAvg !== null ? UnitConverter::displayTemperature((float) $tempAvg, $unit) : null;
            $humidities[] = $humAvg !== null ? UnitConverter::displayHumidity((float) $humAvg) : null;
            $gas[] = $gasAvg !== null ? (int) round((float) $gasAvg) : null;
        }

        return [
            'labels' => $labels,
            'temperatures' => $temperatures,
            'humidities' => $humidities,
            'gas' => $gas,
            'gasUnit' => $gasUnit,
        ];
    }

    /**
     * Build the four dashboard charts (Weekly 6h, Monthly 1d, Daily 1h, Hourly 1m) chronologically.
     * Missing intervals remain null rather than fabricated or coerced to zero.
     *
     * @param  array{date_format: string, timezone: string, temperature_unit: string}  $prefs
     * @return array<string, array{
     *     key: string,
     *     title: string,
     *     rangeLabel: string,
     *     intervalLabel: string,
     *     labels: list<string>,
     *     timestamps: list<string>,
     *     isoTimestamps: list<string|null>,
     *     temperatures: list<float|null>,
     *     humidities: list<float|null>,
     *     gas: list<int|null>,
     *     gasUnit: string,
     *     hasData: bool,
     *     pointCount: int,
     *     totalIntervals: int,
     *     latestReadingAt: string|null
     * }>
     */
    public function buildDashboardCharts(Device $device, array $prefs, string $gasUnit): array
    {
        $tz = $prefs['timezone'];
        $unit = $prefs['temperature_unit'];
        $datePattern = UnitConverter::phpDatePattern($prefs['date_format']);
        $nowLocal = CarbonImmutable::now($tz);

        $monthlyStart = $nowLocal->startOfDay()->subDays(29);
        $readings = $device->readings()
            ->where('recorded_at', '>=', $monthlyStart->utc())
            ->orderBy('recorded_at')
            ->get(['recorded_at', 'temperature', 'humidity', 'gas_mv', 'gas_index']);

        $parsedReadings = $readings->map(function (TelemetryReading $reading) use ($tz): array {
            $local = CarbonImmutable::instance($reading->recorded_at)->setTimezone($tz);

            return [
                'local' => $local,
                'temperature' => $reading->temperature,
                'humidity' => $reading->humidity,
                'gas_mv' => $reading->gas_mv,
                'gas_index' => $reading->gas_index,
            ];
        });

        return [
            'weekly' => $this->buildIntervalChart(
                key: 'weekly',
                title: 'Weekly Data',
                rangeLabel: 'Last 7 days',
                intervalLabel: 'Every 6 hours',
                readings: $parsedReadings,
                slotCount: 28,
                slotStart: $nowLocal->setTime(intdiv($nowLocal->hour, 6) * 6, 0, 0)->subHours(27 * 6),
                stepMethod: 'addHours',
                stepSize: 6,
                bucketResolver: fn (CarbonImmutable $local): string => $local->format('Y-m-d').sprintf(' %02d:00', intdiv($local->hour, 6) * 6),
                slotKeyResolver: fn (CarbonImmutable $slot): string => $slot->format('Y-m-d H:i'),
                labelFormatter: fn (CarbonImmutable $slot): string => $slot->format('d M H:i'),
                hierarchicalHourly: true,
                datePattern: $datePattern,
                unit: $unit,
                gasUnit: $gasUnit
            ),
            'monthly' => $this->buildIntervalChart(
                key: 'monthly',
                title: 'Monthly Data',
                rangeLabel: 'Last 30 days',
                intervalLabel: 'Every 1 day',
                readings: $parsedReadings,
                slotCount: 30,
                slotStart: $monthlyStart,
                stepMethod: 'addDays',
                stepSize: 1,
                bucketResolver: fn (CarbonImmutable $local): string => $local->format('Y-m-d'),
                slotKeyResolver: fn (CarbonImmutable $slot): string => $slot->format('Y-m-d'),
                labelFormatter: fn (CarbonImmutable $slot): string => $slot->format('d M'),
                hierarchicalHourly: true,
                datePattern: $datePattern,
                unit: $unit,
                gasUnit: $gasUnit
            ),
            'daily' => $this->buildIntervalChart(
                key: 'daily',
                title: 'Daily Data',
                rangeLabel: 'Last 24 hours',
                intervalLabel: 'Every 1 hour',
                readings: $parsedReadings,
                slotCount: 24,
                slotStart: $nowLocal->startOfHour()->subHours(23),
                stepMethod: 'addHours',
                stepSize: 1,
                bucketResolver: fn (CarbonImmutable $local): string => $local->format('Y-m-d H:00'),
                slotKeyResolver: fn (CarbonImmutable $slot): string => $slot->format('Y-m-d H:00'),
                labelFormatter: fn (CarbonImmutable $slot, int $index): string => ($slot->hour === 0 || $index === 0)
                    ? $slot->format('d M H:i')
                    : $slot->format('H:i'),
                hierarchicalHourly: false,
                datePattern: $datePattern,
                unit: $unit,
                gasUnit: $gasUnit
            ),
            'hourly' => $this->buildIntervalChart(
                key: 'hourly',
                title: 'Hourly Data',
                rangeLabel: 'Last 1 hour',
                intervalLabel: 'Every 1 minute',
                readings: $parsedReadings,
                slotCount: 60,
                slotStart: $nowLocal->startOfMinute()->subMinutes(59),
                stepMethod: 'addMinutes',
                stepSize: 1,
                bucketResolver: fn (CarbonImmutable $local): string => $local->format('Y-m-d H:i'),
                slotKeyResolver: fn (CarbonImmutable $slot): string => $slot->format('Y-m-d H:i'),
                labelFormatter: fn (CarbonImmutable $slot): string => $slot->format('H:i'),
                hierarchicalHourly: false,
                datePattern: $datePattern,
                unit: $unit,
                gasUnit: $gasUnit
            ),
        ];
    }

    /**
     * @param  Collection<int, array{local: CarbonImmutable, temperature: ?float, humidity: ?float, gas_mv: ?float, gas_index: ?int}>  $readings
     * @param  callable(CarbonImmutable): string  $bucketResolver
     * @param  callable(CarbonImmutable): string  $slotKeyResolver
     * @param  callable(CarbonImmutable, int): string  $labelFormatter
     * @return array{
     *     key: string,
     *     title: string,
     *     rangeLabel: string,
     *     intervalLabel: string,
     *     labels: list<string>,
     *     timestamps: list<string>,
     *     isoTimestamps: list<string|null>,
     *     temperatures: list<float|null>,
     *     humidities: list<float|null>,
     *     gas: list<int|null>,
     *     gasUnit: string,
     *     hasData: bool,
     *     pointCount: int,
     *     totalIntervals: int,
     *     latestReadingAt: string|null
     * }
     */
    private function buildIntervalChart(
        string $key,
        string $title,
        string $rangeLabel,
        string $intervalLabel,
        Collection $readings,
        int $slotCount,
        CarbonImmutable $slotStart,
        string $stepMethod,
        int $stepSize,
        callable $bucketResolver,
        callable $slotKeyResolver,
        callable $labelFormatter,
        bool $hierarchicalHourly,
        string $datePattern,
        string $unit,
        string $gasUnit
    ): array {
        $windowReadings = $readings->filter(
            fn (array $item): bool => $item['local']->greaterThanOrEqualTo($slotStart)
        );

        $grouped = $windowReadings->groupBy(fn (array $item): string => $bucketResolver($item['local']));

        $labels = [];
        $timestamps = [];
        $isoTimestamps = [];
        $temperatures = [];
        $humidities = [];
        $gas = [];
        $pointCount = 0;
        $latestReadingAt = null;

        for ($i = 0; $i < $slotCount; $i++) {
            $slot = $slotStart->{$stepMethod}($i * $stepSize);
            $slotKey = $slotKeyResolver($slot);
            $items = $grouped->get($slotKey);

            if ($items === null || $items->isEmpty()) {
                $labels[] = $labelFormatter($slot, $i);
                $timestamps[] = $slot->format($datePattern.' H:i').' (No readings)';
                $isoTimestamps[] = null;
                $temperatures[] = null;
                $humidities[] = null;
                $gas[] = null;

                continue;
            }

            $firstLocal = $items->first()['local'];
            $lastLocal = $items->last()['local'];

            if ($key === 'hourly') {
                $labels[] = $lastLocal->format('H:i');
                $timestamps[] = $lastLocal->format($datePattern.' H:i:s');
            } elseif ($key === 'monthly') {
                $labels[] = $labelFormatter($slot, $i);
                $timestamps[] = $lastLocal->format($datePattern).' (latest '.$lastLocal->format('H:i').')';
            } else {
                $labels[] = $labelFormatter($slot, $i);
                $timestamps[] = $items->count() === 1
                    ? $lastLocal->format($datePattern.' H:i:s')
                    : $firstLocal->format($datePattern.' H:i').' - '.$lastLocal->format('H:i');
            }

            $isoTimestamps[] = $lastLocal->toIso8601String();
            $latestReadingAt = $lastLocal->format($datePattern.' H:i:s');

            if ($hierarchicalHourly) {
                $hourlyMeans = $items->groupBy(fn (array $item): string => $item['local']->format('Y-m-d H:00'))
                    ->map(fn (Collection $hourItems): array => $this->averageItemMetrics($hourItems, $gasUnit));

                $tempAvg = $hourlyMeans->pluck('temperature')->filter(fn ($v): bool => $v !== null)->avg();
                $humAvg = $hourlyMeans->pluck('humidity')->filter(fn ($v): bool => $v !== null)->avg();
                $gasAvg = $hourlyMeans->pluck('gas')->filter(fn ($v): bool => $v !== null)->avg();
            } else {
                $averages = $this->averageItemMetrics($items, $gasUnit);
                $tempAvg = $averages['temperature'];
                $humAvg = $averages['humidity'];
                $gasAvg = $averages['gas'];
            }

            $tempDisplay = $tempAvg !== null
                ? round((float) ($unit === 'f' ? UnitConverter::celsiusToFahrenheit((float) $tempAvg) : $tempAvg), 1)
                : null;
            $humDisplay = $humAvg !== null ? round((float) $humAvg, 1) : null;
            $gasDisplay = $gasAvg !== null ? (int) round((float) $gasAvg) : null;

            $temperatures[] = $tempDisplay;
            $humidities[] = $humDisplay;
            $gas[] = $gasDisplay;

            if ($tempDisplay !== null || $humDisplay !== null || $gasDisplay !== null) {
                $pointCount++;
            }
        }

        return [
            'key' => $key,
            'title' => $title,
            'rangeLabel' => $rangeLabel,
            'intervalLabel' => $intervalLabel,
            'labels' => $labels,
            'timestamps' => $timestamps,
            'isoTimestamps' => $isoTimestamps,
            'temperatures' => $temperatures,
            'humidities' => $humidities,
            'gas' => $gas,
            'gasUnit' => $gasUnit,
            'hasData' => $pointCount > 0,
            'pointCount' => $pointCount,
            'totalIntervals' => $slotCount,
            'latestReadingAt' => $latestReadingAt,
        ];
    }

    /**
     * @param  Collection<int, array{local: CarbonImmutable, temperature: ?float, humidity: ?float, gas_mv: ?float, gas_index: ?int}>  $items
     * @return array{temperature: ?float, humidity: ?float, gas: ?float}
     */
    private function averageItemMetrics(Collection $items, string $gasUnit): array
    {
        $tempValues = $items->pluck('temperature')->filter(fn ($v): bool => $v !== null);
        $humValues = $items->pluck('humidity')->filter(fn ($v): bool => $v !== null);
        $gasField = $gasUnit === 'index' ? 'gas_index' : 'gas_mv';
        $gasValues = $items->pluck($gasField)->filter(fn ($v): bool => $v !== null);

        return [
            'temperature' => $tempValues->isNotEmpty() ? (float) $tempValues->avg() : null,
            'humidity' => $humValues->isNotEmpty() ? (float) $humValues->avg() : null,
            'gas' => $gasValues->isNotEmpty() ? (float) $gasValues->avg() : null,
        ];
    }

    /**
     * @param  Collection<int, TelemetryReading>  $readings
     * @param  array{date_format: string, timezone: string, temperature_unit: string}  $prefs
     * @return Collection<int, array<string, mixed>>
     */
    private function aggregateHourlyBuckets(Collection $readings, array $prefs, string $gasUnit): Collection
    {
        $tz = $prefs['timezone'];
        $unit = $prefs['temperature_unit'];
        $datePattern = UnitConverter::phpDatePattern($prefs['date_format']);

        $grouped = $readings->groupBy(function (TelemetryReading $reading) use ($tz): string {
            return CarbonImmutable::instance($reading->recorded_at)->setTimezone($tz)->format('Y-m-d H:00');
        });

        return $grouped
            ->sortKeysDesc()
            ->map(function (Collection $items, string $hourKey) use ($tz, $unit, $datePattern, $gasUnit): array {
                $localHour = CarbonImmutable::createFromFormat('Y-m-d H:i', $hourKey, $tz);
                $tempAvg = $items->pluck('temperature')->filter(fn ($v): bool => $v !== null)->avg();
                $humAvg = $items->pluck('humidity')->filter(fn ($v): bool => $v !== null)->avg();
                $gasIndexAvg = $items->pluck('gas_index')->filter(fn ($v): bool => $v !== null)->avg();
                $gasMvAvg = $items->pluck('gas_mv')->filter(fn ($v): bool => $v !== null)->avg();

                $gasIndexInt = $gasIndexAvg !== null ? (int) round((float) $gasIndexAvg) : null;

                return [
                    'timestamp' => $hourKey,
                    'label' => $localHour->format($datePattern.' H:i'),
                    'temperature' => $tempAvg !== null ? UnitConverter::displayTemperature((float) $tempAvg, $unit) : null,
                    'humidity' => $humAvg !== null ? UnitConverter::displayHumidity((float) $humAvg) : null,
                    'gas_index' => $gasIndexInt,
                    'gas_mv' => $gasMvAvg !== null ? (int) round((float) $gasMvAvg) : null,
                    'gas_status' => UnitConverter::gasStatus($gasIndexInt, $gasUnit === 'index'),
                ];
            })
            ->values();
    }

    /**
     * @param  Collection<int, TelemetryReading>  $readings
     * @param  array{date_format: string, timezone: string, temperature_unit: string}  $prefs
     * @return array{
     *     labels: list<string>,
     *     temperatures: list<int|null>,
     *     humidities: list<int|null>,
     *     gas: list<int|null>,
     *     gasUnit: string
     * }
     */
    private function buildDailySeries(
        Collection $readings,
        CarbonImmutable $fromLocal,
        CarbonImmutable $toLocal,
        array $prefs,
        string $gasUnit
    ): array {
        $tz = $prefs['timezone'];
        $unit = $prefs['temperature_unit'];
        $datePattern = UnitConverter::phpDatePattern($prefs['date_format']);

        $byDay = $readings->groupBy(function (TelemetryReading $reading) use ($tz): string {
            return CarbonImmutable::instance($reading->recorded_at)->setTimezone($tz)->format('Y-m-d');
        });

        $labels = [];
        $temperatures = [];
        $humidities = [];
        $gas = [];

        $cursor = $fromLocal->startOfDay();
        $end = $toLocal->startOfDay();

        while ($cursor->lessThanOrEqualTo($end)) {
            $dayKey = $cursor->format('Y-m-d');
            $items = $byDay->get($dayKey, collect());

            $labels[] = $cursor->format($datePattern);

            if ($items->isEmpty()) {
                $temperatures[] = null;
                $humidities[] = null;
                $gas[] = null;
            } else {
                $tempAvg = $items->pluck('temperature')->filter(fn ($v): bool => $v !== null)->avg();
                $humAvg = $items->pluck('humidity')->filter(fn ($v): bool => $v !== null)->avg();
                $gasAvg = $items->pluck($gasUnit === 'index' ? 'gas_index' : 'gas_mv')
                    ->filter(fn ($v): bool => $v !== null)
                    ->avg();

                $temperatures[] = $tempAvg !== null ? UnitConverter::displayTemperature((float) $tempAvg, $unit) : null;
                $humidities[] = $humAvg !== null ? UnitConverter::displayHumidity((float) $humAvg) : null;
                $gas[] = $gasAvg !== null ? (int) round((float) $gasAvg) : null;
            }

            $cursor = $cursor->addDay();
        }

        return [
            'labels' => $labels,
            'temperatures' => $temperatures,
            'humidities' => $humidities,
            'gas' => $gas,
            'gasUnit' => $gasUnit,
        ];
    }

    /**
     * @param  Collection<int, int>  $values
     * @return array{avg: int|null, min: int|null, max: int|null}
     */
    private function computeSummaryMetric(Collection $values): array
    {
        if ($values->isEmpty()) {
            return ['avg' => null, 'min' => null, 'max' => null];
        }

        return [
            'avg' => (int) round((float) $values->avg()),
            'min' => (int) $values->min(),
            'max' => (int) $values->max(),
        ];
    }

    /**
     * Hydrate a user-selected historical range from the existing ThingSpeak backfill service.
     * Repeated requests for the same range are cached for six hours.
     */
    private function ensureHistoryRangeCoverage(
        Device $device,
        CarbonImmutable $fromUtc,
        CarbonImmutable $toUtc
    ): void {
        if (empty($device->thingspeak_channel_id)) {
            return;
        }

        $rangeKey = sha1($device->id.'|'.$fromUtc->format('Y-m-d').'|'.$toUtc->format('Y-m-d'));
        $cacheKey = "thingspeak:history_range:{$rangeKey}";
        if (Cache::has($cacheKey)) {
            return;
        }

        $hasReadingsInRange = $device->readings()
            ->whereBetween('recorded_at', [$fromUtc->format('Y-m-d H:i:s'), $toUtc->format('Y-m-d H:i:s')])
            ->exists();

        $minimumRecordedAt = $device->readings()->min('recorded_at');
        $needsFromUtc = $minimumRecordedAt === null
            || CarbonImmutable::parse((string) $minimumRecordedAt, 'UTC')->greaterThan($fromUtc);

        if ($hasReadingsInRange && ! $needsFromUtc) {
            Cache::put($cacheKey, true, now()->addHours(6));
            return;
        }

        $result = $this->backfillDevice($device, $fromUtc, 24);

        Cache::put(
            $cacheKey,
            true,
            now()->addMinutes($result['apiError'] ? 5 : 360)
        );
    }

    /**
     * Ensure the device has 30-day historical telemetry coverage for Monthly, Weekly, and Daily charts.
     * Uses ThingSpeak daily averages beyond 7 days and 36-hour chunked hourly averages within 7 days,
     * guarded by a per-device cache cooldown so polling never repeats historical requests.
     */
    public function ensureHistoricalCoverage(Device $device): void
    {
        if (empty($device->thingspeak_channel_id)) {
            return;
        }

        $cacheKey = "thingspeak:history_hydrated:{$device->id}";
        if (Cache::has($cacheKey)) {
            return;
        }

        $nowUtc = CarbonImmutable::now('UTC');
        $minRecordedAt = $device->readings()->min('recorded_at');
        $minUtc = $minRecordedAt !== null ? CarbonImmutable::parse((string) $minRecordedAt, 'UTC') : null;

        if ($minUtc !== null && $minUtc->lessThanOrEqualTo($nowUtc->subDays(29))) {
            Cache::put($cacheKey, true, now()->addHours(6));

            return;
        }

        $baseUrl = rtrim((string) config('services.thingspeak.base_url', 'https://api.thingspeak.com'), '/');
        $feedsUrl = "{$baseUrl}/channels/{$device->thingspeak_channel_id}/feeds.json";
        $readApiKey = $this->resolveReadApiKey($device);
        $timeout = max(12, (int) config('aeromonitor.http_timeout', 8));
        $httpOptions = TalkBackService::httpOptions();
        $now = now();

        try {
            $thirtyDaysAgo = $nowUtc->subDays(30);
            $sevenDaysAgo = $nowUtc->subDays(7);
            $oneDayAgo = $nowUtc->subDay();

            // 1. Fetch daily averages for [now-30d, now-7d] in a single request.
            $dailyEnd = $minUtc !== null && $minUtc->lessThan($sevenDaysAgo)
                ? $minUtc->subSecond()
                : $sevenDaysAgo->subSecond();

            if ($thirtyDaysAgo->lessThan($dailyEnd)) {
                $dailyQuery = [
                    'average' => 'daily',
                    'start' => $thirtyDaysAgo->format('Y-m-d\TH:i:s\Z'),
                    'end' => $dailyEnd->format('Y-m-d\TH:i:s\Z'),
                    'results' => 8000,
                ];
                if ($readApiKey !== null) {
                    $dailyQuery['api_key'] = $readApiKey;
                }

                $dailyResponse = Http::timeout($timeout)
                    ->withOptions($httpOptions)
                    ->get($feedsUrl, $dailyQuery);

                if (! $dailyResponse->successful()) {
                    Cache::put($cacheKey, true, now()->addMinutes(2));

                    return;
                }

                $dailyFeeds = $dailyResponse->json('feeds', []);
                $dailyMeta = is_array($dailyResponse->json('channel', [])) ? $dailyResponse->json('channel', []) : [];
                if (is_array($dailyFeeds) && $dailyFeeds !== []) {
                    $parsed = $this->parseFeedRows($device, $dailyFeeds, $now, true, $dailyMeta);
                    $this->upsertReadings($parsed['rows']);
                }
            }

            // 2. If 7-day coverage is still missing, fetch 36-hour chunks with hourly averages (average=60).
            if ($minUtc === null || $minUtc->greaterThan($sevenDaysAgo->addHours(2))) {
                $hourlyEndLimit = $minUtc !== null && $minUtc->lessThan($oneDayAgo)
                    ? $minUtc->subSecond()
                    : $oneDayAgo;

                $chunks = [];
                $cursor = $sevenDaysAgo;
                while ($cursor->lessThan($hourlyEndLimit)) {
                    $chunkEnd = $cursor->addHours(36);
                    if ($chunkEnd->greaterThan($hourlyEndLimit)) {
                        $chunkEnd = $hourlyEndLimit;
                    }

                    $chunks[] = [
                        'start' => $cursor->format('Y-m-d\TH:i:s\Z'),
                        'end' => $chunkEnd->format('Y-m-d\TH:i:s\Z'),
                    ];
                    $cursor = $chunkEnd->addSecond();
                }

                if ($chunks !== []) {
                    $responses = Http::pool(function (Pool $pool) use ($chunks, $readApiKey, $feedsUrl, $timeout, $httpOptions): array {
                        $requests = [];
                        foreach ($chunks as $idx => $chunk) {
                            $query = [
                                'average' => 60,
                                'start' => $chunk['start'],
                                'end' => $chunk['end'],
                                'results' => 8000,
                            ];
                            if ($readApiKey !== null) {
                                $query['api_key'] = $readApiKey;
                            }

                            $requests[] = $pool->as((string) $idx)
                                ->timeout($timeout)
                                ->withOptions($httpOptions)
                                ->get($feedsUrl, $query);
                        }

                        return $requests;
                    });

                    foreach ($chunks as $idx => $chunk) {
                        $response = $responses[(string) $idx] ?? null;
                        if (! $response instanceof Response || ! $response->successful()) {
                            continue;
                        }

                        $feeds = $response->json('feeds', []);
                        $meta = is_array($response->json('channel', [])) ? $response->json('channel', []) : [];
                        if (is_array($feeds) && $feeds !== []) {
                            $parsed = $this->parseFeedRows($device, $feeds, $now, true, $meta);
                            $this->upsertReadings($parsed['rows']);
                        }
                    }
                }
            }

            // 3. Ensure last 24h raw readings are filled if the earliest row is newer than 23h ago.
            if ($minUtc === null || $minUtc->greaterThan($nowUtc->subHours(23))) {
                $rawEnd = $minUtc !== null && $minUtc->lessThan($nowUtc)
                    ? $minUtc->subSecond()
                    : $nowUtc;

                if ($oneDayAgo->lessThan($rawEnd)) {
                    $rawQuery = [
                        'start' => $oneDayAgo->format('Y-m-d\TH:i:s\Z'),
                        'end' => $rawEnd->format('Y-m-d\TH:i:s\Z'),
                        'results' => 8000,
                    ];
                    if ($readApiKey !== null) {
                        $rawQuery['api_key'] = $readApiKey;
                    }

                    $rawResponse = Http::timeout($timeout)
                        ->withOptions($httpOptions)
                        ->get($feedsUrl, $rawQuery);

                    if ($rawResponse->successful()) {
                        $rawFeeds = $rawResponse->json('feeds', []);
                        $rawMeta = is_array($rawResponse->json('channel', [])) ? $rawResponse->json('channel', []) : [];
                        if (is_array($rawFeeds) && $rawFeeds !== []) {
                            $parsed = $this->parseFeedRows($device, $rawFeeds, $now, false, $rawMeta);
                            $this->upsertReadings($parsed['rows']);
                        }
                    }
                }
            }

            Cache::put($cacheKey, true, now()->addHours(6));
        } catch (Throwable $exception) {
            Log::warning('ThingSpeak historical hydration failed.', [
                'device_id' => $device->id,
                'error' => $exception->getMessage(),
            ]);

            Cache::put($cacheKey, true, now()->addMinutes(2));
        }
    }

    /**
     * Hybrid historical backfill: ThingSpeak hourly averages (`average=60`) from earliest
     * channel reading up to `now - $rawHours`, plus full-resolution raw readings for the
     * recent `$rawHours` window.
     *
     * @return array{hourlySynced: int, rawSynced: int, apiError: bool}
     */
    public function backfillDevice(Device $device, ?CarbonImmutable $fromUtc = null, int $rawHours = 24): array
    {
        if (empty($device->thingspeak_channel_id)) {
            return ['hourlySynced' => 0, 'rawSynced' => 0, 'apiError' => false];
        }

        $baseUrl = rtrim((string) config('services.thingspeak.base_url', 'https://api.thingspeak.com'), '/');
        $timeout = max(15, (int) config('aeromonitor.http_timeout', 8));
        $nowUtc = CarbonImmutable::now('UTC');
        $rawCutoff = $nowUtc->subHours(max(1, $rawHours));
        $readApiKey = $this->resolveReadApiKey($device);

        try {
            if ($fromUtc === null) {
                $metaQuery = ['results' => 1];
                if ($readApiKey !== null) {
                    $metaQuery['api_key'] = $readApiKey;
                }

                $metaResponse = Http::timeout($timeout)
                    ->withOptions(TalkBackService::httpOptions())
                    ->get("{$baseUrl}/channels/{$device->thingspeak_channel_id}/feeds.json", $metaQuery);

                if (! $metaResponse->successful()) {
                    Log::warning('ThingSpeak channel metadata fetch failed during backfill.', [
                        'device_id' => $device->id,
                        'status_code' => $metaResponse->status(),
                    ]);

                    return ['hourlySynced' => 0, 'rawSynced' => 0, 'apiError' => true];
                }

                $createdAt = $metaResponse->json('channel.created_at');
                $fromUtc = is_string($createdAt) && $createdAt !== ''
                    ? CarbonImmutable::parse($createdAt)->utc()
                    : $nowUtc->subDays(180);
            }

            $now = now();
            $hourlySynced = 0;
            $rawSynced = 0;
            $maxRecordedAt = $device->last_seen_at ? CarbonImmutable::instance($device->last_seen_at)->utc() : null;

            // Step 1: Hourly averages in 36-hour chunks (keeps each chunk under ThingSpeak's 8,000 raw entry cap)
            $chunks = [];
            $chunkStart = $fromUtc;
            while ($chunkStart->lessThan($rawCutoff)) {
                $chunkEnd = $chunkStart->addHours(36);
                if ($chunkEnd->greaterThan($rawCutoff)) {
                    $chunkEnd = $rawCutoff;
                }

                $chunks[] = [
                    'start' => $chunkStart->format('Y-m-d\TH:i:s\Z'),
                    'end' => $chunkEnd->format('Y-m-d\TH:i:s\Z'),
                ];

                $chunkStart = $chunkEnd->addSecond();
            }

            $httpOptions = TalkBackService::httpOptions();
            $feedsUrl = "{$baseUrl}/channels/{$device->thingspeak_channel_id}/feeds.json";

            foreach (array_chunk($chunks, 5) as $batch) {
                $readApiKey = $this->resolveReadApiKey($device);
                $responses = Http::pool(function (Pool $pool) use ($batch, $device, $feedsUrl, $timeout, $httpOptions, $readApiKey): array {
                    $requests = [];
                    foreach ($batch as $idx => $chunk) {
                        $query = [
                            'average' => 60,
                            'start' => $chunk['start'],
                            'end' => $chunk['end'],
                            'results' => 8000,
                        ];
                        if ($readApiKey !== null) {
                            $query['api_key'] = $readApiKey;
                        }

                        $requests[] = $pool->as((string) $idx)
                            ->timeout($timeout)
                            ->withOptions($httpOptions)
                            ->get($feedsUrl, $query);
                    }

                    return $requests;
                });

                foreach ($batch as $idx => $chunk) {
                    $response = $responses[(string) $idx] ?? null;

                    if (! $response instanceof Response || ! $response->successful()) {
                        $query = [
                            'average' => 60,
                            'start' => $chunk['start'],
                            'end' => $chunk['end'],
                            'results' => 8000,
                        ];
                        if ($readApiKey !== null) {
                            $query['api_key'] = $readApiKey;
                        }

                        $response = Http::timeout($timeout)
                            ->retry(2, 500)
                            ->withOptions($httpOptions)
                            ->get($feedsUrl, $query);
                    }

                    if (! $response->successful()) {
                        Log::warning('ThingSpeak hourly backfill chunk failed.', [
                            'device_id' => $device->id,
                            'status_code' => $response->status(),
                        ]);

                        return ['hourlySynced' => $hourlySynced, 'rawSynced' => $rawSynced, 'apiError' => true];
                    }

                    $feeds = $response->json('feeds', []);
                    $channelMeta = is_array($response->json('channel', [])) ? $response->json('channel', []) : [];
                    if (is_array($feeds) && $feeds !== []) {
                        $parsed = $this->parseFeedRows($device, $feeds, $now, true, $channelMeta);
                        $this->upsertReadings($parsed['rows']);
                        $hourlySynced += count($parsed['rows']);
                        $maxRecordedAt = $this->laterTimestamp($maxRecordedAt, $parsed['maxRecordedAt']);
                    }
                }
            }

            // Step 2: Full-resolution raw readings for the recent window (up to 10 pages of 8000)
            $rawCursor = $rawCutoff;
            for ($page = 0; $page < 10; $page++) {
                $query = [
                    'start' => $rawCursor->format('Y-m-d\TH:i:s\Z'),
                    'results' => 8000,
                ];
                if ($readApiKey !== null) {
                    $query['api_key'] = $readApiKey;
                }

                $response = Http::timeout($timeout)
                    ->withOptions(TalkBackService::httpOptions())
                    ->get("{$baseUrl}/channels/{$device->thingspeak_channel_id}/feeds.json", $query);

                if (! $response->successful()) {
                    Log::warning('ThingSpeak raw backfill page failed.', [
                        'device_id' => $device->id,
                        'status_code' => $response->status(),
                    ]);

                    return ['hourlySynced' => $hourlySynced, 'rawSynced' => $rawSynced, 'apiError' => true];
                }

                $feeds = $response->json('feeds', []);
                $channelMeta = is_array($response->json('channel', [])) ? $response->json('channel', []) : [];
                if (! is_array($feeds) || $feeds === []) {
                    break;
                }

                $parsed = $this->parseFeedRows($device, $feeds, $now, false, $channelMeta);
                $this->upsertReadings($parsed['rows']);
                $rawSynced += count($parsed['rows']);
                $maxRecordedAt = $this->laterTimestamp($maxRecordedAt, $parsed['maxRecordedAt']);

                if (count($feeds) < 8000 || $parsed['maxRecordedAt'] === null) {
                    break;
                }

                $rawCursor = $parsed['maxRecordedAt']->addSecond();
            }

            $lastEvaluated = $device->last_evaluated_at ? CarbonImmutable::instance($device->last_evaluated_at)->utc() : null;
            $nextEvaluated = $this->laterTimestamp($lastEvaluated, $maxRecordedAt);

            $device->forceFill([
                'last_synced_at' => $now,
                'last_seen_at' => $maxRecordedAt ?? $device->last_seen_at,
                'last_evaluated_at' => $nextEvaluated ?? $device->last_evaluated_at,
            ])->save();

            $this->talkBackService->reconcileCommands($device);

            return ['hourlySynced' => $hourlySynced, 'rawSynced' => $rawSynced, 'apiError' => false];
        } catch (Throwable $exception) {
            Log::warning('ThingSpeak backfill failed.', [
                'device_id' => $device->id,
                'error' => $exception->getMessage(),
            ]);

            return ['hourlySynced' => 0, 'rawSynced' => 0, 'apiError' => true];
        }
    }

    /**
     * Resolve the ThingSpeak Read API key for a device, falling back to config if the device
     * shares the default configured channel without a separate per-device key.
     */
    private function resolveReadApiKey(Device $device): ?string
    {
        if ($device->isThingspeakKeyConfigured()) {
            return $device->thingspeak_read_api_key;
        }

        $defaultChannelId = config('services.thingspeak.channel_id');
        $defaultApiKey = config('services.thingspeak.read_api_key');

        if (
            is_string($defaultChannelId)
            && $defaultChannelId !== ''
            && $device->thingspeak_channel_id === $defaultChannelId
            && is_string($defaultApiKey)
            && $defaultApiKey !== ''
        ) {
            return $defaultApiKey;
        }

        return null;
    }

    /**
     * Parse ThingSpeak feed rows while guarding field4 against non-interval channel mappings (e.g. "AQ Corrected").
     *
     * @param  array<int, mixed>  $feeds
     * @param  array<string, mixed>  $channelMeta
     * @return array{rows: list<array<string, mixed>>, maxRecordedAt: ?CarbonImmutable}
     */
    private function parseFeedRows(
        Device $device,
        array $feeds,
        mixed $now,
        bool $skipEmptyMetrics = false,
        array $channelMeta = []
    ): array {
        $rows = [];
        $maxRecordedAt = null;
        $field4Name = isset($channelMeta['field4']) && is_string($channelMeta['field4'])
            ? trim($channelMeta['field4'])
            : null;
        $allowField4Interval = $field4Name === null || $field4Name === '' || stripos($field4Name, 'interval') !== false;
        $minInterval = (int) config('aeromonitor.min_publish_interval', 20);
        $maxInterval = (int) config('aeromonitor.max_publish_interval', 3600);

        foreach ($feeds as $entry) {
            if (! is_array($entry) || empty($entry['created_at'])) {
                continue;
            }

            $recordedAt = CarbonImmutable::parse((string) $entry['created_at'])->utc();
            $temperature = $this->parseFloat($entry['field1'] ?? null);
            $humidity = $this->parseFloat($entry['field2'] ?? null);
            $gasMv = $this->parseFloat($entry['field3'] ?? null);

            if ($skipEmptyMetrics && $temperature === null && $humidity === null && $gasMv === null) {
                continue;
            }

            $reportedInterval = null;
            if ($allowField4Interval) {
                $rawField4 = $entry['field4'] ?? null;
                if (is_int($rawField4) || (is_string($rawField4) && preg_match('/^\d+$/', trim($rawField4)) === 1)) {
                    $candidateInterval = (int) $rawField4;
                    if ($candidateInterval >= $minInterval && $candidateInterval <= $maxInterval) {
                        $reportedInterval = $candidateInterval;
                    }
                }
            }

            $uptimeSeconds = $this->parseInt($entry['field5'] ?? null);
            $gasIndex = UnitConverter::computeGasIndex($gasMv, $device->gas_baseline_mv, $uptimeSeconds);

            $rows[] = [
                'device_id' => $device->id,
                'recorded_at' => $recordedAt->format('Y-m-d H:i:s'),
                'temperature' => $temperature,
                'humidity' => $humidity,
                'gas_mv' => $gasMv,
                'gas_index' => $gasIndex,
                'reported_interval' => $reportedInterval,
                'uptime_seconds' => $uptimeSeconds,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($maxRecordedAt === null || $recordedAt->greaterThan($maxRecordedAt)) {
                $maxRecordedAt = $recordedAt;
            }
        }

        return [
            'rows' => $rows,
            'maxRecordedAt' => $maxRecordedAt,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function upsertReadings(array $rows): void
    {
        foreach (array_chunk($rows, 200) as $chunk) {
            TelemetryReading::query()->upsert(
                $chunk,
                ['device_id', 'recorded_at'],
                ['temperature', 'humidity', 'gas_mv', 'gas_index', 'reported_interval', 'uptime_seconds', 'updated_at']
            );
        }
    }

    private function laterTimestamp(?CarbonImmutable $current, ?CarbonImmutable $candidate): ?CarbonImmutable
    {
        if ($candidate === null) {
            return $current;
        }

        if ($current === null || $candidate->greaterThan($current)) {
            return $candidate;
        }

        return $current;
    }

    private function parseFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function parseInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) round((float) $value) : null;
    }
}
