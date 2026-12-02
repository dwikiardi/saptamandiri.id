<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Detail lokal unit di cabang (kolom yang hanya ada di sheet `gudang bali,awan`).
 */
#[Fillable([
    'unit_id', 'harga_kejual', 'nama_pasien',
    'nama_user', 'user_fee', 'ekspedisi', 'ekspedisi_fee', 'marketing_fee',
])]
class UnitCabangDetail extends Model
{
    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'harga_kejual' => 'decimal:2',
            'user_fee' => 'decimal:2',
            'ekspedisi_fee' => 'decimal:2',
            'marketing_fee' => 'decimal:2',
        ];
    }
}
