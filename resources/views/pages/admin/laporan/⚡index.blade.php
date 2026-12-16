<?php

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Denda;
use App\Models\Detail_Peminjaman;
use App\Models\Peminjaman;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Laporan Perpustakaan')] class extends Component
{
    use AuthorizesAdmin;

    public string $tanggalAwal = '';

    public string $tanggalAkhir = '';

    public function mount(): void
    {
        $this->authorizeAdmin();

        $this->resetRentang();
    }

    public function resetRentang(): void
    {
        $this->authorizeAdmin();

        $this->tanggalAwal = now()->startOfMonth()->toDateString();
        $this->tanggalAkhir = now()->toDateString();
    }

    public function render()
    {
        $awal = $this->parseTanggal($this->tanggalAwal);
        $akhir = $this->parseTanggal($this->tanggalAkhir);
        $errorRentang = null;

        if ($awal === null || $akhir === null) {
            $errorRentang = 'Tanggal awal dan akhir wajib diisi dengan format yang valid.';
        } elseif ($awal->gt($akhir)) {
            $errorRentang = 'Tanggal awal tidak boleh setelah tanggal akhir.';
        }

        $ringkasan = [
            'peminjaman' => 0,
            'eksemplar_dipinjam' => 0,
            'pengembalian' => 0,
            'pengembalian_terlambat' => 0,
            'tagihan' => 0,
            'total' => 0.0,
            'lunas' => 0.0,
            'belum' => 0.0,
        ];

        $dendaPerJenis = collect();

        if ($errorRentang === null) {
            $rentang = [$awal->copy()->startOfDay(), $akhir->copy()->endOfDay()];

            $ringkasan['peminjaman'] = Peminjaman::query()
                ->whereBetween('tanggal_pinjam', $rentang)
                ->count();

            $ringkasan['eksemplar_dipinjam'] = Detail_Peminjaman::query()
                ->whereHas('peminjaman', fn ($query) => $query->whereBetween('tanggal_pinjam', $rentang))
                ->count();

            $ringkasan['pengembalian'] = Detail_Peminjaman::query()
                ->whereBetween('tanggal_dikembalikan', $rentang)
                ->count();

            $ringkasan['pengembalian_terlambat'] = Detail_Peminjaman::query()
                ->whereBetween('tanggal_dikembalikan', $rentang)
                ->whereColumn('tanggal_dikembalikan', '>', 'tanggal_jatuh_tempo')
                ->count();

            $dendaPerJenis = $this->dendaPerJenis($rentang);

            $ringkasan['tagihan'] = (int) $dendaPerJenis->sum('jumlah');
            $ringkasan['total'] = (float) $dendaPerJenis->sum('total');
            $ringkasan['lunas'] = (float) $dendaPerJenis->sum('lunas');
            $ringkasan['belum'] = (float) $dendaPerJenis->sum('belum');
        }

        return $this->view([
            'errorRentang' => $errorRentang,
            'ringkasan' => $ringkasan,
            'dendaPerJenis' => $dendaPerJenis,
            'labelJenis' => [
                Denda::JENIS_KETERLAMBATAN => 'Denda Keterlambatan',
                Denda::JENIS_KERUSAKAN => 'Kompensasi Kerusakan',
                Denda::JENIS_KEHILANGAN => 'Kompensasi Kehilangan',
            ],
        ]);
    }

    /**
     * @param  array{0: Carbon, 1: Carbon}  $rentang
     * @return Collection<string, array{jumlah: int, total: float, lunas: float, belum: float}>
     */
    private function dendaPerJenis(array $rentang): Collection
    {
        return Denda::query()
            ->whereBetween('created_at', $rentang)
            ->selectRaw('jenis, COUNT(*) as jumlah')
            ->selectRaw('COALESCE(SUM(jumlah_denda), 0) as total')
            ->selectRaw('COALESCE(SUM(CASE WHEN tanggal_dibayar IS NOT NULL THEN jumlah_denda ELSE 0 END), 0) as lunas')
            ->selectRaw('COALESCE(SUM(CASE WHEN tanggal_dibayar IS NULL THEN jumlah_denda ELSE 0 END), 0) as belum')
            ->groupBy('jenis')
            ->get()
            ->mapWithKeys(fn ($row) => [
                $row->jenis => [
                    'jumlah' => (int) $row->jumlah,
                    'total' => (float) $row->total,
                    'lunas' => (float) $row->lunas,
                    'belum' => (float) $row->belum,
                ],
            ]);
    }

    private function parseTanggal(string $value): ?Carbon
    {
        if (! Carbon::hasFormat($value, 'Y-m-d')) {
            return null;
        }

        return Carbon::createFromFormat('!Y-m-d', $value);
    }
};
?>

