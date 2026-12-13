@php
    $tempUnitLabel = $prefs['temperature_unit'] === 'f' ? '°F' : '°C';
    $gasUnit = $history['gasUnit'] ?? 'index';
    $gasLabel = $gasUnit === 'mv' ? 'Gas (mV)' : 'Gas Index';
    $queryBase = [
        'from' => $from,
        'to' => $to,
        'metrics' => $metrics,
    ];
    $sectionQuery = array_merge($queryBase, ['section' => $section]);
@endphp

<x-layouts.app title="Historical Data">
    <div
        class="space-y-6"
        x-data="historyPage({
            daily: {{ Js::from($history['daily'] ?? null) }},
            selectedMetrics: {{ Js::from($metrics) }},
            tempUnit: {{ Js::from($prefs['temperature_unit']) }}
        })"
    >
        <div class="flex flex-col justify-between gap-4 xl:flex-row xl:items-center">
            <div>
                <h1 class="text-[1.75rem] leading-9 font-semibold tracking-[-0.02em] text-text-primary">Historical Data</h1>
                @if ($activeDevice)
                    <p class="mt-1 text-sm text-text-secondary">
                        {{ $activeDevice->name }} ({{ $activeDevice->location_label }}) · Timezone {{ $prefs['timezone'] }}
                    </p>
                @endif
            </div>

            @if ($activeDevice)
                <form method="GET" action="{{ route('history.index') }}" class="flex flex-wrap items-end gap-3">
                    <input type="hidden" name="section" value="{{ $section }}">
                    <x-ui.date-range :from="$from" :to="$to" />

                    @if ($section === 'readings')
                        <x-ui.dropdown label="Select Metrics">
                            <div class="space-y-1 p-1">
                                @foreach (['temperature' => 'Temperature', 'humidity' => 'Humidity', 'gas_index' => 'Gas Index'] as $key => $label)
                                    <label class="flex min-h-9 items-center gap-2.5 rounded-[var(--radius-sm)] px-2.5 text-sm text-text-primary hover:bg-surface-muted">
                                        <input
                                            type="checkbox"
                                            name="metrics[]"
                                            value="{{ $key }}"
                                            class="h-4 w-4 rounded border-border-strong bg-surface-muted accent-accent"
                                            @checked(in_array($key, $metrics, true))
                                            @click="toggleMetric('{{ $key }}', $event)"
                                        >
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </x-ui.dropdown>
                    @endif

                    <x-ui.button type="submit" variant="primary">Apply</x-ui.button>

                    @if ($section === 'readings')
                        <x-ui.button
                            :href="route('history.export', $queryBase)"
                            variant="secondary"
                        >
                            <x-ui.icon name="file-down" class="h-4 w-4" />
                            Export CSV
                        </x-ui.button>
                    @endif
                </form>
            @endif
        </div>

        @if ($activeDevice)
            <nav aria-label="Historical data sections" class="inline-flex items-center gap-1 rounded-[var(--radius-md)] border border-border-strong bg-surface-muted p-1">
                <a
                    href="{{ route('history.index', array_merge($queryBase, ['section' => 'readings'])) }}"
                    @class([
                        'min-h-9 rounded-[var(--radius-sm)] px-3 py-2 text-sm font-medium',
                        'bg-accent-fill text-on-accent-fill' => $section === 'readings',
                        'text-text-secondary hover:bg-surface-elevated hover:text-text-primary' => $section !== 'readings',
                    ])
                    @if ($section === 'readings') aria-current="page" @endif
                >Readings</a>
                <a
                    href="{{ route('history.index', array_merge($queryBase, ['section' => 'alerts'])) }}"
                    @class([
                        'min-h-9 rounded-[var(--radius-sm)] px-3 py-2 text-sm font-medium',
                        'bg-accent-fill text-on-accent-fill' => $section === 'alerts',
                        'text-text-secondary hover:bg-surface-elevated hover:text-text-primary' => $section !== 'alerts',
                    ])
                    @if ($section === 'alerts') aria-current="page" @endif
                >Alert Log</a>
            </nav>
        @endif

        @if (! $activeDevice)
            <x-ui.empty-state
                icon="chart-line"
                title="No devices available"
                description="Register a device to inspect hourly averages, summaries, and daily trends."
            >
                @auth
                    <x-ui.button href="{{ route('devices.index') }}" variant="primary">Go to Devices</x-ui.button>
                @endauth
            </x-ui.empty-state>
        @else
            @if ($section === 'alerts')
                <x-ui.card padding="p-6">
                    <h2 class="text-lg font-semibold text-text-primary">Alert History</h2>

                    @if ($alertHistory->isEmpty())
                        <div class="py-12 text-center text-sm text-text-muted">
                            No alerts were triggered for {{ $from }} to {{ $to }}.
                        </div>
                    @else
                        <div
                            tabindex="0"
                            role="region"
                            aria-label="Alert history for {{ $activeDevice->name }}"
                            class="table-scroll-region mt-4 max-h-[34rem] overflow-auto rounded-[var(--radius-md)] border border-border"
                        >
                            <table class="w-full border-collapse text-left text-sm">
                                <thead class="border-b border-border bg-surface-elevated text-xs font-semibold uppercase tracking-wide text-text-muted">
                                    <tr>
                                        <th scope="col" class="px-4 py-3">Date &amp; Time</th>
                                        <th scope="col" class="px-4 py-3">Alert</th>
                                        <th scope="col" class="px-4 py-3">Details</th>
                                        <th scope="col" class="px-4 py-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border">
                                    @foreach ($alertHistory as $alert)
                                        <tr class="hover:bg-surface-elevated/60">
                                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-text-secondary">
                                                {{ \App\Services\UnitConverter::formatDate($alert->triggered_at, $prefs['date_format'], $prefs['timezone']) }}
                                            </td>
                                            <td class="px-4 py-3 font-medium text-text-primary">{{ $alert->title }}</td>
                                            <td class="px-4 py-3 text-text-secondary">{{ $alert->message }}</td>
                                            <td class="px-4 py-3 text-text-secondary">{{ ucfirst($alert->status) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <x-ui.pagination
                            class="mt-4"
                            :page="$alertHistory->currentPage()"
                            :lastPage="$alertHistory->lastPage()"
                            :prevUrl="$alertHistory->previousPageUrl()"
                            :nextUrl="$alertHistory->nextPageUrl()"
                        />
                    @endif
                </x-ui.card>
            @else
            <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
                <!-- Hourly Table -->
                <div class="xl:col-span-8">
                    <x-ui.card padding="p-6">
                        <h2 class="text-lg font-semibold text-text-primary">Hourly Averages</h2>

                        @if (count($history['rows']) === 0)
                            <div class="py-12 text-center text-sm text-text-muted">
                                No readings found for {{ $from }} to {{ $to }}.
                            </div>
                        @else
                            <div
                                tabindex="0"
                                role="region"
                                aria-labelledby="hourly-history-caption"
                                class="table-scroll-region mt-4 max-h-[34rem] overflow-auto rounded-[var(--radius-md)] border border-border"
                            >
                                <table class="w-full border-collapse text-left text-sm">
                                    <caption id="hourly-history-caption" class="visually-hidden">
                                        Hourly average telemetry readings for {{ $activeDevice->name }}
                                    </caption>
                                    <thead class="border-b border-border bg-surface-elevated text-xs font-semibold uppercase tracking-wide text-text-muted">
                                        <tr>
                                            <th scope="col" class="px-4 py-3">Date &amp; Time</th>
                                            @if (in_array('temperature', $metrics, true))
                                                <th scope="col" class="px-4 py-3">Temp ({{ $tempUnitLabel }})</th>
                                            @endif
                                            @if (in_array('humidity', $metrics, true))
                                                <th scope="col" class="px-4 py-3">Humidity (%)</th>
                                            @endif
                                            @if (in_array('gas_index', $metrics, true))
                                                <th scope="col" class="px-4 py-3">{{ $gasLabel }}</th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border tabular-nums">
                                        @foreach ($history['rows'] as $row)
                                            <tr class="hover:bg-surface-elevated/60">
                                                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-text-secondary">
                                                    {{ $row['label'] }}
                                                </td>
                                                @if (in_array('temperature', $metrics, true))
                                                    <td class="px-4 py-3 text-text-primary">
                                                        {{ $row['temperature'] !== null ? $row['temperature'].' '.$tempUnitLabel : 'N/A' }}
                                                    </td>
                                                @endif
                                                @if (in_array('humidity', $metrics, true))
                                                    <td class="px-4 py-3 text-text-primary">
                                                        {{ $row['humidity'] !== null ? $row['humidity'].'%' : 'N/A' }}
                                                    </td>
                                                @endif
                                                @if (in_array('gas_index', $metrics, true))
                                                    <td class="px-4 py-3 text-text-primary">
                                                        @if ($gasUnit === 'mv')
                                                            {{ $row['gasMv'] !== null ? $row['gasMv'].' mV' : 'N/A' }}
                                                        @else
                                                            <span class="inline-flex items-center gap-2">
                                                                <span>{{ $row['gasIndex'] !== null ? $row['gasIndex'] : 'N/A' }}</span>
                                                                @if (! empty($row['gasStatus']['label']) && $row['gasStatus']['label'] !== 'N/A')
                                                                    <span class="text-xs text-text-muted">({{ $row['gasStatus']['label'] }})</span>
                                                                @endif
                                                            </span>
                                                        @endif
                                                    </td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            @php
                                $page = $history['pagination']['page'];
                                $lastPage = $history['pagination']['lastPage'];
                                $prevUrl = $page > 1 ? route('history.index', array_merge($sectionQuery, ['page' => $page - 1])) : null;
                                $nextUrl = $page < $lastPage ? route('history.index', array_merge($sectionQuery, ['page' => $page + 1])) : null;
                            @endphp
                            <x-ui.pagination
                                class="mt-4"
                                :page="$page"
                                :lastPage="$lastPage"
                                :prevUrl="$prevUrl"
                                :nextUrl="$nextUrl"
                            />
                        @endif
                    </x-ui.card>
                </div>

                <!-- Right Rail: Summary + Daily Trend -->
                <div class="space-y-6 xl:col-span-4">
                    @php
                        $summaryRows = [];
                        if (in_array('temperature', $metrics, true)) {
                            $s = $history['summary']['temperature'] ?? ['avg' => null, 'min' => null, 'max' => null];
                            $summaryRows[] = [
                                'label' => 'Temperature',
                                'unit' => $tempUnitLabel,
                                'avg' => $s['avg'],
                                'min' => $s['min'],
                                'max' => $s['max'],
                            ];
                        }
                        if (in_array('humidity', $metrics, true)) {
                            $s = $history['summary']['humidity'] ?? ['avg' => null, 'min' => null, 'max' => null];
                            $summaryRows[] = [
                                'label' => 'Humidity',
                                'unit' => '%',
                                'avg' => $s['avg'],
                                'min' => $s['min'],
                                'max' => $s['max'],
                            ];
                        }
                        if (in_array('gas_index', $metrics, true)) {
                            $s = $history['summary']['gas_index'] ?? ['avg' => null, 'min' => null, 'max' => null];
                            $summaryRows[] = [
                                'label' => $gasUnit === 'mv' ? 'Gas' : 'Gas Index',
                                'unit' => $gasUnit === 'mv' ? 'mV' : null,
                                'avg' => $s['avg'],
                                'min' => $s['min'],
                                'max' => $s['max'],
                            ];
                        }
                    @endphp

                    <x-ui.card padding="p-6">
                        <h2 class="text-lg font-semibold text-text-primary">Window Summary</h2>

                        @if (count($summaryRows) > 0)
                            <div class="mt-4 overflow-x-auto">
                                <table class="w-full border-collapse text-sm">
                                    <thead>
                                        <tr class="border-b border-border text-xs font-medium uppercase tracking-wide text-text-muted">
                                            <th scope="col" class="pb-2.5 pr-3 text-left font-medium">Metric</th>
                                            <th scope="col" class="px-2 pb-2.5 text-right font-medium">Avg</th>
                                            <th scope="col" class="px-2 pb-2.5 text-right font-medium">Min</th>
                                            <th scope="col" class="pl-2 pb-2.5 text-right font-medium">Max</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border tabular-nums">
                                        @foreach ($summaryRows as $row)
                                            <tr>
                                                <th scope="row" class="py-2.5 pr-3 text-left font-normal text-text-secondary whitespace-nowrap">
                                                    {{ $row['label'] }}@if ($row['unit']) <span class="text-xs text-text-muted">({{ $row['unit'] }})</span>@endif
                                                </th>
                                                <td class="px-2 py-2.5 text-right font-semibold text-text-primary whitespace-nowrap">
                                                    {{ $row['avg'] !== null ? $row['avg'] : '—' }}
                                                </td>
                                                <td class="px-2 py-2.5 text-right font-medium text-text-secondary whitespace-nowrap">
                                                    {{ $row['min'] !== null ? $row['min'] : '—' }}
                                                </td>
                                                <td class="pl-2 py-2.5 text-right font-medium text-text-secondary whitespace-nowrap">
                                                    {{ $row['max'] !== null ? $row['max'] : '—' }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </x-ui.card>

                    <x-ui.chart-card title="Daily Trend" subtitle="One point per day">
                        <div class="h-[240px]">
                            <canvas x-ref="dailyCanvas" aria-label="Daily historical trend chart"></canvas>
                        </div>
                    </x-ui.chart-card>
                </div>
            </div>
            @endif
        @endif
    </div>
</x-layouts.app>
