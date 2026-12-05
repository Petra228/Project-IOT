@props([
    'tone' => 'warn',
    'title' => null,
    'message' => null,
])

@php
    $classes = match ($tone) {
        'ok' => 'border-accent-border bg-accent-subtle text-text-primary',
        'danger' => 'border-status-danger/40 bg-surface-elevated text-text-primary',
        default => 'border-status-warn/40 bg-surface-elevated text-text-primary',
    };
    $iconColor = match ($tone) {
        'ok' => 'text-status-ok',
        'danger' => 'text-status-danger',
        default => 'text-status-warn',
    };
    $iconName = $tone === 'ok' ? 'check-circle-2' : 'triangle-alert';
@endphp

<div role="status" {{ $attributes->merge(['class' => "flex items-start gap-3 rounded-[var(--radius-lg)] border px-4 py-3 text-sm {$classes}"]) }}>
    <x-ui.icon :name="$iconName" class="mt-0.5 h-5 w-5 shrink-0 {{ $iconColor }}" />
    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        @if ($message)
            <p class="text-text-secondary">{{ $message }}</p>
        @endif
        {{ $slot }}
    </div>
</div>
