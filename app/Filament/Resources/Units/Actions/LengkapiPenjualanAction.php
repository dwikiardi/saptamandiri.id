<?php

namespace App\Filament\Resources\Units\Actions;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Support\SetoranSales;
use App\Models\Unit;
use App\Support\Pemberitahuan;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;

/**
 * Aksi "Proses Transfer Pembayaran" di halaman Gudang Siap Edar.
 *
 * Menggantikan aksi "Lengkapi Data": sales mengisi total yang ditransfer +
 * bukti transfer (opsional), unit langsung jadi completed.
 */
final class LengkapiPenjualanAction
{
    public static function make(): Action
    {
        return Action::make('lengkapiPenjualan')
            ->label('Proses Transfer Pembayaran')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->modalHeading(fn (Unit $record): string => "Proses Transfer Pembayaran — {$record->kode_gb}")
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Simpan')
            ->fillForm(fn (Unit $record): array => [
                'total_transfer' => $record->totalTransfer(),
                'bukti_transfer' => $record->bukti_transfer,
                'tgl_transfer_ke_smi' => $record->tgl_transfer_ke_smi ?? now()->format('Y-m-d'),
            ])
            ->schema([
                Section::make('Pembayaran')
                    ->schema([
                        TextInput::make('total_transfer')
                            ->label('Total yang di transfer')
                            ->prefix('Rp')
                            ->numeric()
                            ->required()
                            ->minValue(0),
                        FileUpload::make('bukti_transfer')
                            ->label('Gambar Transfer (opsional)')
                            ->image()
                            ->disk('public')
                            ->directory('transfer-bukti')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(5120)
                            ->columnSpanFull(),
                    ])
                    ->columns(1),
            ])
            ->visible(fn (Unit $record): bool => self::bolehTransfer() && self::bisaProses($record))
            ->action(function (Unit $record, array $data): void {
                $bukti = $data['bukti_transfer'] ?? null;

                $setoran = \App\Support\SetoranSales::ajukan(
                    [$record->getKey()],
                    $bukti,
                    $data['tgl_transfer_ke_smi'] ?? now()->toDateString(),
                );

                Notification::make()
                    ->title('ID '.$setoran->no.' diajukan — menunggu verifikasi admin')
                    ->success()
                    ->send();

                Pemberitahuan::transferDiajukan($record->refresh());
            });
    }

    /**
     * Transfer pembayaran = kerja SALES, diverifikasi FINANCE.
     *
     * Gudang TIDAK termasuk: tugasnya menandai terjual, bukan mengurus uang.
     * Finance JUGA tidak: akun finance pernah ikut melihat "Proses Transfer
     * Pembayaran" — yang di mata mereka terbaca "finance mau transfer ke SMI".
     * Verifikasi punya aksinya sendiri (`TandaiSelesaiAction`).
     */
    private static function bolehTransfer(): bool
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        return $user instanceof \App\Models\User
            && $user->role === \App\Enums\Role::Marketing;
    }

    /** Unit menunggu tindakan admin & jalur Regular/RS saja. */
    private static function bisaProses(Unit $record): bool
    {
        if (!$record->status instanceof StatusUnit) {
            return false;
        }

        if (!in_array($record->status, [StatusUnit::MenungguAdmin, StatusUnit::Terjual], true)) {
            return false;
        }

        $via = $record->via;

        // Belum boleh sebelum admin melengkapi status terjual: nominal
        // transfer belum final, jadi bukan tagihan untuk sales.
        return $via instanceof ViaPenjualan
            && in_array($via, [ViaPenjualan::Regular, ViaPenjualan::RS], true)
            && ! in_array($record->status_pembayaran, [
                StatusPembayaran::MenungguVerifikasi,
                StatusPembayaran::BelumDiproses,
                StatusPembayaran::BelumTransfer,
            ], true);
    }

    /** Aksi cepat di halaman Piutang: tandai transfer sudah diterima. */
    public static function tandaiTransfer(): Action
    {
        return Action::make('tandaiTransfer')
            ->label('Tandai Sudah Transfer')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(fn (Unit $record): string => "Tandai transfer diterima — {$record->kode_gb}")
            ->modalDescription('Tanggal transfer diisi hari ini. Bisa diubah nanti lewat halaman ubah.')
            ->visible(fn (Unit $record): bool => self::bolehTransfer()
                && $record->status_pembayaran === StatusPembayaran::BelumTransfer
                && $record->via instanceof ViaPenjualan
                && in_array($record->via, [ViaPenjualan::Regular, ViaPenjualan::RS], true))
            ->action(function (Unit $record): void {
                // Hanya unit yang masih "belum transfer" yang boleh ditandai.
                if ($record->status_pembayaran !== StatusPembayaran::BelumTransfer) {
                    Notification::make()
                        ->title("{$record->kode_gb} sudah diproses sebelumnya")
                        ->warning()
                        ->send();

                    return;
                }

                $record->status_pembayaran = StatusPembayaran::SudahTransfer;
                $record->tgl_transfer_ke_smi = now();
                $record->save();

                Notification::make()
                    ->title("Transfer {$record->kode_gb} ditandai sudah diterima")
                    ->success()
                    ->send();

                Pemberitahuan::transferDiterima($record);
            });
    }

    /** Hapus penandaan terjual — untuk kasus salah input oleh gudang. */
    public static function batalkanTerjual(): Action
    {
        return Action::make('batalkanTerjual')
            ->label('Batalkan Terjual')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(fn (Unit $record): string => "Batalkan status terjual — {$record->kode_gb}")
            ->modalDescription('Unit kembali ke Ready di Gudang dan data penjualannya dikosongkan.')
            ->visible(fn (Unit $record): bool => auth()->user()?->bolehLihatSemua() ?? false)
            ->action(function (Unit $record): void {
                $record->fill([
                    'status' => StatusUnit::Ready,
                    'tgl_terjual' => null,
                    'via' => null,
                    'marketing_id' => null,
                    'tim' => null,
                    'dengan_tim_leader' => false,
                    'customer_id' => null,
                    'no_invoice' => null,
                    'nilai_invoice' => null,
                    'ppn_rs_manual' => false,
                    'nilai_ppn_11_rs' => null,
                    'ke_dokter_siapa' => null,
                    'harga_yang_dibayar' => null,
                    'status_pembayaran' => null,
                    'tgl_transfer_ke_smi' => null,
                    'bukti_transfer' => null,
                ]);

                $record->save();

                Notification::make()
                    ->title("Status terjual {$record->kode_gb} dibatalkan")
                    ->success()
                    ->send();

                Pemberitahuan::terjualDibatalkan($record);
            });
    }
}
