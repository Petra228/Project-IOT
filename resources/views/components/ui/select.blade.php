@props([
    'id' => null,
    'name' => null,
    'label' => null,
    'error' => null,
])

<div>
    @if ($label)
        <label @if($id) for="{{ $id }}" @endif class="mb-1.5 block text-sm font-medium text-text-secondary">
            {{ $label }}
        </label>
    @endif

    <select
        @if($id) id="{{ $id }}" @endif
        @if($name) name="{{ $name }}" @endif
        {{ $attributes->merge(['class' => 'min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted px-3 text-sm text-text-primary transition-colors duration-150 focus:border-accent']) }}
    >
        {{ $slot }}
    </select>

    @if ($error)
        <p class="mt-1 text-xs text-status-danger">{{ $error }}</p>
    @endif
</div>
