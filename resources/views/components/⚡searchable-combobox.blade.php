<?php

use App\Models\Buku;
use App\Models\Kategori;
use App\Models\Penerbit;
use App\Models\Rak;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Modelable;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public string $source = '';

    #[Locked]
    public string $placeholder = '';

    #[Locked]
    public string $inputId = '';

    #[Locked]
    public bool $disabled = false;

    #[Modelable]
    public string $value = '';

    public string $search = '';

    public string $selectedLabel = '';

    public function mount(string $source, string $placeholder, string $inputId, bool $disabled = false): void
    {
        $this->source = $source;
        $this->placeholder = $placeholder;
        $this->inputId = $inputId;
        $this->disabled = $disabled;
    }

    public function booted(): void
    {
        if ($this->value === '' || $this->selectedLabel !== '') {
            return;
        }

        $option = $this->formatOption($this->optionQuery()->findOrFail($this->value));
        $this->selectedLabel = $option['label'];
        $this->search = $this->selectedLabel;
    }

    public function updatedSearch(): void
    {
        if ($this->search !== $this->selectedLabel) {
            $this->value = '';
            $this->selectedLabel = '';
        }
    }

    public function selectOption(string $id): void
    {
        $option = $this->formatOption($this->optionQuery()->findOrFail($id));

        $this->value = $id;
        $this->selectedLabel = $option['label'];
        $this->search = $this->selectedLabel;
    }

    public function clearSelection(): void
    {
        $this->value = '';
        $this->selectedLabel = '';
        $this->search = '';
    }

    /**
     * @return array<int, array{value: string, label: string, detail: ?string}>
     */
    private function options(): array
    {
        $query = $this->optionQuery();
        $search = trim($this->search);

        if ($search !== '' && $search !== $this->selectedLabel) {
            $this->applySearch($query, '%'.$search.'%');
        }

        return $query
            ->limit(12)
            ->get()
            ->map(fn (Model $record): array => $this->formatOption($record))
            ->all();
    }

    private function optionQuery(): Builder
    {
        return match ($this->source) {
            'buku' => Buku::query()
                ->select(['id', 'judul', 'isbn', 'pengarang'])
                ->orderBy('judul'),
            'kategori' => Kategori::query()
                ->select(['id', 'nama'])
                ->orderBy('nama'),
            'penerbit' => Penerbit::query()
                ->select(['id', 'nama', 'alamat'])
                ->orderBy('nama'),
            'rak' => Rak::query()
                ->select(['id', 'kode_rak', 'nama_rak', 'lokasi'])
                ->orderBy('kode_rak'),
            default => throw new \InvalidArgumentException('Sumber combobox tidak valid.'),
        };
    }

    private function applySearch(Builder $query, string $term): void
    {
        $query->where(function (Builder $query) use ($term): void {
            match ($this->source) {
                'buku' => $query
                    ->where('judul', 'like', $term)
                    ->orWhere('isbn', 'like', $term)
                    ->orWhere('pengarang', 'like', $term),
                'kategori', 'penerbit' => $query->where('nama', 'like', $term),
                'rak' => $query
                    ->where('kode_rak', 'like', $term)
                    ->orWhere('nama_rak', 'like', $term)
                    ->orWhere('lokasi', 'like', $term),
                default => throw new \InvalidArgumentException('Sumber combobox tidak valid.'),
            };
        });
    }

    /**
     * @return array{value: string, label: string, detail: ?string}
     */
    private function formatOption(Model $record): array
    {
        if ($record instanceof Buku) {
            $detail = implode(' | ', array_filter([
                $record->isbn ? 'ISBN '.$record->isbn : null,
                $record->pengarang,
            ]));

            return [
                'value' => (string) $record->id,
                'label' => $record->judul,
                'detail' => $detail !== '' ? $detail : null,
            ];
        }

        if ($record instanceof Kategori) {
            return [
                'value' => (string) $record->id,
                'label' => $record->nama,
                'detail' => null,
            ];
        }

        if ($record instanceof Penerbit) {
            return [
                'value' => (string) $record->id,
                'label' => $record->nama,
                'detail' => $record->alamat ?: null,
            ];
        }

        if ($record instanceof Rak) {
            return [
                'value' => (string) $record->id,
                'label' => $record->kode_rak.' - '.$record->nama_rak,
                'detail' => $record->lokasi ?: null,
            ];
        }

        throw new \InvalidArgumentException('Tipe data combobox tidak valid.');
    }

    public function render()
    {
        return $this->view([
            'options' => $this->options(),
        ]);
    }
};
?>

