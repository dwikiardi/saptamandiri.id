{{--
    Halaman Laporan (Plan §4).

    Tabel dirender HTML biasa, bukan tabel Filament, karena beberapa laporan
    punya 30-49 kolom. Dengan scroll horizontal + header bertingkat per bulan,
    tampilannya meniru Excel yang sudah dikenal staff.
--}}
<x-filament-panels::page>
    {{-- Kartu ringkasan --}}
    @php($ringkasan = $this->ringkasan())
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['label' => 'Aset Siap Edar', 'nilai' => $ringkasan['siap_edar_pcs'].' pcs', 'kecil' => \App\Support\Rupiah::format($ringkasan['siap_edar_nilai'])],
            ['label' => 'Unit Terjual', 'nilai' => $ringkasan['terjual_pcs'].' pcs', 'kecil' => \App\Support\Rupiah::format($ringkasan['terjual_nilai'])],
            ['label' => 'Profit SMI', 'nilai' => \App\Support\Rupiah::format($ringkasan['terjual_profit']), 'kecil' => 'dari unit terjual'],
            ['label' => 'Piutang', 'nilai' => $ringkasan['piutang_pcs'].' pcs', 'kecil' => \App\Support\Rupiah::format($ringkasan['piutang_nilai'])],
        ] as $kartu)
            <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $kartu['label'] }}</div>
                <div class="mt-1 text-xl font-semibold text-gray-950 dark:text-white">{{ $kartu['nilai'] }}</div>
                <div class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $kartu['kecil'] }}</div>
            </div>
        @endforeach
    </div>

    {{-- Filter --}}
    <div class="mt-6 rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Laporan</span>
                <select wire:model.live="laporan" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm dark:border-white/10 dark:bg-white/5 dark:text-white">
                    @foreach ($this->pilihanLaporan() as $kelompok => $isi)
                        <optgroup label="{{ $kelompok }}">
                            @foreach ($isi as $kunci => $label)
                                <option value="{{ $kunci }}">{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Tahun</span>
                <select wire:model.live="tahun" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm dark:border-white/10 dark:bg-white/5 dark:text-white">
                    @foreach ($this->pilihanTahun() as $t)
                        <option value="{{ $t }}">{{ $t }}</option>
                    @endforeach
                </select>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Bulan</span>
                <select wire:model.live="bulan" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm dark:border-white/10 dark:bg-white/5 dark:text-white">
                    <option value="">Sepanjang tahun</option>
                    @foreach ($this->pilihanBulan() as $nomor => $nama)
                        <option value="{{ $nomor }}">{{ $nama }}</option>
                    @endforeach
                </select>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Gudang</span>
                @if ($this->bolehPilihGudang())
                    <select wire:model.live="gudang_id" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm dark:border-white/10 dark:bg-white/5 dark:text-white">
                        <option value="">Semua gudang</option>
                        @foreach ($this->pilihanGudang() as $id => $nama)
                            <option value="{{ $id }}">{{ $nama }}</option>
                        @endforeach
                    </select>
                @else
                    <div class="mt-1 rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-400">
                        Terkunci ke gudang Anda
                    </div>
                @endif
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Marketing</span>
                <select wire:model.live="marketing_id" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm dark:border-white/10 dark:bg-white/5 dark:text-white">
                    <option value="">Semua marketing</option>
                    @foreach ($this->pilihanMarketing() as $id => $nama)
                        <option value="{{ $id }}">{{ $nama }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>

    @php($laporan = $this->laporanAktif())

    {{-- Judul + tombol export --}}
    <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $laporan['judul'] }}</h2>
            @if (filled($laporan['catatan']))
                <p class="mt-1 max-w-3xl text-xs text-gray-500 dark:text-gray-400">{{ $laporan['catatan'] }}</p>
            @endif
        </div>
        <x-filament::button wire:click="unduh" icon="heroicon-o-arrow-down-tray">
            Export XLSX
        </x-filament::button>
    </div>

    {{-- Tabel --}}
    <div class="mt-3 overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-white/10">
                <thead class="bg-gray-50 dark:bg-white/5">
                    {{-- Baris header tingkat 1: nama grup bulan --}}
                    <tr>
                        @foreach ($this->kelompokKolom($laporan['kolom']) as $grup)
                            <th colspan="{{ $grup['span'] }}"
                                class="whitespace-nowrap border-b border-gray-200 px-3 py-2 text-center font-semibold text-gray-700 dark:border-white/10 dark:text-gray-200">
                                {{ $grup['label'] ?? '' }}
                            </th>
                        @endforeach
                    </tr>
                    {{-- Baris header tingkat 2: nama kolom --}}
                    <tr>
                        @foreach ($laporan['kolom'] as $kolom)
                            <th class="whitespace-nowrap border-b border-gray-200 px-3 py-2 text-left font-medium text-gray-600 dark:border-white/10 dark:text-gray-300">
                                {{ $kolom['label'] }}
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @forelse ($laporan['baris'] as $baris)
                        <tr class="hover:bg-gray-50 dark:hover:bg-white/5">
                            @foreach ($laporan['kolom'] as $kolom)
                                @php($nilai = $baris[$kolom['kunci']] ?? null)
                                <td class="whitespace-nowrap px-3 py-2 {{ in_array($kolom['tipe'], ['rupiah', 'usd', 'pcs', 'persen'], true) ? 'text-right tabular-nums' : 'text-left' }} text-gray-800 dark:text-gray-200">
                                    {{ $this->formatNilai($kolom, $nilai) }}
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($laporan['kolom']) }}" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">
                                Belum ada data untuk filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @php($total = $this->totalKolom($laporan['kolom'], $laporan['baris']))
                @if ($laporan['baris']->isNotEmpty() && $total !== [])
                    <tfoot class="bg-gray-50 font-semibold dark:bg-white/5">
                        <tr>
                            @foreach ($laporan['kolom'] as $i => $kolom)
                                <td class="whitespace-nowrap border-t border-gray-200 px-3 py-2 {{ in_array($kolom['tipe'], ['rupiah', 'pcs', 'persen'], true) ? 'text-right tabular-nums' : 'text-left' }} text-gray-900 dark:border-white/10 dark:text-white">
                                    @if ($i === 0)
                                        TOTAL
                                    @elseif (array_key_exists($kolom['kunci'], $total))
                                        {{ $this->formatNilai($kolom, $total[$kolom['kunci']]) }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
        {{ $laporan['baris']->count() }} baris. Angka memakai snapshot harga unit, jadi perubahan harga master tidak mengubah laporan lama.
    </p>
</x-filament-panels::page>
