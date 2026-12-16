@props([
    'label',
    'value',
    'description' => null,
    'tone' => 'blue',
    'href' => null,
])

@php
    $accent = match ($tone) {
        'green' => 'bg-green-50 text-green-700 ring-green-200',
        'yellow' => 'bg-yellow-50 text-yellow-700 ring-yellow-200',
        'red' => 'bg-red-50 text-red-700 ring-red-200',
        'gray' => 'bg-gray-100 text-gray-700 ring-gray-200',
        default => 'bg-blue-50 text-blue-700 ring-blue-200',
    };
@endphp

<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-gray-300">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $label }}</p>
            <p class="mt-2 text-2xl font-bold tracking-tight text-gray-800">{{ $value }}</p>
        </div>

        @isset($icon)
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg ring-1 {{ $accent }}">
                {{ $icon }}
            </div>
        @endisset
    </div>

    @if ($description || $href)
        <div class="mt-3 flex items-center justify-between gap-2 border-t border-gray-100 pt-3 text-xs">
            <span class="text-gray-500">{{ $description }}</span>
            @if ($href)
                <a href="{{ $href }}" wire:navigate class="font-semibold text-blue-600 hover:text-blue-700">
                    Lihat &rarr;
                </a>
            @endif
        </div>
    @endif
</div>
