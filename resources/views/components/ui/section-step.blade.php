@props([
    'step',
    'title',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col gap-4 py-6 sm:flex-row sm:gap-6']) }}>
    <div class="flex w-12 shrink-0 items-start">
        <span class="inline-flex h-8 w-8 items-center justify-center rounded-full border border-accent-border bg-accent-subtle text-sm font-semibold text-accent tabular-nums">
            {{ $step }}
        </span>
    </div>

    <div class="min-w-0 flex-1 space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-text-primary">{{ $title }}</h2>
            @if ($description)
                <p class="mt-0.5 text-sm text-text-muted">{{ $description }}</p>
            @endif
        </div>

        {{ $slot }}
    </div>
</div>
