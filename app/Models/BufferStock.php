<?php

namespace App\Models;

use Database\Factories\BufferStockFactory;
use App\Enums\GudangTipe;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stok buffer — angka per produk+varian per gudang buffer (Plan §2).
 *
 * `qty` di sini BUKAN kolom yang boleh diisi bebas. Satu-satunya jalur yang
 * sah untuk mengubahnya adalah App\Support\PengambilanBuffer, yang selalu
 * mengunci barisnya (lockForUpdate) dan menulis baris riwayat ke
 * `buffer_stock_movements` dalam transaksi yang sama.
 */
#[Fillable(['gudang_id', 'barang_id', 'barang_varian_id', 'qty'])]
class BufferStock extends Model
{
    /** @use HasFactory<BufferStockFactory> */
    use HasFactory;

    /**
     * Stok tersedia untuk satu varian di satu gudang buffer.
     *
     * Dipakai form pengambilan untuk menampilkan angka yang bergerak (form-nya
     * me-refresh komponen tiap 5 detik), jadi angkanya dibaca langsung dari
     * database — bukan dari snapshot yang dipegang halaman.
     *
     * Baris yang belum ada = stok 0, bukan error: varian yang belum pernah
     * masuk buffer memang belum punya barisnya.
     */
    public static function qtyUntuk(?int $gudangId, ?int $varianId): int
    {
        if (blank($gudangId) || blank($varianId)) {
            return 0;
        }

        return (int) (static::query()
            ->where('gudang_id', $gudangId)
            ->where('barang_varian_id', $varianId)
            ->value('qty') ?? 0);
    }

    /**
     * Pastikan baris stok (qty 0) ada untuk satu varian di semua gudang buffer
     * aktif — supaya daftar Gudang Buffer Stock menampilkan SEMUA barang, bukan
     * hanya yang pernah masuk. Tanpa ini, varian yang stoknya masih kosong tidak
     * punya baris dan hilang dari layar, padahal justru barang itulah yang perlu
     * dipantau sampai barang masuk.
     *
     * Idempoten (insertOrIgnore) — aman dipanggil berkali-kali.
     */
    public static function pastikanBarisVarian(int $varianId): void
    {
        $varian = BarangVarian::query()->find($varianId);

        if ($varian === null || ! $varian->aktif) {
            return;
        }

        $gudangIds = Gudang::query()
            ->where('tipe', GudangTipe::Buffer)
            ->where('aktif', true)
            ->pluck('id');

        foreach ($gudangIds as $gudangId) {
            // firstOrCreate, bukan insertOrIgnore: di sqlite tes insertOrIgnore
            // tetap menabrak unique index alih-alih diam; firstOrCreate membaca
            // dulu dan hanya menulis bila benar-benar belum ada. Race diserahkan
            // ke unique index yang sudah ada di tabel produksi.
            static::query()->firstOrCreate(
                ['gudang_id' => $gudangId, 'barang_varian_id' => $varian->id],
                ['barang_id' => $varian->barang_id, 'qty' => 0],
            );
        }
    }

    /**
     * Pastikan baris stok (qty 0) ada untuk SEMUA varian aktif di satu gudang
     * buffer — dipanggil saat gudang buffer baru dibuat/diaktifkan.
     */
    public static function pastikanBarisGudang(int $gudangId): void
    {
        $gudang = Gudang::query()->find($gudangId);

        if ($gudang === null || $gudang->tipe !== GudangTipe::Buffer || ! $gudang->aktif) {
            return;
        }

        foreach (BarangVarian::query()->where('aktif', true)->get(['id', 'barang_id']) as $varian) {
            static::query()->firstOrCreate(
                ['gudang_id' => $gudang->id, 'barang_varian_id' => $varian->id],
                ['barang_id' => $varian->barang_id, 'qty' => 0],
            );
        }
    }

    /**
     * @return BelongsTo<Gudang, $this>
     */
    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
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
     * @return HasMany<BufferStockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(BufferStockMovement::class)->orderByDesc('tanggal')->orderByDesc('id');
    }

    /**
     * Nilai stok pada harga jual (qty × price list varian).
     *
     * Memakai harga master SEKARANG, bukan snapshot — ini pertanyaan "berapa
     * nilai barang yang masih menumpuk di buffer hari ini", bukan laporan
     * historis. Nilai historis sudah terkunci di snapshot harga tiap unit.
     */
    public function nilaiStok(): float
    {
        return $this->qty * (float) ($this->varian?->price_list ?? 0);
    }

    /**
     * "E-LIFE Daily Oa Knee Brace — MWKFS03 — D1 Walker 11 inch (Short)"
     *
     * Dipakai di pesan validasi & judul modal supaya operator melihat nama yang
     * sama dengan yang tertulis di Excel, bukan id.
     */
    public function label(): string
    {
        $nama = $this->barang?->nama ?? 'Barang #'.$this->barang_id;
        $ukuran = $this->varian?->label();

        return $ukuran ? $nama.' — '.$ukuran : $nama;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
        ];
    }
}
