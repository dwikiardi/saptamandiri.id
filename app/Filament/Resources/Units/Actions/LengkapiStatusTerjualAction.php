<?php

namespace App\Filament\Resources\Units\Actions;

use App\Enums\Role;
use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Filament\Resources\Units\Schemas\BlokPenjualan;
use App\Models\Unit;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Langkah admin: "Status Terjual Alat" — kolom V–AG di Excel.
 *
 * Gudang sudah menandai terjual; unit kini `menunggu_admin` dengan pembayaran
 * `blm_diproses`. Di tahap ini ADMIN mengisi PPN, tim/leader, skema + total
 * transfer, invoice RS, atau data donasi — persis kolom yang di Excel
 * keterangannya "admin yang isi".
 *
 * Setelah lengkap, barulah uangnya menjadi tagihan SALES: pembayaran pindah
 * ke `menunggu_setoran`. Tanpa langkah ini, unit langsung muncul sebagai
 * "menunggu pembayaran sales" padahal angkanya belum ada yang menghitung.
 */
final class LengkapiStatusTerjualAction
{
    public static function make(): Action
    {
        return Action::make('lengkapiStatusTerjual')
            ->label('Lengkapi Status Terjual')
            ->icon(Heroicon::OutlinedCalculator)
            ->color('info')
            ->modalHeading(fn (Unit $record): string => "Lengkapi Status Terjual — {$record->kode_gb}")
            ->modalDescription('Isi kolom penjualan yang di Excel dikerjakan admin. Setelah lengkap, unit menjadi tagihan sales.')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Simpan — tagih ke sales')
            ->fillForm(function (Unit $record): array {
                // Nilai Invoice = acuan awal dari GB ini sendiri, bukan isian
                // kosong: pakai nilai yang tersimpan, kalau belum ada pakai
                // Setor SMI GB itu. Tetap bisa diubah admin sebelum simpan.
                $nilaiInvoice = $record->nilai_invoice ?? $record->setor_smi;

                // Turunan (PPN, tim, total) dihitung dari salinan yang TIDAK
                // disimpan, supaya modal terbuka sudah berisi angka — bukan nol
                // menunggu admin menyentuh field. Rumusnya tetap milik Unit.
                $pratinjau = clone $record;
                $pratinjau->forceFill(['nilai_invoice' => $nilaiInvoice]);
                $pratinjau->hitungBlok();

                return [
                // price_list & setor_smi bukan field form, tapi dipakai
                // hitungUlang() untuk pratinjau PPN/total.
                'price_list' => $record->price_list,
                'setor_smi' => $record->setor_smi,
                'via' => $record->via?->value,
                'dengan_tim_leader' => (bool) $record->dengan_tim_leader,
                'customer_id' => $record->customer_id,
                'no_invoice' => $record->no_invoice,
                'nilai_invoice' => $nilaiInvoice,
                'nilai_ppn_11_reg' => $pratinjau->nilai_ppn_11_reg,
                'tim_leader_reg' => $pratinjau->tim_leader_reg,
                'total_ditransfer_reg' => $pratinjau->total_ditransfer_reg,
                'nilai_ppn_11_rs' => $pratinjau->nilai_ppn_11_rs,
                'tim_leader_rs' => $pratinjau->tim_leader_rs,
                'total_ditransfer_rs' => $pratinjau->total_ditransfer_rs,
                'ppn_rs_manual' => (bool) $record->ppn_rs_manual,
                'ke_dokter_siapa' => $record->ke_dokter_siapa,
                'harga_yang_dibayar' => $record->harga_yang_dibayar,
                'catatan' => $record->catatan,
                ];
            })
            // Buang dua field pembayaran dari blok admin: status pembayaran di
            // sini TIDAK dipilih admin — hasilnya ditentukan langkah ini
            // (BelumDiproses → MenungguSetoran), dan tanggal transfer diisi
            // sales saat menyerahkan bukti.
            ->schema(array_values(array_filter(
                BlokPenjualan::lengkapiAdmin(),
                fn ($komponen): bool => ! in_array(
                    $komponen->getName(),
                    ['status_pembayaran', 'tgl_transfer_ke_smi'],
                    true,
                ),
            )))
            ->visible(fn (Unit $record): bool => self::boleh($record))
            ->action(function (Unit $record, array $data): void {
                // Pengaman server: unit yang sudah dilengkapi tidak ditulis ulang.
                if (! $record->menungguIsianAdmin()) {
                    Notification::make()
                        ->title("{$record->kode_gb} sudah dilengkapi admin")
                        ->warning()
                        ->send();

                    return;
                }

                $record->fill([
                    'via' => $data['via'] ?? $record->via,
                    'dengan_tim_leader' => (bool) ($data['dengan_tim_leader'] ?? false),
                    'customer_id' => $data['customer_id'] ?? null,
                    'no_invoice' => $data['no_invoice'] ?? null,
                    'nilai_invoice' => $data['nilai_invoice'] ?? null,
                    'ppn_rs_manual' => (bool) ($data['ppn_rs_manual'] ?? false),
                    'nilai_ppn_11_rs' => $data['nilai_ppn_11_rs'] ?? null,
                    'ke_dokter_siapa' => $data['ke_dokter_siapa'] ?? null,
                    'harga_yang_dibayar' => $data['harga_yang_dibayar'] ?? null,
                    'catatan' => $data['catatan'] ?? $record->catatan,
                ]);

                $record->save();      // hitungBlok() jalan di saving()
                $record->refresh();

                if (! $record->blokAdminLengkap()) {
                    // Angka belum lengkap: jangan tagih sales dulu.
                    Notification::make()
                        ->title('Data penjualan belum lengkap')
                        ->body('Lengkapi PPN, skema, dan total transfer sebelum menagih sales.')
                        ->warning()
                        ->send();

                    return;
                }

                // Donasi tidak pernah masuk jalur transfer.
                $record->fill([
                    'status_pembayaran' => $record->via?->value === 'donasi'
                        ? StatusPembayaran::SudahTransfer
                        : StatusPembayaran::MenungguSetoran,
                ])->save();

                Notification::make()
                    ->title("{$record->kode_gb} lengkap — siap ditagih ke sales")
                    ->success()
                    ->send();
            });
    }

    private static function boleh(Unit $record): bool
    {
        $user = auth()->user();

        if (! $user instanceof \App\Models\User) {
            return false;
        }

        // Khusus admin/finance — sales tidak melengkapi data admin.
        $admin = $user->bolehVerifikasiPembayaran()
            || $user->bolehLihatSemua();

        return $admin
            && $record->menungguIsianAdmin();
    }
}
