<?php

use App\Livewire\Concerns\AuthorizesPetugas;
use App\Models\Peminjaman;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Riwayat Transaksi')] class extends Component
{
    use AuthorizesPetugas, WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $tanggalDari = '';

    public string $tanggalSampai = '';

    #[Locked]
    public ?int $detailId = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedTanggalDari(): void
    {
        $this->resetPage();
    }

    public function updatedTanggalSampai(): void
    {
        $this->resetPage();
    }

    public function resetFilter(): void
    {
        $this->search = '';
        $this->statusFilter = '';
        $this->tanggalDari = '';
        $this->tanggalSampai = '';
        $this->resetPage();
    }

    public function showDetail(int $id): void
    {
        $this->authorizePetugas();

        $this->detailId = Peminjaman::findOrFail($id)->id;
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    public function render()
    {
        $awalHariIni = now()->startOfDay();

        $transaksis = Peminjaman::query()
            ->with([
                'anggota:id,no_anggota,nama,status',
                'user:id,nama,is_active',
                'detailPeminjaman' => fn ($query) => $query
                    ->with(['eksemplar.buku:id,judul,deleted_at', 'dendas'])
                    ->orderBy('id'),
            ])
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';
                $numericId = preg_replace('/[^0-9]/', '', $this->search);

                $query->where(function ($query) use ($term, $numericId): void {
                    if ($numericId !== '') {
                        $query->orWhere('id', (int) $numericId);
                    }

                    $query->orWhereHas('anggota', function ($query) use ($term): void {
                        $query->where('no_anggota', 'like', $term)
                            ->orWhere('nama', 'like', $term);
                    })->orWhereHas('user', function ($query) use ($term): void {
                        $query->where('nama', 'like', $term);
                    })->orWhereHas('detailPeminjaman.eksemplar', function ($query) use ($term): void {
                        $query->where('kode_eksemplar', 'like', $term)
                            ->orWhereHas('buku', fn ($query) => $query->where('judul', 'like', $term));
                    });
                });
            })
            ->when($this->tanggalDari !== '', fn ($query) => $query->whereDate('tanggal_pinjam', '>=', $this->tanggalDari))
            ->when($this->tanggalSampai !== '', fn ($query) => $query->whereDate('tanggal_pinjam', '<=', $this->tanggalSampai))
            ->when($this->statusFilter === 'dipinjam', function ($query): void {
                $query->whereHas('detailPeminjaman', fn ($query) => $query->whereNull('tanggal_dikembalikan'));
            })
            ->when($this->statusFilter === 'selesai', function ($query): void {
                $query->whereHas('detailPeminjaman')
                    ->whereDoesntHave('detailPeminjaman', fn ($query) => $query->whereNull('tanggal_dikembalikan'));
            })
            ->when($this->statusFilter === 'terlambat', function ($query) use ($awalHariIni): void {
                $query->whereHas('detailPeminjaman', function ($query) use ($awalHariIni): void {
                    $query->whereNull('tanggal_dikembalikan')
                        ->where('tanggal_jatuh_tempo', '<', $awalHariIni);
                });
            })
            ->latest('tanggal_pinjam')
            ->latest('id')
            ->paginate(10);

        $detail = $this->detailId
            ? Peminjaman::query()
                ->with([
                    'anggota',
                    'user:id,nama,nama_pengguna,is_active',
                    'detailPeminjaman' => fn ($query) => $query
                        ->with(['eksemplar.buku:id,judul,isbn,deleted_at', 'eksemplar.rak:id,kode_rak,nama_rak', 'dendas.user:id,nama'])
                        ->orderBy('id'),
                ])
                ->find($this->detailId)
            : null;

        return $this->view([
            'transaksis' => $transaksis,
            'detail' => $detail,
        ]);
    }
};
?>

