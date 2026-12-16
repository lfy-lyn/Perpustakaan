<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Kelola Pengguna')] class extends Component {
    use WithPagination;

    public string $search = '';

    public bool $showFormModal = false;

    public bool $showPasswordModal = false;

    #[Locked]
    public ?int $userId = null;

    public string $nama = '';

    public string $nama_pengguna = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorizeAdmin();

        $this->resetForm();
        $this->showFormModal = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeAdmin();

        $petugas = $this->findPetugas($id);

        $this->resetForm();
        $this->userId = $petugas->id;
        $this->nama = $petugas->nama;
        $this->nama_pengguna = $petugas->nama_pengguna;
        $this->showFormModal = true;
    }

    public function save(): void
    {
        $this->authorizeAdmin();

        $petugas = $this->userId ? $this->findPetugas($this->userId) : null;

        $rules = [
            'nama' => ['required', 'string', 'max:255'],
            'nama_pengguna' => [
                'required',
                'string',
                'max:255',
                'alpha_dash:ascii',
                Rule::unique('users', 'nama_pengguna')->ignore($petugas?->id),
            ],
        ];

        if (! $petugas) {
            $rules['password'] = ['required', 'string', 'confirmed', Password::default()];
        }

        $validated = $this->validate($rules, $this->pesan());

        if ($petugas) {
            $petugas->update([
                'nama' => $validated['nama'],
                'nama_pengguna' => $validated['nama_pengguna'],
            ]);

            $pesan = 'Akun petugas berhasil diperbarui.';
        } else {
            $baru = new User([
                'nama' => $validated['nama'],
                'nama_pengguna' => $validated['nama_pengguna'],
                'password' => $validated['password'],
                'is_active' => true,
            ]);
            $baru->role = User::ROLE_PETUGAS;
            $baru->save();

            $pesan = 'Akun petugas berhasil ditambahkan.';
        }

        $this->closeModal();

        session()->flash('success', $pesan);
    }

    public function editPassword(int $id): void
    {
        $this->authorizeAdmin();

        $petugas = $this->findPetugas($id);

        $this->resetForm();
        $this->userId = $petugas->id;
        $this->nama = $petugas->nama;
        $this->showPasswordModal = true;
    }

    public function savePassword(): void
    {
        $this->authorizeAdmin();

        $petugas = $this->findPetugas((int) $this->userId);

        $validated = $this->validate([
            'password' => ['required', 'string', 'confirmed', Password::default()],
        ], $this->pesan());

        $petugas->update(['password' => $validated['password']]);

        $this->closeModal();

        session()->flash('success', 'Password petugas berhasil diubah.');
    }

    public function toggleActive(int $id): void
    {
        $this->authorizeAdmin();

        if ($id === auth()->id()) {
            session()->flash('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');

            return;
        }

        $petugas = $this->findPetugas($id);
        $petugas->is_active = ! $petugas->is_active;
        $petugas->save();

        if (! $petugas->is_active) {
            $this->endSessions($petugas);
        }

        session()->flash('success', $petugas->is_active ? 'Akun petugas berhasil diaktifkan.' : 'Akun petugas berhasil dinonaktifkan.');
    }

    public function closeModal(): void
    {
        $this->showFormModal = false;
        $this->showPasswordModal = false;
        $this->resetForm();
        $this->resetValidation();
    }

    /**
     * Hanya Admin aktif yang boleh menjalankan action pada halaman ini.
     * Dicek ulang di setiap action karena request Livewire dapat dimanipulasi.
     */
    private function authorizeAdmin(): void
    {
        $user = auth()->user();

        abort_unless($user && $user->isAdmin() && $user->is_active, 403);
    }

    /**
     * Pencarian selalu dibatasi pada role petugas, sehingga ID akun Admin
     * yang dikirim dari frontend tidak akan pernah ditemukan.
     */
    private function findPetugas(int $id): User
    {
        return User::query()
            ->where('role', User::ROLE_PETUGAS)
            ->findOrFail($id);
    }

    private function endSessions(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }

    private function resetForm(): void
    {
        $this->userId = null;
        $this->nama = '';
        $this->nama_pengguna = '';
        $this->password = '';
        $this->password_confirmation = '';
    }

    /**
     * @return array<string, string>
     */
    private function pesan(): array
    {
        return [
            'nama.required' => 'Nama wajib diisi.',
            'nama.max' => 'Nama maksimal 255 karakter.',
            'nama_pengguna.required' => 'Username wajib diisi.',
            'nama_pengguna.unique' => 'Username sudah digunakan.',
            'nama_pengguna.alpha_dash' => 'Username hanya boleh berisi huruf, angka, strip, dan garis bawah.',
            'nama_pengguna.max' => 'Username maksimal 255 karakter.',
            'password.required' => 'Password wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ];
    }

    public function render()
    {
        $petugas = User::query()
            ->where('role', User::ROLE_PETUGAS)
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query->where('nama', 'like', '%'.$this->search.'%')
                        ->orWhere('nama_pengguna', 'like', '%'.$this->search.'%');
                });
            })
            ->latest()
            ->paginate(10);

        return $this->view([
            'petugas' => $petugas,
        ]);
    }
};
?>

