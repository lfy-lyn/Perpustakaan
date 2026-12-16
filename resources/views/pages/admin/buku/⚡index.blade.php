<?php

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Buku;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Buku')] class extends Component {
    use AuthorizesAdmin, WithPagination;

    public string $search = '';

    public string $kategoriFilter = '';

    public string $penerbitFilter = '';

    public bool $showModal = false;

    #[Locked]
    public ?int $bukuId = null;

    #[Locked]
    public ?int $detailId = null;

    public string $isbn = '';

    public string $judul = '';

    public string $pengarang = '';

    public string $tahun_terbit = '';

    public string $jumlah_halaman = '';

    public string $kategori_id = '';

    public string $penerbit_id = '';

    public string $harga_penggantian = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedKategoriFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPenerbitFilter(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorizeAdmin();

        $this->resetForm();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeAdmin();

        $buku = Buku::findOrFail($id);

        $this->resetForm();
        $this->bukuId = $buku->id;
        $this->isbn = $buku->isbn;
        $this->judul = $buku->judul;
        $this->pengarang = $buku->pengarang;
        $this->tahun_terbit = (string) $buku->tahun_terbit;
        $this->jumlah_halaman = (string) $buku->jumlah_halaman;
        $this->kategori_id = (string) $buku->kategori_id;
        $this->penerbit_id = (string) $buku->penerbit_id;
        $this->harga_penggantian = $buku->harga_penggantian !== null ? (string) $buku->harga_penggantian : '';
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizeAdmin();

        $validated = $this->validate(
            [
                'isbn' => ['required', 'string', 'max:20', 'regex:/^[0-9Xx-]+$/', Rule::unique('bukus', 'isbn')->ignore($this->bukuId)],
                'judul' => ['required', 'string', 'max:255'],
                'pengarang' => ['required', 'string', 'max:255'],
                'tahun_terbit' => ['required', 'integer', 'min:1000', 'max:' . now()->year],
                'jumlah_halaman' => ['required', 'integer', 'min:1', 'max:100000'],
                'kategori_id' => ['required', Rule::exists('kategoris', 'id')],
                'penerbit_id' => ['required', Rule::exists('penerbits', 'id')],
                'harga_penggantian' => ['nullable', 'numeric', 'min:0'],
            ],
            [
                'isbn.required' => 'ISBN wajib diisi.',
                'isbn.unique' => 'ISBN sudah digunakan.',
                'isbn.max' => 'ISBN maksimal 20 karakter.',
                'isbn.regex' => 'ISBN hanya boleh berisi angka, huruf X, dan tanda hubung.',
                'judul.required' => 'Judul wajib diisi.',
                'judul.max' => 'Judul maksimal 255 karakter.',
                'pengarang.required' => 'Pengarang wajib diisi.',
                'pengarang.max' => 'Pengarang maksimal 255 karakter.',
                'tahun_terbit.required' => 'Tahun terbit wajib diisi.',
                'tahun_terbit.integer' => 'Tahun terbit harus berupa angka.',
                'tahun_terbit.min' => 'Tahun terbit tidak valid.',
                'tahun_terbit.max' => 'Tahun terbit tidak boleh melebihi tahun ini.',
                'jumlah_halaman.required' => 'Jumlah halaman wajib diisi.',
                'jumlah_halaman.integer' => 'Jumlah halaman harus berupa angka.',
                'jumlah_halaman.min' => 'Jumlah halaman minimal 1.',
                'jumlah_halaman.max' => 'Jumlah halaman terlalu besar.',
                'kategori_id.required' => 'Kategori wajib dipilih.',
                'kategori_id.exists' => 'Kategori tidak ditemukan.',
                'penerbit_id.required' => 'Penerbit wajib dipilih.',
                'penerbit_id.exists' => 'Penerbit tidak ditemukan.',
                'harga_penggantian.numeric' => 'Harga penggantian harus berupa angka.',
                'harga_penggantian.min' => 'Harga penggantian tidak boleh negatif.',
            ],
        );

        $validated['harga_penggantian'] = $validated['harga_penggantian'] === ''
            ? null
            : $validated['harga_penggantian'];

        $pesan = $this->bukuId ? 'Buku berhasil diperbarui.' : 'Buku berhasil ditambahkan.';

        if ($this->bukuId) {
            Buku::findOrFail($this->bukuId)->update($validated);
        } else {
            Buku::create($validated);
        }

        $this->closeModal();

        session()->flash('success', $pesan);
    }

    public function showDetail(int $id): void
    {
        $this->authorizeAdmin();

        $this->detailId = Buku::findOrFail($id)->id;
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    /**
     * Buku diarsipkan (soft delete), bukan dihapus permanen, sehingga histori tidak hilang.
     * Buku dengan histori peminjaman ditolak.
     */
    public function delete(int $id): void
    {
        $this->authorizeAdmin();

        $buku = Buku::findOrFail($id);

        if ($buku->hasLoanHistory()) {
            session()->flash('error', 'Buku tidak bisa dihapus karena memiliki histori peminjaman.');

            return;
        }

        DB::transaction(function () use ($buku): void {
            $buku->eksemplar()->get()->each->delete();
            $buku->delete();
        });

        session()->flash('success', 'Buku berhasil dihapus.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
        $this->resetValidation();
    }

    private function resetForm(): void
    {
        $this->bukuId = null;
        $this->isbn = '';
        $this->judul = '';
        $this->pengarang = '';
        $this->tahun_terbit = '';
        $this->jumlah_halaman = '';
        $this->kategori_id = '';
        $this->penerbit_id = '';
        $this->harga_penggantian = '';
    }

    public function render()
    {
        $bukus = Buku::query()
            ->with(['kategori:id,nama', 'penerbit:id,nama'])
            ->withCount([
                'eksemplar',
                'eksemplar as eksemplar_tersedia_count' => fn ($query) => $query->where('status', 'tersedia'),
            ])
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query->where('judul', 'like', '%' . $this->search . '%')
                        ->orWhere('isbn', 'like', '%' . $this->search . '%')
                        ->orWhere('pengarang', 'like', '%' . $this->search . '%');
                });
            })
            ->when($this->kategoriFilter, fn ($query) => $query->where('kategori_id', $this->kategoriFilter))
            ->when($this->penerbitFilter, fn ($query) => $query->where('penerbit_id', $this->penerbitFilter))
            ->latest()
            ->paginate(10);

        $detail = $this->detailId
            ? Buku::with(['kategori:id,nama', 'penerbit:id,nama', 'eksemplar.rak:id,kode_rak,nama_rak'])->find($this->detailId)
            : null;

        return $this->view([
            'bukus' => $bukus,
            'detail' => $detail,
        ]);
    }
};
?>

