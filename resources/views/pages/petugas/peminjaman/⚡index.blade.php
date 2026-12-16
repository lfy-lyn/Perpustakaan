<?php

use App\Livewire\Concerns\AuthorizesPetugas;
use App\Models\Anggota;
use App\Models\Eksemplar;
use App\Models\PengaturanPerpustakaan;
use App\Services\LoanService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Peminjaman Buku')] class extends Component
{
    use AuthorizesPetugas;

    public string $searchAnggota = '';

    public string $searchEksemplar = '';

    #[Locked]
    public ?int $selectedAnggotaId = null;

    /** @var array<int, int> */
    #[Locked]
    public array $selectedEksemplarIds = [];

    public ?string $alasanPenolakanAnggota = null;

    public function selectAnggota(int $id, LoanService $loanService): void
    {
        $this->authorizePetugas();

        $anggota = Anggota::findOrFail($id);
        $this->selectedAnggotaId = $anggota->id;
        $this->alasanPenolakanAnggota = $loanService->validasiKelayakanAnggota($anggota);

        if ($this->alasanPenolakanAnggota !== null) {
            $this->selectedEksemplarIds = [];
        }
    }

    public function clearAnggota(): void
    {
        $this->authorizePetugas();

        $this->selectedAnggotaId = null;
        $this->alasanPenolakanAnggota = null;
        $this->selectedEksemplarIds = [];
    }

    public function addEksemplar(int $id, LoanService $loanService): void
    {
        $this->authorizePetugas();

        if (! $this->selectedAnggotaId) {
            session()->flash('error', 'Pilih anggota terlebih dahulu sebelum memilih eksemplar.');

            return;
        }

        $anggota = Anggota::findOrFail($this->selectedAnggotaId);
        $this->alasanPenolakanAnggota = $loanService->validasiKelayakanAnggota($anggota);

        if ($this->alasanPenolakanAnggota !== null) {
            session()->flash('error', $this->alasanPenolakanAnggota);

            return;
        }

        if (in_array($id, $this->selectedEksemplarIds, true)) {
            return;
        }

        $pengaturan = PengaturanPerpustakaan::current();

        if (count($this->selectedEksemplarIds) >= $pengaturan->maksimal_peminjaman) {
            session()->flash('error', "Maksimal peminjaman adalah {$pengaturan->maksimal_peminjaman} eksemplar per transaksi.");

            return;
        }

        $eksemplar = Eksemplar::query()
            ->with('buku')
            ->where('status', Eksemplar::STATUS_TERSEDIA)
            ->find($id);

        if (! $eksemplar || ! $eksemplar->buku || $eksemplar->buku->trashed() || $eksemplar->isSedangDipinjam()) {
            session()->flash('error', 'Eksemplar tidak tersedia untuk dipinjam.');

            return;
        }

        $this->selectedEksemplarIds[] = $eksemplar->id;
    }

    public function removeEksemplar(int $id): void
    {
        $this->authorizePetugas();

        $this->selectedEksemplarIds = array_values(array_filter(
            $this->selectedEksemplarIds,
            fn (int $itemId): bool => $itemId !== $id,
        ));
    }

    public function submitPeminjaman(LoanService $loanService): void
    {
        $this->authorizePetugas();

        if (! $this->selectedAnggotaId) {
            session()->flash('error', 'Pilih anggota terlebih dahulu.');

            return;
        }

        if ($this->selectedEksemplarIds === []) {
            session()->flash('error', 'Pilih minimal satu eksemplar untuk dipinjam.');

            return;
        }

        try {
            $peminjaman = $loanService->buatPeminjaman(
                $this->selectedAnggotaId,
                $this->selectedEksemplarIds,
                (int) auth()->id(),
            );
        } catch (\DomainException $e) {
            session()->flash('error', $e->getMessage());

            if ($this->selectedAnggotaId) {
                $anggota = Anggota::find($this->selectedAnggotaId);
                $this->alasanPenolakanAnggota = $anggota ? $loanService->validasiKelayakanAnggota($anggota) : null;
            }

            return;
        }

        $this->selectedAnggotaId = null;
        $this->selectedEksemplarIds = [];
        $this->alasanPenolakanAnggota = null;
        $this->searchAnggota = '';
        $this->searchEksemplar = '';

        session()->flash(
            'success',
            "Peminjaman {$peminjaman->nomorTransaksi()} untuk {$peminjaman->anggota->nama} berhasil disimpan ({$peminjaman->detailPeminjaman->count()} eksemplar).",
        );
    }

    public function render(LoanService $loanService)
    {
        $pengaturan = PengaturanPerpustakaan::current();

        $daftarAnggota = Anggota::query()
            ->when($this->searchAnggota !== '', function ($query): void {
                $term = '%'.$this->searchAnggota.'%';
                $query->where(function ($query) use ($term): void {
                    $query->where('no_anggota', 'like', $term)
                        ->orWhere('nama', 'like', $term);
                });
            })
            ->orderBy('nama')
            ->limit(8)
            ->get();

        $selectedAnggota = $this->selectedAnggotaId
            ? Anggota::find($this->selectedAnggotaId)
            : null;

        if ($selectedAnggota) {
            $this->alasanPenolakanAnggota = $loanService->validasiKelayakanAnggota($selectedAnggota);
        }

        $eksemplarTersedia = Eksemplar::query()
            ->with(['buku:id,judul,isbn,pengarang,deleted_at', 'rak:id,kode_rak,nama_rak,lokasi'])
            ->where('status', Eksemplar::STATUS_TERSEDIA)
            ->whereHas('buku')
            ->whereDoesntHave('detailPeminjaman', fn ($query) => $query->whereNull('tanggal_dikembalikan'))
            ->when($this->selectedEksemplarIds !== [], fn ($query) => $query->whereNotIn('id', $this->selectedEksemplarIds))
            ->when($this->searchEksemplar !== '', function ($query): void {
                $term = '%'.$this->searchEksemplar.'%';
                $query->where(function ($query) use ($term): void {
                    $query->where('kode_eksemplar', 'like', $term)
                        ->orWhereHas('buku', function ($query) use ($term): void {
                            $query->where('judul', 'like', $term)
                                ->orWhere('isbn', 'like', $term);
                        });
                });
            })
            ->orderBy('kode_eksemplar')
            ->limit(12)
            ->get();

        $selectedEksemplars = $this->selectedEksemplarIds !== []
            ? Eksemplar::query()
                ->with(['buku:id,judul,isbn,pengarang', 'rak:id,kode_rak,nama_rak,lokasi'])
                ->whereIn('id', $this->selectedEksemplarIds)
                ->get()
            : collect();

        return $this->view([
            'pengaturan' => $pengaturan,
            'daftarAnggota' => $daftarAnggota,
            'selectedAnggota' => $selectedAnggota,
            'eksemplarTersedia' => $eksemplarTersedia,
            'selectedEksemplars' => $selectedEksemplars,
            'estimasiJatuhTempo' => now()->addDays($pengaturan->durasi_peminjaman),
        ]);
    }
};
?>

