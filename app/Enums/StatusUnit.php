<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Siklus hidup satu unit aset.
 *
 * Alur baru: Menunggu Verifikasi Gudang → Ready → Dikirim (ekspedisi) →
 * Terjual / kembali Ready → Menunggu Admin → Completed.
 */
enum StatusUnit: string implements HasColor, HasLabel
{
    case MenungguVerifikasi = 'menunggu_verifikasi';
    case Ready = 'ready';
    case Dikirim = 'dikirim';
    case Terjual = 'terjual';
    case MenungguAdmin = 'menunggu_admin';
    case Completed = 'completed';

    public function getLabel(): string
    {
        return match ($this) {
            self::MenungguVerifikasi => 'Menunggu Verifikasi Gudang',
            self::Ready => 'Ready di Gudang',
            self::Dikirim => 'Dikirim ke Client',
            self::Terjual => 'Terjual',
            self::MenungguAdmin => 'Menunggu Proses Pembayaran',
            self::Completed => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::MenungguVerifikasi => 'warning',
            self::Ready => 'info',
            self::Dikirim => 'info',
            self::Terjual => 'warning',
            self::MenungguAdmin => 'warning',
            self::Completed => 'success',
        };
    }

    /** Unit masih dihitung sebagai aset (belum terjual). */
    public function masihAset(): bool
    {
        return in_array($this, [self::MenungguVerifikasi, self::Ready, self::Dikirim], true);
    }

    /** Sudah terjual tetapi blok admin belum lengkap. */
    public function perluTindakanAdmin(): bool
    {
        return in_array($this, [self::Terjual, self::MenungguAdmin], true);
    }

    /** Boleh ditawarkan / ditandai terjual. */
    public function bolehDijual(): bool
    {
        return $this === self::Ready;
    }

    /** Belum dicek staf gudang tujuan. */
    public function menungguVerifikasiGudang(): bool
    {
        return $this === self::MenungguVerifikasi;
    }
}
