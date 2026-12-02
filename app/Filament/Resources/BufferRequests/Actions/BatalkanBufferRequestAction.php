<?php

namespace App\Filament\Resources\BufferRequests\Actions;

use App\Models\BufferRequest;
use App\Support\PengambilanBuffer;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Batalkan dokumen pengambilan (Plan §2).
 *
 * Tidak ada tombol Hapus di sini, dan itu disengaja: menghapus dokumen
 * pengambilan tanpa mengembalikan stok dan membatalkan unit hasilnya akan
 * membuat stok buffer dan daftar aset tidak sinkron selamanya. Pembatalan
 * mengerjakan ketiganya sekaligus lewat PengambilanBuffer::batalkan().
 *
 * Admin & supervisor saja — pembatalan menyentuh aset gudang mana pun.
 *
 * Boleh dipakai untuk dokumen berstatus apa pun, karena stok sudah bergerak sejak
 * pengambilan disimpan. Yang menahan tombolnya bukan status dokumen, melainkan
 * keadaan unitnya: PengambilanBuffer::batalkan() menolak kalau ada unit hasil
 * pengambilan ini yang sudah terjual atau sedang diproses admin.
 */
final class BatalkanBufferRequestAction
{
    public static function make(): Action
    {
        return Action::make('batalkan')
            ->label('Batalkan')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn (BufferRequest $record): string => 'Batalkan pengambilan '.$record->no.'?')
            ->modalDescription('Stok buffer dikembalikan dan unit hasil pengambilan ini dibatalkan. Ditolak kalau ada unitnya yang sudah terjual.')
            ->modalSubmitActionLabel('Ya, batalkan')
            ->visible(fn (BufferRequest $record): bool => static::boleh())
            ->action(function (BufferRequest $record): void {
                PengambilanBuffer::batalkan($record);
            })
            ->successNotificationTitle('Pengambilan dibatalkan — stok buffer dikembalikan');
    }

    private static function boleh(): bool
    {
        $user = Auth::user();

        return $user !== null && $user->bolehLihatSemua();
    }
}
