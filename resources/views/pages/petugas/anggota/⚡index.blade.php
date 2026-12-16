<?php

use App\Livewire\Concerns\AuthorizesPetugas;
use App\Models\Anggota;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Data Anggota')] class extends Component {
    use AuthorizesPetugas, WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public bool $showModal = false;

    #[Locked]
    public ?int $anggotaId = null;

    #[Locked]
    public ?int $detailId = null;

    public string $no_anggota = '';

    public string $nama = '';

    public string $alamat = '';

    public string $no_telp = '';

    public string $tanggal_daftar = '';

    public string $status = Anggota::STATUS_AKTIF;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorizePetugas();

        $this->resetForm();
        $this->no_anggota = $this->sarankanNomor();
        $this->tanggal_daftar = now()->toDateString();
        $this->status = Anggota::STATUS_AKTIF;
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $this->authorizePetugas();

        $anggota = Anggota::findOrFail($id);

        $this->resetForm();
        $this->anggotaId = $anggota->id;
        $this->no_anggota = $anggota->no_anggota;
        $this->nama = $anggota->nama;
        $this->alamat = (string) ($anggota->alamat ?? '');
        $this->no_telp = (string) ($anggota->no_telp ?? '');
        $this->tanggal_daftar = $anggota->tanggal_daftar->toDateString();
        $this->status = $anggota->status;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizePetugas();

        $validated = $this->validate(
            [
                'no_anggota' => ['required', 'string', 'max:50', Rule::unique('anggotas', 'no_anggota')->ignore($this->anggotaId)],
                'nama' => ['required', 'string', 'max:255'],
                'alamat' => ['nullable', 'string', 'max:255'],
                'no_telp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
                'tanggal_daftar' => ['required', 'date', 'before_or_equal:today'],
                'status' => ['required', Rule::in([Anggota::STATUS_AKTIF, Anggota::STATUS_NONAKTIF])],
            ],
            [
                'no_anggota.required' => 'Nomor anggota wajib diisi.',
                'no_anggota.unique' => 'Nomor anggota sudah digunakan.',
                'no_anggota.max' => 'Nomor anggota maksimal 50 karakter.',
                'nama.required' => 'Nama anggota wajib diisi.',
                'nama.max' => 'Nama anggota maksimal 255 karakter.',
                'alamat.max' => 'Alamat maksimal 255 karakter.',
                'no_telp.max' => 'Nomor telepon maksimal 30 karakter.',
                'no_telp.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, +, -, dan tanda kurung.',
                'tanggal_daftar.required' => 'Tanggal daftar wajib diisi.',
                'tanggal_daftar.date' => 'Tanggal daftar tidak valid.',
                'tanggal_daftar.before_or_equal' => 'Tanggal daftar tidak boleh melebihi hari ini.',
                'status.required' => 'Status wajib dipilih.',
                'status.in' => 'Status tidak valid.',
            ],
        );

        $payload = [
            'no_anggota' => trim($validated['no_anggota']),
            'nama' => trim($validated['nama']),
            'alamat' => filled($validated['alamat'] ?? null) ? trim((string) $validated['alamat']) : null,
            'no_telp' => filled($validated['no_telp'] ?? null) ? trim((string) $validated['no_telp']) : null,
            'tanggal_daftar' => $validated['tanggal_daftar'],
            'status' => $validated['status'],
        ];

        $pesan = $this->anggotaId ? 'Data anggota berhasil diperbarui.' : 'Anggota berhasil ditambahkan.';

        if ($this->anggotaId) {
            Anggota::findOrFail($this->anggotaId)->update($payload);
        } else {
            Anggota::create($payload);
        }

        $this->closeModal();

        session()->flash('success', $pesan);
    }

    public function toggleStatus(int $id): void
    {
        $this->authorizePetugas();

        $anggota = Anggota::findOrFail($id);
        $statusBaru = $anggota->isAktif() ? Anggota::STATUS_NONAKTIF : Anggota::STATUS_AKTIF;

        $anggota->update(['status' => $statusBaru]);

        session()->flash('success', $statusBaru === Anggota::STATUS_AKTIF ? 'Anggota berhasil diaktifkan.' : 'Anggota berhasil dinonaktifkan.');
    }

    public function delete(int $id): void
    {
        $this->authorizePetugas();

        $anggota = Anggota::findOrFail($id);

        if ($anggota->hasLoanHistory()) {
            session()->flash('error', 'Anggota memiliki histori transaksi dan tidak boleh dihapus permanen. Nonaktifkan statusnya jika tidak lagi aktif.');

            return;
        }

        $anggota->delete();

        if ($this->detailId === $id) {
            $this->detailId = null;
        }

        session()->flash('success', 'Anggota berhasil dihapus.');
    }

    public function showDetail(int $id): void
    {
        $this->authorizePetugas();

        $this->detailId = Anggota::findOrFail($id)->id;
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
        $this->resetValidation();
    }

    private function sarankanNomor(): string
    {
        $urutan = (int) Anggota::query()->max('id') + 1;

        do {
            $kode = sprintf('AGT-%04d', $urutan++);
        } while (Anggota::query()->where('no_anggota', $kode)->exists());

        return $kode;
    }

    private function resetForm(): void
    {
        $this->anggotaId = null;
        $this->no_anggota = '';
        $this->nama = '';
        $this->alamat = '';
        $this->no_telp = '';
        $this->tanggal_daftar = now()->toDateString();
        $this->status = Anggota::STATUS_AKTIF;
    }

    public function render()
    {
        $hariIni = now()->toDateString();

        $anggotas = Anggota::query()
            ->withCount(['peminjaman', 'detailPeminjaman as pinjaman_aktif_count' => fn($query) => $query->whereNull('detail__peminjaman.tanggal_dikembalikan')])
            ->when($this->search !== '', function ($query): void {
                $term = '%' . $this->search . '%';
                $query->where(function ($query) use ($term): void {
                    $query->where('no_anggota', 'like', $term)->orWhere('nama', 'like', $term)->orWhere('no_telp', 'like', $term);
                });
            })
            ->when($this->statusFilter === 'aktif', fn($query) => $query->where('status', Anggota::STATUS_AKTIF))
            ->when($this->statusFilter === 'nonaktif', fn($query) => $query->where('status', Anggota::STATUS_NONAKTIF))
            ->when($this->statusFilter === 'diblokir', function ($query) use ($hariIni): void {
                $query->whereNotNull('diblokir_sampai')->whereDate('diblokir_sampai', '>=', $hariIni);
            })
            ->latest()
            ->paginate(10);

        $detail = $this->detailId
            ? Anggota::query()
                ->with([
                    'peminjaman' => fn($query) => $query->with(['user:id,nama', 'detailPeminjaman.eksemplar.buku:id,judul', 'detailPeminjaman.dendas'])->latest('tanggal_pinjam'),
                ])
                ->find($this->detailId)
            : null;

        return $this->view([
            'anggotas' => $anggotas,
            'detail' => $detail,
        ]);
    }
};
?>