<div
    x-data="{
        open: false,
        dropdownStyle: 'top: 0px; left: 0px; width: 0px;',
        positionDropdown() {
            this.$nextTick(() => {
                const input = this.$refs.input.getBoundingClientRect()
                const gap = 8
                const desiredHeight = Math.min(240, window.innerHeight - gap * 2)
                const panel = this.$refs.input.closest('[data-combobox-panel]')
                const submitButton = panel?.querySelector('button[type=submit]')
                const actionRow = submitButton?.parentElement
                const panelTop = panel?.getBoundingClientRect().top ?? gap
                const bottomBoundary = Math.min(
                    window.innerHeight - gap,
                    actionRow ? actionRow.getBoundingClientRect().top - gap : window.innerHeight - gap,
                )
                const belowSpace = Math.max(0, bottomBoundary - input.bottom - gap)
                const aboveSpace = Math.max(0, input.top - panelTop - gap)
                const openAbove = belowSpace < desiredHeight / 2 && aboveSpace > belowSpace
                const dropdownHeight = Math.max(80, Math.min(desiredHeight, openAbove ? aboveSpace : belowSpace))
                const top = openAbove
                    ? Math.max(gap, input.top - dropdownHeight - gap)
                    : input.bottom + gap
                const left = Math.max(
                    gap,
                    Math.min(input.left, window.innerWidth - input.width - gap),
                )

                this.dropdownStyle = 'top: ' + top + 'px; left: ' + left + 'px; width: ' + input.width + 'px; max-height: ' + dropdownHeight + 'px;'
            })
        },
    }"
    @keydown.escape.window="open = false"
    @resize.window="open = false"
    class="w-full"
>
    <div class="relative">
        <input
            id="{{ $inputId }}"
            x-ref="input"
            type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="{{ $placeholder }}"
            autocomplete="off"
            @disabled($disabled)
            role="combobox"
            aria-autocomplete="list"
            aria-controls="{{ $inputId }}-options"
            :aria-expanded="open"
            @focus="open = true; positionDropdown()"
            @click.stop="open = true; positionDropdown()"
            @input="open = true; positionDropdown()"
            @keydown.arrow-down.prevent="open = true; positionDropdown(); $nextTick(() => $refs.options.querySelector('[role=option]')?.focus())"
            @keydown.escape.stop="open = false"
            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 pr-10 text-sm text-gray-800 placeholder-gray-400 shadow-xs transition duration-150 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
        >

        @if ($value !== '' && ! $disabled)
            <button
                type="button"
                wire:click="clearSelection"
                aria-label="Hapus pilihan"
                class="absolute inset-y-0 right-0 inline-flex items-center px-3 text-gray-400 transition hover:text-gray-700"
            >
                &times;
            </button>
        @endif
    </div>

    <template x-teleport="body">
        <div
            x-ref="options"
            x-cloak
            x-show="open"
            @click.outside="open = false"
            @click="open = false"
            :style="dropdownStyle"
            id="{{ $inputId }}-options"
            role="listbox"
            class="fixed z-[60] max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg"
        >
            <div wire:loading wire:target="search" class="px-3 py-2 text-sm text-gray-500">
                Mencari...
            </div>

            <div wire:loading.remove wire:target="search">
                @forelse ($options as $option)
                    <button
                        type="button"
                        wire:key="option-{{ $inputId }}-{{ $option['value'] }}"
                        wire:click="selectOption('{{ $option['value'] }}')"
                        role="option"
                        @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()"
                        @keydown.arrow-up.prevent="$el.previousElementSibling ? $el.previousElementSibling.focus() : $refs.input.focus()"
                        @keydown.escape.stop.prevent="$refs.input.focus(); open = false"
                        class="block w-full rounded-md px-3 py-2 text-left transition hover:bg-blue-50 focus:bg-blue-50 focus:outline-none"
                    >
                        <span class="block text-sm font-medium text-gray-800">{{ $option['label'] }}</span>

                        @if ($option['detail'])
                            <span class="mt-0.5 block text-xs text-gray-500">{{ $option['detail'] }}</span>
                        @endif
                    </button>
                @empty
                    <p class="px-3 py-2 text-sm text-gray-500">Tidak ada hasil yang cocok.</p>
                @endforelse
            </div>
        </div>
    </template>
</div>