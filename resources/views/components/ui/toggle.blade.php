@props([
    'id',
    'name' => null,
    'label',
    'description' => null,
    'checked' => false,
    'disabled' => false,
    'model' => null,
])

<div class="flex items-center justify-between gap-4">
    <div class="min-w-0">
        <label for="{{ $id }}" class="block text-sm font-medium text-text-primary">
            {{ $label }}
        </label>
        @if ($description)
            <p class="mt-0.5 text-xs text-text-muted">{{ $description }}</p>
        @endif
    </div>

    <div class="shrink-0">
        @if ($name)
            <input type="hidden" name="{{ $name }}" value="0">
        @endif
        <button
            id="{{ $id }}"
            type="button"
            role="switch"
            @if($disabled) disabled aria-disabled="true" @endif
            @if($model)
                :aria-checked="({{ $model }}).toString()"
                @click="{{ $model }} = !{{ $model }}"
            @else
                aria-checked="{{ $checked ? 'true' : 'false' }}"
            @endif
            {{ $attributes->merge(['class' => 'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full border border-border-strong transition-colors duration-150 disabled:opacity-50']) }}
            @if($model)
                :class="{{ $model }} ? 'bg-accent border-accent' : 'bg-surface-muted'"
            @else
                class="{{ $checked ? 'bg-accent border-accent' : 'bg-surface-muted' }}"
            @endif
        >
            <span class="sr-only">{{ $label }}</span>
            <span
                aria-hidden="true"
                class="pointer-events-none inline-block h-4 w-4 rounded-full bg-white transition-transform duration-150"
                @if($model)
                    :class="{{ $model }} ? 'translate-x-6' : 'translate-x-1'"
                @else
                    class="{{ $checked ? 'translate-x-6' : 'translate-x-1' }}"
                @endif
            ></span>
        </button>
        @if ($name && $model)
            <input type="hidden" name="{{ $name }}" :value="{{ $model }} ? '1' : '0'">
        @elseif ($name)
            <input type="hidden" name="{{ $name }}" value="{{ $checked ? '1' : '0' }}">
        @endif
    </div>
</div>