<div class="space-y-6">
    <x-page-header
        title="Riwayat Transaksi"
        description="Telusuri seluruh transaksi peminjaman, pengembalian, keterlambatan, dan denda."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('petugas.dashboard')],
            ['label' => 'Riwayat Transaksi'],
        ]"
    />

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="grid grid-cols-1 gap-3 border-b border-gray-100 p-4 lg:grid-cols-12">
            <div class="lg:col-span-4">
                <input type="text" wire:model.live.debounce.300ms="search"
                    aria-label="Cari TRX, anggota, pengurus, kode, atau judul..." placeholder="Cari TRX, anggota, pengurus, kode, atau judul..."
                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
            </div>

            <div class="lg:col-span-3">
                <select wire:model.live="statusFilter" aria-label="Filter status transaksi"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    <option value="">Semua status</option>
                    <option value="dipinjam">Sedang Dipinjam</option>
                    <option value="terlambat">Terlambat</option>
                    <option value="selesai">Selesai</option>
                </select>
            </div>

            <div class="lg:col-span-2">
                <input type="date" wire:model.live="tanggalDari" aria-label="Tanggal dari"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
            </div>

            <div class="lg:col-span-2">
                <input type="date" wire:model.live="tanggalSampai" aria-label="Tanggal sampai"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
            </div>

            <div class="flex items-center lg:col-span-1">
                <button type="button" wire:click="resetFilter"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50">
                    Reset
                </button>
            </div>
        </div>

        <div class="overflow-x-auto" wire:loading.class="opacity-60" wire:target="search,statusFilter,tanggalDari,tanggalSampai,resetFilter">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">Transaksi</th>
                        <th class="px-6 py-3 font-semibold">Anggota</th>
                        <th class="px-6 py-3 font-semibold">Pengurus</th>
                        <th class="px-6 py-3 font-semibold">Eksemplar</th>
                        <th class="px-6 py-3 font-semibold">Jatuh Tempo & Kembali</th>
                        <th class="px-6 py-3 font-semibold">Status & Denda</th>
                        <th class="px-6 py-3 text-right font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($transaksis as $trx)
                        @php
                            $totalDetail = $trx->detailPeminjaman->count();
                            $sudahKembali = $trx->detailPeminjaman->whereNotNull('tanggal_dikembalikan')->count();
                            $adaTerlambatAktif = $trx->detailPeminjaman->contains(fn ($d) => ! $d->isDikembalikan() && $d->isTerlambat(now()));
                            $maksHariTelat = $trx->detailPeminjaman->max(fn ($d) => $d->hariTerlambat($d->tanggal_dikembalikan ?? now())) ?? 0;
                            $totalDenda = $trx->detailPeminjaman->sum(fn ($d) => (int) $d->dendas->sum('jumlah_denda'));
                            $jatuhTempoPertama = $trx->detailPeminjaman->min('tanggal_jatuh_tempo');
                            $kembaliTerakhir = $trx->detailPeminjaman->whereNotNull('tanggal_dikembalikan')->max('tanggal_dikembalikan');
                        @endphp
                        <tr wire:key="riwayat-{{ $trx->id }}" class="transition hover:bg-gray-50/70">
                            <td class="px-6 py-4">
                                <p class="font-mono text-xs font-semibold text-gray-800">{{ $trx->nomorTransaksi() }}</p>
                                <p class="text-xs text-gray-500">{{ $trx->tanggal_pinjam->translatedFormat('d M Y H:i') }}</p>
                            </td>

                            <td class="px-6 py-4">
                                <p class="font-medium text-gray-800">{{ $trx->anggota?->nama ?? '-' }}</p>
                                <p class="text-xs font-mono text-gray-500">{{ $trx->anggota?->no_anggota ?? '-' }}</p>
                            </td>

                            <td class="px-6 py-4 text-xs text-gray-600">
                                {{ $trx->user?->nama ?? '-' }}
                            </td>

                            <td class="px-6 py-4">
                                <ul class="space-y-0.5 text-xs text-gray-700">
                                    @foreach ($trx->detailPeminjaman as $item)
                                        <li>
                                            <span class="font-mono text-gray-500">{{ $item->eksemplar?->kode_eksemplar ?? '-' }}</span>
                                            &mdash; {{ $item->eksemplar?->buku?->judul ?? '-' }}
                                        </li>
                                    @endforeach
                                </ul>
                            </td>

                            <td class="px-6 py-4 text-xs text-gray-600">
                                <p>JT: {{ $jatuhTempoPertama?->translatedFormat('d M Y') ?? '-' }}</p>
                                <p class="text-gray-500">
                                    Kembali: {{ $kembaliTerakhir ? $kembaliTerakhir->translatedFormat('d M Y') : '-' }}
                                </p>
                            </td>

                            <td class="px-6 py-4">
                                <div class="flex flex-col items-start gap-1">
                                    @if ($totalDetail > 0 && $sudahKembali === $totalDetail)
                                        <x-status-badge tone="green">Selesai</x-status-badge>
                                    @elseif ($adaTerlambatAktif)
                                        <x-status-badge tone="red">Terlambat ({{ $maksHariTelat }} hr)</x-status-badge>
                                    @elseif ($sudahKembali > 0)
                                        <x-status-badge tone="yellow">Sebagian ({{ $sudahKembali }}/{{ $totalDetail }})</x-status-badge>
                                    @else
                                        <x-status-badge tone="blue">Dipinjam</x-status-badge>
                                    @endif

                                    @if ($totalDenda > 0)
                                        <span class="text-xs font-medium text-red-600">
                                            Denda Rp{{ number_format($totalDenda, 0, ',', '.') }}
                                        </span>
                                    @elseif ($maksHariTelat > 0 && $sudahKembali === $totalDetail)
                                        <span class="text-xs text-gray-500">Telat {{ $maksHariTelat }} hr</span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-6 py-4 text-right">
                                <button type="button" wire:click="showDetail({{ $trx->id }})"
                                    class="rounded-md bg-gray-100 px-3 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-200">
                                    Detail
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-700">Tidak ada riwayat transaksi ditemukan.</p>
                                <p class="mt-1 text-xs text-gray-500">Coba ubah filter tanggal, status, atau kata kunci pencarian.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-gray-100 p-4">
            {{ $transaksis->links() }}
        </div>
    </div>

    {{-- Modal Detail Transaksi --}}
    @if ($detail)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4 sm:items-center"
            role="dialog" aria-modal="true" aria-labelledby="modal-detail-riwayat-title"
            wire:click.self="closeDetail" x-data x-on:keydown.escape.window="$wire.closeDetail()">
            <div class="my-auto w-full max-w-4xl rounded-xl bg-white p-6 shadow-xl">
                <div class="mb-5 flex items-center justify-between border-b border-gray-100 pb-4">
                    <div>
                        <h2 id="modal-detail-riwayat-title" class="text-lg font-bold text-gray-800">Detail Transaksi {{ $detail->nomorTransaksi() }}</h2>
                        <p class="text-xs text-gray-500">Dipinjam pada {{ $detail->tanggal_pinjam->translatedFormat('d M Y H:i') }}</p>
                    </div>
                    <button type="button" wire:click="closeDetail" class="text-xl text-gray-400 hover:text-gray-700"
                        aria-label="Tutup">&times;</button>
                </div>

                <dl class="grid grid-cols-1 gap-x-6 gap-y-3 rounded-lg bg-gray-50 p-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-gray-500">Anggota</dt>
                        <dd class="font-medium text-gray-800">{{ $detail->anggota?->nama ?? '-' }}</dd>
                        <dd class="text-xs font-mono text-gray-500">{{ $detail->anggota?->no_anggota ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Pengurus Pemroses</dt>
                        <dd class="font-medium text-gray-800">{{ $detail->user?->nama ?? '-' }}</dd>
                        @if ($detail->user && ! $detail->user->is_active)
                            <dd class="text-xs text-gray-500">Akun nonaktif</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Status Transaksi</dt>
                        <dd class="mt-0.5">
                            @if ($detail->isSelesai())
                                <x-status-badge tone="green">Selesai</x-status-badge>
                            @else
                                <x-status-badge tone="blue">Masih Berjalan</x-status-badge>
                            @endif
                        </dd>
                    </div>
                </dl>

                <div class="mt-5 overflow-x-auto rounded-lg border border-gray-200">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                            <tr>
                                <th class="px-4 py-2.5 font-semibold">Eksemplar</th>
                                <th class="px-4 py-2.5 font-semibold">Jatuh Tempo</th>
                                <th class="px-4 py-2.5 font-semibold">Dikembalikan</th>
                                <th class="px-4 py-2.5 font-semibold">Keterlambatan</th>
                                <th class="px-4 py-2.5 font-semibold">Denda</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($detail->detailPeminjaman as $item)
                                @php
                                    $hariTelat = $item->hariTerlambat($item->tanggal_dikembalikan ?? now());
                                @endphp
                                <tr wire:key="trx-detail-{{ $item->id }}">
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-gray-800">{{ $item->eksemplar?->buku?->judul ?? '-' }}</p>
                                        <p class="text-xs text-gray-500">
                                            <span class="font-mono">{{ $item->eksemplar?->kode_eksemplar ?? '-' }}</span>
                                            &middot; Rak {{ $item->eksemplar?->rak?->kode_rak ?? '-' }}
                                            &middot; Kondisi kini: <span class="capitalize">{{ $item->eksemplar?->status ?? '-' }}</span>
                                        </p>
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-600">
                                        {{ $item->tanggal_jatuh_tempo?->translatedFormat('d M Y') ?? '-' }}
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-600">
                                        @if ($item->tanggal_dikembalikan)
                                            {{ $item->tanggal_dikembalikan->translatedFormat('d M Y H:i') }}
                                        @else
                                            <x-status-badge tone="blue">Belum Kembali</x-status-badge>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-xs">
                                        @if ($hariTelat > 0)
                                            <x-status-badge tone="red">{{ $hariTelat }} hari</x-status-badge>
                                        @else
                                            <span class="text-gray-500">0 hari</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-xs">
                                        @if ($item->dendas->isNotEmpty())
                                            <p class="font-semibold text-gray-800">
                                                Rp{{ number_format((float) $item->dendas->sum('jumlah_denda'), 0, ',', '.') }}
                                            </p>
                                            <span class="{{ $item->dendas->every(fn ($d) => $d->isLunas()) ? 'text-green-700' : 'text-red-600' }}">
                                                {{ $item->dendas->every(fn ($d) => $d->isLunas()) ? 'Lunas' : 'Belum Dibayar' }}
                                            </span>
                                            <p class="mt-0.5 text-xs text-gray-500">
                                                {{ $item->dendas->map(fn ($d) => $d->labelJenis())->join(', ') }}
                                            </p>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-6 flex justify-end">
                    <button type="button" wire:click="closeDetail"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
