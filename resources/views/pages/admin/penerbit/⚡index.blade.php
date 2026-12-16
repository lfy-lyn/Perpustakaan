<?php

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Penerbit;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Penerbit')] class extends Component {
    use AuthorizesAdmin, WithPagination;

    public string $search = '';

    public bool $showModal = false;

    #[Locked]
    public ?int $penerbitId = null;

    public string $nama = '';

    public string $alamat = '';

    public string $no_telp = '';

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

        $penerbit = Penerbit::findOrFail($id);

        $this->resetForm();
        $this->penerbitId = $penerbit->id;
        $this->nama = $penerbit->nama;
        $this->alamat = (string) $penerbit->alamat;
        $this->no_telp = (string) $penerbit->no_telp;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizeAdmin();

        $validated = $this->validate(
            [
                'nama' => ['required', 'string', 'max:255', Rule::unique('penerbits', 'nama')->ignore($this->penerbitId)],
                'alamat' => ['nullable', 'string', 'max:255'],
                'no_telp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            ],
            [
                'nama.required' => 'Nama penerbit wajib diisi.',
                'nama.unique' => 'Nama penerbit sudah digunakan.',
                'nama.max' => 'Nama penerbit maksimal 255 karakter.',
                'alamat.max' => 'Alamat maksimal 255 karakter.',
                'no_telp.max' => 'No. telepon maksimal 20 karakter.',
                'no_telp.regex' => 'No. telepon hanya boleh berisi angka, spasi, +, -, dan tanda kurung.',
            ],
        );

        $validated['alamat'] = $validated['alamat'] ?: null;
        $validated['no_telp'] = $validated['no_telp'] ?: null;

        $pesan = $this->penerbitId ? 'Penerbit berhasil diperbarui.' : 'Penerbit berhasil ditambahkan.';

        if ($this->penerbitId) {
            Penerbit::findOrFail($this->penerbitId)->update($validated);
        } else {
            Penerbit::create($validated);
        }

        $this->closeModal();

        session()->flash('success', $pesan);
    }

    public function delete(int $id): void
    {
        $this->authorizeAdmin();

        $penerbit = Penerbit::findOrFail($id);

        if ($penerbit->isInUse()) {
            session()->flash('error', 'Penerbit tidak bisa dihapus karena masih digunakan oleh buku.');

            return;
        }

        $penerbit->delete();

        session()->flash('success', 'Penerbit berhasil dihapus.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
        $this->resetValidation();
    }

    private function resetForm(): void
    {
        $this->penerbitId = null;
        $this->nama = '';
        $this->alamat = '';
        $this->no_telp = '';
    }

    public function render()
    {
        $penerbits = Penerbit::query()
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query->where('nama', 'like', '%' . $this->search . '%')
                        ->orWhere('alamat', 'like', '%' . $this->search . '%');
                });
            })
            ->withCount('buku')
            ->latest()
            ->paginate(10);

        return $this->view(['penerbits' => $penerbits]);
    }
};
?>

<div class="space-y-6">

    <x-page-header title="Penerbit" description="Kelola data penerbit buku."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Penerbit']]">
        <x-slot:actions>
            <button wire:click="create"
                class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-blue-700">
                + Tambah Penerbit
            </button>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">

        <div class="p-4 border-b border-gray-100">
            <input type="text" wire:model.live.debounce.300ms="search" aria-label="Cari nama atau alamat..." placeholder="Cari nama atau alamat..."
                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none sm:w-80">
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">No.</th>
                        <th class="px-6 py-3 font-semibold">Nama Penerbit</th>
                        <th class="px-6 py-3 font-semibold">Alamat</th>
                        <th class="px-6 py-3 font-semibold">No. Telepon</th>
                        <th class="px-6 py-3 font-semibold">Jumlah Buku</th>
                        <th class="px-6 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($penerbits as $index => $penerbit)
                        <tr wire:key="penerbit-{{ $penerbit->id }}">
                            <td class="px-6 py-4 text-gray-500">{{ $penerbits->firstItem() + $index }}</td>
                            <td class="px-6 py-4 font-medium text-gray-800">{{ $penerbit->nama }}</td>
                            <td class="px-6 py-4 text-gray-600">{{ $penerbit->alamat ?? '-' }}</td>
                            <td class="px-6 py-4 text-gray-600">{{ $penerbit->no_telp ?? '-' }}</td>
                            <td class="px-6 py-4 text-gray-600">{{ $penerbit->buku_count }}</td>
                            <td class="px-6 py-4 text-center">
                                <x-action-menu>
                                    <button type="button" wire:click="edit({{ $penerbit->id }})"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                        Edit
                                    </button>

                                    <button type="button" wire:click="delete({{ $penerbit->id }})"
                                        wire:confirm="Yakin ingin menghapus penerbit ini?"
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
                                Tidak ada penerbit ditemukan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-gray-100">
            {{ $penerbits->links() }}
        </div>
    </div>

    @if ($showModal)
        <x-modal :title="$penerbitId ? 'Edit Penerbit' : 'Tambah Penerbit'">
            <form wire:submit="save" class="space-y-4">

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Penerbit</label>
                    <input type="text" wire:model="nama" placeholder="Contoh: Gramedia Pustaka Utama"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    @error('nama')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
                    <input type="text" wire:model="alamat"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    @error('alamat')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">No. Telepon</label>
                    <input type="text" wire:model="no_telp" inputmode="tel"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    @error('no_telp')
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
                        <span wire:loading.remove wire:target="save">Simpan</span>
                        <span wire:loading wire:target="save">Menyimpan...</span>
                    </button>
                </div>
            </form>
        </x-modal>
    @endif

</div>
