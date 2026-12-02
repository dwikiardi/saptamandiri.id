<?php

namespace App\Filament\Resources\Units\Actions;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\TipeMutasi;
use App\Enums\ViaPenjualan;
use App\Filament\Resources\Units\Schemas\BlokPenjualan;
use App\Models\Marketing;
use App\Models\Unit;
use App\Support\Pemberitahuan;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Langkah 2 flowchart klien: gudang menandai unit terjual.
 *
 * Yang terjadi setelah disimpan:
 * - status pindah ke `menunggu_admin` (masuk daftar kerja admin)
 * - `status_pembayaran` = `blm_diproses` — TAHAP ADMIN, belum ditagih ke
 *   sales. Sesuai Excel, kolom "Status Terjual Alat" (PPN, invoice, skema
 *   transfer) diisi admin dulu; baru setelah itu uangnya jadi tagihan sales.
 * - `tim` terisi otomatis dari master marketing, tidak diketik
 * - satu baris `stock_movements` tipe `terjual` tercatat sebagai jejak audit
 * - admin & supervisor dapat notifikasi lonceng: unit ini siap diproses
 *
 * Rumus uang TIDAK dihitung di sini — itu tugas admin di langkah 3. Tapi
 * Unit::hitungBlok() tetap jalan saat simpan, jadi begitu admin melengkapi
 * datanya, angka Regular/RS langsung konsisten.
 */
final class TandaiTerjualAction
{
    public static function make(): Action
    {
        return Action::make('tandaiTerjual')
            ->label('Tandai Terjual')
            ->icon(Heroicon::OutlinedShoppingCart)
            ->color('warning')
            ->modalHeading(fn (Unit $record): string => "Tandai Terjual — {$record->kode_gb}")
            ->modalDescription('Unit akan masuk daftar tunggu proses admin untuk dilengkapi data penjualannya.')
            ->modalSubmitActionLabel('Tandai Terjual')
            ->fillForm(fn (Unit $record): array => [
                'tgl_terjual' => $record->tgl_terjual ?? now(),
                'via' => $record->via?->value ?? ViaPenjualan::Regular->value,
                'marketing_id' => $record->marketing_id,
                'dengan_tim_leader' => $record->dengan_tim_leader,
                'catatan' => $record->catatan,
            ])
            ->schema(BlokPenjualan::tandaiTerjual())
            ->visible(function (Unit $record): bool {
                $user = \Illuminate\Support\Facades\Auth::user();
                $bolehTandai = $user instanceof \App\Models\User
                    && ($user->bolehLihatSemua() || in_array($user->role, [\App\Enums\Role::Gudang], true));

                return $bolehTandai && $record->status === StatusUnit::Ready;
            })
            ->action(function (Unit $record, array $data): void {
                // Hanya unit Ready yang boleh ditandai terjual — request basi
                // (halaman lama / klik dobel) tidak boleh mengulang transaksi.
                if ($record->status !== StatusUnit::Ready) {
                    Notification::make()
                        ->title("{$record->kode_gb} sudah diproses — bukan lagi unit Ready")
                        ->warning()
                        ->send();

                    return;
                }

                $marketing = Marketing::query()->find($data['marketing_id'] ?? null);

                $record->fill([
                    'tgl_terjual' => $data['tgl_terjual'],
                    'via' => $data['via'],
                    'marketing_id' => $data['marketing_id'] ?? null,
                    'tim' => $marketing?->tim?->value,
                    'dengan_tim_leader' => (bool) ($data['dengan_tim_leader'] ?? false),
                    'catatan' => $data['catatan'] ?? null,
                    'status' => StatusUnit::MenungguAdmin,
                    // Langsung "blm transfer": user hanya kenal dua status itu.
                    'status_pembayaran' => StatusPembayaran::BelumTransfer,
                ]);

                $record->save();

                $record->mutasi()->create([
                    'tipe' => TipeMutasi::Terjual,
                    'gudang_asal_id' => $record->gudang_id,
                    'tanggal' => $record->tgl_terjual,
                    'user_id' => Auth::id(),
                    'catatan' => 'Ditandai terjual oleh '.($record->via?->getLabel() ?? ''),
                ]);

                // Serah-terima ke admin: lonceng berbunyi walau admin sedang
                // tidak membuka panel, karena notifikasinya masuk database.
                Pemberitahuan::unitMenungguAdmin($record);
            })
            ->successNotificationTitle('Unit ditandai terjual — menunggu proses admin');
    }
}
