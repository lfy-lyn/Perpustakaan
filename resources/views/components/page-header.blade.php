@props([
    'title',
    'description' => null,
    'breadcrumbs' => [],
])

<div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
    <div>
        @if (! empty($breadcrumbs))
            <nav aria-label="Breadcrumb" class="mb-1.5 flex items-center gap-1.5 text-xs font-medium text-gray-600">
                @foreach ($breadcrumbs as $crumb)
                    @if (! $loop->first)
                        <span class="text-gray-300">/</span>
                    @endif
                    @if (! empty($crumb['url']))
                        <a href="{{ $crumb['url'] }}" wire:navigate class="hover:text-gray-700 transition">
                            {{ $crumb['label'] }}
                        </a>
                    @else
                        <span class="text-gray-700">{{ $crumb['label'] }}</span>
                    @endif
                @endforeach
            </nav>
        @endif

        <h1 class="text-2xl font-bold tracking-tight text-gray-800">{{ $title }}</h1>

        @if ($description)
            <p class="mt-1 text-sm text-gray-600">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="flex flex-nowrap items-center justify-end gap-2">
            {{ $actions }}
        </div>
    @endisset
</div>
