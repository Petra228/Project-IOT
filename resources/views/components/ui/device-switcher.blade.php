@props([
    'devices' => collect(),
    'activeDevice' => null,
])

<div x-data="{ open: false }" @keydown.escape.window="open = false" class="relative">
    <button
        type="button"
        @click="open = !open"
        :aria-expanded="open.toString()"
        class="inline-flex min-h-11 max-w-64 items-center gap-2 rounded-[var(--radius-md)] border border-border-strong bg-surface-muted px-3 text-sm font-medium text-text-primary hover:bg-surface-elevated"
    >
        @if ($activeDevice)
            <x-ui.status-pill :online="$activeDevice->isOnline()" :paused="$activeDevice->isPaused()" :label="$activeDevice->name" />
        @else
            <x-ui.status-pill :online="false" label="No devices" />
        @endif
        <x-ui.icon name="chevron-down" class="h-4 w-4 shrink-0 text-text-muted" />
    </button>

    <div
        x-show="open"
        x-cloak
        @click.outside="open = false"
        class="absolute left-0 z-30 mt-2 w-72 rounded-[var(--radius-lg)] border border-border-strong bg-surface-elevated p-2 shadow-[var(--shadow-lg)]"
    >
        @if ($devices->isEmpty())
            <p class="px-3 py-2 text-xs text-text-muted">No devices registered yet.</p>
        @else
            <ul class="space-y-1">
                @foreach ($devices as $device)
                    <li>
                        <form method="POST" action="{{ route('devices.select', $device) }}">
                            @csrf
                            <button
                                type="submit"
                                class="flex w-full items-center justify-between gap-2 rounded-[var(--radius-md)] px-3 py-2 text-left text-sm transition-colors duration-150 {{ $activeDevice && $activeDevice->id === $device->id ? 'bg-accent-subtle text-text-primary' : 'text-text-secondary hover:bg-surface-muted hover:text-text-primary' }}"
                            >
                                <span class="flex min-w-0 items-center gap-2">
                                    <span class="h-2 w-2 shrink-0 rounded-full {{ $device->isPaused() ? 'bg-status-warn' : ($device->isOnline() ? 'bg-status-ok' : 'bg-status-danger') }}" aria-hidden="true"></span>
                                    <span class="truncate font-medium">{{ $device->name }}</span>
                                </span>
                                <span class="shrink-0 text-xs text-text-muted">{{ $device->location_label }}</span>
                            </button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
