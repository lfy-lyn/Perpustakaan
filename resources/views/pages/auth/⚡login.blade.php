<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts.app')] class extends Component {
    public string $nama_pengguna = '';
    public string $password = '';
    public bool $ingat_saya = false;

    public function login()
    {
        $this->validate([
            'nama_pengguna' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $key = Str::lower($this->nama_pengguna).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            $this->addError(
                'nama_pengguna',
                "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik."
            );

            return;
        }

        $user = User::where('nama_pengguna', $this->nama_pengguna)->first();

        if (!$user || !Hash::check($this->password, $user->password)) {
            RateLimiter::hit($key, 60);

            $this->addError(
                'nama_pengguna',
                'Nama pengguna atau password salah.'
            );

            return;
        }

        if (!$user->is_active) {
            $this->addError(
                'nama_pengguna',
                'Akun Anda sedang dinonaktifkan.'
            );

            return;
        }

        RateLimiter::clear($key);

        Auth::login($user, $this->ingat_saya);

        session()->regenerate();

        return $this->redirectRoute(
            $user->role === 'admin'
                ? 'admin.dashboard'
                : 'petugas.dashboard'
        );
    }
};
?>

<div class="min-h-screen flex items-center justify-center bg-gray-100 px-4">
    <div class="w-full max-w-md rounded-xl bg-white p-8 shadow">
        <div class="mb-8 text-center">
            <h1 class="text-2xl font-bold text-gray-800">
                Perpustakaan
            </h1>

            <p class="mt-2 text-sm text-gray-500">
                Silakan masuk ke akun Anda
            </p>
        </div>

        <form wire:submit="login" class="space-y-5">
            <div>
                <label for="nama_pengguna" class="mb-2 block text-sm font-medium">
                    Nama Pengguna
                </label>

                <input
                    id="nama_pengguna"
                    type="text"
                    wire:model="nama_pengguna"
                    autofocus
                    autocomplete="username"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                >

                @error('nama_pengguna')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="mb-2 block text-sm font-medium">
                    Password
                </label>

                <input
                    id="password"
                    type="password"
                    wire:model="password"
                    autocomplete="current-password"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                >

                @error('password')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <label class="flex items-center gap-2 text-sm text-gray-600">
                <input
                    type="checkbox"
                    wire:model="ingat_saya"
                    class="rounded border-gray-300"
                >

                Ingat saya
            </label>

            <button
                type="submit"
                wire:loading.attr="disabled"
                class="w-full rounded-lg bg-blue-600 px-4 py-3 font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
            >
                <span wire:loading.remove>Masuk</span>
                <span wire:loading>Memproses...</span>
            </button>
        </form>
    </div>
</div>