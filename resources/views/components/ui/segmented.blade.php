@props([
    'options' => [],
    'active' => null,
    'name' => null,
])

<div {{ $attributes->merge(['class' => 'inline-flex flex-wrap items-center gap-1 rounded-[var(--radius-md)] border border-border-strong bg-surface-muted p-1']) }} role="group">
    @foreach ($options as $value => $label)
        @php $isActive = (string) $active === (string) $value; @endphp
        <button
            type="button"
            data-value="{{ $value }}"
            @if ($name) name="{{ $name }}" value="{{ $value }}" @endif
            class="min-h-9 rounded-[var(--radius-sm)] px-3 text-sm font-medium transition-colors duration-150 {{ $isActive ? 'bg-accent-fill text-on-accent-fill' : 'text-text-secondary hover:bg-surface-elevated hover:text-text-primary' }}"
            aria-pressed="{{ $isActive ? 'true' : 'false' }}"
        >
            {{ $label }}
        </button>
    @endforeach
</div>
