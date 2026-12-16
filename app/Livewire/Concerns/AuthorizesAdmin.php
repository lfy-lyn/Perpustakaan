<?php

namespace App\Livewire\Concerns;

trait AuthorizesAdmin
{
    /**
     * Hanya Admin aktif yang boleh menjalankan action master data.
     * Dicek di setiap action karena request Livewire dapat dimanipulasi.
     */
    protected function authorizeAdmin(): void
    {
        $user = auth()->user();

        abort_unless($user && $user->isAdmin() && $user->is_active, 403);
    }
}
