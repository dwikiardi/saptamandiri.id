<?php

namespace App\Filament\Exports;

use App\Models\Unit;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

/**
 * Export daftar unit ke CSV / XLSX (Plan §4).
 *
 * Kolomnya sengaja mengikuti susunan sheet "laporan stock gudang & admin"
 * supaya staff yang biasa pakai Excel langsung mengenali hasilnya.
 */
class UnitExporter extends Exporter
{
    protected static ?string $model = Unit::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('kode_gb')->label('Kode GB'),
            ExportColumn::make('status')->label('Status'),
            ExportColumn::make('barang.nama')->label('Barang'),
            ExportColumn::make('varian.kode_varian')->label('Kode Varian'),
            ExportColumn::make('size')->label('Size'),
            ExportColumn::make('brand')->label('Brand'),
            ExportColumn::make('gudang.nama')->label('Gudang'),
            ExportColumn::make('lokasi_detail')->label('Keterangan Lokasi'),
            ExportColumn::make('tanggal_masuk')->label('Tanggal Masuk'),
            ExportColumn::make('no_po_pabrik')->label('No. PO Pabrik'),
            ExportColumn::make('lot_number')->label('Lot Number'),
            ExportColumn::make('tgl_dikirim')->label('Tanggal Dikirim'),
            ExportColumn::make('tgl_terjual')->label('Tanggal Terjual'),
            ExportColumn::make('via')->label('Jenis Penjualan'),
            ExportColumn::make('marketing.nama')->label('Marketing'),
            ExportColumn::make('tim')->label('Tim'),
            ExportColumn::make('customer.nama')->label('PT / RS'),
            ExportColumn::make('no_invoice')->label('No. Invoice'),
            ExportColumn::make('price_list')->label('Price List'),
            ExportColumn::make('setor_smi')->label('Setor SMI'),
            ExportColumn::make('harga_pokok')->label('Harga Pokok'),
            ExportColumn::make('profit_smi')->label('Profit SMI'),
            ExportColumn::make('nilai_ppn_11_reg')->label('PPN 11% (Regular)'),
            ExportColumn::make('tim_leader_reg')->label('Tim/Leader (Regular)'),
            ExportColumn::make('total_ditransfer_reg')->label('Total Transfer (Regular)'),
            ExportColumn::make('nilai_invoice')->label('Nilai Invoice'),
            ExportColumn::make('nilai_ppn_11_rs')->label('PPN 11% (RS)'),
            ExportColumn::make('tim_leader_rs')->label('Tim/Leader (RS)'),
            ExportColumn::make('total_ditransfer_rs')->label('Total Transfer (RS)'),
            ExportColumn::make('dengan_tim_leader')->label('Pakai Tim/Leader'),
            ExportColumn::make('ke_dokter_siapa')->label('Donasi ke'),
            ExportColumn::make('harga_yang_dibayar')->label('Harga Dibayar (Donasi)'),
            ExportColumn::make('status_pembayaran')->label('Status Pembayaran'),
            ExportColumn::make('tgl_transfer_ke_smi')->label('Tanggal Transfer ke SMI'),
            ExportColumn::make('catatan')->label('Catatan'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Export selesai — '.number_format($export->successful_rows).' baris berhasil diexport.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.number_format($failedRowsCount).' baris gagal.';
        }

        return $body;
    }
}
