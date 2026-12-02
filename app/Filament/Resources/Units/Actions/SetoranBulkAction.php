<?php

namespace App\Filament\Resources\Units\Actions;

use App\Enums\StatusPembayaran;
use App\Models\Unit;
use App\Support\Rupiah;
use App\Support\SetoranSales;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * Bulk "Setoran — Sudah Transfer" di Gudang Siap Edar PerArea.
 *
 * Alur klien: sales mengirim daftar GB + mutasi di grup WhatsApp, admin
 * mencocokkan mutasi itu dengan GB yang sudah transfer, lalu mencatatnya
 * di sini. Satu simpan = satu dokumen (TRX-xxxxx) dan seluruh GB di
 * dalamnya langsung SudahTransfer — tidak ada tahap verifikasi kedua,
 * karena yang memegang buktinya memang admin.
 */
final class SetoranBulkAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('setoranBulk')
            ->visible(fn (): bool => (bool) auth()->user()?->bolehVerifikasiPembayaran())
            ->label('Setoran — Sudah Transfer')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->deselectRecordsAfterCompletion()
            ->modalHeading('Setoran — Sudah Transfer')
            ->modalDescription('Cocokkan total di bawah dengan mutasi yang dikirim sales, lalu unggah bukti mutasinya.')
            ->modalSubmitActionLabel('Simpan setoran')
            ->modalWidth('lg')
            ->fillForm(function (Collection $records): array {
                $layak = self::layak($records);

                return [
                    'daftar_gb' => $layak->pluck('kode_gb')->all(),
                    'dilewati_gb' => $records->diff($layak)->pluck('kode_gb')->all(),
                    'total_transfer' => self::jumlah($layak),
                ];
            })
            ->schema([
                Section::make('Pembayaran')
                    ->schema([
                        // Rincian GB yang ikut setoran ini — bukan cuma jumlahnya,
                        // supaya admin bisa mencocokkan satu per satu dengan mutasi.
                        ViewField::make('daftar_gb')
                            ->label(fn (mixed $state): string => 'GB yang disetor ('.count((array) $state).')')
                            ->view('filament.forms.daftar-gb')
                            ->columnSpanFull(),
                        ViewField::make('dilewati_gb')
                            ->label(fn (mixed $state): string => 'Dilewati ('.count((array) $state).')')
                            ->view('filament.forms.daftar-gb-dilewati')
                            ->visible(fn (mixed $state): bool => filled($state))
                            ->columnSpanFull(),
                        TextInput::make('total_transfer')
                            ->label('Sudah transfer sejumlah')
                            ->prefix('Rp')
                            ->readOnly()
                            ->dehydrated(false),
                        FileUpload::make('bukti_transfer')
                            ->label('Foto mutasi')
                            ->image()
                            ->disk('public')
                            ->directory('transfer-bukti')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(5120)
                            ->required()
                            ->columnSpanFull(),
                    ])
                    ->columns(1),
            ])
            ->action(function (Collection $records, array $data): void {
                $layak = self::layak($records);
                $dilewati = $records->count() - $layak->count();

                if ($layak->isEmpty()) {
                    Notification::make()
                        ->title('Tidak ada GB yang bisa dicatat — belum siap dibayar atau sudah pernah dicatat')
                        ->warning()
                        ->send();

                    return;
                }

                $setoran = SetoranSales::catat(
                    $layak->modelKeys(),
                    $data['bukti_transfer'] ?? null,
                    now()->toDateString(),
                );

                Notification::make()
                    ->title($setoran->no.' — '.$setoran->jumlah_gb.' GB, '.Rupiah::format($setoran->total).' tercatat'
                        .($dilewati > 0 ? " ({$dilewati} dilewati)" : ''))
                    ->success()
                    ->send();
            });
    }

    /**
     * Yang boleh ikut satu setoran: blok adminnya sudah lengkap dan
     * uangnya belum pernah dicatat. Satu definisi dipakai pratinjau total
     * DAN aksi simpan, jadi angka di modal tidak mungkin berbeda dari yang
     * benar-benar dicatat.
     *
     * @param  Collection<int, Unit>  $records
     * @return Collection<int, Unit>
     */
    private static function layak(Collection $records): Collection
    {
        return $records->filter(fn (Unit $u): bool => $u instanceof Unit
            && in_array($u->status_pembayaran, [
                StatusPembayaran::MenungguSetoran,
                StatusPembayaran::BelumTransfer,
            ], true)
            // Nominal belum final sampai admin menyelesaikan langkah lengkapi.
            && $u->blokAdminLengkap());
    }

    /** @param Collection<int, Unit> $records */
    private static function jumlah(Collection $records): float
    {
        return (float) $records->sum(fn (Unit $u): float => $u->totalTransfer());
    }
}
