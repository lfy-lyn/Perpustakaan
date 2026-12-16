<?php

use App\Livewire\Concerns\AuthorizesPetugas;
use App\Models\Detail_Peminjaman;
use App\Models\Peminjaman;
use App\Models\PengaturanPerpustakaan;
use App\Services\CompensationService;
use App\Services\FineCalculationService;
use App\Services\ReturnService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Pengembalian Buku')] class extends Component {
    use AuthorizesPetugas, WithPagination;

    public string $search = '';

    #[Locked]
    public ?int $selectedPeminjamanId = null;

    /** @var array<int, bool> */
    public array $selectedDetails = [];

    /** @var array<int, string> */
    public array $kondisiDetails = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function pilihTransaksi(int $peminjamanId): void
    {
        $this->authorizePetugas();

        $peminjaman = Peminjaman::query()->with('detailPeminjaman')->findOrFail($peminjamanId);

        $belumKembali = $peminjaman->detailPeminjaman->whereNull('tanggal_dikembalikan');

        if ($belumKembali->isEmpty()) {
            session()->flash('error', 'Seluruh eksemplar pada transaksi ini sudah dikembalikan.');

            return;
        }

        $this->selectedPeminjamanId = $peminjaman->id;
        $this->selectedDetails = [];
        $this->kondisiDetails = [];

        foreach ($belumKembali as $detail) {
            $this->selectedDetails[$detail->id] = true;
            $this->kondisiDetails[$detail->id] = ReturnService::KONDISI_BAIK;
        }
    }

    public function tutupProses(): void
    {
        $this->selectedPeminjamanId = null;
        $this->selectedDetails = [];
        $this->kondisiDetails = [];
        $this->resetValidation();
    }

    public function prosesPengembalian(ReturnService $returnService): void
    {
        $this->authorizePetugas();

        if (!$this->selectedPeminjamanId) {
            session()->flash('error', 'Pilih transaksi peminjaman terlebih dahulu.');

            return;
        }

        $itemsKondisi = [];
        foreach ($this->selectedDetails as $detailId => $dipilih) {
            if ($dipilih) {
                $id = (int) $detailId;
                $itemsKondisi[$id] = $this->kondisiDetails[$id] ?? ReturnService::KONDISI_BAIK;
            }
        }

        if ($itemsKondisi === []) {
            session()->flash('error', 'Pilih minimal satu eksemplar yang akan dikembalikan.');

            return;
        }

        try {
            $hasil = $returnService->prosesPengembalian($this->selectedPeminjamanId, $itemsKondisi, (int) auth()->id());
        } catch (\DomainException $e) {
            session()->flash('error', $e->getMessage());

            return;
        }

        $pesan = "Pengembalian {$hasil['jumlah_dikembalikan']} eksemplar berhasil diproses.";
        if ($hasil['total_denda'] > 0) {
            $nominal = number_format($hasil['total_denda'], 0, ',', '.');
            $pesan .= " Total tagihan tercatat: Rp{$nominal}.";

            if ($hasil['total_keterlambatan'] > 0 && $hasil['total_kompensasi'] > 0) {
                $pesan .= ' (Keterlambatan Rp' . number_format($hasil['total_keterlambatan'], 0, ',', '.')
                    . ', kompensasi Rp' . number_format($hasil['total_kompensasi'], 0, ',', '.') . '.)';
            }
        }
        if ($hasil['diblokir_sampai'] !== null && $hasil['hari_terlambat_maks'] > 0) {
            $pesan .= ' Anggota dikenakan sanksi blokir s.d. ' . now()->parse($hasil['diblokir_sampai'])->translatedFormat('d M Y') . '.';
        }

        if ($hasil['peminjaman_selesai']) {
            $this->tutupProses();
        } else {
            $this->pilihTransaksi($this->selectedPeminjamanId);
        }

        session()->flash('success', $pesan);
    }

    public function render(FineCalculationService $fineCalculation, CompensationService $compensation)
    {
        $pengaturan = PengaturanPerpustakaan::current();

        $peminjamanAktif = Peminjaman::query()
            ->with(['anggota:id,no_anggota,nama,status,diblokir_sampai', 'user:id,nama', 'detailPeminjaman' => fn($query) => $query->with(['eksemplar.buku:id,judul,isbn', 'eksemplar.rak:id,kode_rak,nama_rak'])->orderBy('id')])
            ->whereHas('detailPeminjaman', fn($query) => $query->whereNull('tanggal_dikembalikan'))
            ->when($this->search !== '', function ($query): void {
                $term = '%' . $this->search . '%';
                $numericId = preg_replace('/[^0-9]/', '', $this->search);

                $query->where(function ($query) use ($term, $numericId): void {
                    if ($numericId !== '') {
                        $query->orWhere('id', (int) $numericId);
                    }

                    $query
                        ->orWhereHas('anggota', function ($query) use ($term): void {
                            $query->where('no_anggota', 'like', $term)->orWhere('nama', 'like', $term);
                        })
                        ->orWhereHas('detailPeminjaman.eksemplar', function ($query) use ($term): void {
                            $query->where('kode_eksemplar', 'like', $term)->orWhereHas('buku', fn($query) => $query->where('judul', 'like', $term));
                        });
                });
            })
            ->latest('tanggal_pinjam')
            ->paginate(10);

        $transaksiDipilih = $this->selectedPeminjamanId
            ? Peminjaman::query()
                ->with(['anggota:id,no_anggota,nama,diblokir_sampai', 'user:id,nama', 'detailPeminjaman' => fn($query) => $query->with(['eksemplar.buku:id,judul,isbn,harga_penggantian', 'eksemplar.rak:id,kode_rak,nama_rak', 'dendas'])->orderBy('id')])
                ->find($this->selectedPeminjamanId)
            : null;

        $estimasiRingkasan = [
            'jumlah' => 0,
            'total_denda' => 0,
            'total_keterlambatan' => 0,
            'total_kompensasi' => 0,
            'hari_terlambat_maks' => 0,
            'hari_sanksi' => 0,
            'kompensasi_error' => null,
        ];

        if ($transaksiDipilih) {
            $sekarang = now();
            foreach ($transaksiDipilih->detailPeminjaman as $detail) {
                if ($detail->isDikembalikan() || empty($this->selectedDetails[$detail->id])) {
                    continue;
                }

                $estimasiRingkasan['jumlah']++;
                $hari = $detail->tanggal_jatuh_tempo ? $fineCalculation->hitungHariTerlambat($detail->tanggal_jatuh_tempo, $sekarang) : 0;

                if ($hari > 0) {
                    $estimasiRingkasan['hari_terlambat_maks'] = max($estimasiRingkasan['hari_terlambat_maks'], $hari);
                    $nominalTerlambat = $fineCalculation->hitungNominalDenda($hari, $pengaturan);
                    $estimasiRingkasan['total_keterlambatan'] += $nominalTerlambat;
                    $estimasiRingkasan['total_denda'] += $nominalTerlambat;
                }

                $kondisi = $this->kondisiDetails[$detail->id] ?? ReturnService::KONDISI_BAIK;

                try {
                    $kompensasi = $compensation->hitung(
                        $kondisi,
                        $detail->eksemplar?->buku?->harga_penggantian,
                        $pengaturan,
                    );

                    if ($kompensasi !== null) {
                        $estimasiRingkasan['total_kompensasi'] += $kompensasi['jumlah_denda'];
                        $estimasiRingkasan['total_denda'] += $kompensasi['jumlah_denda'];
                    }
                } catch (\DomainException $e) {
                    $estimasiRingkasan['kompensasi_error'] = $e->getMessage();
                }
            }

            if ($estimasiRingkasan['hari_terlambat_maks'] > 0) {
                $estimasiRingkasan['hari_sanksi'] = $fineCalculation->hitungHariSanksi($estimasiRingkasan['hari_terlambat_maks'], $pengaturan);
            }
        }

        return $this->view([
            'peminjamanAktif' => $peminjamanAktif,
            'transaksiDipilih' => $transaksiDipilih,
            'pengaturan' => $pengaturan,
            'estimasiRingkasan' => $estimasiRingkasan,
        ]);
    }
};
?>

