<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris rincian pengambilan buffer (Plan §2).
 *
 * RT/LT/Univ dan size sengaja TIDAK disimpan sebagai teks di sini — dibaca dari
 * `varian`. Kalau master ukuran diperbaiki, riwayat lama ikut benar dengan
 * sendirinya; kalau disalin, riwayat akan terus menampilkan salah ketik lama.
 */
#[Fillable([
    'buffer_request_id',
    'barang_id',
    'barang_varian_id',
    'rt_lt_univ',
    'size',
    'no_po_pabrik',
    'lot_number',
    'qty',
    'qty_diterima',
    'kode_gb_awal',
    'kode_gb_akhir',
])]
class BufferRequestItem extends Model
{
    /**
     * @return BelongsTo<BufferRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(BufferRequest::class, 'buffer_request_id');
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
     * "GB-00021 – GB-00030", atau satu kode bila qty = 1.
     */
    public function rentangKode(): string
    {
        if (blank($this->kode_gb_awal)) {
            return '—';
        }

        return $this->kode_gb_awal === $this->kode_gb_akhir
            ? (string) $this->kode_gb_awal
            : $this->kode_gb_awal.' – '.$this->kode_gb_akhir;
    }

    /**
     * Jumlah pcs yang benar-benar diterima gudang tujuan.
     *
     * `null` = belum diverifikasi. Setelah staf gudang tujuan mencocokkan,
     * angkanya bisa sama dengan `qty` (cocok) atau berbeda (selisih).
     */
    public function selisih(): ?int
    {
        return $this->qty_diterima === null ? null : $this->qty_diterima - $this->qty;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'qty_diterima' => 'integer',
        ];
    }
}
