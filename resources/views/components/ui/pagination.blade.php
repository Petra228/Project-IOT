@props([
    'page' => 1,
    'lastPage' => 1,
    'prevUrl' => null,
    'nextUrl' => null,
])

<div {{ $attributes->merge(['class' => 'flex items-center justify-between gap-4 border-t border-border pt-4']) }}>
    @if ($prevUrl)
        <x-ui.button variant="secondary" size="sm" :href="$prevUrl">
            <x-ui.icon name="chevron-left" class="h-4 w-4" />
            Prev
        </x-ui.button>
    @else
        <x-ui.button variant="secondary" size="sm" disabled>
            <x-ui.icon name="chevron-left" class="h-4 w-4" />
            Prev
        </x-ui.button>
    @endif

    <span class="text-xs font-medium text-text-muted tabular-nums">
        Page {{ $page }} of {{ $lastPage }}
    </span>

    @if ($nextUrl)
        <x-ui.button variant="secondary" size="sm" :href="$nextUrl">
            Next
            <x-ui.icon name="chevron-right" class="h-4 w-4" />
        </x-ui.button>
    @else
        <x-ui.button variant="secondary" size="sm" disabled>
            Next
            <x-ui.icon name="chevron-right" class="h-4 w-4" />
        </x-ui.button>
    @endif
</div>