<div class="space-y-6">

    <x-page-header title="Kelola Pengguna"
        description="Kelola akun Petugas perpustakaan. Akun yang tidak lagi digunakan sebaiknya dinonaktifkan, bukan dihapus."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Pengguna']]">
        <x-slot:actions>
            <button wire:click="create"
                class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-blue-700">
                + Tambah Petugas
            </button>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">

        <div class="p-4 border-b border-gray-100">
            <input type="text" wire:model.live.debounce.300ms="search" aria-label="Cari nama atau username..." placeholder="Cari nama atau username..."
                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none sm:w-80">
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-gray-600">
                    <tr>
                        <th class="px-6 py-3 font-semibold">No.</th>
                        <th class="px-6 py-3 font-semibold">Nama</th>
                        <th class="px-6 py-3 font-semibold">Username</th>
                        <th class="px-6 py-3 font-semibold">Status</th>
                        <th class="px-6 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($petugas as $index => $item)
                        <tr wire:key="petugas-{{ $item->id }}">
                            <td class="px-6 py-4 text-gray-500">
                                {{ $petugas->firstItem() + $index }}
                            </td>

                            <td class="px-6 py-4 font-medium text-gray-800">
                                {{ $item->nama }}
                            </td>

                            <td class="px-6 py-4 text-gray-600">
                                {{ $item->nama_pengguna }}
                            </td>

                            <td class="px-6 py-4">
                                @if ($item->is_active)
                                    <span class="rounded-full bg-green-50 px-2.5 py-1 text-xs font-medium text-green-700">Aktif</span>
                                @else
                                    <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600">Nonaktif</span>
                                @endif
                            </td>

                            <td class="px-6 py-4 text-center">
                                <x-action-menu>
                                    <button type="button" wire:click="edit({{ $item->id }})"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                        Edit
                                    </button>

                                    <button type="button" wire:click="editPassword({{ $item->id }})"
                                        class="block w-full rounded-md px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-50">
                                        Ubah Password
                                    </button>

                                    <button type="button" wire:click="toggleActive({{ $item->id }})"
                                        wire:confirm="{{ $item->is_active ? 'Nonaktifkan akun ini? Petugas tidak akan bisa login lagi.' : 'Aktifkan kembali akun ini?' }}"
                                        @class([
                                            'block w-full rounded-md px-3 py-2 text-left text-sm transition',
                                            'text-red-600 hover:bg-red-50' => $item->is_active,
                                            'text-green-700 hover:bg-green-50' => ! $item->is_active,
                                        ])>
                                        {{ $item->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-gray-500">
                                Tidak ada akun petugas ditemukan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-gray-100">
            {{ $petugas->links() }}
        </div>
    </div>

    {{-- Modal Tambah / Edit --}}
    @if ($showFormModal)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4 sm:items-center" wire:click.self="closeModal"
            role="dialog" aria-modal="true"
            x-data x-on:keydown.escape.window="$wire.closeModal()">
            <div class="my-auto w-full max-w-md rounded-xl bg-white p-6 shadow-xl" aria-labelledby="modal-pengguna-title">

                <div class="flex justify-between items-center mb-5">
                    <h2 id="modal-pengguna-title" class="text-lg font-bold text-gray-800">
                        {{ $userId ? 'Edit Petugas' : 'Tambah Petugas' }}
                    </h2>

                    <button type="button" wire:click="closeModal" aria-label="Tutup"
                        class="text-gray-400 hover:text-gray-700 text-xl">
                        &times;
                    </button>
                </div>

                <form wire:submit="save" class="space-y-4">

                    <div>
                        <label for="form-nama" class="block text-sm font-medium text-gray-700 mb-1">Nama</label>
                        <input id="form-nama" type="text" wire:model="nama" autocomplete="off"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('nama')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="form-username" class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                        <input id="form-username" type="text" wire:model="nama_pengguna" autocomplete="off"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('nama_pengguna')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    @unless ($userId)
                        <div>
                            <label for="form-password" class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                            <input id="form-password" type="password" wire:model="password" autocomplete="new-password"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            @error('password')
                                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="form-password-confirmation" class="block text-sm font-medium text-gray-700 mb-1">Konfirmasi Password</label>
                            <input id="form-password-confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        </div>
                    @endunless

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

    {{-- Modal Ubah Password --}}
    @if ($showPasswordModal)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4 sm:items-center" wire:click.self="closeModal"
            role="dialog" aria-modal="true"
            x-data x-on:keydown.escape.window="$wire.closeModal()">
            <div class="my-auto w-full max-w-md rounded-xl bg-white p-6 shadow-xl" aria-labelledby="modal-password-title">

                <div class="flex justify-between items-center mb-5">
                    <h2 id="modal-password-title" class="text-lg font-bold text-gray-800">Ubah Password</h2>

                    <button type="button" wire:click="closeModal" aria-label="Tutup"
                        class="text-gray-400 hover:text-gray-700 text-xl">
                        &times;
                    </button>
                </div>

                <p class="text-sm text-gray-500 mb-4">
                    Akun: <span class="font-medium text-gray-800">{{ $nama }}</span>
                </p>

                <form wire:submit="savePassword" class="space-y-4">

                    <div>
                        <label for="form-password-baru" class="block text-sm font-medium text-gray-700 mb-1">Password Baru</label>
                        <input id="form-password-baru" type="password" wire:model="password" autocomplete="new-password"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        @error('password')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="form-konfirmasi-baru" class="block text-sm font-medium text-gray-700 mb-1">Konfirmasi Password Baru</label>
                        <input id="form-konfirmasi-baru" type="password" wire:model="password_confirmation" autocomplete="new-password"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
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
