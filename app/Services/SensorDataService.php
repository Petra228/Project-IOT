<?php

namespace App\Services;

use App\Models\Device;
use App\Models\TelemetryReading;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SensorDataService
{
    public function __construct(
        private readonly TalkBackService $talkBackService,
    ) {}

    /**
     * Incrementally sync ThingSpeak channel feeds (field1..field5) into telemetry_readings.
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

        $latestRecordedAt = $device->readings()->max('recorded_at');
        $query = [];

        if ($latestRecordedAt !== null) {
            $query['start'] = CarbonImmutable::parse($latestRecordedAt, 'UTC')
                ->addSecond()
                ->format('Y-m-d\TH:i:s\Z');
            $query['results'] = 8000;
        } else {
            $query['results'] = 200;
        }

        if ($device->isThingspeakKeyConfigured()) {
            $query['api_key'] = $device->thingspeak_read_api_key;
        }

        try {
            $response = Http::timeout($timeout)
                ->withOptions(TalkBackService::httpOptions())
                ->retry(2, 300, fn (Throwable $exception): bool => $exception instanceof ConnectionException, false)
                ->get("{$baseUrl}/channels/{$device->thingspeak_channel_id}/feeds.json", $query);

            if (! $response->successful()) {
                Log::warning('ThingSpeak feed sync returned non-2xx response.', [
                    'device_id' => $device->id,
                    'status_code' => $response->status(),
                ]);

                $this->talkBackService->reconcileCommands($device);

                return ['synced' => 0, 'apiError' => true];
            }

            $feeds = $response->json('feeds', []);
            if (! is_array($feeds)) {
                $feeds = [];
            }

            $now = now();
            $parsed = $this->parseFeedRows($device, $feeds, $now);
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
            return $this->syncDevice($device)['apiError'];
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
     *     paused: bool,
     *     lastSeenAt: string|null,
     *     apiError: bool,
     *     series: array{
     *         labels: list<string>,
     *         temperatures: list<int|null>,
     *         humidities: list<int|null>,
     *         gas: list<int|null>,
     *         gasUnit: string
     *     }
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
            'paused' => $device->isPaused(),
            'lastSeenAt' => UnitConverter::formatDate($device->last_seen_at, $prefs['date_format'], $prefs['timezone']),
            'apiError' => $apiError,
            'series' => $series,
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

        $startUtc = CarbonImmutable::parse($fromLocal->format('Y-m-d'), $tz)->startOfDay()->utc();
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

        $device->readings()
            ->whereNull('gas_index')
            ->whereNotNull('gas_mv')
            ->select(['id', 'gas_mv', 'uptime_seconds'])
            ->chunkById(500, function ($chunk) use ($baseline): void {
                foreach ($chunk as $reading) {
                    $gasIndex = UnitConverter::computeGasIndex(
                        (float) $reading->gas_mv,
                        $baseline,
                        $reading->uptime_seconds
                    );

                    if ($gasIndex !== null) {
                        TelemetryReading::query()
                            ->where('id', $reading->id)
                            ->update(['gas_index' => $gasIndex]);
                    }
                }
            });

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

        $bucketMinutes = match ($range) {
            '1d' => 15,
            '3d' => 30,
            '7d' => 60,
            '30d' => 240,
            default => 15,
        };

        $bucketSeconds = $bucketMinutes * 60;
        $tzOffset = $nowUtc->setTimezone($tz)->getOffset();
        $buckets = [];
        foreach ($readings as $reading) {
            $local = CarbonImmutable::instance($reading->recorded_at)->setTimezone($tz);
            $localEpoch = $local->getTimestamp() + $tzOffset;
            $alignedLocalEpoch = intdiv($localEpoch, $bucketSeconds) * $bucketSeconds;
            $utcEpoch = $alignedLocalEpoch - $tzOffset;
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

        try {
            if ($fromUtc === null) {
                $metaQuery = ['results' => 1];
                if ($device->isThingspeakKeyConfigured()) {
                    $metaQuery['api_key'] = $device->thingspeak_read_api_key;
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

            // Step 1: Hourly averages in 2-day chunks (keeps each chunk under ThingSpeak's 8,000 raw entry cap)
            $chunks = [];
            $chunkStart = $fromUtc;
            while ($chunkStart->lessThan($rawCutoff)) {
                $chunkEnd = $chunkStart->addDays(2);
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
                $responses = Http::pool(function (Pool $pool) use ($batch, $device, $feedsUrl, $timeout, $httpOptions): array {
                    $requests = [];
                    foreach ($batch as $idx => $chunk) {
                        $query = [
                            'average' => 60,
                            'start' => $chunk['start'],
                            'end' => $chunk['end'],
                            'results' => 8000,
                        ];
                        if ($device->isThingspeakKeyConfigured()) {
                            $query['api_key'] = $device->thingspeak_read_api_key;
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
                        if ($device->isThingspeakKeyConfigured()) {
                            $query['api_key'] = $device->thingspeak_read_api_key;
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
                    if (is_array($feeds) && $feeds !== []) {
                        $parsed = $this->parseFeedRows($device, $feeds, $now, true);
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
                if ($device->isThingspeakKeyConfigured()) {
                    $query['api_key'] = $device->thingspeak_read_api_key;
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
                if (! is_array($feeds) || $feeds === []) {
                    break;
                }

                $parsed = $this->parseFeedRows($device, $feeds, $now);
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
     * @param  array<int, mixed>  $feeds
     * @return array{rows: list<array<string, mixed>>, maxRecordedAt: ?CarbonImmutable}
     */
    private function parseFeedRows(Device $device, array $feeds, mixed $now, bool $skipEmptyMetrics = false): array
    {
        $rows = [];
        $maxRecordedAt = null;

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

            $reportedInterval = $this->parseInt($entry['field4'] ?? null);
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
