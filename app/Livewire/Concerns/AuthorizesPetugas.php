<?php

namespace App\Livewire\Concerns;

trait AuthorizesPetugas
{
    /**
     * Hanya Petugas (Pengurus) aktif yang boleh menjalankan action operasional.
     * Dicek di setiap action karena request Livewire dapat dimanipulasi.
     */
    protected function authorizePetugas(): void
    {
        $user = auth()->user();

        abort_unless($user && $user->isPetugas() && $user->is_active, 403);
    }
}
