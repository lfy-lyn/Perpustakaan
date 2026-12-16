<?php

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Buku;
use App\Models\Eksemplar;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Eksemplar')] class extends Component {
    use AuthorizesAdmin, WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public bool $showModal = false;

    public bool $showStatusModal = false;

    #[Locked]
    public ?int $eksemplarId = null;

    #[Locked]
    public ?int $statusEksemplarId = null;

    public string $buku_id = '';

    public string $rak_id = '';

    public string $kode_eksemplar = '';

    public string $status = Eksemplar::STATUS_TERSEDIA;

    public string $statusBaru = Eksemplar::STATUS_TERSEDIA;

    public string $kodeDisarankan = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedBukuId(): void
    {
        if ($this->eksemplarId) {
            return;
        }

        if ($this->kode_eksemplar === '' || $this->kode_eksemplar === $this->kodeDisarankan) {
            $this->kode_eksemplar = $this->kodeDisarankan = $this->sarankanKode();
        }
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

        $eksemplar = Eksemplar::findOrFail($id);

        if ($eksemplar->isSedangDipinjam()) {
            session()->flash('error', 'Eksemplar yang sedang dipinjam tidak dapat diubah.');

            return;
        }

        $this->resetForm();
        $this->eksemplarId = $eksemplar->id;
        $this->buku_id = (string) $eksemplar->buku_id;
        $this->rak_id = (string) $eksemplar->rak_id;
        $this->kode_eksemplar = $eksemplar->kode_eksemplar;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizeAdmin();

        $eksemplar = $this->eksemplarId ? Eksemplar::findOrFail($this->eksemplarId) : null;

        if ($eksemplar && $eksemplar->isSedangDipinjam()) {
            $this->closeModal();
            session()->flash('error', 'Eksemplar yang sedang dipinjam tidak dapat diubah.');

            return;
        }

        $rules = [
            'rak_id' => ['required', Rule::exists('raks', 'id')],
            'kode_eksemplar' => ['required', 'string', 'max:50', Rule::unique('eksemplars', 'kode_eksemplar')->ignore($eksemplar?->id)],
        ];

        if (! $eksemplar) {
            $rules['buku_id'] = ['required', Rule::exists('bukus', 'id')->whereNull('deleted_at')];
            $rules['status'] = ['required', Rule::in(Eksemplar::STATUS_MANUAL)];
        }

        $validated = $this->validate($rules, [
            'buku_id.required' => 'Buku wajib dipilih.',
            'buku_id.exists' => 'Buku tidak ditemukan.',
            'rak_id.required' => 'Rak wajib dipilih.',
            'rak_id.exists' => 'Rak tidak ditemukan.',
            'kode_eksemplar.required' => 'Kode eksemplar wajib diisi.',
            'kode_eksemplar.unique' => 'Kode eksemplar sudah digunakan.',
            'kode_eksemplar.max' => 'Kode eksemplar maksimal 50 karakter.',
            'status.required' => 'Status wajib dipilih.',
            'status.in' => 'Status tidak valid.',
        ]);

        if ($eksemplar) {
            $eksemplar->update($validated);
            $pesan = 'Eksemplar berhasil diperbarui.';
        } else {
            Eksemplar::create($validated);
            $pesan = 'Eksemplar berhasil ditambahkan.';
        }

        $this->closeModal();

        session()->flash('success', $pesan);
    }

    public function openStatusModal(int $id): void
    {
        $this->authorizeAdmin();

        $eksemplar = Eksemplar::findOrFail($id);

        if ($eksemplar->isSedangDipinjam()) {
            session()->flash('error', 'Status eksemplar yang sedang dipinjam hanya dapat diubah lewat transaksi.');

            return;
        }

        $this->resetValidation();
        $this->statusEksemplarId = $eksemplar->id;
        $this->statusBaru = $eksemplar->status;
        $this->showStatusModal = true;
    }

    public function saveStatus(): void
    {
        $this->authorizeAdmin();

        if ($this->statusEksemplarId === null) {
            throw new \LogicException('Eksemplar status target has not been selected.');
        }

        $eksemplar = Eksemplar::findOrFail($this->statusEksemplarId);

        if ($eksemplar->isSedangDipinjam()) {
            $this->closeStatusModal();
            session()->flash('error', 'Status eksemplar yang sedang dipinjam hanya dapat diubah lewat transaksi.');

            return;
        }

        $validated = $this->validate([
            'statusBaru' => ['required', Rule::in(Eksemplar::STATUS_MANUAL)],
        ], [
            'statusBaru.required' => 'Status wajib dipilih.',
            'statusBaru.in' => 'Status tidak valid.',
        ]);

        $eksemplar->update(['status' => $validated['statusBaru']]);

        $this->closeStatusModal();
        session()->flash('success', 'Status eksemplar berhasil diperbarui.');
    }

    public function closeStatusModal(): void
    {
        $this->showStatusModal = false;
        $this->statusEksemplarId = null;
        $this->statusBaru = Eksemplar::STATUS_TERSEDIA;
        $this->resetValidation();
    }

    public function delete(int $id): void
    {
        $this->authorizeAdmin();

        $eksemplar = Eksemplar::findOrFail($id);

        if ($eksemplar->isSedangDipinjam()) {
            session()->flash('error', 'Eksemplar yang sedang dipinjam tidak dapat dihapus.');

            return;
        }

        if ($eksemplar->hasLoanHistory()) {
            session()->flash('error', 'Eksemplar memiliki histori peminjaman dan tidak dapat dihapus. Ubah statusnya menjadi rusak atau hilang jika sudah tidak dipakai.');

            return;
        }

        $eksemplar->delete();

        session()->flash('success', 'Eksemplar berhasil dihapus.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
        $this->resetValidation();
    }

    private function sarankanKode(): string
    {
        $bukuId = (int) $this->buku_id;

        if ($bukuId === 0) {
            return '';
        }

        $urutan = Eksemplar::withTrashed()->where('buku_id', $bukuId)->count() + 1;

        do {
            $kode = sprintf('EKS-%04d-%03d', $bukuId, $urutan++);
        } while (Eksemplar::withTrashed()->where('kode_eksemplar', $kode)->exists());

        return $kode;
    }

    private function resetForm(): void
    {
        $this->eksemplarId = null;
        $this->buku_id = '';
        $this->rak_id = '';
        $this->kode_eksemplar = '';
        $this->kodeDisarankan = '';
        $this->status = Eksemplar::STATUS_TERSEDIA;
    }

    public function render()
    {
        $eksemplars = Eksemplar::query()
            ->with(['buku:id,judul,isbn,deleted_at', 'rak:id,kode_rak,nama_rak'])
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query->where('kode_eksemplar', 'like', '%' . $this->search . '%')
                        ->orWhereHas('buku', function ($query) {
                            $query->where('judul', 'like', '%' . $this->search . '%')
                                ->orWhere('isbn', 'like', '%' . $this->search . '%');
                        });
                });
            })
            ->when($this->statusFilter, fn ($query) => $query->where('status', $this->statusFilter))
            ->latest()
            ->paginate(10);

        return $this->view([
            'eksemplars' => $eksemplars,
        ]);
    }
};
?>

