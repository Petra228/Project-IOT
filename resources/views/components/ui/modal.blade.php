@props([
    'id',
    'title',
    'maxWidth' => 'max-w-lg',
    'closedby' => 'closerequest',
])

<dialog
    id="{{ $id }}"
    aria-labelledby="{{ $id }}-title"
    closedby="{{ $closedby }}"
    {{ $attributes->merge(['class' => "w-[calc(100%-2rem)] {$maxWidth}"]) }}
>
    <div class="p-6">
        <div class="flex items-start justify-between gap-4 border-b border-border pb-4">
            <h1 id="{{ $id }}-title" class="text-lg font-semibold text-text-primary">{{ $title }}</h1>
            <button
                type="button"
                onclick="this.closest('dialog').close()"
                aria-label="Close dialog"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[var(--radius-md)] text-text-muted hover:bg-surface-muted hover:text-text-primary"
            >
                <x-ui.icon name="x" class="h-4 w-4" />
            </button>
        </div>

        <div class="mt-4">
            {{ $slot }}
        </div>
    </div>
</dialog>