<div class="space-y-6">

    <x-page-header title="Buku"
        description="Kelola data judul buku. Ketersediaan dihitung dari eksemplar berstatus tersedia."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Buku']]">
        <x-slot:actions>
            <button wire:click="create"
                class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-blue-700">
                + Tambah Buku
            </button>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">

        <div class="p-4 border-b border-gray-100 flex flex-col gap-3 lg:flex-row">
            <input type="text" wire:model.live.debounce.300ms="search" aria-label="Cari judul, ISBN, atau pengarang..." placeholder="Cari judul, ISBN, atau pengarang..."
                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none lg:w-80">

            <livewire:searchable-combobox
                wire:key="filter-kategori"
                wire:model.live="kategoriFilter"
                source="kategori"
                placeholder="Cari kategori..."
                input-id="filter-kategori"
            />

            <livewire:searchable-combobox
                wire:key="filter-penerbit"
                wire:model.live="penerbitFilter"
                source="penerbit"
                placeholder="Cari penerbit..."
                input-id="filter-penerbit"
            />
        </div>

        <div class="overflow-x-auto" wire:loading.class="opacity-60" wire:target="search,kategoriFilter,penerbitFilter">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">No.</th>
                        <th class="px-6 py-3 font-semibold">Buku</th>
                        <th class="px-6 py-3 font-semibold">Kategori</th>
                        <th class="px-6 py-3 font-semibold">Penerbit</th>
                        <th class="px-6 py-3 font-semibold">Tersedia</th>
                        <th class="px-6 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($bukus as $index => $buku)
                        <tr wire:key="buku-{{ $buku->id }}">
                            <td class="px-6 py-4 text-gray-500">{{ $bukus->firstItem() + $index }}</td>
                            <td class="px-6 py-4">
                                <p class="font-medium text-gray-800">{{ $buku->judul }}</p>
                                <p class="text-xs text-gray-500">{{ $buku->pengarang }} &middot; ISBN {{ $buku->isbn }}</p>
                            </td>
                            <td class="px-6 py-4 text-gray-600">{{ $buku->kategori?->nama ?? '-' }}</td>
                            <td class="px-6 py-4 text-gray-600">{{ $buku->penerbit?->nama ?? '-' }}</td>
                            <td class="px-6 py-4 text-gray-600">
                                {{ $buku->eksemplar_tersedia_count }} / {{ $buku->eksemplar_count }}
                            </td>
                            <td class="px-6 py-4 text-center">
                                <x-action-menu>
                                    <button type="button" wire:click="showDetail({{ $buku->id }})"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                        Detail
                                    </button>

                                    <button type="button" wire:click="edit({{ $buku->id }})"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                        Edit
                                    </button>

                                    <button type="button" wire:click="delete({{ $buku->id }})"
                                        wire:confirm="Yakin ingin menghapus buku ini beserta eksemplarnya?"
                                        wire:loading.attr="disabled"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-red-600 transition hover:bg-red-50 disabled:opacity-50">
                                        Hapus
                                    </button>
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center text-gray-500">
                                Tidak ada buku ditemukan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-gray-100">
            {{ $bukus->links() }}
        </div>
    </div>

    {{-- Modal Tambah / Edit --}}
    @if ($showModal)
        <x-modal :title="$bukuId ? 'Edit Buku' : 'Tambah Buku'" maxWidth="max-w-2xl">
            <form wire:submit="save" class="space-y-4">

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="form-isbn" class="block text-sm font-medium text-gray-700 mb-1">ISBN</label>
                        <input id="form-isbn" type="text" wire:model="isbn" placeholder="9786020000000"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('isbn')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="form-judul" class="block text-sm font-medium text-gray-700 mb-1">Judul</label>
                        <input id="form-judul" type="text" wire:model="judul"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('judul')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="form-pengarang" class="block text-sm font-medium text-gray-700 mb-1">Pengarang</label>
                        <input id="form-pengarang" type="text" wire:model="pengarang"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('pengarang')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="form-tahun" class="block text-sm font-medium text-gray-700 mb-1">Tahun Terbit</label>
                        <input id="form-tahun" type="number" wire:model="tahun_terbit" inputmode="numeric"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('tahun_terbit')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="form-halaman" class="block text-sm font-medium text-gray-700 mb-1">Jumlah Halaman</label>
                        <input id="form-halaman" type="number" wire:model="jumlah_halaman" inputmode="numeric"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('jumlah_halaman')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="form-harga" class="block text-sm font-medium text-gray-700 mb-1">Harga Penggantian</label>
                        <input id="form-harga" type="number" wire:model="harga_penggantian" inputmode="decimal" min="0" step="0.01"
                            placeholder="Contoh: 150000"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        <p class="mt-1 text-xs text-gray-500">Nilai penggantian default untuk kerusakan atau kehilangan.</p>
                        @error('harga_penggantian')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="form-kategori" class="block text-sm font-medium text-gray-700 mb-1">Kategori</label>
                        <livewire:searchable-combobox
                            wire:key="form-kategori"
                            wire:model="kategori_id"
                            source="kategori"
                            placeholder="Cari kategori..."
                            input-id="form-kategori"
                        />
                        @error('kategori_id')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="form-penerbit" class="block text-sm font-medium text-gray-700 mb-1">Penerbit</label>
                        <livewire:searchable-combobox
                            wire:key="form-penerbit"
                            wire:model="penerbit_id"
                            source="penerbit"
                            placeholder="Cari penerbit..."
                            input-id="form-penerbit"
                        />
                        @error('penerbit_id')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-3">
                    <button type="button" wire:click="closeModal"
                        class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>

                    <button type="submit" wire:loading.attr="disabled"
                        class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="save">Simpan</span>
                        <span wire:loading wire:target="save">Menyimpan...</span>
                    </button>
                </div>
            </form>
        </x-modal>
    @endif

    {{-- Modal Detail --}}
    @if ($detail)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4 sm:items-center"
            role="dialog" aria-modal="true" aria-labelledby="modal-detail-buku-title"
            wire:click.self="closeDetail" x-data x-on:keydown.escape.window="$wire.closeDetail()">
            <div class="my-auto w-full max-w-2xl rounded-xl bg-white p-6 shadow-xl">
                <div class="mb-5 flex items-center justify-between">
                    <h2 id="modal-detail-buku-title" class="text-lg font-bold text-gray-800">Detail Buku</h2>
                    <button type="button" wire:click="closeDetail" class="text-xl text-gray-400 hover:text-gray-700"
                        aria-label="Tutup">&times;</button>
                </div>

                <dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Judul</dt><dd class="font-medium text-gray-800">{{ $detail->judul }}</dd></div>
                    <div><dt class="text-gray-500">Pengarang</dt><dd class="text-gray-800">{{ $detail->pengarang }}</dd></div>
                    <div><dt class="text-gray-500">ISBN</dt><dd class="text-gray-800">{{ $detail->isbn }}</dd></div>
                    <div><dt class="text-gray-500">Tahun Terbit</dt><dd class="text-gray-800">{{ $detail->tahun_terbit }}</dd></div>
                    <div><dt class="text-gray-500">Jumlah Halaman</dt><dd class="text-gray-800">{{ $detail->jumlah_halaman }}</dd></div>
                    <div><dt class="text-gray-500">Harga Penggantian</dt><dd class="text-gray-800">{{ $detail->harga_penggantian !== null ? 'Rp' . number_format((float) $detail->harga_penggantian, 0, ',', '.') : '-' }}</dd></div>
                    <div><dt class="text-gray-500">Kategori</dt><dd class="text-gray-800">{{ $detail->kategori?->nama ?? '-' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Penerbit</dt><dd class="text-gray-800">{{ $detail->penerbit?->nama ?? '-' }}</dd></div>
                </dl>

                <div class="mt-6">
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-700">
                            Eksemplar ({{ $detail->eksemplar->where('status', 'tersedia')->count() }} tersedia dari {{ $detail->eksemplar->count() }})
                        </h3>

                        <a href="{{ route('admin.eksemplar.index') }}" wire:navigate
                            class="text-sm text-blue-600 hover:underline">Kelola Eksemplar</a>
                    </div>

                    <div class="overflow-x-auto rounded-lg border border-gray-100">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-gray-50 text-gray-600">
                                <tr>
                                    <th class="px-4 py-2 font-semibold">Kode</th>
                                    <th class="px-4 py-2 font-semibold">Rak</th>
                                    <th class="px-4 py-2 font-semibold">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($detail->eksemplar as $eksemplar)
                                    <tr wire:key="detail-eksemplar-{{ $eksemplar->id }}">
                                        <td class="px-4 py-2 text-gray-800">{{ $eksemplar->kode_eksemplar }}</td>
                                        <td class="px-4 py-2 text-gray-600">{{ $eksemplar->rak?->kode_rak }} - {{ $eksemplar->rak?->nama_rak }}</td>
                                        <td class="px-4 py-2 capitalize text-gray-600">{{ $eksemplar->status }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="px-4 py-6 text-center text-gray-500">Belum ada eksemplar.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mt-6 flex justify-end">
                    <button type="button" wire:click="closeDetail"
                        class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50">Tutup</button>
                </div>
            </div>
        </div>
    @endif

</div>
