@props([
    'from',
    'to',
    'fromName' => 'from',
    'toName' => 'to',
])

<div class="flex flex-wrap items-center gap-2">
    <div class="flex items-center gap-1.5">
        <label for="{{ $fromName }}-input" class="text-xs font-medium text-text-muted">From</label>
        <input
            id="{{ $fromName }}-input"
            name="{{ $fromName }}"
            type="date"
            value="{{ $from }}"
            {{ $attributes->merge(['class' => 'min-h-11 rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary tabular-nums focus:border-accent']) }}
        >
    </div>
    <div class="flex items-center gap-1.5">
        <label for="{{ $toName }}-input" class="text-xs font-medium text-text-muted">To</label>
        <input
            id="{{ $toName }}-input"
            name="{{ $toName }}"
            type="date"
            value="{{ $to }}"
            {{ $attributes->merge(['class' => 'min-h-11 rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary tabular-nums focus:border-accent']) }}
        >
    </div>
</div>
