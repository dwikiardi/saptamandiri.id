{{--
    Dashboard Gudang Buffer Stock — lima blok sheet Excel klien, urut kiri→kanan:
    1. Total aset seluruh buffer
    2. Pilih barang singkat       3. Stock menipis perlu order
    4. Barang paling banyak masuk periode Jan–Des

    Warnanya mengikuti badge Filament (warning/danger) supaya kuning & merah di
    sini berarti sama dengan kuning & merah di daftar Stok Buffer — bukan palet
    kedua yang harus dipelajari ulang.
--}}
<x-filament-widgets::widget>
    @php($r = $this->ringkasan())

    {{-- 1: kartu angka total. Kartu per brand dihapus atas permintaan klien
         (angkanya dirasa menyesatkan), jadi kartu ini berdiri sendiri selebar
         halaman. Kartu pakai komponen Filament (fi-section) supaya warna
         gelap/terangnya ikut panel lain di Dasbor, bukan palet kedua. --}}
    <div>
        <x-filament::section>
            <x-slot name="heading">Dashboard total Seluruh aset stock gudang Buffer Stock</x-slot>
            <x-slot name="afterHeader">
                <select wire:model.live="brand" class="fi-select-input w-auto">
                    <option value="">All</option>
                    @foreach ($this->brandTersedia() as $b)
                        <option value="{{ $b }}">{{ $b }}</option>
                    @endforeach
                </select>
            </x-slot>

            <dl class="divide-y divide-gray-100 text-sm dark:divide-white/10">
                @foreach ([
                    ['total stock pcs', number_format($r['total']['pcs']).' pcs'],
                    ['harga beli ke pabrik ($)', $this->labelUsd($r['total']['beli_usd'])],
                    ['harga pricelist', $this->labelRupiah($r['total']['pricelist'])],
                    ['harga setor SMI', $this->labelRupiah($r['total']['setor'])],
                    ['harga pokok', $this->labelRupiah($r['total']['pokok'])],
                    ['potensi profit SMI', $this->labelRupiah($r['total']['profit'])],
                ] as [$label, $nilai])
                    <div class="flex items-center justify-between gap-4 py-2">
                        <dt class="text-gray-600 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="font-semibold text-gray-950 tabular-nums dark:text-white">{{ $nilai }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>

    </div>

    {{-- 3 + 4: pilih barang singkat, lalu yang perlu diorder. --}}
    <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-3">
        <x-filament::section>
            <x-slot name="heading">Dashboard dalam bentuk pilihan singkat</x-slot>
            {!! $this->form->toEmbeddedHtml() !!}

            <div class="mt-3 flex items-center justify-between gap-4 border-t border-gray-100 pt-3 dark:border-white/10">
                <span class="text-gray-600 dark:text-gray-400">Stock tersedia</span>
                <span @class([
                    'font-semibold tabular-nums',
                    'text-danger-600 dark:text-danger-400' => $r['stokTersedia'] <= 0,
                    'text-gray-950 dark:text-white' => $r['stokTersedia'] > 0,
                ])>{{ number_format($r['stokTersedia']) }} pcs</span>
            </div>
        </x-filament::section>

        <x-filament::section class="lg:col-span-2">
            <x-slot name="heading">Dashboard Stock Menipis Perlu Order Kembali ke pabrik</x-slot>
            <div class="mt-3" style="max-height: 24rem; overflow-y: auto; overflow-x: auto;">
                <table class="w-full text-sm">
                    <thead style="position: sticky; top: 0; z-index: 1;">
                        <tr class="border-b border-gray-200 bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500 dark:border-white/10 dark:bg-gray-800 dark:text-gray-400">
                            <th class="py-2 pr-3 font-medium">Nama Barang</th>
                            <th class="py-2 pr-3 font-medium">RT/LT/Univ</th>
                            <th class="py-2 pr-3 font-medium">Size/All Size</th>
                            <th class="py-2 pr-3 text-right font-medium">Stock Saat Ini</th>
                            <th class="py-2 font-medium">Status Stock</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                        @forelse ($r['menipis'] as $varian)
                            @php($status = $this->labelStatus((int) $varian->stok, (int) $varian->stock_tipis, (int) $varian->stock_warning))
                            <tr>
                                <td class="py-2 pr-3 text-gray-950 dark:text-white">{{ $varian->barang?->nama ?? '—' }}</td>
                                <td class="py-2 pr-3 text-gray-600 dark:text-gray-400">{{ $varian->tipe_excel ?: '—' }}</td>
                                <td class="py-2 pr-3 text-gray-600 dark:text-gray-400">{{ $varian->size ?: '—' }}</td>
                                <td class="py-2 pr-3 text-right tabular-nums text-gray-950 dark:text-white">{{ number_format((int) $varian->stok) }}</td>
                                <td class="py-2">
                                    <x-filament::badge :color="$status === 'Menipis' ? 'danger' : 'warning'">
                                        {{ $status }}
                                    </x-filament::badge>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-gray-500 dark:text-gray-400">
                                    Tidak ada varian yang menyentuh ambang stock warning. Semua masih aman.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-3 dark:border-white/10">
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    Menampilkan {{ $r['menipis']->firstItem() ?? 0 }}–{{ $r['menipis']->lastItem() ?? 0 }} dari {{ $r['menipis']->total() }} varian
                </span>
                <div class="flex items-center gap-2">
                    @if ($r['menipis']->currentPage() > 1)
                        <x-filament::button size="xs" color="gray" wire:click="previousPage('menipis')">
                            Sebelumnya
                        </x-filament::button>
                    @endif
                    <span class="text-xs tabular-nums text-gray-500 dark:text-gray-400">
                        {{ $r['menipis']->currentPage() }} / {{ $r['menipis']->lastPage() }}
                    </span>
                    @if ($r['menipis']->hasMorePages())
                        <x-filament::button size="xs" color="gray" wire:click="nextPage('menipis')">
                            Selanjutnya
                        </x-filament::button>
                    @endif
                </div>
            </div>
        </x-filament::section>
    </div>

    {{-- 5: barang paling banyak masuk tahun terpilih. --}}
    <x-filament::section class="mt-6">
        <x-slot name="heading">Daftar List Product Masuk Terbanyak Ke gudang Buffer Stock periode Jan–Des</x-slot>
        <x-slot name="afterHeader">
            <select wire:model.live="tahun" class="fi-select-input w-auto">
                @foreach ($this->pilihanTahun() as $thn)
                    <option value="{{ $thn }}">{{ $thn }}</option>
                @endforeach
            </select>
        </x-slot>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-500 dark:border-white/10 dark:text-gray-400">
                        <th class="py-2 pr-3 font-medium">Nama Barang</th>
                        <th class="py-2 text-right font-medium">Quantity yg Masuk</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                    @forelse ($r['masukTerbanyak'] as $baris)
                        <tr>
                            <td class="py-2 pr-3 text-gray-950 dark:text-white">
                                {{ trim(($baris->barang?->keterangan ?: $baris->barang?->nama) ?? '—') }}
                            </td>
                            <td class="py-2 text-right font-semibold tabular-nums text-gray-950 dark:text-white">
                                {{ number_format((int) $baris->masuk) }} pcs
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2" class="py-6 text-center text-gray-500 dark:text-gray-400">
                                Belum ada barang masuk tercatat pada tahun {{ $this->tahun }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
