@props([
    'online' => false,
    'paused' => false,
    'label' => 'No devices',
])

@php
    $dotClass = match (true) {
        $paused === true => 'bg-status-warn',
        $online === true => 'bg-status-ok',
        $label === 'No devices' => 'bg-text-disabled',
        default => 'bg-status-danger',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 text-sm font-medium text-text-primary']) }}>
    <span class="h-2 w-2 shrink-0 rounded-full {{ $dotClass }}" aria-hidden="true"></span>
    <span class="truncate">{{ $label }}</span>
</span>
