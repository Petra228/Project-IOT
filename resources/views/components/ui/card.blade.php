@props([
    'padding' => 'p-6',
])

<div {{ $attributes->merge(['class' => "rounded-[var(--radius-lg)] border border-border-strong bg-surface {$padding}"]) }}>
    {{ $slot }}
</div>
