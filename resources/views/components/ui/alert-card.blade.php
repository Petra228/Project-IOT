@props([
    'alert',
    'formattedTime',
    'highlighted' => false,
    'canMutate' => false,
])

@php
    $tone = match ($alert->status) {
        'active' => 'danger',
        'acknowledged' => 'warn',
        default => 'ok',
    };
    $statusLabel = match ($alert->status) {
        'active' => 'Active',
        'acknowledged' => 'Acknowledged',
        default => 'Resolved',
    };
@endphp

<x-ui.card
    id="alert-{{ $alert->id }}"
    padding="p-5"
    class="{{ $highlighted ? 'border-accent ring-2 ring-accent/40' : '' }}"
>
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
        <div class="min-w-0 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="text-sm font-semibold text-text-primary">{{ $alert->title }}</h3>
                <x-ui.badge :tone="$tone">{{ $statusLabel }}</x-ui.badge>
            </div>
            <p class="text-sm text-text-secondary">{{ $alert->message }}</p>
            <p class="text-xs text-text-muted">
                {{ $alert->device?->name ?? 'Unknown device' }}
                @if ($alert->device?->location_label)
                    · {{ $alert->device->location_label }}
                @endif
            </p>
        </div>

        <div class="flex shrink-0 flex-col items-start gap-2 sm:items-end">
            <span class="font-mono text-xs text-text-muted tabular-nums">{{ $formattedTime }}</span>

            @if ($canMutate && $alert->status === 'active')
                <form method="POST" action="{{ route('alerts.acknowledge', $alert) }}">
                    @csrf
                    <x-ui.button type="submit" variant="outline-accent" size="sm">
                        Acknowledge
                    </x-ui.button>
                </form>
            @endif
        </div>
    </div>
</x-ui.card>
