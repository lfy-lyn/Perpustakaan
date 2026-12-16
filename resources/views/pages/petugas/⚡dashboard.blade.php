<?php

use App\Livewire\Concerns\AuthorizesPetugas;
use App\Models\Anggota;
use App\Models\Denda;
use App\Models\Detail_Peminjaman;
use App\Models\Peminjaman;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Dashboard Pengurus')] class extends Component
{
    use AuthorizesPetugas;

    public function render()
    {
        $awalHariIni = now()->startOfDay();
        $akhirHariIni = now()->endOfDay();

        $totalAnggota = Anggota::query()->count();
        $anggotaAktif = Anggota::query()->where('status', Anggota::STATUS_AKTIF)->count();

        $peminjamanAktif = Peminjaman::query()
            ->whereHas('detailPeminjaman', fn ($query) => $query->whereNull('tanggal_dikembalikan'))
            ->count();

        $eksemplarDipinjam = Detail_Peminjaman::query()
            ->whereNull('tanggal_dikembalikan')
            ->count();

        $pengembalianHariIni = Detail_Peminjaman::query()
            ->whereBetween('tanggal_dikembalikan', [$awalHariIni, $akhirHariIni])
            ->count();

        $peminjamanTerlambat = Peminjaman::query()
            ->whereHas('detailPeminjaman', function ($query) use ($awalHariIni): void {
                $query->whereNull('tanggal_dikembalikan')
                    ->where('tanggal_jatuh_tempo', '<', $awalHariIni);
            })
            ->count();

        $ringkasanDenda = Denda::query()
            ->whereNull('tanggal_dibayar')
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(jumlah_denda), 0) as nominal')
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
            'totalAnggota' => $totalAnggota,
            'anggotaAktif' => $anggotaAktif,
            'peminjamanAktif' => $peminjamanAktif,
            'eksemplarDipinjam' => $eksemplarDipinjam,
            'pengembalianHariIni' => $pengembalianHariIni,
            'peminjamanTerlambat' => $peminjamanTerlambat,
            'dendaBelumDibayarCount' => (int) ($ringkasanDenda->jumlah ?? 0),
            'dendaBelumDibayarNominal' => (float) ($ringkasanDenda->nominal ?? 0),
            'transaksiTerbaru' => $transaksiTerbaru,
        ]);
    }
};
?>

<div class="space-y-6">
    <x-page-header
        title="Dashboard Petugas"
        :description="'Selamat datang, ' . auth()->user()->nama . '. Pantau ringkasan operasional perpustakaan hari ini.'"
    >
        <x-slot:actions>
            <a href="{{ route('petugas.peminjaman.index') }}" wire:navigate
                class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-blue-700">
                + Peminjaman Baru
            </a>

            <a href="{{ route('petugas.pengembalian.index') }}" wire:navigate
                class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm transition hover:bg-gray-50">
                Proses Pengembalian
            </a>
        </x-slot:actions>
    </x-page-header>

    {{-- Statistik Operasional --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-stat-card
            label="Total Anggota"
            :value="number_format($totalAnggota)"
            :description="$anggotaAktif . ' anggota berstatus aktif'"
            tone="blue"
            :href="route('petugas.anggota.index')"
        />

        <x-stat-card
            label="Peminjaman Aktif"
            :value="number_format($peminjamanAktif)"
            description="Transaksi masih berjalan"
            tone="blue"
            :href="route('petugas.pengembalian.index')"
        />

        <x-stat-card
            label="Eksemplar Dipinjam"
            :value="number_format($eksemplarDipinjam)"
            description="Unit fisik buku di anggota"
            tone="gray"
            :href="route('petugas.riwayat.index')"
        />

        <x-stat-card
            label="Pengembalian Hari Ini"
            :value="number_format($pengembalianHariIni)"
            description="Eksemplar dikembalikan hari ini"
            tone="green"
            :href="route('petugas.riwayat.index')"
        />

        <x-stat-card
            label="Peminjaman Terlambat"
            :value="number_format($peminjamanTerlambat)"
            description="Melewati tanggal jatuh tempo"
            tone="red"
            :href="route('petugas.pengembalian.index')"
        />

        <x-stat-card
            label="Denda Belum Dibayar"
            :value="'Rp' . number_format($dendaBelumDibayarNominal, 0, ',', '.')"
            :description="$dendaBelumDibayarCount . ' tagihan belum lunas'"
            tone="yellow"
            :href="route('petugas.denda.index')"
        />
    </div>

    {{-- Transaksi Terbaru --}}
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
            <div>
                <h2 class="text-base font-bold text-gray-800">Transaksi Terbaru</h2>
                <p class="text-xs text-gray-500">8 transaksi peminjaman terkini.</p>
            </div>

            <a href="{{ route('petugas.riwayat.index') }}" wire:navigate
                class="text-xs font-semibold text-blue-600 hover:underline">
                Lihat Semua Riwayat &rarr;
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
                        <tr wire:key="dash-trx-{{ $trx->id }}" class="transition hover:bg-gray-50/70">
                            <td class="px-6 py-4">
                                <p class="font-mono text-xs font-semibold text-gray-800">{{ $trx->nomorTransaksi() }}</p>
                                <p class="text-xs text-gray-500">{{ $trx->tanggal_pinjam->translatedFormat('d M Y H:i') }}</p>
                            </td>

                            <td class="px-6 py-4">
                                <p class="font-medium text-gray-800">{{ $trx->anggota?->nama ?? '-' }}</p>
                                <p class="text-xs font-mono text-gray-500">{{ $trx->anggota?->no_anggota ?? '-' }}</p>
                            </td>

                            <td class="px-6 py-4 text-xs text-gray-700">
                                @if ($totalItem > 0)
                                    <span>{{ $trx->detailPeminjaman->first()?->eksemplar?->buku?->judul ?? '-' }}</span>
                                    @if ($totalItem > 1)
                                        <span class="text-gray-400">+{{ $totalItem - 1 }} lainnya</span>
                                    @endif
                                @else
                                    -
                                @endif
                            </td>

                            <td class="px-6 py-4 text-xs text-gray-600">
                                {{ $trx->user?->nama ?? '-' }}
                            </td>

                            <td class="px-6 py-4">
                                @if ($totalItem > 0 && $sudahKembali === $totalItem)
                                    <x-status-badge tone="green">Selesai</x-status-badge>
                                @elseif ($terlambat)
                                    <x-status-badge tone="red">Terlambat</x-status-badge>
                                @elseif ($sudahKembali > 0)
                                    <x-status-badge tone="yellow">Sebagian ({{ $sudahKembali }}/{{ $totalItem }})</x-status-badge>
                                @else
                                    <x-status-badge tone="blue">Dipinjam</x-status-badge>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-sm text-gray-500">
                                Belum ada transaksi peminjaman yang tercatat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
