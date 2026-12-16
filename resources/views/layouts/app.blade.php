<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $title ?? 'Perpustakaan' }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-gray-100 print:bg-white">

    @auth
        <div x-data="{ sidebarOpen: false }" x-on:close-sidebar.window="sidebarOpen = false"
            x-on:keydown.escape.window="sidebarOpen = false" class="flex min-h-screen">
            <div x-show="sidebarOpen" x-cloak x-on:click="sidebarOpen = false"
                class="fixed inset-0 z-40 bg-black/40 lg:hidden" aria-hidden="true"></div>

            <div id="app-sidebar" x-cloak
                class="fixed inset-y-0 left-0 z-50 transform transition-transform duration-200 lg:static lg:z-auto lg:translate-x-0 print:hidden"
                x-bind:class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
                <x-sidebar />
            </div>

            <div class="flex min-w-0 flex-1 flex-col">
                <header class="flex items-center gap-3 border-b border-gray-200 bg-white px-4 py-3 lg:hidden print:hidden">
                    <button type="button" x-on:click="sidebarOpen = true"
                        x-bind:aria-expanded="sidebarOpen ? 'true' : 'false'" aria-controls="app-sidebar"
                        aria-label="Buka menu navigasi"
                        class="rounded-lg border border-gray-300 p-2 text-gray-600 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500/40">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"
                            aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5" />
                        </svg>
                    </button>

                    <span class="text-sm font-semibold text-gray-800">Perpustakaan</span>
                </header>

                <main class="min-w-0 flex-1 p-4 sm:p-6 lg:p-8 print:p-0">
                    <div class="mx-auto max-w-7xl">
                        {{ $slot }}
                    </div>
                </main>
            </div>
        </div>
    @else
        {{ $slot }}
    @endauth

    @livewireScripts
</body>
</html>
