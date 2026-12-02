<?php

namespace App\Models;

use App\Enums\TipeMutasi;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jejak audit perpindahan unit (Plan §2).
 *
 * F2 hanya menulis dua jenis secara otomatis: `masuk` saat unit dicatat dan
 * `terjual` saat gudang menandai terjual. Tabelnya sudah menyiapkan
 * `gudang_asal_id` / `gudang_tujuan_id` supaya konsep buffer stock (transit)
 * dan pengiriman antar cabang bisa ditambahkan tanpa mengubah skema.
 */
#[Fillable([
    'unit_id', 'tipe', 'gudang_asal_id', 'gudang_tujuan_id',
    'tanggal', 'user_id', 'catatan',
])]
class StockMovement extends Model
{
    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<Gudang, $this>
     */
    public function gudangAsal(): BelongsTo
    {
        return $this->belongsTo(Gudang::class, 'gudang_asal_id');
    }

    /**
     * @return BelongsTo<Gudang, $this>
     */
    public function gudangTujuan(): BelongsTo
    {
        return $this->belongsTo(Gudang::class, 'gudang_tujuan_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipe' => TipeMutasi::class,
            'tanggal' => 'date',
        ];
    }
}
