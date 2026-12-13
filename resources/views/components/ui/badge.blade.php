@props([
    'tone' => 'neutral',
])

@php
    $classes = match ($tone) {
        'ok', 'teal' => 'bg-accent-subtle text-status-ok border-accent-border',
        'warn' => 'bg-surface-muted text-status-warn border-status-warn/30',
        'danger' => 'bg-surface-muted text-status-danger border-status-danger/30',
        default => 'bg-surface-muted text-text-secondary border-border-strong',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium tabular-nums {$classes}"]) }}>
    {{ $slot }}
</span>
