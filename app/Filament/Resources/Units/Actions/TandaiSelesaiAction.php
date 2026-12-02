<?php

namespace App\Filament\Resources\Units\Actions;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Models\Unit;
use App\Support\Rupiah;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;

/**
 * Verifikasi pembayaran oleh Finance.
 *
 * Finance TIDAK mentransfer ke SMI — itu kerja Sales. Tugas Finance di sini
 * hanya MEMERIKSA: bukti transfer sales menyebut GB yang mana, dan nominalnya
 * cocok dengan yang seharusnya. Karena itu modalnya menampilkan bukti + angka
 * yang harusnya masuk, dan satu-satunya kolom isian adalah nominal yang benar-
 * benar diterima (opsional, untuk mencatat selisih).
 */
final class TandaiSelesaiAction
{
    public static function make(): Action
    {
        return Action::make('tandaiSelesai')
            ->label('Verifikasi Pembayaran')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->modalHeading(fn (Unit $record): string => "Verifikasi Pembayaran — {$record->kode_gb}")
            ->modalDescription('Periksa bukti transfer sales. Konfirmasi bila GB dan nominalnya sudah sesuai.')
            ->modalSubmitActionLabel('Pembayaran Sesuai — Selesai')
            ->fillForm(fn (Unit $record): array => [
                'nominal_diterima' => $record->nominal_diterima ?? $record->totalTransfer(),
            ])
            ->schema([
                Section::make('Yang Sudah Dikirim Sales')
                    ->schema([
                        TextEntry::make('sales')
                            ->label('Sales')
                            ->state(fn (Unit $record): string => $record->marketing?->nama ?? '—'),
                        TextEntry::make('tgl_transfer_ke_smi')
                            ->label('Tanggal Transfer')
                            ->state(fn (Unit $record): ?string => $record->tgl_transfer_ke_smi?->format('d/m/Y')),
                        TextEntry::make('harus_transfer')
                            ->label('Seharusnya Ditransfer')
                            ->state(fn (Unit $record): string => Rupiah::format($record->totalTransfer()))
                            ->weight('bold'),
                        TextEntry::make('status_pembayaran')
                            ->label('Status Pembayaran')
                            ->badge(),
                        ImageEntry::make('bukti_transfer')
                            ->label('Bukti Transfer')
                            ->placeholder('Sales tidak melampirkan bukti transfer')
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
                Section::make('Hasil Pemeriksaan')
                    ->schema([
                        TextInput::make('nominal_diterima')
                            ->label('Nominal yang Benar-benar Diterima')
                            ->prefix('Rp')
                            ->numeric()
                            ->minValue(0)
                            ->helperText('Kosongkan saja bila sesuai. Isi hanya bila ada selisih dengan angka di atas.'),
                    ]),
            ])
            ->visible(function (Unit $record): bool {
                // Verifikasi akhir = kerja Finance/Super Admin saja.
                $bolehVerifikasi = \Illuminate\Support\Facades\Auth::user()?->bolehVerifikasiPembayaran() ?? false;

                return $bolehVerifikasi
                    && $record->status === StatusUnit::MenungguAdmin
                    && $record->status_pembayaran === StatusPembayaran::MenungguVerifikasi;
            })
            ->action(function (Unit $record, array $data): void {
                // State transition must still be pending verification. A stale
                // page/replayed request cannot verify this unit twice.
                if ($record->status !== StatusUnit::MenungguAdmin
                    || $record->status_pembayaran !== StatusPembayaran::MenungguVerifikasi) {
                    Notification::make()
                        ->title("Pembayaran {$record->kode_gb} sudah diproses")
                        ->warning()
                        ->send();

                    return;
                }

                $record->status_pembayaran = StatusPembayaran::SudahTransfer;
                $record->status = StatusUnit::Completed;

                if (isset($data['nominal_diterima']) && $data['nominal_diterima'] !== '' && $data['nominal_diterima'] !== null) {
                    $record->nominal_diterima = $data['nominal_diterima'];
                }

                $record->save();

                Notification::make()
                    ->title("Pembayaran {$record->kode_gb} terverifikasi — unit selesai")
                    ->success()
                    ->send();

                \App\Support\Pemberitahuan::transferDiterima($record);
            });
    }
}
