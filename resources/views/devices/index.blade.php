<x-layouts.app title="Devices">
    <div
        class="space-y-6"
        x-data="devicesPage({
            devicesById: {{ Js::from($devicesPayload) }}
        })"
    >
        <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-[1.75rem] leading-9 font-semibold tracking-[-0.02em] text-text-primary">Devices</h1>
                <x-ui.badge tone="ok">{{ $summary['online'] }} Online</x-ui.badge>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <form method="GET" action="{{ route('devices.index') }}" class="flex flex-wrap items-center gap-2">
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-text-muted">
                            <x-ui.icon name="search" class="h-4 w-4" />
                        </span>
                        <input
                            type="search"
                            name="search"
                            value="{{ $search }}"
                            placeholder="Search name or location..."
                            aria-label="Search devices"
                            class="min-h-11 w-52 rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted pr-3 pl-9 text-sm text-text-primary placeholder:text-text-disabled focus:border-accent"
                        >
                    </div>

                    <select
                        name="status"
                        onchange="this.form.submit()"
                        aria-label="Filter by device status"
                        class="min-h-11 rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent"
                    >
                        <option value="all" @selected($status === 'all')>All</option>
                        <option value="online" @selected($status === 'online')>Online</option>
                        <option value="offline" @selected($status === 'offline')>Offline</option>
                    </select>

                    <x-ui.button type="submit" variant="secondary">Filter</x-ui.button>
                </form>

                @auth
                    <x-ui.button type="button" variant="primary" @click="openAddDialog()">
                        <x-ui.icon name="plus" class="h-4 w-4" />
                        New Device
                    </x-ui.button>
                @endauth
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
            <!-- Devices Grid -->
            <div class="xl:col-span-8">
                @if ($devices->isEmpty())
                    <x-ui.empty-state
                        icon="laptop"
                        title="No devices found"
                        description="Add a new ESP32 monitor or clear your search filter."
                    >
                        @auth
                            <x-ui.button type="button" variant="primary" @click="openAddDialog()">
                                <x-ui.icon name="plus" class="h-4 w-4" />
                                New Device
                            </x-ui.button>
                        @endauth
                    </x-ui.empty-state>
                @else
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        @foreach ($devices as $device)
                            <x-ui.device-card
                                :device="$device"
                                :prefs="$prefs"
                                :isAuthenticated="$isAuthenticated"
                            />
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Right Rail -->
            <div class="space-y-6 xl:col-span-4">
                <x-ui.stat-list
                    title="Device Summary"
                    :items="[
                        ['label' => 'Total Devices', 'value' => $summary['total']],
                        ['label' => 'Online', 'value' => $summary['online'], 'class' => 'text-status-ok'],
                        ['label' => 'Offline', 'value' => $summary['offline'], 'class' => $summary['offline'] > 0 ? 'text-status-danger' : ''],
                        ['label' => 'Needs Calibration', 'value' => $summary['needsCalibration'], 'class' => $summary['needsCalibration'] > 0 ? 'text-status-warn' : ''],
                    ]"
                />

                @if ($isAuthenticated && $usage !== null)
                    @php
                        $overBudget = $usage['messagesPerDay'] > $usage['budget'];
                    @endphp
                    <x-ui.stat-list
                        title="ThingSpeak Usage"
                        :items="[
                            ['label' => 'Estimated Messages / Day', 'value' => number_format($usage['messagesPerDay'])],
                            ['label' => 'Free Tier Budget', 'value' => number_format($usage['budget'])],
                        ]"
                    >
                        @if ($overBudget)
                            <div class="mt-4">
                                <x-ui.alert-banner
                                    tone="warn"
                                    title="Budget exceeded"
                                    message="Increase the ThingSpeak retrieval intervals to stay within the 8,200 requests/day free-tier limit."
                                />
                            </div>
                        @endif
                    </x-ui.stat-list>
                @endif
            </div>
        </div>

        @auth
            <!-- Add Device Dialog -->
            <dialog x-ref="addDeviceDialog" aria-labelledby="add-device-title" class="w-[calc(100%-2rem)] max-w-lg">
                <div class="p-6">
                    <div class="flex items-start justify-between gap-4 border-b border-border pb-4">
                        <h1 id="add-device-title" class="text-lg font-semibold text-text-primary">New Device</h1>
                        <button type="button" @click="$refs.addDeviceDialog.close()" aria-label="Close dialog" class="flex h-9 w-9 items-center justify-center rounded-[var(--radius-md)] text-text-muted hover:bg-surface-muted hover:text-text-primary">
                            <x-ui.icon name="x" class="h-4 w-4" />
                        </button>
                    </div>

                    <form method="POST" action="{{ route('devices.store') }}" class="mt-4 space-y-4">
                        @csrf
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-ui.input id="add-name" name="name" label="Device Name" required autofocus />
                            <x-ui.input id="add-location" name="location_label" label="Location Label" required />
                        </div>

                        <x-ui.input id="add-model" name="model" label="Model" value="ESP32 + DHT11 + MQ-135" />

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-ui.input id="add-channel" name="thingspeak_channel_id" label="ThingSpeak Channel ID" required />
                            <x-ui.input id="add-ts-key" name="thingspeak_read_api_key" type="password" label="ThingSpeak Read API Key" autocomplete="off" />
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-ui.input id="add-tb-id" name="talkback_app_id" label="TalkBack App ID" />
                            <x-ui.input id="add-tb-key" name="talkback_api_key" type="password" label="TalkBack API Key" autocomplete="off" />
                        </div>

                        <x-ui.input
                            id="add-interval"
                            name="publish_interval"
                            type="number"
                            label="ThingSpeak Retrieval Interval (seconds)"
                            value="60"
                            min="20"
                            max="3600"
                            hint="How often the website retrieves this device's ThingSpeak data. Allowed 20–3600 seconds (default 60 s)."
                            required
                        />

                        <div class="flex justify-end gap-2 border-t border-border pt-4">
                            <x-ui.button type="button" variant="secondary" @click="$refs.addDeviceDialog.close()">Cancel</x-ui.button>
                            <x-ui.button type="submit" variant="primary">Create Device</x-ui.button>
                        </div>
                    </form>
                </div>
            </dialog>

            <!-- Device Settings & Calibration Dialog -->
            <dialog x-ref="settingsDialog" aria-labelledby="device-settings-title" @close="cancelBaselineCalibration()" class="w-[calc(100%-2rem)] max-w-xl">
                <div class="p-6" x-show="activeSettingsDevice">
                    <div class="flex items-start justify-between gap-4 border-b border-border pb-4">
                        <div class="min-w-0">
                            <p class="text-xs font-medium text-text-muted">Device Settings</p>
                            <h1 id="device-settings-title" class="mt-0.5 truncate text-lg font-semibold text-text-primary" x-text="activeSettingsDevice?.name"></h1>
                        </div>
                        <button type="button" @click="$refs.settingsDialog.close()" aria-label="Close dialog" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[var(--radius-md)] text-text-muted hover:bg-surface-muted hover:text-text-primary">
                            <x-ui.icon name="x" class="h-4 w-4" />
                        </button>
                    </div>

                    <form method="POST" :action="`/devices/${activeSettingsDevice?.id}`" class="mt-5 space-y-5">
                        @csrf
                        @method('PUT')

                        <!-- General -->
                        <div class="space-y-3">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-text-muted">General</p>

                            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                <div>
                                    <label for="edit-name" class="mb-1.5 block text-xs font-medium text-text-secondary">Device Name</label>
                                    <input id="edit-name" name="name" type="text" x-model="activeSettingsDevice.name" required class="min-h-10 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent">
                                </div>
                                <div>
                                    <label for="edit-location" class="mb-1.5 block text-xs font-medium text-text-secondary">Location Label</label>
                                    <input id="edit-location" name="location_label" type="text" x-model="activeSettingsDevice.location_label" required class="min-h-10 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent">
                                </div>
                            </div>

                            <div>
                                <label for="edit-model" class="mb-1.5 block text-xs font-medium text-text-secondary">Model</label>
                                <input id="edit-model" name="model" type="text" x-model="activeSettingsDevice.model" class="min-h-10 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent">
                            </div>
                        </div>

                        <!-- Connection -->
                        <div class="space-y-3 border-t border-border pt-4">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-text-muted">ThingSpeak &amp; TalkBack</p>

                            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                <div>
                                    <label for="edit-channel" class="mb-1.5 block text-xs font-medium text-text-secondary">ThingSpeak Channel ID</label>
                                    <input id="edit-channel" name="thingspeak_channel_id" type="text" x-model="activeSettingsDevice.thingspeak_channel_id" required class="min-h-10 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 font-mono text-sm text-text-primary tabular-nums focus:border-accent">
                                </div>
                                <div>
                                    <div class="mb-1.5 flex items-center justify-between gap-2">
                                        <label for="edit-ts-key" class="text-xs font-medium text-text-secondary">ThingSpeak Read Key</label>
                                        <span x-show="activeSettingsDevice?.thingspeak_key_configured" class="inline-flex items-center gap-1 rounded-full bg-accent-subtle px-2 py-0.5 text-[11px] font-medium text-status-ok">Configured</span>
                                    </div>
                                    <input id="edit-ts-key" name="thingspeak_read_api_key" type="password" autocomplete="off" placeholder="Leave blank to keep existing" class="min-h-10 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary placeholder:text-text-disabled focus:border-accent">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                <div>
                                    <label for="edit-tb-id" class="mb-1.5 block text-xs font-medium text-text-secondary">TalkBack App ID</label>
                                    <input id="edit-tb-id" name="talkback_app_id" type="text" x-model="activeSettingsDevice.talkback_app_id" class="min-h-10 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 font-mono text-sm text-text-primary tabular-nums focus:border-accent">
                                </div>
                                <div>
                                    <div class="mb-1.5 flex items-center justify-between gap-2">
                                        <label for="edit-tb-key" class="text-xs font-medium text-text-secondary">TalkBack API Key</label>
                                        <span x-show="activeSettingsDevice?.talkback_key_configured" class="inline-flex items-center gap-1 rounded-full bg-accent-subtle px-2 py-0.5 text-[11px] font-medium text-status-ok">Configured</span>
                                    </div>
                                    <input id="edit-tb-key" name="talkback_api_key" type="password" autocomplete="off" placeholder="Leave blank to keep existing" class="min-h-10 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary placeholder:text-text-disabled focus:border-accent">
                                </div>
                            </div>
                        </div>

                        <!-- Polling & Calibration -->
                        <div class="space-y-4 border-t border-border pt-4">
                            <div>
                                <label for="edit-interval" class="mb-1.5 block text-xs font-medium text-text-secondary">ThingSpeak Retrieval Interval</label>
                                <div class="flex flex-wrap items-center gap-2.5">
                                    <div class="relative w-32">
                                        <input id="edit-interval" name="publish_interval" type="number" min="20" max="3600" x-model="activeSettingsDevice.publish_interval" required class="min-h-10 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted pl-3 pr-9 text-sm text-text-primary tabular-nums focus:border-accent">
                                        <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-xs text-text-muted">sec</span>
                                    </div>
                                    <div class="inline-flex items-center gap-1 rounded-[var(--radius-sm)] border border-border-strong bg-surface p-1" role="group" aria-label="Interval presets">
                                        @foreach ([30, 60, 300] as $preset)
                                            <button
                                                type="button"
                                                @click="setIntervalPreset({{ $preset }})"
                                                :class="Number(activeSettingsDevice?.publish_interval) === {{ $preset }} ? 'bg-accent-fill text-on-accent-fill' : 'text-text-secondary hover:bg-surface-elevated hover:text-text-primary'"
                                                class="min-h-8 rounded-[4px] px-3 text-xs font-medium tabular-nums transition-colors duration-150"
                                            >
                                                {{ $preset }}s
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-[var(--radius-md)] border border-border bg-surface/60 p-4">
                                <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                    <div class="min-w-0 flex-1">
                                        <h2 class="text-sm font-semibold text-text-primary">Automatic MQ-135 Calibration</h2>
                                        <p class="mt-1 text-xs leading-relaxed text-text-muted">
                                            Place the device outdoors in clean air for 15 continuous minutes of Good readings. Keep this window open while collecting samples.
                                        </p>
                                    </div>
                                    <x-ui.button type="button" variant="outline-accent" size="sm" class="shrink-0" @click="startBaselineCalibration()" ::disabled="calibrating">
                                        <span x-text="calibrating ? 'Calibrating...' : 'Start Calibration'"></span>
                                    </x-ui.button>
                                </div>
                                <div x-show="calibrating" x-cloak class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-xs text-text-secondary">
                                    <span>Time remaining: <span class="font-mono font-semibold text-text-primary tabular-nums" x-text="calibrationCountdown()"></span></span>
                                    <span>Good readings: <span class="font-mono font-semibold text-text-primary tabular-nums" x-text="calibrationSampleCount"></span></span>
                                    <button type="button" class="font-medium text-status-danger hover:underline" @click="cancelBaselineCalibration()">Cancel</button>
                                </div>
                                <p
                                    x-show="calibrationFeedback"
                                    x-text="calibrationFeedback?.message"
                                    :class="calibrationFeedback?.ok ? 'text-status-ok' : 'text-status-warn'"
                                    class="mt-2.5 text-xs font-medium"
                                    role="status"
                                ></p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                            <x-ui.button type="button" variant="danger-outline" size="sm" @click="openDeleteConfirm()">
                                <x-ui.icon name="trash-2" class="h-4 w-4" />
                                Delete device
                            </x-ui.button>

                            <div class="flex items-center gap-2">
                                <x-ui.button type="button" variant="secondary" size="sm" @click="$refs.settingsDialog.close()">Cancel</x-ui.button>
                                <x-ui.button type="submit" variant="primary" size="sm">Save Settings</x-ui.button>
                            </div>
                        </div>
                    </form>
                </div>
            </dialog>

            <!-- Restart Confirmation -->
            <dialog x-ref="restartDialog" aria-labelledby="restart-device-title" class="w-[calc(100%-2rem)] max-w-sm">
                <div class="p-6">
                    <h1 id="restart-device-title" class="text-lg font-semibold text-text-primary">Restart <span x-text="restartTarget.name"></span>?</h1>
                    <p class="mt-2 text-sm text-text-secondary">
                        This queues a RESTART command via TalkBack. The ESP32 restarts on its next publish cycle.
                    </p>
                    <form method="POST" :action="`/devices/${restartTarget.id}/restart`" class="mt-5 flex justify-end gap-2">
                        @csrf
                        <x-ui.button type="button" variant="secondary" autofocus @click="$refs.restartDialog.close()">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary">Queue Restart</x-ui.button>
                    </form>
                </div>
            </dialog>

            <!-- Delete Device Confirmation -->
            <dialog x-ref="deleteDeviceDialog" aria-labelledby="delete-device-title" class="w-[calc(100%-2rem)] max-w-sm">
                <div class="p-6">
                    <h1 id="delete-device-title" class="text-lg font-semibold text-text-primary">Delete device?</h1>
                    <p class="mt-2 text-sm text-text-secondary">
                        All locally mirrored telemetry readings and command history for <span class="font-semibold text-text-primary" x-text="activeSettingsDevice?.name"></span> will be deleted.
                    </p>
                    <form method="POST" :action="`/devices/${activeSettingsDevice?.id}`" class="mt-5 flex justify-end gap-2">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="button" variant="secondary" autofocus @click="$refs.deleteDeviceDialog.close()">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="danger-outline">Delete Device</x-ui.button>
                    </form>
                </div>
            </dialog>
        @endauth
    </div>
</x-layouts.app>
