<?php

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\PengaturanPerpustakaan;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Pengaturan Perpustakaan')] class extends Component
{
    use AuthorizesAdmin;

    #[Locked]
    public ?int $pengaturanId = null;

    public string $maksimal_peminjaman = '';

    public string $durasi_peminjaman = '';

    public string $denda_per_hari = '';

    public string $hari_sanksi_per_hari_terlambat = '';

    public string $persentase_rusak_ringan = '';

    public string $persentase_rusak_sedang = '';

    public string $persentase_rusak_berat = '';

    public function mount(): void
    {
        $this->authorizeAdmin();

        $pengaturan = PengaturanPerpustakaan::current();

        $this->pengaturanId = $pengaturan->id;
        $this->maksimal_peminjaman = (string) $pengaturan->maksimal_peminjaman;
        $this->durasi_peminjaman = (string) $pengaturan->durasi_peminjaman;
        $this->denda_per_hari = (string) $pengaturan->denda_per_hari;
        $this->hari_sanksi_per_hari_terlambat = (string) $pengaturan->hari_sanksi_per_hari_terlambat;
        $this->persentase_rusak_ringan = $pengaturan->persentase_rusak_ringan !== null
            ? (string) $pengaturan->persentase_rusak_ringan
            : '';
        $this->persentase_rusak_sedang = $pengaturan->persentase_rusak_sedang !== null
            ? (string) $pengaturan->persentase_rusak_sedang
            : '';
        $this->persentase_rusak_berat = $pengaturan->persentase_rusak_berat !== null
            ? (string) $pengaturan->persentase_rusak_berat
            : '';
    }

    public function save(): void
    {
        $this->authorizeAdmin();

        $validated = $this->validate(
            [
                'maksimal_peminjaman' => ['required', 'integer', 'min:1'],
                'durasi_peminjaman' => ['required', 'integer', 'min:1'],
                'denda_per_hari' => ['required', 'integer', 'min:0'],
                'hari_sanksi_per_hari_terlambat' => ['required', 'integer', 'min:0'],
                'persentase_rusak_ringan' => ['nullable', 'integer', 'min:1', 'max:100'],
                'persentase_rusak_sedang' => ['nullable', 'integer', 'min:1', 'max:100'],
                'persentase_rusak_berat' => ['nullable', 'integer', 'min:1', 'max:100'],
            ],
            [
                'maksimal_peminjaman.required' => 'Maksimal peminjaman wajib diisi.',
                'maksimal_peminjaman.integer' => 'Maksimal peminjaman harus berupa angka bulat.',
                'maksimal_peminjaman.min' => 'Maksimal peminjaman minimal 1.',
                'durasi_peminjaman.required' => 'Durasi peminjaman wajib diisi.',
                'durasi_peminjaman.integer' => 'Durasi peminjaman harus berupa angka bulat.',
                'durasi_peminjaman.min' => 'Durasi peminjaman minimal 1 hari.',
                'denda_per_hari.required' => 'Denda per hari wajib diisi.',
                'denda_per_hari.integer' => 'Denda per hari harus berupa angka bulat.',
                'denda_per_hari.min' => 'Denda per hari tidak boleh negatif.',
                'hari_sanksi_per_hari_terlambat.required' => 'Hari sanksi wajib diisi.',
                'hari_sanksi_per_hari_terlambat.integer' => 'Hari sanksi harus berupa angka bulat.',
                'hari_sanksi_per_hari_terlambat.min' => 'Hari sanksi tidak boleh negatif.',
                'persentase_rusak_ringan.integer' => 'Persentase rusak ringan harus berupa angka bulat.',
                'persentase_rusak_ringan.min' => 'Persentase rusak ringan minimal 1.',
                'persentase_rusak_ringan.max' => 'Persentase rusak ringan maksimal 100.',
                'persentase_rusak_sedang.integer' => 'Persentase rusak sedang harus berupa angka bulat.',
                'persentase_rusak_sedang.min' => 'Persentase rusak sedang minimal 1.',
                'persentase_rusak_sedang.max' => 'Persentase rusak sedang maksimal 100.',
                'persentase_rusak_berat.integer' => 'Persentase rusak berat harus berupa angka bulat.',
                'persentase_rusak_berat.min' => 'Persentase rusak berat minimal 1.',
                'persentase_rusak_berat.max' => 'Persentase rusak berat maksimal 100.',
            ],
        );

        $data = [
            'maksimal_peminjaman' => (int) $validated['maksimal_peminjaman'],
            'durasi_peminjaman' => (int) $validated['durasi_peminjaman'],
            'denda_per_hari' => (int) $validated['denda_per_hari'],
            'hari_sanksi_per_hari_terlambat' => (int) $validated['hari_sanksi_per_hari_terlambat'],
            'persentase_rusak_ringan' => $this->nullableInt($validated['persentase_rusak_ringan'] ?? null),
            'persentase_rusak_sedang' => $this->nullableInt($validated['persentase_rusak_sedang'] ?? null),
            'persentase_rusak_berat' => $this->nullableInt($validated['persentase_rusak_berat'] ?? null),
        ];

        $pengaturan = PengaturanPerpustakaan::current();

        if ($pengaturan->exists) {
            $pengaturan->update($data);
        } else {
            $pengaturan = PengaturanPerpustakaan::create($data);
        }

        $this->pengaturanId = $pengaturan->id;

        session()->flash('success', 'Pengaturan perpustakaan berhasil disimpan.');
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
};
?>

<div class="space-y-6">
    <x-page-header title="Pengaturan Perpustakaan"
        description="Atur aturan peminjaman, denda, sanksi, dan persentase kompensasi untuk transaksi berikutnya."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Pengaturan']]" />

    <x-flash />

    <form wire:submit="save" class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-sm font-bold text-gray-800">Aturan Peminjaman</h2>
            <p class="mt-1 text-xs text-gray-500">Berlaku untuk peminjaman baru. Jatuh tempo transaksi lama tidak berubah.</p>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="maksimal-peminjaman" class="mb-1 block text-sm font-medium text-gray-700">
                        Maksimal Peminjaman Aktif
                    </label>
                    <input id="maksimal-peminjaman" type="number" min="1" wire:model="maksimal_peminjaman"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    <p class="mt-1 text-xs text-gray-500">Jumlah eksemplar maksimal per anggota.</p>
                    @error('maksimal_peminjaman')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="durasi-peminjaman" class="mb-1 block text-sm font-medium text-gray-700">
                        Durasi Peminjaman (hari)
                    </label>
                    <input id="durasi-peminjaman" type="number" min="1" wire:model="durasi_peminjaman"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    <p class="mt-1 text-xs text-gray-500">Jatuh tempo dihitung dari tanggal pinjam.</p>
                    @error('durasi_peminjaman')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-sm font-bold text-gray-800">Denda &amp; Sanksi</h2>
            <p class="mt-1 text-xs text-gray-500">Nominal denda disimpan per tagihan, sehingga perubahan tidak mengubah tagihan lama.</p>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="denda-per-hari" class="mb-1 block text-sm font-medium text-gray-700">
                        Denda per Hari Terlambat (Rp)
                    </label>
                    <input id="denda-per-hari" type="number" min="0" wire:model="denda_per_hari"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    @error('denda_per_hari')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="hari-sanksi" class="mb-1 block text-sm font-medium text-gray-700">
                        Hari Sanksi per Hari Terlambat
                    </label>
                    <input id="hari-sanksi" type="number" min="0" wire:model="hari_sanksi_per_hari_terlambat"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    <p class="mt-1 text-xs text-gray-500">Lama pemblokiran anggota dihitung dari hari keterlambatan.</p>
                    @error('hari_sanksi_per_hari_terlambat')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-sm font-bold text-gray-800">Kompensasi Kerusakan</h2>
            <p class="mt-1 text-xs text-gray-500">
                Persentase dari harga penggantian buku (1–100). Kosongkan jika belum ditentukan; pengembalian rusak akan diblokir sampai nilai diatur.
            </p>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                    <label for="persentase-ringan" class="mb-1 block text-sm font-medium text-gray-700">
                        Rusak Ringan (%)
                    </label>
                    <input id="persentase-ringan" type="number" min="1" max="100" wire:model="persentase_rusak_ringan"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    @error('persentase_rusak_ringan')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="persentase-sedang" class="mb-1 block text-sm font-medium text-gray-700">
                        Rusak Sedang (%)
                    </label>
                    <input id="persentase-sedang" type="number" min="1" max="100" wire:model="persentase_rusak_sedang"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    @error('persentase_rusak_sedang')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="persentase-berat" class="mb-1 block text-sm font-medium text-gray-700">
                        Rusak Berat (%)
                    </label>
                    <input id="persentase-berat" type="number" min="1" max="100" wire:model="persentase_rusak_berat"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    @error('persentase_rusak_berat')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" wire:loading.attr="disabled"
                class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50">
                <span wire:loading.remove wire:target="save">Simpan Pengaturan</span>
                <span wire:loading wire:target="save">Menyimpan...</span>
            </button>
        </div>
    </form>
</div>
