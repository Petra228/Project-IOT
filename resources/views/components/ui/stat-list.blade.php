@props([
    'title',
    'items' => [],
])

<x-ui.card padding="p-6">
    <h2 class="text-lg font-semibold text-text-primary">{{ $title }}</h2>

    @if (count($items) > 0)
        <dl class="mt-4 divide-y divide-border">
            @foreach ($items as $item)
                <div class="flex items-center justify-between gap-4 py-2.5 text-sm">
                    <dt class="text-text-secondary">{{ $item['label'] }}</dt>
                    <dd class="font-semibold text-text-primary tabular-nums {{ $item['class'] ?? '' }}">{{ $item['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    {{ $slot }}
</x-ui.card>
