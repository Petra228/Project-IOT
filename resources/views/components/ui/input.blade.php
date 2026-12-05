@props([
    'id' => null,
    'name' => null,
    'type' => 'text',
    'label' => null,
    'value' => null,
    'icon' => null,
    'hint' => null,
    'error' => null,
    'passwordToggle' => false,
])

<div @if($passwordToggle) x-data="{ showPassword: false }" @endif>
    @if ($label)
        <label @if($id) for="{{ $id }}" @endif class="mb-1.5 block text-sm font-medium text-text-secondary">
            {{ $label }}
        </label>
    @endif

    <div class="relative">
        @if ($icon)
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-text-muted">
                <x-ui.icon :name="$icon" class="h-4 w-4" />
            </span>
        @endif

        <input
            @if($id) id="{{ $id }}" @endif
            @if($name) name="{{ $name }}" @endif
            @if($passwordToggle)
                :type="showPassword ? 'text' : 'password'"
            @else
                type="{{ $type }}"
            @endif
            @if($value !== null) value="{{ $value }}" @endif
            @if($error) aria-invalid="true" @endif
            {{ $attributes->merge(['class' => 'min-h-11 w-full rounded-[var(--radius-sm)] border border-border-strong bg-surface-muted py-2 text-sm text-text-primary placeholder:text-text-disabled transition-colors duration-150 focus:border-accent '.($icon ? 'pl-9 ' : 'pl-3 ').($passwordToggle ? 'pr-11' : 'pr-3')]) }}
        >

        @if ($passwordToggle)
            <button
                type="button"
                @click="showPassword = !showPassword"
                :aria-pressed="showPassword.toString()"
                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                class="absolute inset-y-0 right-1 flex w-9 items-center justify-center rounded-[var(--radius-sm)] text-text-muted hover:text-text-primary"
            >
                <span x-show="!showPassword"><x-ui.icon name="eye" class="h-4 w-4" /></span>
                <span x-show="showPassword" x-cloak><x-ui.icon name="eye-off" class="h-4 w-4" /></span>
            </button>
        @endif
    </div>

    @if ($hint)
        <p class="mt-1 text-xs text-text-muted">{{ $hint }}</p>
    @endif

    @if ($error)
        <p class="mt-1 text-xs text-status-danger">{{ $error }}</p>
    @endif
</div>
