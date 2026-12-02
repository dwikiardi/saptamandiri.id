<?php

namespace App\Filament\Resources\Pengirimans\Pages;

use App\Filament\Resources\Pengirimans\PengirimanResource;
use App\Filament\Resources\Pengirimans\Schemas\PengirimanLaporForm;
use App\Support\PengirimanCabang;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewPengiriman extends ViewRecord
{
    protected static string $resource = PengirimanResource::class;

    public function getTitle(): string
    {
        return 'Pengiriman — '.$this->record->no;
    }

    protected function getHeaderActions(): array
    {
        $record = $this->record;

        if ($record->sudahDilaporkan()) {
            return [];
        }

        return [
            Action::make('lapor')
                ->label('Lapor Hasil')
                ->icon('heroicon-o-clipboard-document-check')
                ->color('primary')
                ->modalHeading(fn (): string => 'Lapor Hasil Pengiriman — '.$record->no)
                ->form(fn (): array => PengirimanLaporForm::components($record))
                ->action(function (array $data) use ($record): void {
                    $hasil = [];
                    foreach ($data as $key => $val) {
                        if (str_starts_with($key, 'hasil_')) {
                            $hasil[(int) str_replace('hasil_', '', $key)] = $val;
                        }
                    }

                    PengirimanCabang::lapor($record, $hasil);

                    Notification::make()
                        ->title('Laporan hasil pengiriman disimpan')
                        ->success()
                        ->send();
                })
                ->requiresConfirmation()
                ->modalSubmitActionLabel('Simpan Laporan'),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(PengirimanLaporForm::components($this->record));
    }
}
