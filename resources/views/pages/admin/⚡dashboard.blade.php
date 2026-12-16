<?php

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Denda;
use App\Models\Detail_Peminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Dashboard Admin')] class extends Component
{
    use AuthorizesAdmin;

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function render()
    {
        $awalHariIni = now()->startOfDay();

        $totalBuku = Buku::query()->count();
        $totalEksemplar = Eksemplar::query()->count();
        $eksemplarTersedia = Eksemplar::query()
            ->where('status', Eksemplar::STATUS_TERSEDIA)
            ->count();

        $peminjamanAktif = Peminjaman::query()
            ->whereHas('detailPeminjaman', fn ($query) => $query->whereNull('tanggal_dikembalikan'))
            ->count();

        $peminjamanTerlambat = Peminjaman::query()
            ->whereHas('detailPeminjaman', function ($query) use ($awalHariIni): void {
                $query->whereNull('tanggal_dikembalikan')
                    ->where('tanggal_jatuh_tempo', '<', $awalHariIni);
            })
            ->count();

        $totalAnggota = Anggota::query()->count();

        $ringkasanDenda = Denda::query()
            ->whereNull('tanggal_dibayar')
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(jumlah_denda), 0) as nominal')
            ->selectRaw("COALESCE(SUM(CASE WHEN jenis = 'keterlambatan' THEN jumlah_denda ELSE 0 END), 0) as keterlambatan")
            ->selectRaw("COALESCE(SUM(CASE WHEN jenis IN ('kerusakan', 'kehilangan') THEN jumlah_denda ELSE 0 END), 0) as kompensasi")
            ->first();

        $transaksiTerbaru = Peminjaman::query()
            ->with([
                'anggota:id,no_anggota,nama',
                'user:id,nama',
                'detailPeminjaman' => fn ($query) => $query
                    ->with(['eksemplar.buku:id,judul,deleted_at', 'dendas'])
                    ->orderBy('id'),
            ])
            ->latest('tanggal_pinjam')
            ->latest('id')
            ->limit(8)
            ->get();

        return $this->view([
            'totalBuku' => $totalBuku,
            'totalEksemplar' => $totalEksemplar,
            'eksemplarTersedia' => $eksemplarTersedia,
            'peminjamanAktif' => $peminjamanAktif,
            'peminjamanTerlambat' => $peminjamanTerlambat,
            'totalAnggota' => $totalAnggota,
            'dendaBelumDibayarCount' => (int) ($ringkasanDenda->jumlah ?? 0),
            'dendaBelumDibayarNominal' => (float) ($ringkasanDenda->nominal ?? 0),
            'dendaKeterlambatanNominal' => (float) ($ringkasanDenda->keterlambatan ?? 0),
            'dendaKompensasiNominal' => (float) ($ringkasanDenda->kompensasi ?? 0),
            'transaksiTerbaru' => $transaksiTerbaru,
        ]);
    }
};
?>

<div class="space-y-6">
    <x-page-header title="Dashboard Admin"
        :description="'Selamat datang, ' . auth()->user()->nama . '. Pantau koleksi, transaksi, dan tagihan perpustakaan.'">
        <x-slot:actions>
            <a href="{{ route('admin.laporan.index') }}" wire:navigate
                class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-blue-700">
                Lihat Laporan
            </a>

            <a href="{{ route('admin.pengaturan.index') }}" wire:navigate
                class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm transition hover:bg-gray-50">
                Pengaturan
            </a>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-stat-card
            label="Total Buku"
            :value="number_format($totalBuku)"
            description="Judul buku aktif"
            tone="blue"
            :href="route('admin.buku.index')"
        />

        <x-stat-card
            label="Total Eksemplar"
            :value="number_format($totalEksemplar)"
            :description="$eksemplarTersedia . ' eksemplar tersedia'"
            tone="gray"
            :href="route('admin.eksemplar.index')"
        />

        <x-stat-card
            label="Peminjaman Aktif"
            :value="number_format($peminjamanAktif)"
            description="Transaksi masih berjalan"
            tone="blue"
        />

        <x-stat-card
            label="Peminjaman Terlambat"
            :value="number_format($peminjamanTerlambat)"
            description="Melewati tanggal jatuh tempo"
            tone="red"
        />

        <x-stat-card
            label="Total Anggota"
            :value="number_format($totalAnggota)"
            description="Anggota terdaftar"
            tone="green"
        />

        <x-stat-card
            label="Tagihan Belum Dibayar"
            :value="'Rp' . number_format($dendaBelumDibayarNominal, 0, ',', '.')"
            :description="$dendaBelumDibayarCount . ' tagihan · Rp' . number_format($dendaKeterlambatanNominal, 0, ',', '.') . ' keterlambatan · Rp' . number_format($dendaKompensasiNominal, 0, ',', '.') . ' kompensasi'"
            tone="yellow"
        />
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
            <div>
                <h2 class="text-base font-bold text-gray-800">Transaksi Terbaru</h2>
                <p class="text-xs text-gray-500">8 transaksi peminjaman terkini.</p>
            </div>

            <a href="{{ route('admin.laporan.index') }}" wire:navigate
                class="text-xs font-semibold text-blue-600 hover:underline">
                Lihat Laporan &rarr;
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">Transaksi</th>
                        <th class="px-6 py-3 font-semibold">Anggota</th>
                        <th class="px-6 py-3 font-semibold">Eksemplar</th>
                        <th class="px-6 py-3 font-semibold">Pengurus</th>
                        <th class="px-6 py-3 font-semibold">Status</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($transaksiTerbaru as $trx)
                        @php
                            $totalItem = $trx->detailPeminjaman->count();
                            $sudahKembali = $trx->detailPeminjaman->whereNotNull('tanggal_dikembalikan')->count();
                            $terlambat = $trx->detailPeminjaman->contains(fn ($d) => ! $d->isDikembalikan() && $d->isTerlambat(now()));
                        @endphp
                        <tr wire:key="admin-dash-trx-{{ $trx->id }}" class="transition hover:bg-gray-50/70">
                            <td class="px-6 py-4">
                                <p class="font-mono text-xs font-semibold text-gray-800">{{ $trx->nomorTransaksi() }}</p>
                                <p class="text-xs text-gray-500">{{ $trx->tanggal_pinjam->translatedFormat('d M Y H:i') }}</p>
                            </td>

                            <td class="px-6 py-4">
                                <p class="font-medium text-gray-800">{{ $trx->anggota?->nama ?? '-' }}</p>
                                <p class="font-mono text-xs text-gray-500">{{ $trx->anggota?->no_anggota ?? '-' }}</p>
                            </td>

                            <td class="px-6 py-4 text-gray-600">
                                {{ $sudahKembali }} / {{ $totalItem }} kembali
                            </td>

                            <td class="px-6 py-4 text-gray-600">{{ $trx->user?->nama ?? '-' }}</td>

                            <td class="px-6 py-4">
                                <div class="flex flex-wrap gap-1">
                                    @if ($sudahKembali === $totalItem)
                                        <x-status-badge tone="green">Selesai</x-status-badge>
                                    @elseif ($sudahKembali > 0)
                                        <x-status-badge tone="yellow">Sebagian</x-status-badge>
                                    @else
                                        <x-status-badge tone="blue">Dipinjam</x-status-badge>
                                    @endif

                                    @if ($terlambat)
                                        <x-status-badge tone="red">Terlambat</x-status-badge>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-gray-500">
                                Belum ada transaksi peminjaman.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
