    @php
        $stok = $this->stokPerArea();
        $detail = $this->detailStok();
        $tagihan = $this->tagihanBerjalan();
        $jual = $this->penjualanNasional();
        $terlaris = $this->produkTerlaris();
        $rp = fn ($n) => \App\Filament\Widgets\DashboardGudangSiapEdar::rupiah($n);
    @endphp

    <div class="grid gap-4" style="grid-column: 1 / -1;">

        {{-- 1. STOCK TERSEDIA --}}
        <x-filament::section heading="Stock Gudang Siap Edar yang tersedia saat ini">
            <div class="space-y-4">
                <div>
                    <table class="w-full text-sm">
                        <thead class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <tr>
                                <th class="py-1 text-left font-semibold">Area Gudang</th>
                                <th class="py-1 text-right font-semibold">Jumlah Pcs</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @forelse ($stok['baris'] as $s)
                                <tr>
                                    <td class="py-1.5 capitalize text-gray-700 dark:text-gray-200">{{ $s->area }}</td>
                                    <td class="py-1.5 text-right tabular-nums">{{ $s->pcs }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="2" class="py-4 text-center text-gray-400">Belum ada stok siap edar.</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot class="border-t border-gray-200 font-semibold dark:border-white/10">
                            <tr>
                                <td class="py-1.5">Total Nasional</td>
                                <td class="py-1.5 text-right tabular-nums">{{ $stok['total'] }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="space-y-3 border-t border-gray-100 pt-4 dark:border-white/10">
                    <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Detail harga &amp; stok</p>

                    <div class="grid gap-3 sm:grid-cols-3">
                        <select wire:model.live="barangId" class="w-full rounded-lg border-gray-300 bg-white py-1.5 text-sm dark:border-white/10 dark:bg-gray-900 dark:text-white">
                            <option value="">Pilih barang</option>
                            @foreach ($this->daftarBarang() as $id => $nama)
                                <option value="{{ $id }}">{{ $nama }}</option>
                            @endforeach
                        </select>
                        <select wire:model.live="tipe" class="w-full rounded-lg border-gray-300 bg-white py-1.5 text-sm dark:border-white/10 dark:bg-gray-900 dark:text-white">
                            <option value="">RT/LT/Univ</option>
                            @foreach ($this->daftarTipe() as $t)
                                <option value="{{ $t }}">{{ $t }}</option>
                            @endforeach
                        </select>
                        <select wire:model.live="size" class="w-full rounded-lg border-gray-300 bg-white py-1.5 text-sm dark:border-white/10 dark:bg-gray-900 dark:text-white">
                            <option value="">Size</option>
                            @foreach ($this->daftarSize() as $sz)
                                <option value="{{ $sz }}">{{ $sz }}</option>
                            @endforeach
                        </select>
                    </div>

                    @if ($detail)
                        <dl class="mt-1 grid gap-x-8 text-sm sm:grid-cols-2">
                            @foreach ([
                                'Harga beli ke pabrik ($)' => number_format($detail['harga_beli_usd'], 2, ',', '.'),
                                'Harga pricelist' => $rp($detail['price_list']),
                                'Harga setor SMI' => $rp($detail['setor_smi']),
                                'Harga pokok' => $rp($detail['harga_pokok']),
                                'Potensi profit SMI' => $rp($detail['profit_smi']),
                            ] as $label => $nilai)
                                <div class="flex justify-between gap-3 border-b border-gray-100 py-1.5 dark:border-white/5">
                                    <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                    <dd class="tabular-nums font-medium text-gray-900 dark:text-white">{{ $nilai }}</dd>
                                </div>
                            @endforeach
                            <div class="flex justify-between gap-3 border-b border-gray-100 py-1.5 dark:border-white/5">
                                <dt class="text-gray-500 dark:text-gray-400">Stock tersedia</dt>
                                <dd class="tabular-nums font-semibold text-primary-600 dark:text-primary-400">{{ $detail['total'] }} pcs</dd>
                            </div>
                        </dl>

                        @if ($detail['per_area']->isNotEmpty())
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ $detail['per_area']->map(fn ($a) => ucfirst($a->area).': '.$a->pcs)->implode(' · ') }}
                            </p>
                        @endif
                    @else
                        <p class="mt-2 text-xs text-gray-400">Pilih barang, RT/LT/Univ, dan size untuk melihat harga &amp; stok.</p>
                    @endif
                </div>
            </div>
        </x-filament::section>

        {{-- 2. TAGIHAN BERJALAN --}}
        <x-filament::section heading="Tagihan Berjalan yang belum Terbayar per Marketing">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        <tr>
                            <th class="py-1 text-left font-semibold">Marketing</th>
                            <th class="py-1 text-right font-semibold">Regular</th>
                            <th class="py-1 text-right font-semibold">Rumah Sakit</th>
                            <th class="py-1 text-right font-semibold">Donasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @forelse ($tagihan['baris'] as $t)
                            <tr>
                                <td class="py-1.5 capitalize text-gray-700 dark:text-gray-200">{{ $t['marketing'] }}</td>
                                @foreach (['reg', 'rs', 'donasi'] as $jenis)
                                    <td class="py-1.5 text-right tabular-nums">
                                        @if ($t['pcs_'.$jenis] > 0)
                                            <span class="font-medium text-gray-900 dark:text-white">{{ $t['pcs_'.$jenis] }} pcs</span>
                                            <span class="block text-xs text-gray-500">{{ $rp($t['nilai_'.$jenis]) }}</span>
                                        @else
                                            <span class="text-gray-300 dark:text-gray-600">&mdash;</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-4 text-center text-gray-400">Tidak ada tagihan berjalan.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="border-t border-gray-200 text-sm dark:border-white/10">
                        <tr class="font-semibold">
                            <td class="py-1.5">Sub total Tagihan</td>
                            @foreach (['reg', 'rs', 'donasi'] as $jenis)
                                <td class="py-1.5 text-right tabular-nums">
                                    {{ $tagihan['subtotal']['pcs_'.$jenis] }} pcs
                                    <span class="block text-xs font-normal text-gray-500">{{ $rp($tagihan['subtotal']['nilai_'.$jenis]) }}</span>
                                </td>
                            @endforeach
                        </tr>
                        <tr>
                            <td class="py-1.5 text-gray-500 dark:text-gray-400">Total Tagihan</td>
                            <td colspan="3" class="py-1.5 text-right tabular-nums text-base font-semibold text-primary-600 dark:text-primary-400">
                                {{ $rp($tagihan['subtotal']['nilai_reg'] + $tagihan['subtotal']['nilai_rs'] + $tagihan['subtotal']['nilai_donasi']) }}
                            </td>
                        </tr>
                        <tr>
                            <td class="py-1.5 text-gray-500 dark:text-gray-400">Harga pokok</td>
                            <td colspan="3" class="py-1.5 text-right tabular-nums">{{ $rp($tagihan['harga_pokok']) }}</td>
                        </tr>
                        <tr>
                            <td class="py-1.5 text-gray-500 dark:text-gray-400">Potensi Profit SMI</td>
                            <td colspan="3" class="py-1.5 text-right tabular-nums">{{ $rp($tagihan['profit']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-filament::section>

        {{-- 3. LAPORAN PENJUALAN NASIONAL --}}
        <x-filament::section heading="Laporan Penjualan per Bulan Nasional">
            <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
                <select wire:model.live="bulan" class="rounded-lg border-gray-300 bg-white py-1.5 text-sm dark:border-white/10 dark:bg-gray-900 dark:text-white">
                    @foreach (\App\Filament\Widgets\DashboardGudangSiapEdar::NAMA_BULAN as $b => $nama)
                        <option value="{{ $b }}">{{ $nama }}</option>
                    @endforeach
                </select>
                <select wire:model.live="tahun" class="rounded-lg border-gray-300 bg-white py-1.5 text-sm dark:border-white/10 dark:bg-gray-900 dark:text-white">
                    @foreach (range((int) now()->year, (int) now()->year - 5) as $t)
                        <option value="{{ $t }}">{{ $t }}</option>
                    @endforeach
                </select>
            </div>

            <div class="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach ([
                    ['Pcs', $jual['bulan']['pcs']],
                    ['Nilai', $rp($jual['bulan']['nilai'])],
                    ['Regular', $jual['bulan']['regular'].' pcs'],
                    ['RS / Donasi', $jual['bulan']['rs'].' / '.$jual['bulan']['donasi']],
                ] as [$label, $nilai])
                    <div class="rounded-lg bg-gray-50 p-2 dark:bg-white/5">
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="text-sm font-semibold tabular-nums text-gray-900 dark:text-white">{{ $nilai }}</p>
                    </div>
                @endforeach
            </div>

            <table class="w-full text-sm">
                <thead class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    <tr>
                        <th class="py-1 text-left font-semibold">Bulan</th>
                        <th class="py-1 text-right font-semibold">Pcs</th>
                        <th class="py-1 text-right font-semibold">Nilai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($jual['tahun'] as $b)
                        <tr class="{{ $b['bulan'] === $bulan ? 'bg-primary-50 dark:bg-primary-500/10' : '' }}">
                            <td class="py-1 text-gray-700 dark:text-gray-200">{{ \App\Filament\Widgets\DashboardGudangSiapEdar::NAMA_BULAN[$b['bulan']] }}</td>
                            <td class="py-1 text-right tabular-nums">{{ $b['pcs'] }}</td>
                            <td class="py-1 text-right tabular-nums">{{ $rp($b['nilai']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t border-gray-200 font-semibold dark:border-white/10">
                    <tr>
                        <td class="py-1.5">Total {{ $tahun }}</td>
                        <td class="py-1.5 text-right tabular-nums">{{ $jual['total_tahun']['pcs'] }}</td>
                        <td class="py-1.5 text-right tabular-nums">{{ $rp($jual['total_tahun']['nilai']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </x-filament::section>

        {{-- 4. PRODUK TERLARIS --}}
        <x-filament::section heading="Produk Paling Banyak Terjual">
            <p class="mb-2 text-xs text-gray-500 dark:text-gray-400">
                Diurutkan dari yang paling laku. Terjual dihitung sejak status <em>sudah terjual</em>, walau transfernya belum masuk.
                Rata-rata dibagi {{ $terlaris['bulan'] }} bulan.
            </p>

            <div class="max-h-96 overflow-y-auto">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 bg-white text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-900 dark:text-gray-400">
                        <tr>
                            <th class="px-2 py-2 text-center font-semibold">No</th>
                            <th class="px-3 py-2 text-left font-semibold">Nama Produk</th>
                            <th class="px-2 py-2 text-right font-semibold">Terjual</th>
                            <th class="py-2 text-right font-semibold whitespace-nowrap">Rata-rata/bulan</th>
                            <th class="px-3 py-2 text-left font-semibold">Marketing Teratas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @forelse ($terlaris['baris'] as $p)
                            <tr>
                                <td class="px-2 py-2 text-center tabular-nums text-gray-400">{{ $p['no'] }}</td>
                                <td class="px-3 py-2 text-gray-700 dark:text-gray-200">{{ $p['nama'] }}</td>
                                <td class="px-2 py-2 text-right tabular-nums font-medium text-gray-900 dark:text-white">{{ $p['pcs'] }}</td>
                                <td class="py-2 text-right tabular-nums text-gray-600 dark:text-gray-300">{{ $p['rata'] }}</td>
                                <td class="px-3 py-2 capitalize text-gray-600 dark:text-gray-300">
                                    {{ $p['marketing'] ?? '-' }}
                                    @if ($p['marketing_pcs'] > 0)
                                        <span class="text-xs text-gray-400">({{ $p['marketing_pcs'] }} pcs)</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-4 text-center text-gray-400">Belum ada penjualan pada {{ $tahun }}.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="border-t border-gray-200 font-semibold dark:border-white/10">
                        <tr>
                            <td colspan="2" class="px-3 py-2">Total</td>
                            <td class="px-2 py-2 text-right tabular-nums">{{ $terlaris['total'] }}</td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-filament::section>
    </div>
