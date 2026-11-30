@php
    $tempUnitLabel = $prefs['temperature_unit'] === 'f' ? '°F' : '°C';
    $gasUnit = $history['gasUnit'] ?? 'index';
    $gasLabel = $gasUnit === 'mv' ? 'Gas (mV)' : 'Gas Index';
    $queryBase = [
        'from' => $from,
        'to' => $to,
        'metrics' => $metrics,
    ];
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
                    <x-ui.date-range :from="$from" :to="$to" />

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

                    <x-ui.button type="submit" variant="primary">Apply</x-ui.button>

                    <x-ui.button
                        :href="route('history.export', $queryBase)"
                        variant="secondary"
                    >
                        <x-ui.icon name="file-down" class="h-4 w-4" />
                        Export CSV
                    </x-ui.button>
                </form>
            @endif
        </div>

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
                                $prevUrl = $page > 1 ? route('history.index', array_merge($queryBase, ['page' => $page - 1])) : null;
                                $nextUrl = $page < $lastPage ? route('history.index', array_merge($queryBase, ['page' => $page + 1])) : null;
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
                                'label' => "Temperature ({$tempUnitLabel})",
                                'avg' => $s['avg'],
                                'min' => $s['min'],
                                'max' => $s['max'],
                            ];
                        }
                        if (in_array('humidity', $metrics, true)) {
                            $s = $history['summary']['humidity'] ?? ['avg' => null, 'min' => null, 'max' => null];
                            $summaryRows[] = [
                                'label' => 'Humidity (%)',
                                'avg' => $s['avg'],
                                'min' => $s['min'],
                                'max' => $s['max'],
                            ];
                        }
                        if (in_array('gas_index', $metrics, true)) {
                            $s = $history['summary']['gas_index'] ?? ['avg' => null, 'min' => null, 'max' => null];
                            $summaryRows[] = [
                                'label' => $gasLabel,
                                'avg' => $s['avg'],
                                'min' => $s['min'],
                                'max' => $s['max'],
                            ];
                        }
                    @endphp

                    <x-ui.card padding="p-6">
                        <h2 class="text-lg font-semibold text-text-primary">Window Summary</h2>

                        @if (count($summaryRows) > 0)
                            <table class="mt-4 w-full border-collapse text-sm">
                                <thead>
                                    <tr class="border-b border-border text-xs font-medium text-text-muted">
                                        <th scope="col" class="pb-2 pr-3 text-left font-medium">Metric</th>
                                        <th scope="col" class="w-16 pb-2 text-right font-medium">Avg</th>
                                        <th scope="col" class="w-16 pb-2 text-right font-medium">Min</th>
                                        <th scope="col" class="w-16 pb-2 text-right font-medium">Max</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border tabular-nums">
                                    @foreach ($summaryRows as $row)
                                        <tr>
                                            <th scope="row" class="py-2.5 pr-3 text-left font-normal text-text-secondary">{{ $row['label'] }}</th>
                                            <td class="w-16 py-2.5 text-right font-semibold text-text-primary">{{ $row['avg'] ?? 'N/A' }}</td>
                                            <td class="w-16 py-2.5 text-right font-semibold text-text-primary">{{ $row['min'] ?? 'N/A' }}</td>
                                            <td class="w-16 py-2.5 text-right font-semibold text-text-primary">{{ $row['max'] ?? 'N/A' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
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
    </div>
</x-layouts.app>