<div class="space-y-6">
    <x-page-header
        title="Peminjaman Buku"
        description="Pilih anggota yang memenuhi syarat, pilih eksemplar tersedia, dan simpan transaksi peminjaman."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('petugas.dashboard')],
            ['label' => 'Peminjaman'],
        ]"
    >
        <x-slot:actions>
            <div class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs text-gray-600 shadow-sm">
                <span>Maks: <strong class="text-gray-800">{{ $pengaturan->maksimal_peminjaman }} buku</strong></span>
                <span class="text-gray-300">|</span>
                <span>Durasi: <strong class="text-gray-800">{{ $pengaturan->durasi_peminjaman }} hari</strong></span>
            </div>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
        {{-- Langkah 1: Pemilihan Anggota --}}
        <div class="space-y-4 lg:col-span-5">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-bold text-gray-800">1. Pilih Anggota</h2>
                        <p class="text-xs text-gray-500">Cari berdasarkan nomor anggota atau nama.</p>
                    </div>
                    @if ($selectedAnggota)
                        <button type="button" wire:click="clearAnggota"
                            class="text-xs font-medium text-blue-600 hover:underline">
                            Ganti Anggota
                        </button>
                    @endif
                </div>

                @if ($selectedAnggota)
                    <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-semibold text-gray-800">{{ $selectedAnggota->nama }}</p>
                                <p class="text-xs font-mono text-gray-500">{{ $selectedAnggota->no_anggota }}</p>
                                @if ($selectedAnggota->no_telp)
                                    <p class="mt-1 text-xs text-gray-600">{{ $selectedAnggota->no_telp }}</p>
                                @endif
                            </div>

                            <div class="flex flex-col items-end gap-1">
                                <x-status-badge :tone="$selectedAnggota->isAktif() ? 'green' : 'gray'">
                                    {{ ucfirst($selectedAnggota->status) }}
                                </x-status-badge>
                                @if ($selectedAnggota->isDiblokir())
                                    <x-status-badge tone="red">
                                        Blokir s.d. {{ $selectedAnggota->diblokir_sampai->translatedFormat('d M Y') }}
                                    </x-status-badge>
                                @endif
                            </div>
                        </div>

                        @if ($alasanPenolakanAnggota)
                            <div class="mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-xs font-medium text-red-700" role="alert">
                                Tidak dapat meminjam: {{ $alasanPenolakanAnggota }}
                            </div>
                        @else
                            <div class="mt-3 rounded-lg border border-green-200 bg-green-50 p-3 text-xs font-medium text-green-700">
                                Anggota memenuhi seluruh syarat peminjaman.
                            </div>
                        @endif
                    </div>
                @else
                    <input type="text" wire:model.live.debounce.300ms="searchAnggota"
                        aria-label="Ketik no. anggota atau nama..." placeholder="Ketik no. anggota atau nama..."
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">

                    <div class="mt-3 divide-y divide-gray-100 rounded-lg border border-gray-100" wire:loading.class="opacity-60" wire:target="searchAnggota">
                        @forelse ($daftarAnggota as $anggota)
                            <button type="button" wire:key="pilih-anggota-{{ $anggota->id }}"
                                wire:click="selectAnggota({{ $anggota->id }})"
                                class="flex w-full items-center justify-between px-3.5 py-2.5 text-left transition hover:bg-blue-50/60">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-gray-800">{{ $anggota->nama }}</p>
                                    <p class="text-xs font-mono text-gray-500">{{ $anggota->no_anggota }}</p>
                                </div>
                                <div class="ml-2 flex shrink-0 items-center gap-1.5">
                                    @if (! $anggota->isAktif())
                                        <x-status-badge tone="gray">Nonaktif</x-status-badge>
                                    @elseif ($anggota->isDiblokir())
                                        <x-status-badge tone="red">Diblokir</x-status-badge>
                                    @else
                                        <x-status-badge tone="green">Aktif</x-status-badge>
                                    @endif
                                </div>
                            </button>
                        @empty
                            <p class="px-4 py-6 text-center text-xs text-gray-500">Tidak ada anggota ditemukan.</p>
                        @endforelse
                    </div>
                @endif
            </div>

            {{-- Ringkasan Keranjang Peminjaman --}}
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-base font-bold text-gray-800">3. Ringkasan Transaksi</h2>
                    <span class="text-xs font-medium text-gray-500">
                        {{ $selectedEksemplars->count() }} / {{ $pengaturan->maksimal_peminjaman }} eksemplar
                    </span>
                </div>

                @if ($selectedEksemplars->isEmpty())
                    <div class="rounded-lg border border-dashed border-gray-200 p-6 text-center text-xs text-gray-500">
                        Belum ada eksemplar dipilih.
                    </div>
                @else
                    <ul class="divide-y divide-gray-100 rounded-lg border border-gray-100">
                        @foreach ($selectedEksemplars as $eksemplar)
                            <li wire:key="keranjang-{{ $eksemplar->id }}" class="flex items-center justify-between gap-3 px-3.5 py-2.5">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-gray-800">{{ $eksemplar->buku?->judul ?? '-' }}</p>
                                    <p class="text-xs text-gray-500">
                                        <span class="font-mono">{{ $eksemplar->kode_eksemplar }}</span>
                                        &middot; Rak {{ $eksemplar->rak?->kode_rak }} ({{ $eksemplar->rak?->lokasi }})
                                    </p>
                                </div>
                                <button type="button" wire:click="removeEksemplar({{ $eksemplar->id }})"
                                    class="shrink-0 rounded-md bg-red-50 px-2.5 py-1 text-xs font-medium text-red-700 hover:bg-red-100">
                                    Hapus
                                </button>
                            </li>
                        @endforeach
                    </ul>

                    <dl class="mt-4 space-y-1.5 rounded-lg bg-gray-50 p-3 text-xs text-gray-600">
                        <div class="flex justify-between">
                            <dt>Tanggal Peminjaman</dt>
                            <dd class="font-medium text-gray-800">{{ now()->translatedFormat('d M Y') }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt>Jatuh Tempo ({{ $pengaturan->durasi_peminjaman }} hari)</dt>
                            <dd class="font-medium text-gray-800">{{ $estimasiJatuhTempo->translatedFormat('d M Y') }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt>Pengurus</dt>
                            <dd class="font-medium text-gray-800">{{ auth()->user()->nama }}</dd>
                        </div>
                    </dl>
                @endif

                <div class="mt-4">
                    <button type="button" wire:click="submitPeminjaman"
                        wire:loading.attr="disabled"
                        @disabled(! $selectedAnggota || $alasanPenolakanAnggota !== null || $selectedEksemplars->isEmpty())
                        class="w-full rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50">
                        <span wire:loading.remove wire:target="submitPeminjaman">Simpan Transaksi Peminjaman</span>
                        <span wire:loading wire:target="submitPeminjaman">Memproses Peminjaman...</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Langkah 2: Pemilihan Eksemplar Tersedia --}}
        <div class="lg:col-span-7">
            <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="flex flex-col gap-3 border-b border-gray-100 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-bold text-gray-800">2. Pilih Eksemplar Tersedia</h2>
                        <p class="text-xs text-gray-500">Hanya eksemplar berstatus tersedia yang dapat dipilih.</p>
                    </div>

                    <input type="text" wire:model.live.debounce.300ms="searchEksemplar"
                        aria-label="Cari kode eksemplar, judul, ISBN..." placeholder="Cari kode eksemplar, judul, ISBN..."
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none sm:w-72">
                </div>

                <div class="overflow-x-auto" wire:loading.class="opacity-60" wire:target="searchEksemplar">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                            <tr>
                                <th class="px-5 py-3 font-semibold">Kode</th>
                                <th class="px-5 py-3 font-semibold">Judul Buku</th>
                                <th class="px-5 py-3 font-semibold">Lokasi Rak</th>
                                <th class="px-5 py-3 text-right font-semibold">Aksi</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-100">
                            @forelse ($eksemplarTersedia as $eksemplar)
                                <tr wire:key="tersedia-{{ $eksemplar->id }}" class="transition hover:bg-gray-50/70">
                                    <td class="px-5 py-3.5 font-mono text-xs font-semibold text-gray-800">
                                        {{ $eksemplar->kode_eksemplar }}
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <p class="font-medium text-gray-800">{{ $eksemplar->buku?->judul ?? '-' }}</p>
                                        <p class="text-xs text-gray-500">{{ $eksemplar->buku?->pengarang ?? '-' }} &middot; ISBN {{ $eksemplar->buku?->isbn ?? '-' }}</p>
                                    </td>
                                    <td class="px-5 py-3.5 text-xs text-gray-600">
                                        <p class="font-medium text-gray-700">{{ $eksemplar->rak?->kode_rak }} - {{ $eksemplar->rak?->nama_rak }}</p>
                                        <p class="text-gray-500">{{ $eksemplar->rak?->lokasi }}</p>
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <button type="button" wire:click="addEksemplar({{ $eksemplar->id }})"
                                            wire:loading.attr="disabled"
                                            @disabled(! $selectedAnggota || $alasanPenolakanAnggota !== null || count($selectedEksemplarIds) >= $pengaturan->maksimal_peminjaman)
                                            class="rounded-md bg-blue-50 px-3 py-1.5 text-xs font-medium text-blue-700 transition hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50">
                                            + Pilih
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-5 py-10 text-center text-sm text-gray-500">
                                        Tidak ada eksemplar tersedia yang sesuai.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
