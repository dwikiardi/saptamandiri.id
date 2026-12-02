<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Counter tahunan nomor pengambilan buffer.
 *
 * Hanya ada satu baris (`id = 1`): `last_keluar` (K…) dan `last_masuk` (M…)
 * keduanya kembali ke nol saat tahun berubah. Baris dikunci di dalam
 * transaksi, lihat `KodePengambilanBuffer`.
 */
#[Fillable(['tahun', 'last_keluar', 'last_masuk'])]
class BufferRequestSequence extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'last_keluar' => 'integer',
            'last_masuk' => 'integer',
        ];
    }
}
