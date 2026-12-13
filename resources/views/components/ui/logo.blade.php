@props(['class' => 'h-7 w-7'])

<svg {{ $attributes->merge(['class' => $class]) }} xmlns="http://www.w3.org/2000/svg" viewBox="0 0 28 28" fill="none" aria-hidden="true">
    <rect x="1" y="1" width="26" height="26" rx="7" fill="#0f766e" stroke="#14b8a6" stroke-width="1.5"/>
    <path d="M14 6.5L7.5 21.5H10.7L12.1 18H15.9L17.3 21.5H20.5L14 6.5ZM13 15.4L14 12.6L15 15.4H13Z" fill="#ffffff"/>
</svg>
