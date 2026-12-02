<?php

namespace App\Filament\Resources\Units\Actions;

use App\Enums\Role;
use App\Enums\StatusUnit;
use App\Models\Unit;
use App\Models\User;
use App\Support\PengirimanCabang;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Bulk "Barang Keluar Gudang" di Gudang Siap Edar.
 *
 * Centang unit Ready → sekali tekan, unit keluar gudang dan otomatis muncul di
 * halaman Pengiriman (Ekspedisi). Ini langkah gudang, bukan langkah ekspedisi:
 * ekspedisi yang mengisi client & melaporkan hasilnya nanti.
 *
 * Tidak membuat jalur baru: dokumennya dibuat lewat PengirimanCabang::kirim(),
 * pintu yang sama dengan form Pengiriman manual. Kalau ada dua pintu, cepat atau
 * lambat keduanya menyimpang (mutasi tidak tercatat, status unit tidak berubah).
 *
 * Satu dokumen per gudang: kalau unit dari gudang berbeda ikut tercentang,
 * dibuatkan dokumen terpisah per gudang — dokumen pengiriman punya satu kolom
 * `gudang_id`, bukan daftar.
 *
 * Unit berstatus selain Ready DILEWATI, bukan menggagalkan seluruh batch.
 */
final class KeluarGudangBulkAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('keluarGudangBulk')
            ->label('Barang Keluar')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('info')
            ->deselectRecordsAfterCompletion()
            ->requiresConfirmation()
            ->modalHeading('Keluarkan unit terpilih dari gudang')
            ->modalDescription('Unit yang masih Ready langsung keluar gudang dan muncul di halaman Pengiriman untuk ditindaklanjuti Ekspedisi. Unit berstatus lain dilewati.')
            ->modalSubmitActionLabel('Ya, keluarkan')
            ->visible(function (): bool {
                $user = Auth::user();

                return $user instanceof User
                    && ($user->bolehLihatSemua()
                        || in_array($user->role, [Role::Gudang, Role::Supervisor], true));
            })
            ->action(function (Collection $records): void {
                $user = Auth::user();
                $siap = [];
                $dilewati = 0;

                foreach ($records as $unit) {
                    if (! $unit instanceof Unit
                        || $unit->status !== StatusUnit::Ready
                        || ! static::bolehKeluar($unit, $user)
                    ) {
                        $dilewati++;

                        continue;
                    }

                    // Dikelompokkan per gudang: satu dokumen pengiriman
                    // mewakili satu gudang asal.
                    $siap[$unit->gudang_id ?? 0][] = $unit->id;
                }

                $dokumen = 0;
                $keluar = 0;
                $gagal = 0;

                foreach ($siap as $gudangId => $unitIds) {
                    if ($gudangId === 0) {
                        $gagal += count($unitIds);

                        continue;
                    }

                    try {
                        PengirimanCabang::kirim([
                            'tanggal' => now()->toDateString(),
                            'gudang_id' => $gudangId,
                            'customer_id' => null,
                            'catatan' => 'Barang keluar gudang oleh '.($user?->name ?? 'gudang'),
                        ], $unitIds, $user);

                        $dokumen++;
                        $keluar += count($unitIds);
                    } catch (ValidationException) {
                        // Unit sudah berubah status di antara render dan klik
                        // (mis. orang lain mengirimnya lebih dulu). Bukan
                        // kegagalan batch — sisanya tetap jalan.
                        $gagal += count($unitIds);
                    }
                }

                Notification::make()
                    ->title(match (true) {
                        $keluar > 0 => $keluar.' unit keluar gudang'
                            .($dokumen > 1 ? " ({$dokumen} dokumen)" : '')
                            .($dilewati > 0 ? ", {$dilewati} dilewati" : '')
                            .($gagal > 0 ? ", {$gagal} gagal" : ''),
                        $gagal > 0 => 'Gagal mengeluarkan unit — coba muat ulang halaman',
                        default => 'Tidak ada unit yang bisa dikeluarkan',
                    })
                    ->status($keluar > 0 ? 'success' : 'danger')
                    ->send();
            });
    }

    /** Keluar gudang = staf gudang pemilik unit itu, atau yang melihat semua. */
    private static function bolehKeluar(Unit $unit, ?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if ($user->bolehLihatSemua()) {
            return true;
        }

        if ($user->role === Role::Gudang) {
            return $user->gudang_id !== null
                && (int) $user->gudang_id === (int) $unit->gudang_id;
        }

        // Supervisor mengawasi lintas gudang, jadi tidak dikunci ke satu gudang.
        return $user->role === Role::Supervisor;
    }
}
