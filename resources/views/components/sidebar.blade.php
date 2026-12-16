@php
    $user = auth()->user();

    $menus = $user->isAdmin()
        ? [
            ['label' => 'Dashboard', 'routes' => ['admin.dashboard']],
            [
                'label' => 'Kelola Buku',
                'children' => [
                    ['label' => 'Buku', 'route' => 'admin.buku.index'],
                    ['label' => 'Eksemplar', 'route' => 'admin.eksemplar.index'],
                    ['label' => 'Kategori', 'route' => 'admin.kategori.index'],
                    ['label' => 'Penerbit', 'route' => 'admin.penerbit.index'],
                    ['label' => 'Rak', 'route' => 'admin.rak.index'],
                ],
            ],
            ['label' => 'Kelola Pengguna', 'routes' => ['admin.pengguna.index']],
            ['label' => 'Laporan', 'routes' => ['admin.laporan.index']],
            ['label' => 'Pengaturan', 'routes' => ['admin.pengaturan.index']],
        ]
        : [
            ['label' => 'Dashboard', 'routes' => ['petugas.dashboard']],
            ['label' => 'Anggota', 'routes' => ['petugas.anggota.index']],
            ['label' => 'Peminjaman', 'routes' => ['petugas.peminjaman.index']],
            ['label' => 'Pengembalian', 'routes' => ['petugas.pengembalian.index']],
            ['label' => 'Denda', 'routes' => ['petugas.denda.index']],
            ['label' => 'Riwayat Transaksi', 'routes' => ['petugas.riwayat.index']],
        ];
@endphp

<aside class="flex h-full min-h-screen w-64 shrink-0 flex-col border-r border-gray-200 bg-white print:hidden">
    <div class="flex items-start justify-between border-b border-gray-100 px-6 py-5">
        <div>
            <p class="text-lg font-bold text-gray-800">Perpustakaan</p>
            <p class="mt-0.5 text-xs uppercase tracking-wide text-gray-500">{{ $user->role }}</p>
        </div>

        <button type="button" x-on:click="$dispatch('close-sidebar')" aria-label="Tutup menu navigasi"
            class="rounded-lg p-1.5 text-xl text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500/40 lg:hidden">
            &times;
        </button>
    </div>

    <nav class="flex-1 space-y-1 overflow-y-auto p-4">
        @foreach ($menus as $menu)
            @if (isset($menu['children']))
                <p class="px-4 pb-1 pt-3 text-xs font-semibold uppercase tracking-wide text-gray-500">
                    {{ $menu['label'] }}
                </p>

                @foreach ($menu['children'] as $child)
                    @php
                        $aktif = request()->routeIs(\Illuminate\Support\Str::beforeLast($child['route'], '.') . '.*');
                    @endphp

                    @if (Route::has($child['route']))
                        <a
                            href="{{ route($child['route']) }}"
                            wire:navigate
                            x-on:click="$dispatch('close-sidebar')"
                            @if ($aktif) aria-current="page" @endif
                            @class([
                                'block rounded-lg py-2 pl-7 pr-4 text-sm font-medium transition',
                                'bg-blue-600 text-white' => $aktif,
                                'text-gray-700 hover:bg-gray-100' => ! $aktif,
                            ])
                        >
                            {{ $child['label'] }}
                        </a>
                    @endif
                @endforeach
            @else
                @php
                    $tersedia = collect($menu['routes'])->first(fn ($name) => Route::has($name));
                    $aktif = collect($menu['routes'])->contains(fn ($name) => request()->routeIs($name));
                @endphp

                @if ($tersedia)
                    <a
                        href="{{ route($tersedia) }}"
                        wire:navigate
                        x-on:click="$dispatch('close-sidebar')"
                        @if ($aktif) aria-current="page" @endif
                        @class([
                            'block rounded-lg px-4 py-2.5 text-sm font-medium transition',
                            'bg-blue-600 text-white' => $aktif,
                            'text-gray-700 hover:bg-gray-100' => ! $aktif,
                        ])
                    >
                        {{ $menu['label'] }}
                    </a>
                @else
                    <span class="block cursor-not-allowed rounded-lg px-4 py-2.5 text-sm text-gray-400" title="Belum tersedia">
                        {{ $menu['label'] }}
                    </span>
                @endif
            @endif
        @endforeach
    </nav>

    <div class="space-y-3 border-t border-gray-100 p-4">
        <div class="text-sm">
            <p class="font-medium text-gray-800">{{ $user->nama }}</p>
            <p class="text-gray-500">{{ $user->nama_pengguna }}</p>
        </div>

        <livewire:logout-button />
    </div>
</aside>
