<?php

use App\Livewire\Concerns\AuthorizesPetugas;
use App\Models\Denda;
use App\Services\ReturnService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Denda & Sanksi')] class extends Component
{
    use AuthorizesPetugas, WithPagination;

    public string $search = '';

    public string $statusFilter = '';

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

    public function showDetail(int $id): void
    {
        $this->authorizePetugas();

        $this->detailId = Denda::findOrFail($id)->id;
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    public function bayar(int $id, ReturnService $returnService): void
    {
        $this->authorizePetugas();

        try {
            $denda = $returnService->bayarDenda($id, (int) auth()->id());
        } catch (\DomainException $e) {
            session()->flash('error', $e->getMessage());

            return;
        }

        $nominal = number_format((float) $denda->jumlah_denda, 0, ',', '.');

        session()->flash(
            'success',
            "Pembayaran denda sebesar Rp{$nominal} untuk {$denda->detail_peminjaman?->peminjaman?->anggota?->nama} berhasil dicatat.",
        );
    }

    public function render()
    {
        $dendas = Denda::query()
            ->with([
                'user:id,nama',
                'detail_peminjaman' => fn ($query) => $query->with([
                    'eksemplar.buku:id,judul',
                    'peminjaman.anggota:id,no_anggota,nama,diblokir_sampai',
                ]),
            ])
            ->when($this->statusFilter === 'belum_bayar', fn ($query) => $query->whereNull('tanggal_dibayar'))
            ->when($this->statusFilter === 'lunas', fn ($query) => $query->whereNotNull('tanggal_dibayar'))
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';
                $numericId = preg_replace('/[^0-9]/', '', $this->search);

                $query->whereHas('detail_peminjaman', function ($query) use ($term, $numericId): void {
                    $query->whereHas('peminjaman', function ($query) use ($term, $numericId): void {
                        if ($numericId !== '') {
                            $query->where('id', (int) $numericId)
                                ->orWhereHas('anggota', function ($query) use ($term): void {
                                    $query->where('no_anggota', 'like', $term)
                                        ->orWhere('nama', 'like', $term);
                                });
                        } else {
                            $query->whereHas('anggota', function ($query) use ($term): void {
                                $query->where('no_anggota', 'like', $term)
                                    ->orWhere('nama', 'like', $term);
                            });
                        }
                    })->orWhereHas('eksemplar', function ($query) use ($term): void {
                        $query->where('kode_eksemplar', 'like', $term)
                            ->orWhereHas('buku', fn ($query) => $query->where('judul', 'like', $term));
                    });
                });
            })
            ->orderByRaw('CASE WHEN tanggal_dibayar IS NULL THEN 0 ELSE 1 END')
            ->latest('id')
            ->paginate(10);

        $ringkasan = Denda::query()
            ->selectRaw('COALESCE(SUM(CASE WHEN tanggal_dibayar IS NULL THEN jumlah_denda ELSE 0 END), 0) as total_belum_bayar')
            ->selectRaw('COALESCE(SUM(CASE WHEN tanggal_dibayar IS NOT NULL THEN jumlah_denda ELSE 0 END), 0) as total_lunas')
            ->selectRaw('COUNT(CASE WHEN tanggal_dibayar IS NULL THEN 1 END) as jumlah_belum_bayar')
            ->first();

        $detail = $this->detailId
            ? Denda::query()
                ->with([
                    'user:id,nama',
                    'detail_peminjaman' => fn ($query) => $query->with([
                        'eksemplar.buku:id,judul,isbn',
                        'eksemplar.rak:id,kode_rak,nama_rak',
                        'peminjaman.anggota',
                        'peminjaman.user:id,nama',
                    ]),
                ])
                ->find($this->detailId)
            : null;

        return $this->view([
            'dendas' => $dendas,
            'ringkasan' => $ringkasan,
            'detail' => $detail,
        ]);
    }
};
?>

