<x-filament-panels::page>
    @php
        $r = $this->ringkasan();
        $perBulan = $this->perBulan();
        $perMinggu = $this->perMinggu();
        $minggu = $this->remainderMingguan();
        $daftar = $this->daftarPenjualan();
        $format = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600 dark:text-gray-300">Ringkasan penjualan Anda untuk tahun {{ $tahun }}.</p>
        <div class="flex items-center gap-2">
            <select wire:model.live="tahun" aria-label="Tahun laporan" class="rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-gray-900">
                @foreach ($this->pilihanTahun() as $pilihanTahun)
                    <option value="{{ $pilihanTahun }}">{{ $pilihanTahun }}</option>
                @endforeach
            </select>
            <x-filament::button wire:click="unduh" icon="heroicon-o-arrow-down-tray" size="sm">
                Unduh Excel
            </x-filament::button>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Penjualan Tahun Ini</div>
            <div class="mt-1 text-2xl font-bold text-gray-950 dark:text-white">{{ $r['terjual_tahun_pcs'] }} pcs</div>
            <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $format($r['terjual_tahun_nilai']) }}</div>
        </div>
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 shadow-sm dark:border-amber-900/40 dark:bg-amber-950/30">
            <div class="text-xs font-medium uppercase tracking-wide text-amber-700 dark:text-amber-400">Belum Transfer</div>
            <div class="mt-1 text-2xl font-bold text-amber-800 dark:text-amber-300">{{ $r['piutang_pcs'] }} pcs</div>
            <div class="mt-1 text-xs text-amber-700/80 dark:text-amber-400">{{ $format($r['piutang_nilai']) }}</div>
        </div>
        <div class="rounded-lg border border-green-200 bg-green-50 p-4 shadow-sm dark:border-green-900/40 dark:bg-green-950/30">
            <div class="text-xs font-medium uppercase tracking-wide text-green-700 dark:text-green-400">Profit SMI Tahun Ini</div>
            <div class="mt-1 text-2xl font-bold text-green-800 dark:text-green-300">{{ $format($r['terjual_tahun_profit']) }}</div>
        </div>
    </div>

    {{-- Remainder transfer per minggu --}}
    <h2 class="mt-6 text-lg font-semibold text-gray-950 dark:text-white">Remainder Transfer per Minggu</h2>
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
        Bulan berjalan. Unit yang tanggal transfer-nya masih kosong = belum transfer ke SMI.
    </p>
    <div class="mt-3 overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr>
                    <th class="px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Minggu</th>
                    <th class="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Terjual (pcs)</th>
                    <th class="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Nilai</th>
                    <th class="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Belum Transfer (pcs)</th>
                    <th class="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Belum Transfer (Rp)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($minggu as $m)
                    <tr>
                        <td class="whitespace-nowrap px-3 py-2 text-gray-800 dark:text-gray-200">{{ $m['label'] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-800 dark:text-gray-200">{{ $m['pcs'] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-800 dark:text-gray-200">{{ $format($m['nilai']) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums {{ $m['belum_pcs'] > 0 ? 'font-semibold text-red-600 dark:text-red-400' : 'text-gray-800 dark:text-gray-200' }}">{{ $m['belum_pcs'] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums {{ $m['belum_nilai'] > 0 ? 'font-semibold text-red-600 dark:text-red-400' : 'text-gray-800 dark:text-gray-200' }}">{{ $format($m['belum_nilai']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Belum ada penjualan bulan ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="mt-6 text-lg font-semibold text-gray-950 dark:text-white">Penjualan per Minggu</h2>
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
        Minggu berjalan Senin–Minggu, hanya minggu yang ada penjualannya.
    </p>
    <div class="mt-3 overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr>
                    <th class="px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Minggu</th>
                    <th class="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Unit</th>
                    <th class="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Nilai Penjualan</th>
                    <th class="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Profit SMI</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($perMinggu as $mg)
                    <tr>
                        <td class="px-3 py-2 text-gray-800 dark:text-gray-200">{{ $mg['label'] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-800 dark:text-gray-200">{{ $mg['pcs'] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-800 dark:text-gray-200">{{ $format($mg['nilai']) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-800 dark:text-gray-200">{{ $format($mg['profit']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Belum ada penjualan tahun ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="mt-6 text-lg font-semibold text-gray-950 dark:text-white">Penjualan per Bulan</h2>
    <div class="mt-3 overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr>
                    <th class="px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Bulan</th>
                    <th class="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Unit</th>
                    <th class="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Nilai Penjualan</th>
                    <th class="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Profit SMI</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($perBulan as $bulan)
                    <tr>
                        <td class="px-3 py-2 text-gray-800 dark:text-gray-200">{{ $bulan['bulan'] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-800 dark:text-gray-200">{{ $bulan['pcs'] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-800 dark:text-gray-200">{{ $format($bulan['nilai']) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-gray-800 dark:text-gray-200">{{ $format($bulan['profit']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="bg-gray-50 font-semibold dark:bg-white/5">
                <tr>
                    <td class="px-3 py-2 text-gray-900 dark:text-white">TOTAL</td>
                    <td class="px-3 py-2 text-right text-gray-900 dark:text-white">{{ $r['terjual_tahun_pcs'] }}</td>
                    <td class="px-3 py-2 text-right text-gray-900 dark:text-white">{{ $format($r['terjual_tahun_nilai']) }}</td>
                    <td class="px-3 py-2 text-right text-gray-900 dark:text-white">{{ $format($r['terjual_tahun_profit']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    <h2 class="mt-6 text-lg font-semibold text-gray-950 dark:text-white">Daftar Penjualan Saya</h2>
    <div class="mt-3 overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr>
                    <th class="whitespace-nowrap px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Kode GB</th>
                    <th class="whitespace-nowrap px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Barang</th>
                    <th class="whitespace-nowrap px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Size</th>
                    <th class="whitespace-nowrap px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Tgl Terjual</th>
                    <th class="whitespace-nowrap px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Jalur</th>
                    <th class="whitespace-nowrap px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Pelanggan</th>
                    <th class="whitespace-nowrap px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Price List</th>
                    <th class="whitespace-nowrap px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Status Bayar</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($daftar as $unit)
                    <tr>
                        <td class="whitespace-nowrap px-3 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $unit['kode_gb'] }}</td>
                        <td class="px-3 py-2 text-gray-800 dark:text-gray-200">{{ $unit['nama_barang'] }}</td>
                        <td class="whitespace-nowrap px-3 py-2 text-gray-800 dark:text-gray-200">{{ $unit['size'] }}</td>
                        <td class="whitespace-nowrap px-3 py-2 text-gray-800 dark:text-gray-200">{{ $unit['tgl_terjual'] }}</td>
                        <td class="whitespace-nowrap px-3 py-2 text-gray-800 dark:text-gray-200">{{ $unit['via'] }}</td>
                        <td class="px-3 py-2 text-gray-800 dark:text-gray-200">{{ $unit['customer'] }}</td>
                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-gray-800 dark:text-gray-200">{{ $format($unit['price_list']) }}</td>
                        <td class="whitespace-nowrap px-3 py-2 text-gray-800 dark:text-gray-200">{{ $unit['status_bayar'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Belum ada penjualan atas nama Anda.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
