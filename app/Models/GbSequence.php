<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Counter Kode GB (Plan §1.4).
 *
 * Hanya berisi satu baris (id = 1) dan dikunci saat pengambilan nomor.
 * Lihat App\Support\KodeGb.
 */
#[Fillable(['last_number'])]
class GbSequence extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }
}