<div class="space-y-6">
    <x-page-header
        title="Denda & Sanksi"
        description="Kelola tagihan denda keterlambatan dan kompensasi kerusakan/kehilangan, proses pembayaran, serta pantau status sanksi pemblokiran anggota."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('petugas.dashboard')],
            ['label' => 'Denda & Sanksi'],
        ]"
    />

    <x-flash />

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-stat-card
            label="Tagihan Belum Dibayar"
            :value="$ringkasan->jumlah_belum_bayar ?? 0"
            description="Transaksi denda aktif menunggu pembayaran"
            tone="red"
        />

        <x-stat-card
            label="Nominal Belum Dibayar"
            :value="'Rp' . number_format((float) ($ringkasan->total_belum_bayar ?? 0), 0, ',', '.')"
            description="Total denda yang masih tertunggak"
            tone="yellow"
        />

        <x-stat-card
            label="Total Denda Lunas"
            :value="'Rp' . number_format((float) ($ringkasan->total_lunas ?? 0), 0, ',', '.')"
            description="Akumulasi denda yang telah dibayarkan"
            tone="green"
        />
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-gray-100 p-4 sm:flex-row">
            <input type="text" wire:model.live.debounce.300ms="search"
                aria-label="Cari anggota, kode eksemplar, buku, atau TRX..." placeholder="Cari anggota, kode eksemplar, buku, atau TRX..."
                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none sm:w-80">

            <select wire:model.live="statusFilter" aria-label="Filter status pembayaran"
                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none sm:w-52">
                <option value="">Semua status pembayaran</option>
                <option value="belum_bayar">Belum Dibayar</option>
                <option value="lunas">Lunas</option>
            </select>
        </div>

        <div class="overflow-x-auto" wire:loading.class="opacity-60" wire:target="search,statusFilter">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">Transaksi</th>
                        <th class="px-6 py-3 font-semibold">Anggota & Sanksi</th>
                        <th class="px-6 py-3 font-semibold">Buku / Eksemplar</th>
                        <th class="px-6 py-3 font-semibold">Nominal</th>
                        <th class="px-6 py-3 font-semibold">Status Pembayaran</th>
                        <th class="px-6 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($dendas as $denda)
                        @php
                            $detailPinjam = $denda->detail_peminjaman;
                            $peminjaman = $detailPinjam?->peminjaman;
                            $anggota = $peminjaman?->anggota;
                            $hariTelat = $detailPinjam?->hariTerlambat($detailPinjam->tanggal_dikembalikan) ?? 0;
                        @endphp
                        <tr wire:key="denda-{{ $denda->id }}" class="transition hover:bg-gray-50/70">
                            <td class="px-6 py-4">
                                <p class="font-mono text-xs font-semibold text-gray-800">
                                    {{ $peminjaman?->nomorTransaksi() ?? '-' }}
                                </p>
                                <p class="text-xs text-gray-500">
                                    @if ($denda->jenis === Denda::JENIS_KETERLAMBATAN)
                                        Telat {{ $hariTelat }} hari
                                    @else
                                        {{ $denda->labelJenis() }}
                                        @if ($denda->tingkat_kerusakan)
                                            &middot; {{ ucfirst($denda->tingkat_kerusakan) }}
                                        @endif
                                    @endif
                                </p>
                            </td>

                            <td class="px-6 py-4">
                                <p class="font-medium text-gray-800">{{ $anggota?->nama ?? '-' }}</p>
                                <p class="text-xs font-mono text-gray-500">{{ $anggota?->no_anggota ?? '-' }}</p>
                                @if ($anggota?->isDiblokir())
                                    <span class="mt-1 inline-block text-xs text-red-600">
                                        Blokir s.d. {{ $anggota->diblokir_sampai?->translatedFormat('d M Y') }}
                                    </span>
                                @endif
                            </td>

                            <td class="px-6 py-4">
                                <p class="text-gray-800">{{ $detailPinjam?->eksemplar?->buku?->judul ?? '-' }}</p>
                                <p class="text-xs font-mono text-gray-500">{{ $detailPinjam?->eksemplar?->kode_eksemplar ?? '-' }}</p>
                            </td>

                            <td class="px-6 py-4">
                                <p class="text-xs text-gray-500">{{ $denda->labelJenis() }}</p>
                                <p class="font-semibold text-gray-800">
                                    Rp{{ number_format((float) $denda->jumlah_denda, 0, ',', '.') }}
                                </p>
                            </td>

                            <td class="px-6 py-4">
                                @if ($denda->isLunas())
                                    <x-status-badge tone="green">Lunas</x-status-badge>
                                    <p class="mt-1 text-xs text-gray-500">
                                        {{ $denda->tanggal_dibayar?->translatedFormat('d M Y H:i') }}
                                    </p>
                                @else
                                    <x-status-badge tone="red">Belum Dibayar</x-status-badge>
                                @endif
                            </td>

                            <td class="px-6 py-4 text-center">
                                <x-action-menu>
                                    <button type="button" wire:click="showDetail({{ $denda->id }})"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                        Detail
                                    </button>

                                    @if (! $denda->isLunas())
                                        <button type="button" wire:click="bayar({{ $denda->id }})"
                                            wire:confirm="Konfirmasi pelunasan denda sebesar Rp{{ number_format((float) $denda->jumlah_denda, 0, ',', '.') }}?"
                                            wire:loading.attr="disabled"
                                            class="block w-full rounded-md px-3 py-2 text-left text-sm text-blue-700 transition hover:bg-blue-50 disabled:opacity-50">
                                            Proses Bayar
                                        </button>
                                    @endif
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-700">Tidak ada data denda ditemukan.</p>
                                <p class="mt-1 text-xs text-gray-500">Tagihan tercatat otomatis saat pengembalian terlambat, rusak, atau hilang.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-gray-100 p-4">
            {{ $dendas->links() }}
        </div>
    </div>

    {{-- Modal Detail Denda --}}
    @if ($detail)
        @php
            $detailPinjam = $detail->detail_peminjaman;
            $peminjaman = $detailPinjam?->peminjaman;
            $anggota = $peminjaman?->anggota;
            $hariTelat = $detailPinjam?->hariTerlambat($detailPinjam->tanggal_dikembalikan) ?? 0;
        @endphp
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4 sm:items-center"
            role="dialog" aria-modal="true" aria-labelledby="modal-detail-denda-title"
            wire:click.self="closeDetail" x-data x-on:keydown.escape.window="$wire.closeDetail()">
            <div class="my-auto w-full max-w-2xl rounded-xl bg-white p-6 shadow-xl">
                <div class="mb-5 flex items-center justify-between border-b border-gray-100 pb-4">
                    <div>
                        <h2 id="modal-detail-denda-title" class="text-lg font-bold text-gray-800">Detail Denda &amp; Sanksi</h2>
                        <p class="text-xs font-mono text-gray-500">{{ $peminjaman?->nomorTransaksi() ?? '-' }}</p>
                    </div>
                    <button type="button" wire:click="closeDetail" class="text-xl text-gray-400 hover:text-gray-700"
                        aria-label="Tutup">&times;</button>
                </div>

                <dl class="grid grid-cols-1 gap-x-6 gap-y-3 rounded-lg bg-gray-50 p-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-gray-500">Anggota</dt>
                        <dd class="font-medium text-gray-800">{{ $anggota?->nama ?? '-' }} ({{ $anggota?->no_anggota ?? '-' }})</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Status Sanksi Blokir</dt>
                        <dd>
                            @if ($anggota?->isDiblokir())
                                <x-status-badge tone="red">
                                    Diblokir s.d. {{ $anggota->diblokir_sampai?->translatedFormat('d M Y') }}
                                </x-status-badge>
                            @else
                                <span class="text-gray-700">Tidak diblokir</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Judul Buku</dt>
                        <dd class="text-gray-800">{{ $detailPinjam?->eksemplar?->buku?->judul ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Kode Eksemplar</dt>
                        <dd class="font-mono text-gray-800">{{ $detailPinjam?->eksemplar?->kode_eksemplar ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Jatuh Tempo</dt>
                        <dd class="text-gray-800">{{ $detailPinjam?->tanggal_jatuh_tempo?->translatedFormat('d M Y') ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Tanggal Dikembalikan</dt>
                        <dd class="text-gray-800">{{ $detailPinjam?->tanggal_dikembalikan?->translatedFormat('d M Y H:i') ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Jenis Tagihan</dt>
                        <dd class="font-medium text-gray-800">
                            {{ $detail->labelJenis() }}
                            @if ($detail->tingkat_kerusakan)
                                ({{ ucfirst($detail->tingkat_kerusakan) }})
                            @endif
                        </dd>
                    </div>
                    @if ($detail->jenis === Denda::JENIS_KETERLAMBATAN)
                        <div>
                            <dt class="text-xs text-gray-500">Keterlambatan</dt>
                            <dd class="font-medium text-red-600">{{ $hariTelat }} hari</dd>
                        </div>
                    @else
                        <div>
                            <dt class="text-xs text-gray-500">Nilai Dasar Penggantian</dt>
                            <dd class="text-gray-800">
                                Rp{{ number_format((float) $detail->nilai_dasar, 0, ',', '.') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500">Persentase Kompensasi</dt>
                            <dd class="text-gray-800">{{ number_format((float) $detail->persentase, 0, ',', '.') }}%</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-xs text-gray-500">Nominal Tagihan</dt>
                        <dd class="text-base font-bold text-gray-800">Rp{{ number_format((float) $detail->jumlah_denda, 0, ',', '.') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Status Pembayaran</dt>
                        <dd class="mt-0.5">
                            @if ($detail->isLunas())
                                <x-status-badge tone="green">Lunas</x-status-badge>
                            @else
                                <x-status-badge tone="red">Belum Dibayar</x-status-badge>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Tanggal Pembayaran</dt>
                        <dd class="text-gray-800">{{ $detail->tanggal_dibayar?->translatedFormat('d M Y H:i') ?? '-' }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-gray-500">Pengurus Pencatat</dt>
                        <dd class="text-gray-800">{{ $detail->user?->nama ?? '-' }}</dd>
                    </div>
                </dl>

                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeDetail"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Tutup
                    </button>

                    @if (! $detail->isLunas())
                        <button type="button" wire:click="bayar({{ $detail->id }})"
                            wire:confirm="Konfirmasi pelunasan denda ini?"
                            wire:loading.attr="disabled"
                            class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                            Proses Bayar
                        </button>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
