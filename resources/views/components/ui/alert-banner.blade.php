@props([
    'tone' => 'warn',
    'title' => null,
    'message' => null,
    'autoDismiss' => null,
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
    $dismissAfter = is_numeric($autoDismiss) && (int) $autoDismiss > 0 ? (int) $autoDismiss : null;
@endphp

<div
    role="status"
    @if ($dismissAfter)
        x-data="{ visible: true, timer: null, start() { clearTimeout(this.timer); this.timer = setTimeout(() => { this.visible = false; }, {{ $dismissAfter }}); }, pause() { clearTimeout(this.timer); } }"
        x-init="start()"
        x-show="visible"
        x-transition:leave="transition ease-in duration-200"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @mouseenter="pause()"
        @mouseleave="start()"
        @focusin="pause()"
        @focusout="start()"
    @endif
    {{ $attributes->merge(['class' => "flex items-start gap-3 rounded-[var(--radius-lg)] border px-4 py-3 text-sm {$classes}"]) }}
>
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
    @if ($dismissAfter)
        <button
            type="button"
            @click="pause(); visible = false"
            aria-label="Dismiss notification"
            class="-mr-1 -mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-[var(--radius-sm)] text-text-muted hover:bg-surface-muted hover:text-text-primary"
        >
            <x-ui.icon name="x" class="h-4 w-4" />
        </button>
    @endif
</div>
