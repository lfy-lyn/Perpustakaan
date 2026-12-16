<?php

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Rak;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Rak')] class extends Component {
    use AuthorizesAdmin, WithPagination;

    public string $search = '';

    public bool $showModal = false;

    #[Locked]
    public ?int $rakId = null;

    public string $kode_rak = '';

    public string $nama_rak = '';

    public string $lokasi = '';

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

        $rak = Rak::findOrFail($id);

        $this->resetForm();
        $this->rakId = $rak->id;
        $this->kode_rak = $rak->kode_rak;
        $this->nama_rak = $rak->nama_rak;
        $this->lokasi = $rak->lokasi;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizeAdmin();

        $validated = $this->validate(
            [
                'kode_rak' => ['required', 'string', 'max:50', Rule::unique('raks', 'kode_rak')->ignore($this->rakId)],
                'nama_rak' => ['required', 'string', 'max:255'],
                'lokasi' => ['required', 'string', 'max:255'],
            ],
            [
                'kode_rak.required' => 'Kode rak wajib diisi.',
                'kode_rak.unique' => 'Kode rak sudah digunakan.',
                'kode_rak.max' => 'Kode rak maksimal 50 karakter.',
                'nama_rak.required' => 'Nama rak wajib diisi.',
                'nama_rak.max' => 'Nama rak maksimal 255 karakter.',
                'lokasi.required' => 'Lokasi rak wajib diisi.',
                'lokasi.max' => 'Lokasi maksimal 255 karakter.',
            ],
        );

        $pesan = $this->rakId ? 'Rak berhasil diperbarui.' : 'Rak berhasil ditambahkan.';

        if ($this->rakId) {
            Rak::findOrFail($this->rakId)->update($validated);
        } else {
            Rak::create($validated);
        }

        $this->closeModal();

        session()->flash('success', $pesan);
    }

    public function delete(int $id): void
    {
        $this->authorizeAdmin();

        $rak = Rak::findOrFail($id);

        if ($rak->isInUse()) {
            session()->flash('error', 'Rak tidak bisa dihapus karena masih digunakan oleh eksemplar.');

            return;
        }

        $rak->delete();

        session()->flash('success', 'Rak berhasil dihapus.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
        $this->resetValidation();
    }

    private function resetForm(): void
    {
        $this->rakId = null;
        $this->kode_rak = '';
        $this->nama_rak = '';
        $this->lokasi = '';
    }

    public function render()
    {
        $raks = Rak::query()
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query->where('kode_rak', 'like', '%' . $this->search . '%')
                        ->orWhere('nama_rak', 'like', '%' . $this->search . '%')
                        ->orWhere('lokasi', 'like', '%' . $this->search . '%');
                });
            })
            ->withCount('eksemplar')
            ->latest()
            ->paginate(10);

        return $this->view(['raks' => $raks]);
    }
};
?>

<div class="space-y-6">

    <x-page-header title="Rak" description="Kelola lokasi penyimpanan eksemplar buku."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Rak']]">
        <x-slot:actions>
            <button wire:click="create"
                class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-blue-700">
                + Tambah Rak
            </button>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">

        <div class="p-4 border-b border-gray-100">
            <input type="text" wire:model.live.debounce.300ms="search" aria-label="Cari kode, nama, atau lokasi..." placeholder="Cari kode, nama, atau lokasi..."
                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none sm:w-80">
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">No.</th>
                        <th class="px-6 py-3 font-semibold">Kode Rak</th>
                        <th class="px-6 py-3 font-semibold">Nama Rak</th>
                        <th class="px-6 py-3 font-semibold">Lokasi</th>
                        <th class="px-6 py-3 font-semibold">Jumlah Eksemplar</th>
                        <th class="px-6 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($raks as $index => $rak)
                        <tr wire:key="rak-{{ $rak->id }}">
                            <td class="px-6 py-4 text-gray-500">{{ $raks->firstItem() + $index }}</td>
                            <td class="px-6 py-4 font-medium text-gray-800">{{ $rak->kode_rak }}</td>
                            <td class="px-6 py-4 text-gray-800">{{ $rak->nama_rak }}</td>
                            <td class="px-6 py-4 text-gray-600">{{ $rak->lokasi }}</td>
                            <td class="px-6 py-4 text-gray-600">{{ $rak->eksemplar_count }}</td>
                            <td class="px-6 py-4 text-center">
                                <x-action-menu>
                                    <button type="button" wire:click="edit({{ $rak->id }})"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                        Edit
                                    </button>

                                    <button type="button" wire:click="delete({{ $rak->id }})"
                                        wire:confirm="Yakin ingin menghapus rak ini?"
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
                                Tidak ada rak ditemukan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-gray-100">
            {{ $raks->links() }}
        </div>
    </div>

    @if ($showModal)
        <x-modal :title="$rakId ? 'Edit Rak' : 'Tambah Rak'">
            <form wire:submit="save" class="space-y-4">

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kode Rak</label>
                    <input type="text" wire:model="kode_rak" placeholder="Contoh: RK-001"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    @error('kode_rak')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Rak</label>
                    <input type="text" wire:model="nama_rak" placeholder="Contoh: Rak Teknologi"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    @error('nama_rak')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Lokasi</label>
                    <input type="text" wire:model="lokasi" placeholder="Contoh: Lantai 1, Sayap Kiri"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    @error('lokasi')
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
