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
                @if ($summary['paused'] > 0)
                    <x-ui.badge tone="warn">{{ $summary['paused'] }} Paused</x-ui.badge>
                @endif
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
                        <option value="paused" @selected($status === 'paused')>Paused</option>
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
                        ['label' => 'Paused', 'value' => $summary['paused'], 'class' => $summary['paused'] > 0 ? 'text-status-warn' : ''],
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
                                    message="Increase device publish intervals to stay within the 8,200 messages/day free-tier limit."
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

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-ui.input id="add-channel" name="thingspeak_channel_id" label="ThingSpeak Channel ID" hint="Reads field1 Temp, field2 Humidity, field3 MQ-135 mV." required />
                            <x-ui.input id="add-ts-key" name="thingspeak_read_api_key" type="password" label="ThingSpeak Read API Key" autocomplete="new-password" data-1p-ignore data-lpignore="true" />
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-ui.input id="add-tb-id" name="talkback_app_id" label="TalkBack App ID" />
                            <x-ui.input id="add-tb-key" name="talkback_api_key" type="password" label="TalkBack API Key" autocomplete="new-password" data-1p-ignore data-lpignore="true" />
                        </div>

                        <x-ui.input
                            id="add-interval"
                            name="publish_interval"
                            type="number"
                            label="Publish Interval (seconds)"
                            value="60"
                            min="20"
                            max="3600"
                            hint="Allowed 20–3600 seconds (default 60 s)."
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
            <dialog x-ref="settingsDialog" aria-labelledby="device-settings-title" class="w-[calc(100%-2rem)] max-w-lg">
                <div class="p-6" x-show="activeSettingsDevice">
                    <div class="flex items-start justify-between gap-4 border-b border-border pb-4">
                        <h1 id="device-settings-title" class="text-lg font-semibold text-text-primary">
                            Device Settings — <span x-text="activeSettingsDevice?.name"></span>
                        </h1>
                        <button type="button" @click="$refs.settingsDialog.close()" aria-label="Close dialog" class="flex h-9 w-9 items-center justify-center rounded-[var(--radius-md)] text-text-muted hover:bg-surface-muted hover:text-text-primary">
                            <x-ui.icon name="x" class="h-4 w-4" />
                        </button>
                    </div>

                    <form method="POST" :action="`/devices/${activeSettingsDevice?.id}`" class="mt-4 space-y-4">
                        @csrf
                        @method('PUT')

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="edit-name" class="mb-1.5 block text-sm font-medium text-text-secondary">Device Name</label>
                                <input id="edit-name" name="name" type="text" x-model="activeSettingsDevice.name" required class="min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent">
                            </div>
                            <div>
                                <label for="edit-location" class="mb-1.5 block text-sm font-medium text-text-secondary">Location Label</label>
                                <input id="edit-location" name="location_label" type="text" x-model="activeSettingsDevice.location_label" required class="min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="edit-channel" class="mb-1.5 block text-sm font-medium text-text-secondary">ThingSpeak Channel ID</label>
                                <input id="edit-channel" name="thingspeak_channel_id" type="text" x-model="activeSettingsDevice.thingspeak_channel_id" required class="min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent">
                            </div>
                            <div>
                                <div class="mb-1.5 flex items-center justify-between">
                                    <label for="edit-ts-key" class="text-sm font-medium text-text-secondary">ThingSpeak Read Key</label>
                                    <span x-show="activeSettingsDevice?.thingspeak_key_configured" class="text-xs font-medium text-status-ok">Configured</span>
                                </div>
                                <input id="edit-ts-key" x-ref="editTsKey" name="thingspeak_read_api_key" type="password" autocomplete="new-password" data-1p-ignore data-lpignore="true" placeholder="Leave blank to keep existing" class="min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary placeholder:text-text-disabled focus:border-accent">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="edit-tb-id" class="mb-1.5 block text-sm font-medium text-text-secondary">TalkBack App ID</label>
                                <input id="edit-tb-id" name="talkback_app_id" type="text" x-model="activeSettingsDevice.talkback_app_id" class="min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent">
                            </div>
                            <div>
                                <div class="mb-1.5 flex items-center justify-between">
                                    <label for="edit-tb-key" class="text-sm font-medium text-text-secondary">TalkBack API Key</label>
                                    <span x-show="activeSettingsDevice?.talkback_key_configured" class="text-xs font-medium text-status-ok">Configured</span>
                                </div>
                                <input id="edit-tb-key" x-ref="editTbKey" name="talkback_api_key" type="password" autocomplete="new-password" data-1p-ignore data-lpignore="true" placeholder="Leave blank to keep existing" class="min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary placeholder:text-text-disabled focus:border-accent">
                            </div>
                        </div>

                        <div>
                            <label for="edit-interval" class="mb-1.5 block text-sm font-medium text-text-secondary">Publish Interval (seconds)</label>
                            <div class="mb-2 flex flex-wrap gap-2">
                                @foreach ([30, 60, 300] as $preset)
                                    <button
                                        type="button"
                                        @click="setIntervalPreset({{ $preset }})"
                                        :class="Number(activeSettingsDevice?.publish_interval) === {{ $preset }} ? 'bg-accent-fill text-on-accent-fill border-transparent' : 'bg-surface-muted text-text-secondary border-border-strong'"
                                        class="min-h-9 rounded-[var(--radius-sm)] border px-3 text-xs font-medium"
                                    >
                                        {{ $preset }} s
                                    </button>
                                @endforeach
                            </div>
                            <input id="edit-interval" name="publish_interval" type="number" min="20" max="3600" x-model="activeSettingsDevice.publish_interval" required class="min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary tabular-nums focus:border-accent">
                            <p class="mt-1 text-xs text-text-muted">Saving a changed interval queues an INTERVAL command via TalkBack.</p>
                        </div>

                        <!-- Calibrate Clean-Air Baseline -->
                        <div class="rounded-[var(--radius-md)] border border-border bg-surface-muted p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 class="text-sm font-semibold text-text-primary">MQ-135 Clean-Air Baseline</h2>
                                    <p class="mt-0.5 text-xs text-text-muted">
                                        Place the unit in fresh air for 15 minutes; the sensor must have completed burn-in.
                                    </p>
                                </div>
                                <x-ui.button type="button" variant="outline-accent" size="sm" @click="calibrateBaseline()" ::disabled="calibrating">
                                    <span x-text="calibrating ? 'Calibrating...' : 'Calibrate baseline'"></span>
                                </x-ui.button>
                            </div>
                            <p
                                x-show="calibrationFeedback"
                                x-text="calibrationFeedback?.message"
                                :class="calibrationFeedback?.ok ? 'text-status-ok' : 'text-status-danger'"
                                class="mt-2 text-xs font-medium"
                            ></p>
                        </div>

                        <div class="flex items-center justify-between gap-3 border-t border-border pt-4">
                            <x-ui.button type="button" variant="danger-outline" @click="openDeleteConfirm()">
                                <x-ui.icon name="trash-2" class="h-4 w-4" />
                                Delete device
                            </x-ui.button>

                            <div class="flex items-center gap-2">
                                <x-ui.button type="button" variant="secondary" @click="$refs.settingsDialog.close()">Cancel</x-ui.button>
                                <x-ui.button type="submit" variant="primary">Save Settings</x-ui.button>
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

            <!-- Pause / Resume Confirmation -->
            <dialog x-ref="powerDialog" aria-labelledby="power-device-title" class="w-[calc(100%-2rem)] max-w-sm">
                <div class="p-6">
                    <h1 id="power-device-title" class="text-lg font-semibold text-text-primary">
                        <span x-text="powerTarget.action === 'pause' ? 'Pause' : 'Resume'"></span>
                        <span x-text="powerTarget.name"></span>?
                    </h1>
                    <p class="mt-2 text-sm text-text-secondary" x-show="powerTarget.action === 'pause'">
                        This queues a PAUSE command via TalkBack. The ESP32 enters software standby (keeps polling TalkBack without uploading telemetry), and offline alerts stay suppressed.
                    </p>
                    <p class="mt-2 text-sm text-text-secondary" x-show="powerTarget.action === 'resume'">
                        This queues a RESUME command via TalkBack. The ESP32 resumes ThingSpeak telemetry uploads on its next TalkBack poll cycle.
                    </p>
                    <form method="POST" :action="`/devices/${powerTarget.id}/${powerTarget.action}`" class="mt-5 flex justify-end gap-2">
                        @csrf
                        <x-ui.button type="button" variant="secondary" autofocus @click="$refs.powerDialog.close()">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary">
                            <span x-text="powerTarget.action === 'pause' ? 'Queue Pause' : 'Queue Resume'"></span>
                        </x-ui.button>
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