<div class="space-y-6">

    <x-page-header title="Eksemplar"
        description="Setiap eksemplar adalah satu unit fisik buku. Status dipinjam hanya berubah lewat transaksi."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Eksemplar']]">
        <x-slot:actions>
            <button wire:click="create"
                class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-blue-700">
                + Tambah Eksemplar
            </button>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">

        <div class="p-4 border-b border-gray-100 flex flex-col gap-3 lg:flex-row">
            <input type="text" wire:model.live.debounce.300ms="search" aria-label="Cari kode, judul, atau ISBN..." placeholder="Cari kode, judul, atau ISBN..."
                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none lg:w-80">

            <select wire:model.live="statusFilter" aria-label="Filter status eksemplar"
                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none lg:w-44">
                <option value="">Semua status</option>
                <option value="tersedia">Tersedia</option>
                <option value="dipinjam">Dipinjam</option>
                <option value="rusak">Rusak</option>
                <option value="hilang">Hilang</option>
            </select>
        </div>

        <div class="overflow-x-auto" wire:loading.class="opacity-60" wire:target="search,statusFilter">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">No.</th>
                        <th class="px-6 py-3 font-semibold">Kode</th>
                        <th class="px-6 py-3 font-semibold">Buku</th>
                        <th class="px-6 py-3 font-semibold">Rak</th>
                        <th class="px-6 py-3 font-semibold">Status</th>
                        <th class="px-6 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($eksemplars as $index => $eksemplar)
                        @php
                            $badge = match ($eksemplar->status) {
                                'tersedia' => 'bg-green-50 text-green-700',
                                'dipinjam' => 'bg-blue-50 text-blue-700',
                                'rusak' => 'bg-yellow-50 text-yellow-700',
                                default => 'bg-red-50 text-red-700',
                            };
                        @endphp
                        <tr wire:key="eksemplar-{{ $eksemplar->id }}">
                            <td class="px-6 py-4 text-gray-500">{{ $eksemplars->firstItem() + $index }}</td>
                            <td class="px-6 py-4 font-medium text-gray-800">{{ $eksemplar->kode_eksemplar }}</td>
                            <td class="px-6 py-4">
                                <p class="text-gray-800">{{ $eksemplar->buku?->judul ?? '-' }}</p>
                                <p class="text-xs text-gray-500">ISBN {{ $eksemplar->buku?->isbn ?? '-' }}</p>
                            </td>
                            <td class="px-6 py-4 text-gray-600">{{ $eksemplar->rak?->kode_rak }} - {{ $eksemplar->rak?->nama_rak }}</td>
                            <td class="px-6 py-4">
                                <span class="rounded-full px-2.5 py-1 text-xs font-medium capitalize {{ $badge }}">
                                    {{ $eksemplar->status }}
                                </span>
                                @if ($eksemplar->status === Eksemplar::STATUS_DIPINJAM)
                                    <span class="mt-1 block text-xs text-gray-400">Diatur lewat transaksi</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-center">
                                @if ($eksemplar->status === 'dipinjam')
                                    <span class="text-xs text-gray-400">Terkunci</span>
                                @else
                                    <x-action-menu>
                                        <button type="button" wire:click="openStatusModal({{ $eksemplar->id }})"
                                            class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                            Ubah status
                                        </button>

                                        <button type="button" wire:click="edit({{ $eksemplar->id }})"
                                            class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                            Edit
                                        </button>

                                        <button type="button" wire:click="delete({{ $eksemplar->id }})"
                                            wire:confirm="Yakin ingin menghapus eksemplar ini?"
                                            wire:loading.attr="disabled"
                                            class="block w-full rounded-md px-3 py-2 text-left text-sm text-red-600 transition hover:bg-red-50 disabled:opacity-50">
                                            Hapus
                                        </button>
                                    </x-action-menu>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center text-gray-500">
                                Tidak ada eksemplar ditemukan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-gray-100">
            {{ $eksemplars->links() }}
        </div>
    </div>

    @if ($showModal)
        <x-modal :title="$eksemplarId ? 'Edit Eksemplar' : 'Tambah Eksemplar'">
            <form wire:submit="save" class="space-y-4">

                <div>
                    <label for="form-buku" class="block text-sm font-medium text-gray-700 mb-1">Buku</label>
                    <livewire:searchable-combobox
                        wire:key="form-buku"
                        wire:model.live="buku_id"
                        source="buku"
                        placeholder="Cari judul, ISBN, atau pengarang..."
                        input-id="form-buku"
                        :disabled="$eksemplarId !== null"
                    />
                    @error('buku_id')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="form-rak" class="block text-sm font-medium text-gray-700 mb-1">Rak</label>
                    <livewire:searchable-combobox
                        wire:key="form-rak"
                        wire:model="rak_id"
                        source="rak"
                        placeholder="Cari kode, nama rak, atau lokasi..."
                        input-id="form-rak"
                    />
                    @error('rak_id')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kode Eksemplar</label>
                    <input type="text" wire:model="kode_eksemplar" value="{{ $kode_eksemplar }}" placeholder="Contoh: EKS-0001-001"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                    @error('kode_eksemplar')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                @if ($eksemplarId === null)
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                        <select wire:model="status"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            <option value="tersedia">Tersedia</option>
                            <option value="rusak">Rusak</option>
                            <option value="hilang">Hilang</option>
                        </select>
                        @error('status')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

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

    @if ($showStatusModal)
        <x-modal title="Ubah Status Eksemplar" closeAction="closeStatusModal">
            <form wire:submit="saveStatus" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <select wire:model="statusBaru"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        <option value="tersedia">Tersedia</option>
                        <option value="rusak">Rusak</option>
                        <option value="hilang">Hilang</option>
                    </select>
                    @error('statusBaru')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex justify-end gap-2 pt-3">
                    <button type="button" wire:click="closeStatusModal"
                        class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>

                    <button type="submit" wire:loading.attr="disabled"
                        class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="saveStatus">Simpan Status</span>
                        <span wire:loading wire:target="saveStatus">Menyimpan...</span>
                    </button>
                </div>
            </form>
        </x-modal>
    @endif

</div>
