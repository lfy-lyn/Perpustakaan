<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    public function logout()
    {
        Auth::logout();

        session()->invalidate();
        session()->regenerateToken();

        return $this->redirectRoute('login');
    }
};
?>

<button
    type="button"
    wire:click="logout"
    wire:loading.attr="disabled"
    class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50"
>
    <span wire:loading.remove>Keluar</span>
    <span wire:loading>Memproses...</span>
</button>