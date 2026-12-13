@props([
    'label' => 'Options',
    'align' => 'right',
])

<div x-data="{ open: false }" @keydown.escape.window="open = false" class="relative">
    <button
        type="button"
        @click="open = !open"
        :aria-expanded="open.toString()"
        class="inline-flex min-h-11 items-center gap-2 rounded-[var(--radius-md)] border border-border-strong bg-surface-muted px-3.5 text-sm font-medium text-text-primary hover:bg-surface-elevated"
    >
        <span>{{ $label }}</span>
        <x-ui.icon name="chevron-down" class="h-4 w-4 text-text-muted" />
    </button>

    <div
        x-show="open"
        x-cloak
        @click.outside="open = false"
        class="absolute {{ $align === 'left' ? 'left-0' : 'right-0' }} z-30 mt-2 w-56 rounded-[var(--radius-lg)] border border-border-strong bg-surface-elevated p-2 shadow-[var(--shadow-lg)]"
    >
        {{ $slot }}
    </div>
</div>
