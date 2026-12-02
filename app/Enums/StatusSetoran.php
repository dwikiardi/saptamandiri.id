<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status dokumen setoran (ID ST-xxxxx).
 *
 * Pending     → dokumen tagihan lama yang belum disetorkan.
 * Diajukan    → sales sudah transfer + menyerahkan (bukti opsional); menunggu
 *               admin memverifikasi. GB di dalamnya berstatus menunggu_verifikasi.
 * Lunas       → bukti diverifikasi admin, semua GB terkait selesai.
 */
enum StatusSetoran: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Diajukan = 'diajukan';
    case Lunas = 'lunas';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Setoran',
            self::Diajukan => 'Menunggu Verifikasi Setoran',
            self::Lunas => 'Sudah Setor',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Diajukan => 'info',
            self::Lunas => 'success',
        };
    }
}
