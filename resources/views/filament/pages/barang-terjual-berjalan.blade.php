<x-filament-panels::page>
    @php($rekap = $this->rekap())

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Daftar total barang terjual (pcs) per bulan.
            </p>
            <p class="mt-1 text-base font-semibold text-gray-900 dark:text-white">{{ $this->labelPeriode() }}</p>
        </div>

        <div class="flex flex-wrap items-end gap-3">
            <label class="flex items-center gap-2 text-sm">
                <span class="text-gray-600 dark:text-gray-300">Gudang</span>
                <select wire:model.live="gudangId"
                        class="rounded-lg border-gray-300 bg-white py-1.5 pl-3 pr-8 text-sm text-gray-900 shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-gray-900 dark:text-white">
                    <option value="">Semua Gudang</option>
                    @foreach ($this->daftarGudang() as $id => $nama)
                        <option value="{{ $id }}">{{ ucfirst($nama) }}</option>
                    @endforeach
                </select>
            </label>

            <label class="flex items-center gap-2 text-sm">
                <span class="text-gray-600 dark:text-gray-300">Tahun</span>
                <select wire:model.live="tahun"
                        class="rounded-lg border-gray-300 bg-white py-1.5 pl-3 pr-8 text-sm text-gray-900 shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-gray-900 dark:text-white">
                    @foreach (range((int) now()->year, (int) now()->year - 5) as $t)
                        <option value="{{ $t }}">{{ $t }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900">
        <table class="w-full min-w-[1180px] border-collapse text-sm">
            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                <tr>
                    <th class="px-2 py-2 text-center font-semibold">No</th>
                    <th class="px-3 py-2 text-left font-semibold">Nama Barang</th>
                    <th class="px-3 py-2 text-left font-semibold">RT/LT/Univ</th>
                    <th class="px-3 py-2 text-left font-semibold whitespace-nowrap">Size/All Size</th>
                    @foreach (\App\Filament\Pages\BarangTerjualBerjalan::BULAN as $b)
                        <th class="px-2 py-2 text-right font-semibold">{{ $b }}</th>
                    @endforeach
                    <th class="border-l border-gray-200 px-3 py-2 text-right font-semibold dark:border-white/10 whitespace-nowrap">Total Size</th>
                    <th class="px-3 py-2 text-right font-semibold leading-tight">Total<br>RT/LT/Univ</th>
                    <th class="px-3 py-2 text-right font-semibold leading-tight whitespace-nowrap">Total<br>Pcs</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($rekap['baris'] as $r)
                    <tr class="hover:bg-gray-50/70 dark:hover:bg-white/5">
                        @if ($r['no'] !== null)
                            <td rowspan="{{ $r['rowspan'] }}" class="px-2 py-1 text-center align-middle text-xs tabular-nums text-gray-400">{{ $r['no'] }}</td>
                        @endif
                        @if ($r['nama'] !== null)
                            <td rowspan="{{ $r['rowspan'] }}" class="px-3 py-1 text-center align-middle font-medium text-gray-900 dark:text-white">{{ $r['nama'] }}</td>
                        @endif
                        <td class="px-3 py-1 text-gray-600 dark:text-gray-300">{{ $r['tipe'] }}</td>
                        <td class="px-3 py-1 text-gray-600 dark:text-gray-300">{{ $r['size'] }}</td>
                        @foreach ($r['bulan'] as $n)
                            <td class="px-2 py-1 text-right tabular-nums {{ $n > 0 ? 'font-medium text-gray-900 dark:text-white' : 'text-gray-300 dark:text-gray-600' }}">{{ $n }}</td>
                        @endforeach
                        <td class="border-l border-gray-200 px-3 py-1 text-right tabular-nums dark:border-white/10">{{ $r['total_size'] }}</td>
                        @if ($r['total_tipe'] !== null)
                            <td rowspan="{{ $r['tipe_rowspan'] }}" class="bg-gray-50 px-3 py-1 text-center align-middle tabular-nums font-semibold text-gray-900 dark:bg-white/5 dark:text-white">{{ $r['total_tipe'] }}</td>
                        @endif
                        @if ($r['total_pcs'] !== null)
                            <td rowspan="{{ $r['rowspan'] }}" class="bg-primary-50 px-3 py-1 text-center align-middle tabular-nums font-semibold text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">{{ $r['total_pcs'] }}</td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="19" class="px-3 py-10 text-center text-sm text-gray-500">Belum ada data varian barang.</td>
                    </tr>
                @endforelse
            </tbody>

            @if ($rekap['baris'] !== [])
                <tfoot class="border-t-2 border-gray-300 bg-gray-50 text-sm font-semibold dark:border-white/20 dark:bg-gray-800">
                    <tr>
                        <td class="px-2 py-2"></td>
                        <td class="px-3 py-2 text-left">Total</td>
                        <td class="px-3 py-2"></td>
                        <td class="px-3 py-2"></td>
                        @foreach ($rekap['total_bulan'] as $n)
                            <td class="px-2 py-2 text-right tabular-nums {{ $n > 0 ? '' : 'text-gray-400' }}">{{ $n }}</td>
                        @endforeach
                        <td class="border-l border-gray-200 px-3 py-2 text-right tabular-nums dark:border-white/10">{{ $rekap['total_pcs'] }}</td>
                        <td class="px-3 py-2"></td>
                        <td class="bg-primary-50 px-3 py-2 text-right tabular-nums text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">{{ $rekap['total_pcs'] }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</x-filament-panels::page>
