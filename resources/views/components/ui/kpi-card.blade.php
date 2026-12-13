@props([
    'title',
    'icon',
    'value' => 'N/A',
    'unit' => '',
    'statusLabel' => 'N/A',
    'statusTone' => 'neutral',
    'secondary' => null,
    'valueBind' => null,
    'statusLabelBind' => null,
    'statusToneBind' => null,
    'secondaryBind' => null,
])

@php
    $toneClass = match ($statusTone) {
        'ok' => 'text-status-ok',
        'warn' => 'text-status-warn',
        'danger' => 'text-status-danger',
        default => 'text-text-muted',
    };
@endphp

<x-ui.card padding="p-5" {{ $attributes }}>
    <div class="flex items-center justify-between gap-2">
        <h3 class="text-sm font-semibold text-text-secondary">{{ $title }}</h3>
        <span class="flex h-8 w-8 items-center justify-center rounded-[var(--radius-md)] bg-surface-muted text-accent">
            <x-ui.icon :name="$icon" class="h-4 w-4" />
        </span>
    </div>

    <div class="mt-3 flex items-baseline gap-1.5" aria-live="polite">
        <span
            class="text-[2.5rem] leading-[2.75rem] font-bold tracking-[-0.03em] text-accent tabular-nums"
            @if($valueBind) x-text="{{ $valueBind }}" @endif
        >{{ $value }}</span>
        @if ($unit !== '')
            <span class="text-sm font-medium text-text-muted">{{ $unit }}</span>
        @endif
    </div>

    <div class="mt-3 flex items-center justify-between gap-2 text-xs font-medium">
        <span
            class="{{ $toneClass }}"
            @if($statusLabelBind) x-text="{{ $statusLabelBind }}" @endif
            @if($statusToneBind) :class="toneClass({{ $statusToneBind }})" @endif
        >{{ $statusLabel }}</span>

        @if ($secondary !== null || $secondaryBind !== null)
            <span
                class="font-mono text-text-muted tabular-nums"
                @if($secondaryBind) x-text="{{ $secondaryBind }}" x-show="{{ $secondaryBind }}" @endif
            >{{ $secondary }}</span>
        @endif
    </div>
</x-ui.card>
