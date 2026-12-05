@props([
    'device',
    'prefs',
    'isAuthenticated' => false,
])

@php
    $paused = $device->isPaused();
    $online = $device->isOnline();
    $calState = $device->calibrationState();
    $latest = $device->latestReading;
    $temp = \App\Services\UnitConverter::displayTemperature($latest?->temperature, $prefs['temperature_unit']);
    $hum = \App\Services\UnitConverter::displayHumidity($latest?->humidity);
    $tempUnit = $prefs['temperature_unit'] === 'f' ? '°F' : '°C';
    $lastSeen = \App\Services\UnitConverter::formatDate($device->last_seen_at, $prefs['date_format'], $prefs['timezone']);
    $latestCommand = $isAuthenticated ? $device->latestCommand : null;
@endphp

<x-ui.card padding="p-5" class="flex flex-col justify-between gap-4">
    <div class="space-y-3">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
                <h3 class="truncate text-sm font-semibold text-text-primary">{{ $device->name }}</h3>
                <p class="text-xs text-text-muted">{{ $device->location_label }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                @if ($paused)
                    <x-ui.badge tone="warn">Paused</x-ui.badge>
                @elseif ($online)
                    <x-ui.badge tone="ok">Online</x-ui.badge>
                @else
                    <x-ui.badge tone="danger">Offline</x-ui.badge>
                @endif
                @if ($calState === 'uncalibrated')
                    <x-ui.badge tone="neutral">Uncalibrated</x-ui.badge>
                @elseif ($calState === 'due')
                    <x-ui.badge tone="warn">Calibration due</x-ui.badge>
                @endif
            </div>
        </div>

        <dl class="grid grid-cols-2 gap-x-4 gap-y-1.5 border-t border-border pt-3 text-xs">
            <dt class="text-text-muted">Interval</dt>
            <dd class="text-right font-mono text-text-secondary tabular-nums">{{ $device->publish_interval }} s</dd>
        </dl>
    </div>

    <div class="space-y-3 border-t border-border pt-3">
        @if ($paused)
            <p class="text-xs text-status-warn tabular-nums">
                Monitoring paused · Last seen {{ $lastSeen ?? 'Never' }}
            </p>
        @elseif ($online && $latest)
            <p class="text-xs text-text-secondary tabular-nums">
                <span class="font-medium text-text-muted">Live:</span>
                {{ $temp !== null ? "{$temp} {$tempUnit}" : 'N/A' }}
                | {{ $hum !== null ? "{$hum}%" : 'N/A' }}
                |
                @if ($latest->gas_index !== null)
                    Gas Index {{ $latest->gas_index }}
                @elseif ($latest->gas_mv !== null)
                    {{ (int) round($latest->gas_mv) }} mV
                @else
                    N/A
                @endif
            </p>
        @else
            <p class="text-xs text-text-muted tabular-nums">
                Last seen {{ $lastSeen ?? 'Never' }}
            </p>
        @endif

        @if ($isAuthenticated && $latestCommand)
            <p class="text-xs text-text-muted">
                Command: <span class="text-text-secondary">{{ $latestCommand->humanLabel() }}</span>
            </p>
        @endif

        @if ($isAuthenticated)
            <div class="grid grid-cols-2 gap-2">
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
                        title="{{ $paused ? 'Resume the device before restarting' : 'Device is offline and cannot fetch TalkBack commands' }}"
                    >
                        <x-ui.icon name="rotate-ccw" class="h-4 w-4" />
                        {{ $paused ? 'Restart (Paused)' : 'Restart (Offline)' }}
                    </x-ui.button>
                @endif

                <div class="col-span-2">
                    @if ($paused)
                        <x-ui.button
                            variant="outline-accent"
                            size="sm"
                            class="w-full"
                            @click="openPowerToggle({{ $device->id }}, {{ Js::from($device->name) }}, 'resume')"
                        >
                            <x-ui.icon name="play" class="h-4 w-4" />
                            Resume Monitoring
                        </x-ui.button>
                    @elseif ($online)
                        <x-ui.button
                            variant="secondary"
                            size="sm"
                            class="w-full"
                            @click="openPowerToggle({{ $device->id }}, {{ Js::from($device->name) }}, 'pause')"
                        >
                            <x-ui.icon name="pause" class="h-4 w-4" />
                            Pause Monitoring
                        </x-ui.button>
                    @else
                        <x-ui.button
                            variant="secondary"
                            size="sm"
                            class="w-full"
                            disabled
                            title="Device is offline and cannot fetch TalkBack commands"
                        >
                            <x-ui.icon name="pause" class="h-4 w-4" />
                            Pause (Offline)
                        </x-ui.button>
                    @endif
                </div>
            </div>
        @endif
    </div>
</x-ui.card>
