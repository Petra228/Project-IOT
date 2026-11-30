@php
    $tempUnitLabel = $prefs['temperature_unit'] === 'f' ? '°F' : '°C';
    $gasSubtitleUnit = $activeDevice && $activeDevice->gas_baseline_mv ? 'Gas Index' : 'MQ-135 (mV)';
@endphp

<x-layouts.app title="Dashboard">
    <div
        class="space-y-6"
        @if($activeDevice)
            x-data="dashboardPage({
                deviceId: {{ $activeDevice->id }},
                tempUnit: {{ Js::from($prefs['temperature_unit']) }},
                range: {{ Js::from($range) }},
                pollSeconds: {{ (int) config('aeromonitor.poll_interval_seconds', 15) }},
                backoffMax: {{ (int) config('aeromonitor.poll_backoff_max_multiplier', 5) }},
                initialOverview: {{ Js::from($overview) }}
            })"
        @endif
    >
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-[1.75rem] leading-9 font-semibold tracking-[-0.02em] text-text-primary">Dashboard</h1>
                @if ($activeDevice)
                    <p class="mt-1 text-sm text-text-secondary">
                        {{ $prefs['location_name'] }} · {{ $activeDevice->name }} ({{ $activeDevice->location_label }})
                    </p>
                @endif
            </div>

            @if ($activeDevice)
                @php
                    $statusTone = match (true) {
                        $overview['paused'] => 'warn',
                        $overview['online'] => 'ok',
                        $overview['apiError'] => 'warn',
                        default => 'danger',
                    };
                    $statusLabel = match (true) {
                        $overview['paused'] => 'Paused',
                        $overview['online'] => 'Online',
                        $overview['apiError'] => 'Sync unavailable',
                        default => 'Offline',
                    };
                @endphp
                <div class="flex items-center gap-2">
                    <x-ui.badge
                        tone="{{ $statusTone }}"
                        x-show="overview"
                        ::class="overview?.paused || (!overview?.online && overview?.apiError) ? 'bg-surface-muted text-status-warn border-status-warn/30' : (overview?.online ? 'bg-accent-subtle text-status-ok border-accent-border' : 'bg-surface-muted text-status-danger border-status-danger/30')"
                    >
                        <span x-text="overview?.paused ? 'Paused' : (overview?.online ? 'Online' : (overview?.apiError ? 'Sync unavailable' : 'Offline'))">{{ $statusLabel }}</span>
                    </x-ui.badge>
                </div>
            @endif
        </div>

        @if (! $activeDevice)
            <x-ui.empty-state
                icon="laptop"
                title="No devices configured"
                description="Add an ESP32 monitor with its ThingSpeak channel to begin tracking indoor temperature, humidity, and Gas Index."
            >
                @auth
                    <x-ui.button href="{{ route('devices.index') }}" variant="primary">
                        Go to Devices
                    </x-ui.button>
                @else
                    <x-ui.button type="button" variant="primary" @click="$dispatch('open-auth-modal')">
                        Sign in to manage devices
                    </x-ui.button>
                @endauth
            </x-ui.empty-state>
        @else
            <template x-if="overview && (overview.paused || !overview.online || overview.apiError)">
                <div class="space-y-3">
                    <x-ui.alert-banner
                        tone="warn"
                        x-show="overview && overview.paused"
                        x-cloak
                    >
                        <p class="font-semibold">Monitoring is paused</p>
                        <p class="text-text-secondary">
                            Showing latest local readings. Resume this device from the
                            <a href="{{ route('devices.index') }}" class="font-medium text-accent underline underline-offset-2">Devices page</a>
                            to restart telemetry uploads.
                        </p>
                    </x-ui.alert-banner>

                    <x-ui.alert-banner
                        tone="warn"
                        x-show="overview && !overview.online && !overview.paused && !overview.apiError"
                        x-cloak
                    >
                        <p class="font-semibold">Device is offline</p>
                        <p class="text-text-secondary">
                            Showing latest local readings. Last seen:
                            <span class="font-mono tabular-nums" x-text="overview?.lastSeenAt || 'Never'"></span>.
                        </p>
                    </x-ui.alert-banner>

                    <x-ui.alert-banner
                        tone="warn"
                        x-show="overview && overview.apiError"
                        x-cloak
                    >
                        <p class="font-semibold">ThingSpeak sync unavailable</p>
                        <p class="text-text-secondary">Showing latest locally stored data; polling automatically backs off until upstream recovers.</p>
                    </x-ui.alert-banner>
                </div>
            </template>

            <!-- KPI Cards -->
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3 lg:gap-6">
                <x-ui.kpi-card
                    title="Temperature"
                    icon="thermometer"
                    :value="$overview['temperature'] !== null ? (string) $overview['temperature'] : 'N/A'"
                    :unit="$tempUnitLabel"
                    :statusLabel="$overview['status']['temperature']['label']"
                    :statusTone="$overview['status']['temperature']['tone']"
                    valueBind="overview?.temperature !== null && overview?.temperature !== undefined ? overview.temperature : 'N/A'"
                    statusLabelBind="overview?.status?.temperature?.label || 'N/A'"
                    statusToneBind="overview?.status?.temperature?.tone || 'neutral'"
                />

                <x-ui.kpi-card
                    title="Humidity"
                    icon="droplet"
                    :value="$overview['humidity'] !== null ? (string) $overview['humidity'] : 'N/A'"
                    unit="%"
                    :statusLabel="$overview['status']['humidity']['label']"
                    :statusTone="$overview['status']['humidity']['tone']"
                    valueBind="overview?.humidity !== null && overview?.humidity !== undefined ? overview.humidity : 'N/A'"
                    statusLabelBind="overview?.status?.humidity?.label || 'N/A'"
                    statusToneBind="overview?.status?.humidity?.tone || 'neutral'"
                />

                <x-ui.kpi-card
                    title="Gas Index"
                    icon="wind"
                    :value="$overview['gasIndex'] !== null ? (string) $overview['gasIndex'] : 'N/A'"
                    unit=""
                    :statusLabel="$overview['status']['gas']['label']"
                    :statusTone="$overview['status']['gas']['tone']"
                    :secondary="$overview['gasIndex'] === null && $overview['gasMv'] !== null ? $overview['gasMv'].' mV' : null"
                    valueBind="gasValueDisplay()"
                    statusLabelBind="overview?.status?.gas?.label || 'N/A'"
                    statusToneBind="overview?.status?.gas?.tone || 'neutral'"
                    secondaryBind="gasSecondaryDisplay()"
                />
            </div>

            <!-- Dual Y-Axis Trend Chart -->
            <x-ui.chart-card>
                <x-slot:header>
                    <div class="inline-flex flex-wrap items-center gap-1 rounded-[var(--radius-md)] border border-border-strong bg-surface-muted p-1" role="group" aria-label="Time range">
                        @foreach (['live' => 'Live', '1d' => '1 Day', '3d' => '3 Days', '7d' => '1 Week', '30d' => '1 Month'] as $key => $label)
                            <button
                                type="button"
                                @click="setRange('{{ $key }}')"
                                :aria-pressed="(range === '{{ $key }}').toString()"
                                :class="range === '{{ $key }}' ? 'bg-accent-fill text-on-accent-fill' : 'text-text-secondary hover:bg-surface-elevated hover:text-text-primary'"
                                class="min-h-9 rounded-[var(--radius-sm)] px-3 text-sm font-medium transition-colors duration-150"
                            >
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>

                    <div class="flex flex-wrap items-center gap-4 text-xs font-medium text-text-secondary">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-0.5 w-3 bg-accent" aria-hidden="true"></span>
                            Temperature ({{ $tempUnitLabel }})
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-0.5 w-3 bg-text-primary" aria-hidden="true"></span>
                            Humidity (%)
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-0.5 w-3 border-t-2 border-dashed border-text-muted" aria-hidden="true"></span>
                            <span x-text="overview?.series?.gasUnit === 'mv' ? 'MQ-135 (mV)' : 'Gas Index'">{{ $gasSubtitleUnit }}</span>
                        </span>
                    </div>
                </x-slot:header>

                <div x-show="hasSeriesData()" class="relative h-[260px] md:h-[360px]">
                    <canvas x-ref="trendCanvas" aria-label="Telemetry trend chart"></canvas>
                </div>

                <div x-show="!hasSeriesData()" x-cloak class="py-12 text-center text-sm text-text-muted">
                    No readings recorded for this time window yet.
                </div>
            </x-ui.chart-card>
        @endif
    </div>
</x-layouts.app>
