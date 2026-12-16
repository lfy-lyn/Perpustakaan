@props(['title', 'maxWidth' => 'max-w-md', 'closeAction' => 'closeModal'])

<div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4 sm:items-center"
    role="dialog" aria-modal="true" aria-labelledby="modal-title"
    wire:click.self="{{ $closeAction }}" x-data x-on:keydown.escape.window="$wire.{{ $closeAction }}()">
    <div data-combobox-panel class="my-auto w-full {{ $maxWidth }} rounded-xl bg-white p-6 shadow-xl">
        <div class="mb-5 flex items-center justify-between">
            <h2 id="modal-title" class="text-lg font-bold text-gray-800">{{ $title }}</h2>

            <button type="button" wire:click="{{ $closeAction }}" class="text-xl text-gray-400 hover:text-gray-700"
                aria-label="Tutup">
                &times;
            </button>
        </div>

        {{ $slot }}
    </div>
</div>
