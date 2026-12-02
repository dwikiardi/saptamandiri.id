<?php

namespace App\Filament\Resources\Setorans\Pages;

use App\Enums\StatusSetoran;
use App\Filament\Resources\Setorans\SetoranResource;
use App\Models\Setoran;
use App\Support\Rupiah;
use App\Support\SetoranSales;
use Filament\Actions\Action;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewSetoran extends ViewRecord
{
    protected static string $resource = SetoranResource::class;

    public function getTitle(): string
    {
        return 'Setoran — '.$this->record->no;
    }

    protected function getHeaderActions(): array
    {
        $record = $this->record;

        // Verifikasi hanya untuk dokumen yang sudah DISERAHKAN sales
        // (diajukan) dan belum lunas. Dokumen "pending" adalah tagihan yang
        // uangnya belum masuk — tidak ada yang bisa diverifikasi di situ.
        if ($record->status !== StatusSetoran::Diajukan || ! auth()->user()?->bolehVerifikasiPembayaran()) {
            return [];
        }

        return [
            Action::make('terima')
                ->label('Verifikasi Transfer')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading(fn (): string => 'Verifikasi Transfer — '.$record->no)
                ->modalDescription('Cocokkan bukti, sales, GB, dan total transfer. Konfirmasi hanya jika sesuai.')
                ->modalSubmitActionLabel('Sesuai — Selesaikan semua GB')
                ->action(function () use ($record): void {
                    SetoranSales::terima($record);

                    Notification::make()
                        ->title($record->no.' terverifikasi — '.$record->jumlah_gb.' GB selesai')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function form(Schema $schema): Schema
    {
        /** @var Setoran $record */
        $record = $this->record;
        $units = SetoranSales::unitDokumen($record);

        return $schema->components([
            Section::make('Ringkasan Transfer')
                ->schema([
                    TextEntry::make('no')->label('ID Transaksi')->weight('bold'),
                    TextEntry::make('marketing.nama')->label('Sales'),
                    TextEntry::make('tgl_setor')->label('Tanggal Transfer')->date('d/m/Y'),
                    TextEntry::make('jumlah_gb')->label('Jumlah GB'),
                    TextEntry::make('total')
                        ->label('Total Transfer')
                        ->state(Rupiah::format($record->total))
                        ->weight('bold'),
                    TextEntry::make('status')->label('Status')->badge(),
                    ViewEntry::make('bukti_transfer')
                        ->label('Bukti Mutasi')
                        ->view('filament.infolists.bukti-mutasi')
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Section::make('GB dalam Transaksi')
                ->schema(array_map(
                    fn ($u) => TextEntry::make('gb_'.$u->id)
                        ->label($u->kode_gb.' — '.$u->barang?->nama)
                        ->state(Rupiah::format($u->totalTransfer())),
                    $units->all(),
                ))
                ->columns(2),
        ]);
    }
}
