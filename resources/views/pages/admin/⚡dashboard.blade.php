<?php

use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts.app')] class extends Component {
};
?>

<div>
    <div>
        <div>
            <h1 class="text-2xl font-bold">Dashboard Admin</h1>
            <p class="mt-1 text-gray-600">
                Selamat datang, {{ auth()->user()->nama }}.
            </p>
        </div>
    </div>
</div>