<div class="space-y-6">
    <x-page-header title="Data Anggota"
        description="Kelola pendaftaran, status keanggotaan, pemblokiran sanksi, dan histori peminjaman anggota."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('petugas.dashboard')], ['label' => 'Data Anggota']]">
        <x-slot:actions>
            <button type="button" wire:click="create"
                class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-blue-700">
                + Tambah Anggota
            </button>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-1 flex-col gap-3 sm:flex-row">
                <input type="text" wire:model.live.debounce.300ms="search"
                    aria-label="Cari no. anggota, nama, atau telepon..." placeholder="Cari no. anggota, nama, atau telepon..."
                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none sm:w-80">

                <select wire:model.live="statusFilter" aria-label="Filter status anggota"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none sm:w-48">
                    <option value="">Semua status</option>
                    <option value="aktif">Aktif</option>
                    <option value="nonaktif">Nonaktif</option>
                    <option value="diblokir">Sedang Diblokir</option>
                </select>
            </div>
        </div>

        <div class="overflow-x-auto" wire:loading.class="opacity-60" wire:target="search,statusFilter">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">No.</th>
                        <th class="px-6 py-3 font-semibold">Anggota</th>
                        <th class="px-6 py-3 font-semibold">Kontak</th>
                        <th class="px-6 py-3 font-semibold">Tanggal Daftar</th>
                        <th class="px-6 py-3 font-semibold">Status & Sanksi</th>
                        <th class="px-6 py-3 font-semibold">Pinjaman</th>
                        <th class="px-6 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($anggotas as $index => $anggota)
                        <tr wire:key="anggota-{{ $anggota->id }}" class="transition hover:bg-gray-50/70">
                            <td class="px-6 py-4 text-gray-500">{{ $anggotas->firstItem() + $index }}</td>

                            <td class="px-6 py-4">
                                <p class="font-semibold text-gray-800">{{ $anggota->nama }}</p>
                                <p class="text-xs font-mono text-gray-500">{{ $anggota->no_anggota }}</p>
                            </td>

                            <td class="px-6 py-4">
                                <p class="text-gray-700">{{ $anggota->no_telp ?? '-' }}</p>
                                <p class="max-w-xs truncate text-xs text-gray-500">{{ $anggota->alamat ?? '-' }}</p>
                            </td>

                            <td class="px-6 py-4 text-gray-600">
                                {{ $anggota->tanggal_daftar->translatedFormat('d M Y') }}
                            </td>

                            <td class="px-6 py-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if ($anggota->isAktif())
                                        <x-status-badge tone="green">Aktif</x-status-badge>
                                    @else
                                        <x-status-badge tone="gray">Nonaktif</x-status-badge>
                                    @endif

                                    @if ($anggota->isDiblokir())
                                        <x-status-badge tone="red">
                                            Blokir s.d. {{ $anggota->diblokir_sampai->translatedFormat('d M Y') }}
                                        </x-status-badge>
                                    @endif
                                </div>
                            </td>

                            <td class="px-6 py-4 text-gray-600">
                                @if ($anggota->pinjaman_aktif_count > 0)
                                    <x-status-badge tone="blue">{{ $anggota->pinjaman_aktif_count }}
                                        aktif</x-status-badge>
                                @else
                                    <span class="text-xs text-gray-500">{{ $anggota->peminjaman_count }}
                                        transaksi</span>
                                @endif
                            </td>

                            <td class="px-6 py-4 text-center">
                                <x-action-menu>
                                    <button type="button" wire:click="showDetail({{ $anggota->id }})"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                        Detail
                                    </button>

                                    <button type="button" wire:click="edit({{ $anggota->id }})"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                        Edit
                                    </button>

                                    <button type="button" wire:click="toggleStatus({{ $anggota->id }})"
                                        wire:confirm="{{ $anggota->isAktif() ? 'Nonaktifkan anggota ini? Anggota nonaktif tidak bisa meminjam.' : 'Aktifkan kembali anggota ini?' }}"
                                        wire:loading.attr="disabled" @class([
                                            'block w-full rounded-md px-3 py-2 text-left text-sm transition',
                                            'text-red-600 hover:bg-red-50' => $anggota->isAktif(),
                                            'text-green-700 hover:bg-green-50' => !$anggota->isAktif(),
                                        ])>
                                        {{ $anggota->isAktif() ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>

                                    @if ($anggota->peminjaman_count === 0)
                                        <button type="button" wire:click="delete({{ $anggota->id }})"
                                            wire:confirm="Yakin ingin menghapus anggota ini secara permanen?"
                                            wire:loading.attr="disabled"
                                            class="block w-full rounded-md px-3 py-2 text-left text-sm text-red-600 transition hover:bg-red-50 disabled:opacity-50">
                                            Hapus
                                        </button>
                                    @endif
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-700">Belum ada data anggota yang cocok.</p>
                                <p class="mt-1 text-xs text-gray-500">Ubah kata kunci pencarian atau tambahkan anggota
                                    baru.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-gray-100 p-4">
            {{ $anggotas->links() }}
        </div>
    </div>

    {{-- Modal Tambah / Edit --}}
    @if ($showModal)
        <x-modal :title="$anggotaId ? 'Edit Anggota' : 'Tambah Anggota'" maxWidth="max-w-xl">
            <form wire:submit="save" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="no_anggota" class="mb-1 block text-sm font-medium text-gray-700">Nomor
                            Anggota</label>
                        <input id="no_anggota" type="text" wire:model="no_anggota" placeholder="AGT-0001"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('no_anggota')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="tanggal_daftar" class="mb-1 block text-sm font-medium text-gray-700">Tanggal
                            Daftar</label>
                        <input id="tanggal_daftar" type="date" wire:model="tanggal_daftar"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('tanggal_daftar')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="nama" class="mb-1 block text-sm font-medium text-gray-700">Nama Lengkap</label>
                        <input id="nama" type="text" wire:model="nama" placeholder="Nama lengkap anggota"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('nama')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="no_telp" class="mb-1 block text-sm font-medium text-gray-700">Nomor
                            Telepon</label>
                        <input id="no_telp" type="text" wire:model="no_telp" placeholder="081234567890"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('no_telp')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="status" wire:model="status"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            <option value="aktif">Aktif</option>
                            <option value="nonaktif">Nonaktif</option>
                        </select>
                        @error('status')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="alamat" class="mb-1 block text-sm font-medium text-gray-700">Alamat</label>
                        <textarea id="alamat" wire:model="alamat" rows="2" placeholder="Alamat tempat tinggal (opsional)"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"></textarea>
                        @error('alamat')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-4">
                    <button type="button" wire:click="closeModal"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>

                    <button type="submit" wire:loading.attr="disabled"
                        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="save">Simpan</span>
                        <span wire:loading wire:target="save">Menyimpan...</span>
                    </button>
                </div>
            </form>
        </x-modal>
    @endif

    {{-- Modal Detail & Riwayat Peminjaman --}}
    @if ($detail)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4 sm:items-center"
            role="dialog" aria-modal="true" aria-labelledby="modal-detail-anggota-title"
            wire:click.self="closeDetail" x-data x-on:keydown.escape.window="$wire.closeDetail()">
            <div class="my-auto w-full max-w-3xl rounded-xl bg-white p-6 shadow-xl">
                <div class="mb-5 flex items-center justify-between border-b border-gray-100 pb-4">
                    <div>
                        <h2 id="modal-detail-anggota-title" class="text-lg font-bold text-gray-800">Detail Anggota</h2>
                        <p class="text-xs font-mono text-gray-500">{{ $detail->no_anggota }}</p>
                    </div>
                    <button type="button" wire:click="closeDetail" class="text-xl text-gray-400 hover:text-gray-700"
                        aria-label="Tutup">&times;</button>
                </div>

                <dl class="grid grid-cols-1 gap-x-6 gap-y-3 rounded-lg bg-gray-50 p-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-gray-500">Nama Lengkap</dt>
                        <dd class="font-medium text-gray-800">{{ $detail->nama }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Status Keanggotaan</dt>
                        <dd class="mt-0.5 flex flex-wrap gap-1.5">
                            <x-status-badge :tone="$detail->isAktif() ? 'green' : 'gray'">
                                {{ ucfirst($detail->status) }}
                            </x-status-badge>
                            @if ($detail->isDiblokir())
                                <x-status-badge tone="red">
                                    Diblokir s.d. {{ $detail->diblokir_sampai->translatedFormat('d M Y') }}
                                </x-status-badge>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Nomor Telepon</dt>
                        <dd class="text-gray-800">{{ $detail->no_telp ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Tanggal Daftar</dt>
                        <dd class="text-gray-800">{{ $detail->tanggal_daftar->translatedFormat('d M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Tanggal Akhir Pemblokiran</dt>
                        <dd class="text-gray-800">
                            {{ $detail->diblokir_sampai ? $detail->diblokir_sampai->translatedFormat('d M Y') : '-' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Alamat</dt>
                        <dd class="text-gray-800">{{ $detail->alamat ?? '-' }}</dd>
                    </div>
                </dl>

                <div class="mt-6">
                    <h3 class="mb-2 text-sm font-semibold text-gray-800">
                        Riwayat Peminjaman ({{ $detail->peminjaman->count() }})
                    </h3>

                    <div class="overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                                <tr>
                                    <th class="px-4 py-2.5 font-semibold">Transaksi</th>
                                    <th class="px-4 py-2.5 font-semibold">Tanggal Pinjam</th>
                                    <th class="px-4 py-2.5 font-semibold">Eksemplar</th>
                                    <th class="px-4 py-2.5 font-semibold">Pengurus</th>
                                    <th class="px-4 py-2.5 font-semibold">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($detail->peminjaman as $pinjam)
                                    @php
                                        $totalDenda = $pinjam->detailPeminjaman->sum(
                                            fn($d) => (int) $d->dendas->sum('jumlah_denda'),
                                        );
                                        $belumKembali = $pinjam->detailPeminjaman
                                            ->whereNull('tanggal_dikembalikan')
                                            ->count();
                                    @endphp
                                    <tr wire:key="detail-pinjam-{{ $pinjam->id }}">
                                        <td class="px-4 py-2.5 font-mono text-xs font-semibold text-gray-800">
                                            {{ $pinjam->nomorTransaksi() }}
                                        </td>
                                        <td class="px-4 py-2.5 text-gray-600">
                                            {{ $pinjam->tanggal_pinjam->translatedFormat('d M Y H:i') }}
                                        </td>
                                        <td class="px-4 py-2.5 text-gray-700">
                                            <ul class="space-y-0.5 text-xs">
                                                @foreach ($pinjam->detailPeminjaman as $item)
                                                    <li>
                                                        <span
                                                            class="font-mono text-gray-500">{{ $item->eksemplar?->kode_eksemplar ?? '-' }}</span>
                                                        &mdash; {{ $item->eksemplar?->buku?->judul ?? '-' }}
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </td>
                                        <td class="px-4 py-2.5 text-xs text-gray-600">
                                            {{ $pinjam->user?->nama ?? '-' }}
                                        </td>
                                        <td class="px-4 py-2.5">
                                            <div class="flex flex-col gap-1">
                                                @if ($belumKembali === 0)
                                                    <x-status-badge tone="green">Selesai</x-status-badge>
                                                @else
                                                    <x-status-badge tone="blue">Dipinjam
                                                        ({{ $belumKembali }})</x-status-badge>
                                                @endif

                                                @if ($totalDenda > 0)
                                                    <span class="text-xs text-red-600">
                                                        Denda Rp{{ number_format($totalDenda, 0, ',', '.') }}
                                                    </span>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-4 py-6 text-center text-gray-500">
                                            Anggota ini belum memiliki riwayat peminjaman.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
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
