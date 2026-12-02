<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum Role: string implements HasColor, HasLabel
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Gudang = 'gudang';
    case Marketing = 'marketing';
    case Supervisor = 'supervisor';
    case Logistik = 'logistik';

    public function getLabel(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Admin (Finance)',
            self::Gudang => 'Gudang',
            self::Marketing => 'Sales',
            self::Supervisor => 'Supervisor',
            self::Logistik => 'Ekspedisi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::SuperAdmin => 'danger',
            self::Admin => 'warning',
            self::Gudang => 'info',
            self::Marketing => 'success',
            self::Supervisor => 'secondary',
            self::Logistik => 'gray',
        };
    }

    /** Hanya Super Admin yang boleh melihat & mengubah seluruh data serta menghapus. */
    public function melihatSemua(): bool
    {
        return $this === self::SuperAdmin;
    }
}
