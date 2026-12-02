<?php

namespace App\Models;

use Database\Factories\BarangFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'keterangan', 'brand', 'no_reg_akl', 'masa_berlaku', 'hs_code', 'aktif'])]
class Barang extends Model
{
    /** @use HasFactory<BarangFactory> */
    use HasFactory;

    /**
     * @return HasMany<BarangVarian, $this>
     */
    public function varians(): HasMany
    {
        return $this->hasMany(BarangVarian::class);
    }

    /**
     * Baris stok buffer barang ini (satu baris per ukuran per gudang).
     *
     * @return HasMany<BufferStock, $this>
     */
    public function stokBuffer(): HasMany
    {
        return $this->hasMany(BufferStock::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'masa_berlaku' => 'date',
            'aktif' => 'boolean',
        ];
    }
}
