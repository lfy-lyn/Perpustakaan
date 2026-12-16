<?php

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Kategori;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Kategori')] class extends Component {
    use AuthorizesAdmin, WithPagination;

    public string $search = '';

    public bool $showModal = false;

    #[Locked]
    public ?int $kategoriId = null;

    public string $nama = '';

    public function updatedSearch(): void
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

        $kategori = Kategori::findOrFail($id);

        $this->kategoriId = $kategori->id;
        $this->nama = $kategori->nama;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizeAdmin();

        $validated = $this->validate(
            [
                'nama' => ['required', 'string', 'max:255', Rule::unique('kategoris', 'nama')->ignore($this->kategoriId)],
            ],
            [
                'nama.required' => 'Nama kategori wajib diisi.',
                'nama.unique' => 'Nama kategori sudah digunakan.',
                'nama.max' => 'Nama kategori maksimal 255 karakter.',
            ],
        );

        $pesan = $this->kategoriId ? 'Kategori berhasil diperbarui.' : 'Kategori berhasil ditambahkan.';

        if ($this->kategoriId) {
            Kategori::findOrFail($this->kategoriId)->update($validated);
        } else {
            Kategori::create($validated);
        }

        $this->closeModal();

        session()->flash('success', $pesan);
    }

    public function delete(int $id): void
    {
        $this->authorizeAdmin();

        $kategori = Kategori::findOrFail($id);

        if ($kategori->isInUse()) {
            session()->flash('error', 'Kategori tidak bisa dihapus karena masih digunakan oleh buku.');

            return;
        }

        $kategori->delete();

        session()->flash('success', 'Kategori berhasil dihapus.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
        $this->resetValidation();
    }

    private function resetForm(): void
    {
        $this->kategoriId = null;
        $this->nama = '';
    }

    public function render()
    {
        $kategoris = Kategori::query()->when($this->search, fn($query) => $query->where('nama', 'like', '%' . $this->search . '%'))->withCount('bukus')->latest()->paginate(10);

        return $this->view([
            'kategoris' => $kategoris,
        ]);
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kategori Buku</h1>
            <p class="text-sm text-gray-500 mt-1">
                Kelola kategori untuk mengelompokkan koleksi buku.
            </p>
        </div>

        <button wire:click="create" class="px-4 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition">
            + Tambah Kategori
        </button>
    </div>

    {{-- Flash Message --}}
    @if (session('success'))
        <div class="p-3 rounded-lg bg-green-50 text-green-700 text-sm">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="p-3 rounded-lg bg-red-50 text-red-700 text-sm">
            {{ session('error') }}
        </div>
    @endif

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">

        <div class="p-4 border-b border-gray-100">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari kategori..."
                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none sm:w-80">
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">No.</th>
                        <th class="px-6 py-3 font-semibold">Nama Kategori</th>
                        <th class="px-6 py-3 font-semibold">Jumlah Buku</th>
                        <th class="px-6 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($kategoris as $index => $kategori)
                        <tr wire:key="kategori-{{ $kategori->id }}">
                            <td class="px-6 py-4 text-gray-500">
                                {{ $kategoris->firstItem() + $index }}
                            </td>

                            <td class="px-6 py-4 font-medium text-gray-800">
                                {{ $kategori->nama }}
                            </td>

                            <td class="px-6 py-4 text-gray-600">
                                {{ $kategori->bukus_count }}
                            </td>

                            <td class="px-6 py-4 text-center">
                                <x-action-menu>
                                    <button type="button" wire:click="edit({{ $kategori->id }})"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                        Edit
                                    </button>

                                    <button type="button" wire:click="delete({{ $kategori->id }})"
                                        wire:confirm="Yakin ingin menghapus kategori ini?"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-red-600 transition hover:bg-red-50">
                                        Hapus
                                    </button>
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-6 py-10 text-center text-gray-500">
                                Tidak ada kategori ditemukan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-gray-100">
            {{ $kategoris->links() }}
        </div>
    </div>

    {{-- Modal --}}
    @if ($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" wire:click.self="closeModal"
            x-data x-on:keydown.escape.window="$wire.closeModal()">
            <div class="bg-white rounded-xl shadow-xl w-full max-w-md p-6">

                <div class="flex justify-between items-center mb-5">
                    <h2 class="text-lg font-bold text-gray-800">
                        {{ $kategoriId ? 'Edit Kategori' : 'Tambah Kategori' }}
                    </h2>

                    <button wire:click="closeModal" class="text-gray-400 hover:text-gray-700 text-xl">
                        &times;
                    </button>
                </div>

                <form wire:submit="save" class="space-y-4">

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            Nama Kategori
                        </label>

                        <input type="text" wire:model="nama" placeholder="Contoh: Teknologi"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">

                        @error('nama')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex justify-end gap-2 pt-3">
                        <button type="button" wire:click="closeModal"
                            class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50">
                            Batal
                        </button>

                        <button type="submit" wire:loading.attr="disabled"
                            class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50">
                            <span wire:loading.remove>Simpan</span>
                            <span wire:loading>Menyimpan...</span>
                        </button>
                    </div>

                </form>
            </div>
        </div>
    @endif

</div>
