@props([
    'title' => null,
    'subtitle' => null,
])

<x-ui.card padding="p-6" {{ $attributes }}>
    @if ($title || isset($header))
        <div class="mb-4 flex flex-wrap items-center justify-between gap-4">
            @if (isset($header))
                {{ $header }}
            @else
                <div>
                    <h2 class="text-lg font-semibold text-text-primary">{{ $title }}</h2>
                    @if ($subtitle)
                        <p class="text-xs font-medium text-text-muted">{{ $subtitle }}</p>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{ $slot }}
</x-ui.card>
