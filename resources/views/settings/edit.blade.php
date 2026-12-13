<x-layouts.app title="Settings">
    <div
        class="space-y-6"
        x-data="settingsPage({
            temperatureUnit: {{ Js::from(old('temperature_unit', $prefs['temperature_unit'])) }},
            emailAlerts: {{ Js::from((bool) old('email_alerts', $prefs['email_alerts'])) }}
        })"
    >
        <div>
            <h1 class="text-[1.75rem] leading-9 font-semibold tracking-[-0.02em] text-text-primary">Settings</h1>
            <p class="mt-1 text-sm text-text-secondary">Configure household defaults, display units, and email alert delivery.</p>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
            <!-- Main Settings Form -->
            <div class="xl:col-span-8">
                <form method="POST" action="{{ route('settings.update') }}" @submit="markClean()">
                    @csrf
                    @method('PUT')

                    <x-ui.card padding="p-6" class="divide-y divide-border">
                        <x-ui.section-step step="1" title="General" description="Household name, date formatting, and time zone for all history buckets.">
                            <x-ui.input
                                id="location_name"
                                name="location_name"
                                label="Location Name"
                                :value="old('location_name', $appSetting->location_name)"
                                :error="$errors->first('location_name')"
                                @input="markDirty()"
                                required
                            />

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <x-ui.select
                                    id="date_format"
                                    name="date_format"
                                    label="Date Format"
                                    :error="$errors->first('date_format')"
                                    @change="markDirty()"
                                >
                                    @foreach (config('aeromonitor.allowed_date_formats', []) as $fmt)
                                        <option value="{{ $fmt }}" @selected(old('date_format', $prefs['date_format']) === $fmt)>{{ $fmt }}</option>
                                    @endforeach
                                </x-ui.select>

                                <x-ui.select
                                    id="timezone"
                                    name="timezone"
                                    label="Time Zone"
                                    :error="$errors->first('timezone')"
                                    @change="markDirty()"
                                >
                                    @foreach (config('aeromonitor.timezone_labels', []) as $tzValue => $tzLabel)
                                        <option value="{{ $tzValue }}" @selected(old('timezone', $prefs['timezone']) === $tzValue)>{{ $tzLabel }}</option>
                                    @endforeach
                                </x-ui.select>
                            </div>
                        </x-ui.section-step>

                        <x-ui.section-step step="2" title="Display" description="Temperatures are stored in °C and converted on read and CSV export.">
                            <div>
                                <span class="mb-2 block text-sm font-medium text-text-secondary">Temperature Unit</span>
                                <input type="hidden" name="temperature_unit" :value="temperatureUnit">
                                <div class="inline-flex items-center gap-1 rounded-[var(--radius-md)] border border-border-strong bg-surface-muted p-1" role="group" aria-label="Temperature Unit">
                                    <button
                                        type="button"
                                        @click="temperatureUnit = 'c'; markDirty()"
                                        :aria-pressed="(temperatureUnit === 'c').toString()"
                                        :class="temperatureUnit === 'c' ? 'bg-accent-fill text-on-accent-fill' : 'text-text-secondary hover:bg-surface-elevated hover:text-text-primary'"
                                        class="min-h-9 rounded-[var(--radius-sm)] px-4 text-sm font-medium transition-colors duration-150"
                                    >
                                        Celsius (°C)
                                    </button>
                                    <button
                                        type="button"
                                        @click="temperatureUnit = 'f'; markDirty()"
                                        :aria-pressed="(temperatureUnit === 'f').toString()"
                                        :class="temperatureUnit === 'f' ? 'bg-accent-fill text-on-accent-fill' : 'text-text-secondary hover:bg-surface-elevated hover:text-text-primary'"
                                        class="min-h-9 rounded-[var(--radius-sm)] px-4 text-sm font-medium transition-colors duration-150"
                                    >
                                        Fahrenheit (°F)
                                    </button>
                                </div>
                            </div>
                        </x-ui.section-step>

                        <x-ui.section-step step="3" title="Notifications" description="Receive an email when a household alert rule triggers.">
                            <x-ui.toggle
                                id="email_alerts"
                                name="email_alerts"
                                label="Email Alerts"
                                description="In-app notifications are always recorded."
                                model="emailAlerts"
                                @click="markDirty()"
                            />
                        </x-ui.section-step>
                    </x-ui.card>

                    <div class="mt-4 flex items-center gap-3">
                        <x-ui.button type="submit" variant="primary">Save Changes</x-ui.button>
                        <x-ui.button href="{{ route('settings.edit') }}" variant="secondary" @click="markClean()">Cancel</x-ui.button>
                    </div>
                </form>
            </div>

            <!-- Side Panels -->
            <div class="space-y-6 xl:col-span-4">
                <x-ui.card padding="p-6">
                    <h2 class="text-lg font-semibold text-text-primary">Account</h2>
                    <div class="mt-4 flex items-center gap-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-accent-subtle text-accent">
                            <x-ui.icon name="user" class="h-5 w-5" />
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-text-primary">{{ $user->name }}</p>
                            <p class="truncate text-xs text-text-muted">{{ $user->email }}</p>
                        </div>
                    </div>

                    <div class="mt-4 flex flex-wrap gap-2">
                        <x-ui.button href="{{ route('account.edit') }}" variant="secondary" size="sm">Manage Account</x-ui.button>
                        <x-ui.button href="{{ route('account.password') }}" variant="secondary" size="sm">Change Password</x-ui.button>
                    </div>
                </x-ui.card>

                <x-ui.stat-list
                    title="System &amp; Storage"
                    :items="[
                        ['label' => 'Last Backup', 'value' => $lastBackupLabel],
                        ['label' => 'Telemetry Retention', 'value' => $retentionDays > 0 ? $retentionDays.' days' : 'Unlimited'],
                        ['label' => 'Backup Retention', 'value' => 'Latest '.$backupRetention.' backups'],
                    ]"
                >
                    <div class="mt-4">
                        @if ($hasBackup)
                            <x-ui.button href="{{ route('settings.backup.download') }}" variant="secondary" size="sm" class="w-full">
                                <x-ui.icon name="file-down" class="h-4 w-4" />
                                Download latest backup
                            </x-ui.button>
                        @else
                            <x-ui.button type="button" variant="secondary" size="sm" class="w-full" disabled>
                                No backup file available yet
                            </x-ui.button>
                        @endif
                    </div>
                </x-ui.stat-list>

                <x-ui.card padding="p-6">
                    <h2 class="text-lg font-semibold text-text-primary">Support</h2>
                    <div class="mt-4 space-y-2.5 text-sm">
                        <a href="{{ $supportDocsUrl }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-2.5 text-text-secondary hover:text-accent">
                            <x-ui.icon name="book-open" class="h-4 w-4 text-accent" />
                            <span>Documentation</span>
                        </a>
                        <a href="mailto:{{ $supportEmail }}" class="flex items-center gap-2.5 text-text-secondary hover:text-accent">
                            <x-ui.icon name="mail" class="h-4 w-4 text-accent" />
                            <span>{{ $supportEmail }}</span>
                        </a>
                    </div>
                </x-ui.card>
            </div>
        </div>
    </div>
</x-layouts.app>
