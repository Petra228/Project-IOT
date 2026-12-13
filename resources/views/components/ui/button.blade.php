@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
])

@php
    $variantClasses = match ($variant) {
        'primary' => 'bg-accent-fill text-on-accent-fill hover:bg-accent-fill-hover border border-transparent',
        'secondary' => 'bg-surface-muted text-text-primary hover:bg-surface-elevated border border-border-strong',
        'outline-accent' => 'bg-accent-subtle text-accent hover:bg-accent-fill hover:text-on-accent-fill border border-accent-border',
        'ghost' => 'bg-transparent text-text-secondary hover:bg-surface-elevated hover:text-text-primary border border-transparent',
        'danger-outline' => 'bg-transparent text-status-danger hover:bg-surface-elevated border border-status-danger/40',
        default => 'bg-accent-fill text-on-accent-fill hover:bg-accent-fill-hover border border-transparent',
    };

    $sizeClasses = match ($size) {
        'sm' => 'min-h-9 px-3 text-sm',
        'icon' => 'h-11 w-11 p-0',
        default => 'min-h-11 px-4 text-sm',
    };

    $classes = "inline-flex items-center justify-center gap-2 rounded-[var(--radius-md)] font-medium transition-colors duration-150 disabled:opacity-50 {$variantClasses} {$sizeClasses}";
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </button>
@endif
