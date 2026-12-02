{{--
    Cetak Form Pengambilan Buffer Stock (Plan §2).

    Berdiri sendiri di luar layout panel Filament supaya yang tercetak hanya
    dokumennya — tanpa sidebar, topbar, atau kartu dashboard. Struktur kolomnya
    mengikuti form Excel klien (No, Nama Barang, RT/LT/Univ, Size/All Size, Brand,
    NO.PO Pabrik, Kode Unik (GB), Lot number) agar staff yang sudah hafal form
    lama tidak perlu belajar tata letak baru.

    Satu baris = satu pcs, jadi tidak ada kolom jumlah; total di kaki tabel
    dihitung dari jumlah baris.

    Tombol "Cetak" memanggil window.print(); disembunyikan saat mencetak lewat
    kelas `no-print`, jadi lembar keluarnya bersih.
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Form Pengambilan Buffer — {{ $record->no }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Arial, sans-serif;
            font-size: 12px;
            color: #111827;
            background: #f3f4f6;
        }
        .lembar {
            max-width: 900px;
            margin: 0 auto;
            background: #fff;
            padding: 28px 32px;
            border: 1px solid #e5e7eb;
        }
        .kop { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 10px; }
        .kop h1 { margin: 0 0 2px; font-size: 17px; letter-spacing: .5px; text-transform: uppercase; }
        .kop h2 { margin: 0; font-size: 13px; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        .identitas { margin-top: 14px; }
        .identitas td { padding: 3px 0; vertical-align: top; }
        .identitas td.label { width: 120px; color: #4b5563; }
        .identitas td.pemisah { width: 10px; }
        .barang { margin-top: 16px; }
        .barang th, .barang td { border: 1px solid #9ca3af; padding: 6px 8px; }
        .barang th { background: #f3f4f6; font-weight: 600; text-align: center; font-size: 11px; }
        .barang td.angka { text-align: right; font-variant-numeric: tabular-nums; }
        .barang td.tengah { text-align: center; }
        .barang tfoot td { font-weight: 700; background: #f9fafb; }
        .tanda { margin-top: 34px; }
        .tanda table { width: 100%; }
        .tanda td { width: 33.33%; text-align: center; vertical-align: bottom; padding-top: 62px; }
        .tanda .garis { border-top: 1px solid #111827; margin: 0 14px; padding-top: 4px; font-size: 11px; }
        .catatan { margin-top: 12px; font-size: 11px; color: #374151; }
        .toolbar { max-width: 900px; margin: 0 auto 12px; display: flex; gap: 8px; }
        .toolbar button, .toolbar a {
            font: inherit; padding: 7px 14px; border-radius: 6px; border: 1px solid #d1d5db;
            background: #fff; color: #111827; cursor: pointer; text-decoration: none; font-size: 12px;
        }
        .toolbar button.utama { background: #111827; color: #fff; border-color: #111827; }
        @media print {
            body { padding: 0; background: #fff; font-size: 11px; }
            .lembar { max-width: none; border: 0; padding: 0; }
            .toolbar, .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <button class="utama" onclick="window.print()">Cetak</button>
        <a href="{{ \App\Filament\Resources\BufferRequests\BufferRequestResource::getUrl('index') }}">Kembali</a>
    </div>

    <div class="lembar">
        <div class="kop">
            <h1>Form Pengambilan Buffer Stock</h1>
            <h2>PT Sapta Mandiri Indonesia</h2>
        </div>

        <table class="identitas">
            <tr>
                <td class="label">Nomor Pengeluaran barang</td>
                <td class="pemisah">:</td>
                <td><strong>{{ $record->no }}</strong></td>
                <td class="label">tanggal Keluar</td>
                <td class="pemisah">:</td>
                <td>{{ $record->tanggal?->translatedFormat('d/m/y') }}</td>
            </tr>
            <tr>
                <td class="label">petugas</td>
                <td class="pemisah">:</td>
                <td>{{ $record->petugas?->name ?? $record->pencatat?->name ?? '—' }}</td>
                <td class="label">dari Gudang</td>
                <td class="pemisah">:</td>
                <td>{{ $record->gudangBuffer?->nama ?? '—' }}</td>
            </tr>
            <tr>
                <td class="label">dikirim Ke gudang siap edar</td>
                <td class="pemisah">:</td>
                <td colspan="4">{{ $record->gudangSiapEdar?->nama ?? '—' }}</td>
            </tr>
        </table>

        <table class="barang">
            <thead>
                <tr>
                    <th style="width:34px">No</th>
                    <th>Nama Barang</th>
                    <th style="width:72px">RT/LT/Univ</th>
                    <th style="width:72px">Size/All Size</th>
                    <th style="width:80px">Brand</th>
                    <th style="width:96px">NO.PO Pabrik</th>
                    <th style="width:112px">Kode Unik (GB)</th>
                    <th style="width:96px">Lot number</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($record->items as $i => $item)
                    <tr>
                        <td class="tengah">{{ $i + 1 }}</td>
                        <td>{{ $item->barang?->nama ?? '—' }}</td>
                        <td class="tengah">{{ $item->rt_lt_univ ?: '—' }}</td>
                        <td class="tengah">{{ $item->size ?: '—' }}</td>
                        <td class="tengah">{{ $item->barang?->brand ?? '—' }}</td>
                        <td class="tengah">{{ $item->no_po_pabrik ?: '—' }}</td>
                        <td class="tengah">{{ $item->kode_gb_awal === null ? '—' : ($item->kode_gb_awal === $item->kode_gb_akhir ? $item->kode_gb_awal : $item->kode_gb_awal.' – '.$item->kode_gb_akhir) }}</td>
                        <td class="tengah">{{ $item->lot_number ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" style="text-align:right">Total</td>
                    <td class="angka" colspan="3">{{ $record->items->sum('qty') }}</td>
                </tr>
            </tfoot>
        </table>

        <div class="catatan">
            <strong>Laporan:</strong>
            Gudang Buffer (barang keluar) {{ $record->lap_gudang_buffer ? 'YA' : 'TIDAK' }} &middot;
            Gudang Siap Edar (barang masuk) {{ $record->lap_gudang_siap_edar ? 'YA' : 'TIDAK' }}
            @if (filled($record->catatan))
                <br><strong>Catatan:</strong> {{ $record->catatan }}
            @endif
        </div>

        <div class="tanda">
            <table>
                <tr>
                    <td><div class="garis">Disiapkan</div></td>
                    <td><div class="garis">Disetujui</div></td>
                    <td><div class="garis">Diterima</div></td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>