<div class="space-y-6">
    <x-page-header title="Pengembalian Buku"
        description="Proses pengembalian penuh atau sebagian, tentukan kondisi buku, dan hitung denda serta sanksi otomatis."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('petugas.dashboard')], ['label' => 'Pengembalian']]">
        <x-slot:actions>
            <div
                class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs text-gray-600 shadow-sm">
                <span>Denda: <strong
                        class="text-gray-800">Rp{{ number_format($pengaturan->denda_per_hari, 0, ',', '.') }}/hari</strong></span>
                <span class="text-gray-300">|</span>
                <span>Sanksi: <strong class="text-gray-800">{{ $pengaturan->hari_sanksi_per_hari_terlambat }}
                        hari/telat</strong></span>
            </div>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    @if ($transaksiDipilih)
        <div class="rounded-xl border border-blue-200 bg-white p-6 shadow-sm">
            <div
                class="mb-4 flex flex-col gap-3 border-b border-gray-100 pb-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="text-lg font-bold text-gray-800">
                            Proses Pengembalian &mdash; {{ $transaksiDipilih->nomorTransaksi() }}
                        </h2>
                        <x-status-badge tone="blue">Aktif</x-status-badge>
                    </div>
                    <p class="mt-1 text-sm text-gray-600">
                        Anggota: <strong>{{ $transaksiDipilih->anggota?->nama }}</strong>
                        (<span class="font-mono text-xs">{{ $transaksiDipilih->anggota?->no_anggota }}</span>)
                        &middot; Pinjam: {{ $transaksiDipilih->tanggal_pinjam->translatedFormat('d M Y H:i') }}
                    </p>
                </div>

                <button type="button" wire:click="tutupProses"
                    class="self-start rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">
                    Tutup Panel
                </button>
            </div>

            <div class="overflow-x-auto rounded-lg border border-gray-200">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Pilih</th>
                            <th class="px-4 py-3 font-semibold">Eksemplar</th>
                            <th class="px-4 py-3 font-semibold">Jatuh Tempo</th>
                            <th class="px-4 py-3 font-semibold">Keterlambatan</th>
                            <th class="px-4 py-3 font-semibold">Kondisi Saat Kembali</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100">
                        @foreach ($transaksiDipilih->detailPeminjaman as $detail)
                            @php
                                $sudahKembali = $detail->isDikembalikan();
                                $hariTelat = $sudahKembali
                                    ? $detail->hariTerlambat($detail->tanggal_dikembalikan)
                                    : $detail->hariTerlambat(now());
                            @endphp
                            <tr wire:key="kembali-detail-{{ $detail->id }}" @class(['bg-gray-50/70 text-gray-400' => $sudahKembali])>
                                <td class="px-4 py-3">
                                    @if ($sudahKembali)
                                        <x-status-badge tone="green">Sudah Kembali</x-status-badge>
                                    @else
                                        <input type="checkbox" wire:model.live="selectedDetails.{{ $detail->id }}"
                                            aria-label="Pilih {{ $detail->eksemplar?->kode_eksemplar }}"
                                            class="h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                    @endif
                                </td>

                                <td class="px-4 py-3">
                                    <p class="font-medium {{ $sudahKembali ? 'text-gray-500' : 'text-gray-800' }}">
                                        {{ $detail->eksemplar?->buku?->judul ?? '-' }}
                                    </p>
                                    <p class="text-xs text-gray-500">
                                        <span class="font-mono">{{ $detail->eksemplar?->kode_eksemplar ?? '-' }}</span>
                                        &middot; Rak {{ $detail->eksemplar?->rak?->kode_rak ?? '-' }}
                                    </p>
                                </td>

                                <td class="px-4 py-3 text-xs">
                                    <p class="{{ $sudahKembali ? 'text-gray-500' : 'text-gray-700' }}">
                                        {{ $detail->tanggal_jatuh_tempo?->translatedFormat('d M Y') ?? '-' }}
                                    </p>
                                    @if ($sudahKembali)
                                        <p class="text-gray-400">
                                            Dikembalikan
                                            {{ $detail->tanggal_dikembalikan?->translatedFormat('d M Y H:i') }}
                                        </p>
                                    @endif
                                </td>

                                <td class="px-4 py-3">
                                    @if ($hariTelat > 0)
                                        <x-status-badge tone="red">Terlambat {{ $hariTelat }}
                                            hari</x-status-badge>
                                    @else
                                        <x-status-badge tone="green">Tepat waktu</x-status-badge>
                                    @endif
                                </td>

                                <td class="px-4 py-3">
                                    @if ($sudahKembali)
                                        <span
                                            class="text-xs capitalize text-gray-500">{{ $detail->eksemplar?->status ?? '-' }}</span>
                                    @else
                                        <select wire:model.live="kondisiDetails.{{ $detail->id }}"
                                            aria-label="Kondisi eksemplar {{ $detail->eksemplar?->kode_eksemplar ?? $detail->id }}"
                                            @disabled(empty($selectedDetails[$detail->id]))
                                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none disabled:bg-gray-100">
                                            <option value="baik">Baik (Tersedia)</option>
                                            <option value="rusak_ringan">Rusak Ringan</option>
                                            <option value="rusak_sedang">Rusak Sedang</option>
                                            <option value="rusak_berat">Rusak Berat</option>
                                            <option value="hilang">Hilang</option>
                                        </select>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4 rounded-lg bg-gray-50 p-4">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-wrap gap-4 text-xs text-gray-600">
                        <span>Dipilih: <strong class="text-gray-800">{{ $estimasiRingkasan['jumlah'] }}
                                eksemplar</strong></span>
                        <span>Denda Keterlambatan: <strong
                                class="text-gray-800">Rp{{ number_format($estimasiRingkasan['total_keterlambatan'], 0, ',', '.') }}</strong></span>
                        <span>Kompensasi: <strong
                                class="text-gray-800">Rp{{ number_format($estimasiRingkasan['total_kompensasi'], 0, ',', '.') }}</strong></span>
                        <span>Total Tagihan: <strong
                                class="text-gray-800">Rp{{ number_format($estimasiRingkasan['total_denda'], 0, ',', '.') }}</strong></span>
                        @if ($estimasiRingkasan['hari_sanksi'] > 0)
                            <span class="text-red-600">
                                Sanksi Blokir: <strong>{{ $estimasiRingkasan['hari_sanksi'] }} hari</strong>
                            </span>
                        @endif
                    </div>

                    <button type="button" wire:click="prosesPengembalian"
                        wire:confirm="Konfirmasi pengembalian eksemplar terpilih?" wire:loading.attr="disabled"
                        @disabled($estimasiRingkasan['jumlah'] === 0 || $estimasiRingkasan['kompensasi_error'] !== null)
                        class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50">
                        <span wire:loading.remove wire:target="prosesPengembalian">Proses Pengembalian</span>
                        <span wire:loading wire:target="prosesPengembalian">Memproses...</span>
                    </button>
                </div>

                @if ($estimasiRingkasan['kompensasi_error'])
                    <p class="mt-3 rounded-lg bg-red-50 p-3 text-xs text-red-700" role="alert">
                        {{ $estimasiRingkasan['kompensasi_error'] }}
                    </p>
                @endif
            </div>
        </div>
    @endif

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-sm font-bold text-gray-800">Daftar Peminjaman Belum Selesai</h2>
                <p class="text-xs text-gray-500">Pilih transaksi untuk memproses pengembalian sebagian atau penuh.</p>
            </div>

            <input type="text" wire:model.live.debounce.300ms="search" aria-label="Cari TRX, anggota, kode eksemplar, atau judul..." placeholder="Cari TRX, anggota, kode eksemplar, atau judul..."
                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none sm:w-80">
        </div>

        <div class="overflow-x-auto" wire:loading.class="opacity-60" wire:target="search">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">Transaksi</th>
                        <th class="px-6 py-3 font-semibold">Anggota</th>
                        <th class="px-6 py-3 font-semibold">Tanggal Pinjam</th>
                        <th class="px-6 py-3 font-semibold">Eksemplar Belum Kembali</th>
                        <th class="px-6 py-3 font-semibold">Status</th>
                        <th class="px-6 py-3 text-right font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($peminjamanAktif as $pinjam)
                        @php
                            $belumKembali = $pinjam->detailPeminjaman->whereNull('tanggal_dikembalikan');
                            $adaTerlambat = $belumKembali->contains(fn($d) => $d->isTerlambat(now()));
                        @endphp
                        <tr wire:key="pinjam-aktif-{{ $pinjam->id }}" class="transition hover:bg-gray-50/70">
                            <td class="px-6 py-4 font-mono text-xs font-semibold text-gray-800">
                                {{ $pinjam->nomorTransaksi() }}
                            </td>

                            <td class="px-6 py-4">
                                <p class="font-medium text-gray-800">{{ $pinjam->anggota?->nama ?? '-' }}</p>
                                <p class="text-xs font-mono text-gray-500">{{ $pinjam->anggota?->no_anggota ?? '-' }}
                                </p>
                            </td>

                            <td class="px-6 py-4 text-xs text-gray-600">
                                {{ $pinjam->tanggal_pinjam->translatedFormat('d M Y H:i') }}
                            </td>

                            <td class="px-6 py-4">
                                <ul class="space-y-1 text-xs">
                                    @foreach ($belumKembali as $item)
                                        <li class="text-gray-700">
                                            <span
                                                class="font-mono text-gray-500">{{ $item->eksemplar?->kode_eksemplar ?? '-' }}</span>
                                            &mdash; {{ $item->eksemplar?->buku?->judul ?? '-' }}
                                            <span class="text-gray-400">(JT:
                                                {{ $item->tanggal_jatuh_tempo?->translatedFormat('d M Y') }})</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </td>

                            <td class="px-6 py-4">
                                <div class="flex flex-wrap gap-1">
                                    <x-status-badge tone="blue">
                                        {{ $belumKembali->count() }} / {{ $pinjam->detailPeminjaman->count() }}
                                        dipinjam
                                    </x-status-badge>
                                    @if ($adaTerlambat)
                                        <x-status-badge tone="red">Terlambat</x-status-badge>
                                    @endif
                                </div>
                            </td>

                            <td class="px-6 py-4 text-right">
                                <button type="button" wire:click="pilihTransaksi({{ $pinjam->id }})"
                                    class="rounded-md bg-blue-600 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-blue-700">
                                    Proses Kembali
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-700">Tidak ada peminjaman aktif yang perlu
                                    dikembalikan.</p>
                                <p class="mt-1 text-xs text-gray-500">Semua transaksi saat ini telah diselesaikan.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-gray-100 p-4">
            {{ $peminjamanAktif->links() }}
        </div>
    </div>
</div>
