<?php

namespace App\Filament\Resources\BufferRequests\Tables;

use App\Enums\BufferRequestStatus;
use App\Filament\Resources\BufferRequests\Actions\BatalkanBufferRequestAction;
use App\Models\BufferRequest;
use App\Models\Gudang;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Support\Icons\Heroicon;

/**
 * Daftar dokumen pengambilan buffer (Plan §2).
 *
 * Kolom "Pcs" memakai hasil `withSum('items', 'qty')` dari query resource-nya,
 * bukan `$record->totalPcs` yang menembak satu query per baris.
 *
 * Dokumen lahir Diterima saat barang keluar dari buffer — tidak ada langkah
 * verifikasi barang masuk. Aksi di halaman ini tinggal Cetak dan Batalkan.
 */
class BufferRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->poll('20s')
            ->defaultSort('tanggal', 'desc')
            ->columns([
                TextColumn::make('no')
                    ->label('No.')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->sortable()
                    ->description(fn (BufferRequest $record): ?string => match ($record->status) {
                        BufferRequestStatus::Dikirim => 'belum dicek '.($record->gudangSiapEdar?->nama ?? 'gudang tujuan'),
                        BufferRequestStatus::Diterima => 'langsung diterima saat barang keluar',
                        BufferRequestStatus::Selisih => $record->catatan_selisih,
                    }),
                TextColumn::make('tanggal')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('no_po_pabrik')
                    ->label('No. PO Pabrik')
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('items_sum_qty')
                    ->label('Pcs')
                    ->numeric()
                    ->alignEnd()
                    ->weight('bold')
                    ->sortable()
                    ->description(fn (BufferRequest $record): string => $record->items()->count().' baris'),
                TextColumn::make('gudangSiapEdar.nama')
                    ->label('Ke Gudang')
                    ->badge()
                    ->color('success')
                    ->sortable(),
                TextColumn::make('gudangBuffer.nama')
                    ->label('Dari Gudang')
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                IconColumn::make('lap_gudang_buffer')
                    ->label('Lap. Buffer')
                    ->boolean()
                    ->alignCenter()
                    ->toggleable(),
                IconColumn::make('lap_gudang_siap_edar')
                    ->label('Lap. Siap Edar')
                    ->boolean()
                    ->alignCenter()
                    ->toggleable(),
                TextColumn::make('pencatat.name')
                    ->label('Dicatat oleh')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(BufferRequestStatus::class),
                SelectFilter::make('gudang_siap_edar_id')
                    ->label('Gudang Tujuan')
                    ->options(fn (): array => Gudang::query()
                        ->orderBy('nama')
                        ->pluck('nama', 'id')
                        ->all()),
            ])
            ->recordActions([
                Action::make('cetak')
                    ->label('Cetak')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (BufferRequest $record): string => route('pengambilan-buffer.cetak', ['record' => $record]))
                    ->openUrlInNewTab(),
                BatalkanBufferRequestAction::make(),
            ])
            // Tanpa bulk action: verifikasi barang masuk sudah dihapus — barang
            // yang keluar dari buffer langsung diakui, jadi tidak ada antrean
            // yang perlu dikonfirmasi dari halaman ini.
            ->toolbarActions([]);
    }
}
