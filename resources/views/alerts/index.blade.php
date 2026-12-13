@php
    $isAuthenticated = auth()->check();
    $tempUnit = $prefs['temperature_unit'];
    $tempSuffix = $tempUnit === 'f' ? '°F' : '°C';
@endphp

<x-layouts.app title="Alerts">
    <div
        class="space-y-6"
        x-data="alertsPage({
            search: {{ Js::from($search) }},
            type: {{ Js::from($type) }},
            status: {{ Js::from($status) }},
            highlightId: {{ Js::from($highlightId) }}
        })"
    >
        <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-[1.75rem] leading-9 font-semibold tracking-[-0.02em] text-text-primary">Alerts</h1>
                <x-ui.badge tone="{{ $activeCount > 0 ? 'danger' : 'ok' }}">
                    {{ $activeCount }} Active
                </x-ui.badge>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <form
                    x-ref="filterForm"
                    method="GET"
                    action="{{ route('alerts.index') }}"
                    class="flex flex-wrap items-center gap-2"
                >
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-text-muted">
                            <x-ui.icon name="search" class="h-4 w-4" />
                        </span>
                        <input
                            type="search"
                            name="search"
                            x-model="search"
                            @input="onSearchInput()"
                            placeholder="Search alerts..."
                            aria-label="Search alerts"
                            class="min-h-11 w-52 rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted pr-3 pl-9 text-sm text-text-primary placeholder:text-text-disabled focus:border-accent"
                        >
                    </div>

                    <select
                        name="type"
                        x-model="type"
                        @change="$refs.filterForm.submit()"
                        aria-label="Filter by alert type"
                        class="min-h-11 rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent"
                    >
                        <option value="">All types</option>
                        <option value="temperature">Temperature</option>
                        <option value="humidity">Humidity</option>
                        <option value="gas_index">Gas Index</option>
                        <option value="device_offline">Device Offline</option>
                    </select>

                    <input type="hidden" name="status" :value="status">

                    <div class="inline-flex items-center gap-1 rounded-[var(--radius-md)] border border-border-strong bg-surface-muted p-1" role="group" aria-label="Filter by status">
                        @foreach (['active' => 'Active', 'resolved' => 'Resolved', 'all' => 'All'] as $value => $label)
                            <button
                                type="button"
                                @click="setStatus('{{ $value }}')"
                                :aria-pressed="(status === '{{ $value }}').toString()"
                                :class="status === '{{ $value }}' ? 'bg-accent-fill text-on-accent-fill' : 'text-text-secondary hover:bg-surface-elevated hover:text-text-primary'"
                                class="min-h-9 rounded-[var(--radius-sm)] px-3 text-sm font-medium transition-colors duration-150"
                            >
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                </form>

                @auth
                    <x-ui.button type="button" variant="primary" @click="openCreateRule()">
                        <x-ui.icon name="plus" class="h-4 w-4" />
                        New Rule
                    </x-ui.button>
                @endauth
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
            <!-- Alerts Feed -->
            <div class="space-y-4 xl:col-span-8">
                @if ($alerts->isEmpty())
                    <x-ui.empty-state
                        icon="check-circle-2"
                        title="No alerts match this view"
                        description="Adjust your filters or check back after the next scheduled sync."
                    />
                @else
                    @foreach ($alerts as $alert)
                        @php
                            $time = \App\Services\UnitConverter::formatDate($alert->triggered_at, $prefs['date_format'], $prefs['timezone']) ?? '';
                        @endphp
                        <x-ui.alert-card
                            :alert="$alert"
                            :formattedTime="$time"
                            :highlighted="$highlightId === $alert->id"
                            :canMutate="$isAuthenticated"
                        />
                    @endforeach

                    <x-ui.pagination
                        :page="$alerts->currentPage()"
                        :lastPage="$alerts->lastPage()"
                        :prevUrl="$alerts->previousPageUrl()"
                        :nextUrl="$alerts->nextPageUrl()"
                    />
                @endif
            </div>

            <!-- Rules + Monthly Stats -->
            <div class="space-y-6 xl:col-span-4">
                <x-ui.card padding="p-6">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold text-text-primary">Alert Rules</h2>
                    </div>

                    @if ($rules->isEmpty())
                        <p class="mt-4 text-sm text-text-muted">No alert rules configured.</p>
                    @else
                        <div class="mt-4 space-y-3">
                            @foreach ($rules as $rule)
                                @php
                                    $displayThreshold = $rule->threshold;
                                    if ($rule->metric === 'temperature' && $tempUnit === 'f' && $rule->threshold !== null) {
                                        $displayThreshold = round((float) \App\Services\UnitConverter::celsiusToFahrenheit($rule->threshold));
                                    } elseif ($rule->threshold !== null) {
                                        $displayThreshold = round($rule->threshold);
                                    }

                                    $ruleSummary = match ($rule->metric) {
                                        'device_offline' => 'Device Offline',
                                        'temperature' => 'Temperature '.($rule->operator === 'lt' ? '<' : '>')." {$displayThreshold} {$tempSuffix}",
                                        'humidity' => 'Humidity '.($rule->operator === 'lt' ? '<' : '>')." {$displayThreshold}%",
                                        'gas_index' => 'Gas Index '.($rule->operator === 'lt' ? '<' : '>')." {$displayThreshold}",
                                        default => $rule->metricLabel(),
                                    };

                                    $rulePayload = [
                                        'id' => $rule->id,
                                        'metric' => $rule->metric,
                                        'operator' => $rule->operator,
                                        'displayThreshold' => $displayThreshold,
                                        'device_id' => $rule->device_id,
                                        'enabled' => $rule->enabled,
                                    ];
                                @endphp

                                <div class="flex items-center justify-between gap-3 rounded-[var(--radius-md)] border border-border bg-surface-muted px-3.5 py-2.5">
                                    <div class="min-w-0">
                                        @if ($isAuthenticated)
                                            <button
                                                type="button"
                                                @click="openEditRule({{ Js::from($rulePayload) }})"
                                                class="block truncate text-left text-sm font-medium text-text-primary hover:text-accent"
                                            >
                                                {{ $ruleSummary }}
                                            </button>
                                        @else
                                            <span class="block truncate text-sm font-medium text-text-primary">{{ $ruleSummary }}</span>
                                        @endif
                                        <span class="block text-xs text-text-muted">
                                            {{ $rule->device?->name ?? 'All devices' }}
                                        </span>
                                    </div>

                                    @if ($isAuthenticated)
                                        <form method="POST" action="{{ route('alert-rules.toggle', $rule) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button
                                                type="submit"
                                                role="switch"
                                                aria-checked="{{ $rule->enabled ? 'true' : 'false' }}"
                                                aria-label="Toggle {{ $ruleSummary }}"
                                                class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full border border-border-strong transition-colors duration-150 {{ $rule->enabled ? 'bg-accent border-accent' : 'bg-surface' }}"
                                            >
                                                <span
                                                    aria-hidden="true"
                                                    class="inline-block h-4 w-4 rounded-full bg-white transition-transform duration-150 {{ $rule->enabled ? 'translate-x-6' : 'translate-x-1' }}"
                                                ></span>
                                            </button>
                                        </form>
                                    @else
                                        <x-ui.badge :tone="$rule->enabled ? 'ok' : 'neutral'">
                                            {{ $rule->enabled ? 'On' : 'Off' }}
                                        </x-ui.badge>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-ui.card>

                <x-ui.stat-list
                    title="Monthly Statistics"
                    :items="[
                        ['label' => 'Triggered', 'value' => $monthlyStats['triggered']],
                        ['label' => 'Acknowledged', 'value' => $monthlyStats['acknowledged']],
                        ['label' => 'Resolved', 'value' => $monthlyStats['resolved']],
                    ]"
                />
            </div>
        </div>

        @auth
            <!-- Create / Edit Rule Dialog -->
            <dialog x-ref="ruleDialog" aria-labelledby="rule-dialog-title" class="w-[calc(100%-2rem)] max-w-md">
                <div class="p-6">
                    <div class="flex items-start justify-between gap-4 border-b border-border pb-4">
                        <h1 id="rule-dialog-title" class="text-lg font-semibold text-text-primary" x-text="ruleForm.id ? 'Edit Alert Rule' : 'New Alert Rule'"></h1>
                        <button type="button" @click="$refs.ruleDialog.close()" aria-label="Close dialog" class="flex h-9 w-9 items-center justify-center rounded-[var(--radius-md)] text-text-muted hover:bg-surface-muted hover:text-text-primary">
                            <x-ui.icon name="x" class="h-4 w-4" />
                        </button>
                    </div>

                    <form
                        method="POST"
                        :action="ruleForm.id ? `/alert-rules/${ruleForm.id}` : '{{ route('alert-rules.store') }}'"
                        class="mt-4 space-y-4"
                    >
                        @csrf
                        <template x-if="ruleForm.id">
                            <input type="hidden" name="_method" value="PUT">
                        </template>

                        <div>
                            <label for="rule-metric" class="mb-1.5 block text-sm font-medium text-text-secondary">Metric</label>
                            <select id="rule-metric" name="metric" x-model="ruleForm.metric" class="min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent">
                                <option value="temperature">Temperature</option>
                                <option value="humidity">Humidity</option>
                                <option value="gas_index">Gas Index</option>
                                <option value="device_offline">Device Offline</option>
                            </select>
                        </div>

                        <div x-show="ruleForm.metric !== 'device_offline'" class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="rule-operator" class="mb-1.5 block text-sm font-medium text-text-secondary">Condition</label>
                                <select id="rule-operator" name="operator" x-model="ruleForm.operator" :disabled="ruleForm.metric === 'device_offline'" class="min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent">
                                    <option value="gt">Greater than (&gt;)</option>
                                    <option value="lt">Less than (&lt;)</option>
                                </select>
                            </div>

                            <div>
                                <label for="rule-threshold" class="mb-1.5 block text-sm font-medium text-text-secondary">
                                    Threshold
                                    <span x-show="ruleForm.metric === 'temperature'">({{ $tempSuffix }})</span>
                                    <span x-show="ruleForm.metric === 'humidity'">(%)</span>
                                </label>
                                <input
                                    id="rule-threshold"
                                    type="number"
                                    step="any"
                                    name="threshold"
                                    x-model="ruleForm.threshold"
                                    :disabled="ruleForm.metric === 'device_offline'"
                                    :required="ruleForm.metric !== 'device_offline'"
                                    class="min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary tabular-nums focus:border-accent"
                                >
                            </div>
                        </div>

                        <div>
                            <label for="rule-device" class="mb-1.5 block text-sm font-medium text-text-secondary">Device Scope</label>
                            <select id="rule-device" name="device_id" x-model="ruleForm.device_id" class="min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary focus:border-accent">
                                <option value="">All devices</option>
                                @foreach ($devices as $device)
                                    <option value="{{ $device->id }}">{{ $device->name }} ({{ $device->location_label }})</option>
                                @endforeach
                            </select>
                        </div>

                        <label class="flex items-center gap-2 text-sm text-text-secondary">
                            <input type="hidden" name="enabled" value="0">
                            <input type="checkbox" name="enabled" value="1" x-model="ruleForm.enabled" class="h-4 w-4 rounded border-border-strong bg-surface-muted accent-accent">
                            <span>Rule enabled</span>
                        </label>

                        <div class="flex items-center justify-between gap-3 border-t border-border pt-4">
                            <template x-if="ruleForm.id">
                                <x-ui.button type="button" variant="danger-outline" @click="openDeleteRule()">
                                    <x-ui.icon name="trash-2" class="h-4 w-4" />
                                    Delete
                                </x-ui.button>
                            </template>
                            <div class="ml-auto flex items-center gap-2">
                                <x-ui.button type="button" variant="secondary" @click="$refs.ruleDialog.close()">Cancel</x-ui.button>
                                <x-ui.button type="submit" variant="primary">Save Rule</x-ui.button>
                            </div>
                        </div>
                    </form>
                </div>
            </dialog>

            <!-- Delete Rule Confirmation -->
            <dialog x-ref="deleteRuleDialog" aria-labelledby="delete-rule-title" class="w-[calc(100%-2rem)] max-w-sm">
                <div class="p-6">
                    <h1 id="delete-rule-title" class="text-lg font-semibold text-text-primary">Delete alert rule?</h1>
                    <p class="mt-2 text-sm text-text-secondary">
                        Open alerts for this rule will be resolved immediately, and past alert history will remain intact.
                    </p>
                    <form method="POST" :action="`/alert-rules/${ruleForm.id}`" class="mt-5 flex justify-end gap-2">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="button" variant="secondary" autofocus @click="$refs.deleteRuleDialog.close()">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="danger-outline">Delete Rule</x-ui.button>
                    </form>
                </div>
            </dialog>
        @endauth
    </div>
</x-layouts.app>
