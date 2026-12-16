@props([
    'tone' => 'gray',
])

@php
    $classes = match ($tone) {
        'green' => 'bg-green-50 text-green-700 ring-green-200',
        'blue' => 'bg-blue-50 text-blue-700 ring-blue-200',
        'yellow' => 'bg-yellow-50 text-yellow-700 ring-yellow-200',
        'red' => 'bg-red-50 text-red-700 ring-red-200',
        default => 'bg-gray-100 text-gray-700 ring-gray-200',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {$classes}"]) }}>
    {{ $slot }}
</span>
