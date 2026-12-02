@php
    use App\Filament\Resources\BufferStocks\Actions\RiwayatStokAction;
@endphp

{{-- Tabel riwayat: kolomnya persis sheet log inventori (Tanggal, Masuk/Keluar,
     Nomor barang Masuk/Keluar, perubahan, sebelum, sesudah, petugas, catatan).
     Nama barang tidak jadi kolom sendiri karena tidak ada di Excel — ia muncul
     sebagai pemisah tipis setiap kali barang/ukuran berganti. --}}
<div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
    <table class="w-full text-sm text-left">
        <thead class="bg-success-50 text-gray-950 dark:bg-success-500/10 dark:text-white">
            <tr>
                <th class="px-3 py-2 font-semibold whitespace-nowrap">Tanggal</th>
                <th class="px-3 py-2 font-semibold whitespace-nowrap">Masuk/Keluar</th>
                <th class="px-3 py-2 font-semibold whitespace-nowrap">Nomor barang Masuk/Keluar</th>
                <th class="px-3 py-2 font-semibold text-right whitespace-nowrap">perubahan</th>
                <th class="px-3 py-2 font-semibold text-right whitespace-nowrap">sebelum</th>
                <th class="px-3 py-2 font-semibold text-right whitespace-nowrap">sesudah</th>
                <th class="px-3 py-2 font-semibold whitespace-nowrap">petugas</th>
                <th class="px-3 py-2 font-semibold">catatan</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
            @forelse ($baris as $i => $b)
                @php
                    $kunci = $b->barang_id.'-'.$b->barang_varian_id;

                    $kunciSebelumnya = $i > 0
                        ? $baris[$i - 1]->barang_id.'-'.$baris[$i - 1]->barang_varian_id
                        : null;
                @endphp

                @if ($kunci !== $kunciSebelumnya)
                    <tr class="bg-gray-50 dark:bg-white/5">
                        <td colspan="8" class="px-3 py-1 text-xs font-medium text-gray-600 dark:text-gray-300">
                            {{ $b->barang?->keterangan ?: $b->barang?->nama ?: '—' }}
                            · {{ $b->varian?->tipe_excel }} {{ $b->varian?->size }}
                            · {{ $b->gudang?->nama }}
                        </td>
                    </tr>
                @endif

                <tr>
                    <td class="px-3 py-2 whitespace-nowrap">{{ $b->tanggal?->format('d/m/Y') }}</td>
                    <td class="px-3 py-2 whitespace-nowrap">
                        <span @class([
                            'inline-flex rounded-md px-2 py-0.5 text-xs font-medium',
                            'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400' => $b->tipe === \App\Enums\TipeMutasiBuffer::Masuk,
                            'bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400' => $b->tipe === \App\Enums\TipeMutasiBuffer::Keluar,
                            'bg-gray-100 text-gray-700 dark:bg-white/10 dark:text-gray-300' => $b->tipe === \App\Enums\TipeMutasiBuffer::Penyesuaian,
                        ])>{{ RiwayatStokAction::arah($b) }}</span>
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap">{{ $b->no_dokumen ?: '—' }}</td>
                    <td @class([
                        'px-3 py-2 text-right font-semibold whitespace-nowrap',
                        'text-success-600 dark:text-success-400' => str_starts_with(RiwayatStokAction::perubahan($b), '+'),
                        'text-danger-600 dark:text-danger-400' => str_starts_with(RiwayatStokAction::perubahan($b), '−'),
                    ])>{{ RiwayatStokAction::perubahan($b) }}</td>
                    <td class="px-3 py-2 text-right whitespace-nowrap">{{ number_format($b->qty_sebelum) }}</td>
                    <td class="px-3 py-2 text-right font-semibold whitespace-nowrap">{{ number_format($b->qty_sesudah) }}</td>
                    <td class="px-3 py-2 whitespace-nowrap">{{ $b->pencatat?->name ?: '—' }}</td>
                    <td class="px-3 py-2">{{ $b->catatan ?: '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="px-3 py-6 text-center text-gray-500 dark:text-gray-400">
                        Belum ada perubahan stok yang tercatat.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
