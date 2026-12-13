@props([
    'device',
    'prefs',
    'isAuthenticated' => false,
])

@php
    $online = $device->isOnline();
    $calState = $device->calibrationState();
    $latest = $device->latestReading;
    $temp = \App\Services\UnitConverter::displayTemperature($latest?->temperature, $prefs['temperature_unit']);
    $hum = \App\Services\UnitConverter::displayHumidity($latest?->humidity);
    $tempUnit = $prefs['temperature_unit'] === 'f' ? '°F' : '°C';
    $lastSeen = \App\Services\UnitConverter::formatDate($device->last_seen_at, $prefs['date_format'], $prefs['timezone']);
    $latestCommand = $isAuthenticated ? $device->latestCommand : null;
    $gasLabel = ($latest?->gas_index === null && $latest?->gas_mv !== null) ? 'Gas' : 'Gas Index';
    $gasValue = match (true) {
        $latest?->gas_index !== null => (string) $latest->gas_index,
        $latest?->gas_mv !== null => ((int) round($latest->gas_mv)).' mV',
        default => 'N/A',
    };
@endphp

<x-ui.card padding="p-5" class="flex flex-col justify-between gap-4">
    <div class="space-y-4">
        <!-- Header -->
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h3 class="truncate text-base font-semibold text-text-primary">{{ $device->name }}</h3>
                <p class="mt-0.5 truncate text-xs text-text-muted">{{ $device->location_label }}</p>
            </div>
            <div class="flex shrink-0 flex-wrap items-center justify-end gap-1.5">
                <x-ui.badge :tone="$online ? 'ok' : 'danger'">
                    {{ $online ? 'Online' : 'Offline' }}
                </x-ui.badge>
                @if ($calState === 'uncalibrated')
                    <x-ui.badge tone="neutral">Uncalibrated</x-ui.badge>
                @elseif ($calState === 'due')
                    <x-ui.badge tone="warn">Calibration due</x-ui.badge>
                @endif
            </div>
        </div>

        <!-- Live Telemetry Strip / Offline State -->
        @if ($online && $latest)
            <div class="grid grid-cols-3 divide-x divide-border rounded-[var(--radius-md)] border border-border bg-surface-elevated/60">
                <div class="px-3 py-2.5">
                    <p class="text-[11px] font-medium text-text-muted">Temp</p>
                    <p class="mt-0.5 text-sm font-semibold text-text-primary tabular-nums">
                        {{ $temp !== null ? "{$temp} {$tempUnit}" : 'N/A' }}
                    </p>
                </div>
                <div class="px-3 py-2.5">
                    <p class="text-[11px] font-medium text-text-muted">Humidity</p>
                    <p class="mt-0.5 text-sm font-semibold text-text-primary tabular-nums">
                        {{ $hum !== null ? "{$hum}%" : 'N/A' }}
                    </p>
                </div>
                <div class="px-3 py-2.5">
                    <p class="text-[11px] font-medium text-text-muted">{{ $gasLabel }}</p>
                    <p class="mt-0.5 text-sm font-semibold text-text-primary tabular-nums">
                        {{ $gasValue }}
                    </p>
                </div>
            </div>
        @else
            <div class="rounded-[var(--radius-md)] border border-border bg-surface-elevated/40 px-3 py-2.5 text-xs text-text-muted tabular-nums">
                Last seen {{ $lastSeen ?? 'Never' }}
            </div>
        @endif

        <!-- Device Details -->
        <dl class="grid grid-cols-[auto_1fr] items-baseline gap-x-4 gap-y-2 border-t border-border pt-3 text-xs">
            <dt class="text-text-muted">Model</dt>
            <dd class="truncate text-right text-text-secondary">{{ $device->model }}</dd>

            @if ($device->firmware_version)
                <dt class="text-text-muted">Firmware</dt>
                <dd class="text-right font-mono text-text-secondary">{{ $device->firmware_version }}</dd>
            @endif

            <dt class="text-text-muted">Retrieval interval</dt>
            <dd class="text-right font-mono text-text-secondary tabular-nums">{{ $device->publish_interval }}s</dd>

            @if ($isAuthenticated)
                <dt class="text-text-muted">Sync status</dt>
                <dd class="text-right text-text-secondary">interval {{ $device->publish_interval }}s applied</dd>
            @endif

            @if ($isAuthenticated && $latestCommand)
                <dt class="text-text-muted">Last command</dt>
                <dd class="truncate text-right text-text-secondary">{{ $latestCommand->humanLabel() }}</dd>
            @endif
        </dl>
    </div>

    @if ($isAuthenticated)
        <div class="grid grid-cols-2 gap-2.5 border-t border-border pt-3">
            <x-ui.button
                variant="secondary"
                size="sm"
                @click="openSettings({{ $device->id }})"
            >
                <x-ui.icon name="sliders-horizontal" class="h-4 w-4" />
                Settings
            </x-ui.button>

            @if ($online)
                <x-ui.button
                    variant="secondary"
                    size="sm"
                    @click="openRestart({{ $device->id }}, {{ Js::from($device->name) }})"
                >
                    <x-ui.icon name="rotate-ccw" class="h-4 w-4" />
                    Restart
                </x-ui.button>
            @else
                <x-ui.button
                    variant="secondary"
                    size="sm"
                    disabled
                    title="Device is offline and cannot fetch TalkBack commands"
                >
                    <x-ui.icon name="rotate-ccw" class="h-4 w-4" />
                    Restart (Offline)
                </x-ui.button>
            @endif
        </div>
    @endif
</x-ui.card>