<div class="space-y-6">
    <x-page-header title="Laporan Perpustakaan"
        description="Ringkasan peminjaman, pengembalian, denda, dan kompensasi pada periode terpilih."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Laporan']]">
        <x-slot:actions>
            <button type="button" onclick="window.print()"
                class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm transition hover:bg-gray-50 print:hidden">
                Cetak Laporan
            </button>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm print:hidden">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="flex-1">
                <label for="tanggal-awal" class="mb-1 block text-xs font-medium text-gray-600">Tanggal Awal</label>
                <input id="tanggal-awal" type="date" wire:model.live="tanggalAwal"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
            </div>

            <div class="flex-1">
                <label for="tanggal-akhir" class="mb-1 block text-xs font-medium text-gray-600">Tanggal Akhir</label>
                <input id="tanggal-akhir" type="date" wire:model.live="tanggalAkhir"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
            </div>

            <button type="button" wire:click="resetRentang"
                class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50">
                Bulan Ini
            </button>
        </div>

        <p class="mt-2 text-xs text-gray-500">
            Laporan hanya menghitung transaksi dan tagihan yang tercatat pada periode ini.
        </p>
    </div>

    @if ($errorRentang)
        <div class="rounded-lg bg-red-50 p-3 text-sm text-red-700" role="alert">
            {{ $errorRentang }}
        </div>
    @endif

    <div class="hidden print:block">
        <p class="text-sm text-gray-700">
            Periode: <strong>{{ $tanggalAwal }}</strong> s.d. <strong>{{ $tanggalAkhir }}</strong>
        </p>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card
            label="Transaksi Peminjaman"
            :value="number_format($ringkasan['peminjaman'])"
            description="Transaksi pada periode"
            tone="blue"
        />

        <x-stat-card
            label="Eksemplar Dipinjam"
            :value="number_format($ringkasan['eksemplar_dipinjam'])"
            description="Unit pada transaksi periode"
            tone="gray"
        />

        <x-stat-card
            label="Eksemplar Dikembalikan"
            :value="number_format($ringkasan['pengembalian'])"
            :description="$ringkasan['pengembalian_terlambat'] . ' pengembalian terlambat'"
            tone="green"
        />

        <x-stat-card
            label="Total Tagihan"
            :value="'Rp' . number_format($ringkasan['total'], 0, ',', '.')"
            :description="$ringkasan['tagihan'] . ' tagihan tercatat'"
            tone="yellow"
        />
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-100 px-6 py-4">
            <h2 class="text-base font-bold text-gray-800">Rincian Denda &amp; Kompensasi</h2>
            <p class="mt-1 text-xs text-gray-500">
                Semua jenis tagihan pada periode, dipisahkan antara yang sudah dan belum dibayar.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">Jenis Tagihan</th>
                        <th class="px-6 py-3 text-right font-semibold">Jumlah</th>
                        <th class="px-6 py-3 text-right font-semibold">Total</th>
                        <th class="px-6 py-3 text-right font-semibold">Lunas</th>
                        <th class="px-6 py-3 text-right font-semibold">Belum Dibayar</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @foreach ($labelJenis as $jenis => $label)
                        @php
                            $baris = $dendaPerJenis->get($jenis, [
                                'jumlah' => 0,
                                'total' => 0.0,
                                'lunas' => 0.0,
                                'belum' => 0.0,
                            ]);
                        @endphp
                        <tr wire:key="laporan-jenis-{{ $jenis }}">
                            <td class="px-6 py-4 font-medium text-gray-800">{{ $label }}</td>
                            <td class="px-6 py-4 text-right text-gray-600">{{ number_format($baris['jumlah']) }}</td>
                            <td class="px-6 py-4 text-right font-semibold text-gray-800">
                                Rp{{ number_format($baris['total'], 0, ',', '.') }}
                            </td>
                            <td class="px-6 py-4 text-right text-green-700">
                                Rp{{ number_format($baris['lunas'], 0, ',', '.') }}
                            </td>
                            <td class="px-6 py-4 text-right text-red-600">
                                Rp{{ number_format($baris['belum'], 0, ',', '.') }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>

                <tfoot class="border-t border-gray-200 bg-gray-50">
                    <tr>
                        <td class="px-6 py-4 font-bold text-gray-800">Total</td>
                        <td class="px-6 py-4 text-right font-semibold text-gray-800">
                            {{ number_format($ringkasan['tagihan']) }}
                        </td>
                        <td class="px-6 py-4 text-right font-bold text-gray-800">
                            Rp{{ number_format($ringkasan['total'], 0, ',', '.') }}
                        </td>
                        <td class="px-6 py-4 text-right font-semibold text-green-700">
                            Rp{{ number_format($ringkasan['lunas'], 0, ',', '.') }}
                        </td>
                        <td class="px-6 py-4 text-right font-semibold text-red-600">
                            Rp{{ number_format($ringkasan['belum'], 0, ',', '.') }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        @if (! $errorRentang && $ringkasan['tagihan'] === 0)
            <p class="border-t border-gray-100 px-6 py-4 text-sm text-gray-500">
                Tidak ada tagihan denda atau kompensasi pada periode ini.
            </p>
        @endif
    </div>
</div>
