<x-filament-panels::page>
    <div class="space-y-6">
        {{ $this->form }}

        <div class="flex gap-4">
            <x-filament::button
                wire:click="simpan"
                color="success"
                icon="heroicon-o-shopping-cart"
            >
                Catat Penjualan
            </x-filament::button>
        </div>

        @if (session('penjualan_tersimpan'))
            <x-filament::alert
                type="success"
                class="mt-4"
            >
                {{ session('penjualan_tersimpan') }}
            </x-filament::alert>
        @endif
    </div>
</x-filament-panels::page>
