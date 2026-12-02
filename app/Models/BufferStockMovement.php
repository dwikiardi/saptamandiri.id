<?php

namespace App\Models;

use App\Enums\TipeMutasiBuffer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat perubahan stok buffer (Plan §2).
 *
 * Ditulis otomatis oleh App\Support\PengambilanBuffer. Tidak ada form yang
 * menulis ke tabel ini langsung — kalau bisa diketik manual, ia berhenti jadi
 * jejak audit dan berubah jadi kolom yang bisa dibengkokkan.
 */
#[Fillable([
    'buffer_stock_id',
    'gudang_id',
    'barang_id',
    'barang_varian_id',
    'tipe',
    'qty',
    'qty_sebelum',
    'qty_sesudah',
    'tanggal',
    'no_po_pabrik',
    'no_dokumen',
    'buffer_request_id',
    'kode_gb_awal',
    'kode_gb_akhir',
    'catatan',
    'user_id',
])]
class BufferStockMovement extends Model
{
    /**
     * @return BelongsTo<BufferStock, $this>
     */
    public function stok(): BelongsTo
    {
        return $this->belongsTo(BufferStock::class, 'buffer_stock_id');
    }

    /**
     * @return BelongsTo<Barang, $this>
     */
    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class);
    }

    /**
     * @return BelongsTo<BarangVarian, $this>
     */
    public function varian(): BelongsTo
    {
        return $this->belongsTo(BarangVarian::class, 'barang_varian_id');
    }

    /**
     * @return BelongsTo<Gudang, $this>
     */
    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    /**
     * @return BelongsTo<BufferRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(BufferRequest::class, 'buffer_request_id');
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
            'tipe' => TipeMutasiBuffer::class,
            'tanggal' => 'date',
            'qty' => 'integer',
            'qty_sebelum' => 'integer',
            'qty_sesudah' => 'integer',
        ];
    }
}
