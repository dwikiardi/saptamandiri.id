<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status pembayaran unit terjual.
 *
 * Alur sesuai Excel klien — EMPAT langkah:
 *
 *   blm_diproses        — gudang baru menandai terjual; ADMIN belum
 *                         melengkapi status terjual alat (PPN, invoice,
 *                         skema transfer). Masih kerja admin, bukan sales.
 *   menunggu_setoran    — data admin sudah lengkap; SALES belum
 *                         menyerahkan uangnya. Ini yang menagih sales.
 *   menunggu_verifikasi — sales sudah menyerahkan transfer + bukti; giliran
 *                         ADMIN memeriksa bukti & menutup tiket.
 *   sudah_transfer      — admin sudah memverifikasi. Unit selesai.
 *
 * `blm_transfer` dipertahankan untuk unit lama; maknanya sama dengan
 * "menunggu pembayaran sales".
 */
enum StatusPembayaran: string implements HasColor, HasLabel
{
    case BelumTransfer = 'blm_transfer';
    /** Internal saja: admin belum melengkapi blok terjual. Tidak pernah jadi pilihan form. */
    case BelumDiproses = 'blm_diproses';
    case MenungguSetoran = 'menunggu_setoran';
    case MenungguVerifikasi = 'menunggu_verifikasi';
    case SudahTransfer = 'sudah_transfer';

    /**
     * Sudah diserahkan sales, belum diverifikasi admin.
     */
    public function menungguVerifikasi(): bool
    {
        return $this === self::MenungguVerifikasi;
    }

    /**
     * Pilihan status pembayaran untuk form/dropdown user.
     * Hanya dua: kosong berarti admin belum mengisi blok terjual.
     *
     * @return array<string, string>
     */
    public static function opsiTransfer(): array
    {
        return [
            self::BelumTransfer->value => 'blm transfer',
            self::SudahTransfer->value => 'sudah transfer',
        ];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::BelumTransfer => 'Menunggu Pembayaran Sales',
            self::BelumDiproses => 'Belum Diisi Admin',
            self::MenungguSetoran => 'Menunggu Pembayaran Sales',
            self::MenungguVerifikasi => 'Sudah Transfer (Menunggu Approval)',
            self::SudahTransfer => 'Sudah Transfer',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::BelumTransfer => 'warning',
            self::BelumDiproses => 'gray',
            self::MenungguSetoran => 'warning',
            self::MenungguVerifikasi => 'info',
            self::SudahTransfer => 'success',
        };
    }
}
