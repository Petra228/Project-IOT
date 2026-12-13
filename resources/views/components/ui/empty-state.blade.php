@props([
    'icon' => 'laptop',
    'title',
    'description' => null,
])

<x-ui.card padding="p-8" {{ $attributes->merge(['class' => 'text-center']) }}>
    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-[var(--radius-lg)] bg-surface-muted text-accent">
        <x-ui.icon :name="$icon" class="h-6 w-6" />
    </div>
    <h2 class="mt-4 text-lg font-semibold text-text-primary">{{ $title }}</h2>
    @if ($description)
        <p class="mx-auto mt-1.5 max-w-md text-sm text-text-secondary">{{ $description }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-5 flex justify-center">
            {{ $slot }}
        </div>
    @endif
</x-ui.card>
