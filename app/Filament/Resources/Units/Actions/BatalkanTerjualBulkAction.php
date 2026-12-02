<?php

namespace App\Filament\Resources\Units\Actions;

use App\Enums\StatusUnit;
use App\Models\Unit;
use App\Support\Pemberitahuan;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Bulk "Batalkan Terjual" — pengganti aksi per baris.
 *
 * Unit kembali Ready dan data penjualannya dikosongkan. Hanya unit yang sudah
 * masuk jalur penjualan (MenungguAdmin/Terjual) yang dipulihkan; unit Ready yang
 * ikut tercentang dilewati, bukan digagalkan.
 */
final class BatalkanTerjualBulkAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('batalkanTerjualBulk')
            ->label('Batalkan Terjual')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Batalkan status terjual unit terpilih?')
            ->modalDescription('Unit kembali ke Ready di Gudang dan data penjualannya dikosongkan. Unit yang statusnya bukan terjual dilewati.')
            ->modalSubmitActionLabel('Ya, batalkan')
            ->deselectRecordsAfterCompletion()
            ->visible(fn (): bool => Auth::user()?->bolehLihatSemua() ?? false)
            ->action(function (Collection $records): void {
                $berhasil = 0;

                DB::transaction(function () use ($records, &$berhasil): void {
                    foreach ($records as $unit) {
                        if (! $unit instanceof Unit
                            || ! in_array($unit->status, [StatusUnit::MenungguAdmin, StatusUnit::Terjual], true)
                        ) {
                            continue;
                        }

                        $unit->fill([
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
                        ])->save();

                        Pemberitahuan::terjualDibatalkan($unit);

                        $berhasil++;
                    }
                });

                Notification::make()
                    ->title($berhasil.' unit dikembalikan ke Ready di Gudang')
                    ->status($berhasil > 0 ? 'success' : 'warning')
                    ->send();
            });
    }
}
