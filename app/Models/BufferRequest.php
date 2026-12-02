<?php

namespace App\Models;

use App\Enums\BufferRequestStatus;
use App\Support\KodePengambilanBuffer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Form Pengambilan Buffer Stock (Plan §2).
 *
 * Satu baris = satu dokumen. Rinciannya di BufferRequestItem.
 *
 * Pembatalan TIDAK boleh lewat `delete()` biasa: unit yang sudah lahir dan stok
 * yang sudah terpotong harus dikembalikan bersamaan. Selalu pakai
 * App\Support\PengambilanBuffer::batalkan().
 *
 * Verifikasi dokumen ini dilakukan di UJUNG PENERIMA (staf gudang siap edar yang
 * menerima barangnya), bukan di ujung pengirim. Lihat BufferRequestStatus.
 */
#[Fillable([
    'no',
    'tanggal',
    'no_po_pabrik',
    'lot_number',
    'gudang_buffer_id',
    'gudang_siap_edar_id',
    'lap_gudang_buffer',
    'lap_gudang_siap_edar',
    'catatan',
    'user_id',
    'petugas_id',
    'status',
    'verified_at',
    'verified_by_id',
    'catatan_verifikasi',
    'catatan_selisih',
])]
class BufferRequest extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        // Nomor dokumen K02.01.26 dipesan saat CREATING (sebelum insert) karena
        // harus lewat counter ber-lock — pola turunan id dulu (BR-00001) tidak
        // bisa reset tahunan. PengambilanBuffer::simpan() membungkusnya dalam
        // transaksi, jadi kunci counter ikut transaksi dokumen yang sama.
        static::creating(function (BufferRequest $request): void {
            $request->user_id ??= Auth::id();

            if (blank($request->no)) {
                $request->no = KodePengambilanBuffer::untukTanggal($request->tanggal ?? now());
            }
        });
    }

    /**
     * @return HasMany<BufferRequestItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BufferRequestItem::class);
    }

    /**
     * @return HasMany<BufferStockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(BufferStockMovement::class);
    }

    /**
     * @return BelongsTo<Gudang, $this>
     */
    public function gudangBuffer(): BelongsTo
    {
        return $this->belongsTo(Gudang::class, 'gudang_buffer_id');
    }

    /**
     * @return BelongsTo<Gudang, $this>
     */
    public function gudangSiapEdar(): BelongsTo
    {
        return $this->belongsTo(Gudang::class, 'gudang_siap_edar_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Orang yang MENYERAHKAN barang menurut form — bisa berbeda dari akun yang
     * menekan simpan (`pencatat`). Dipisah supaya jejak audit akun tetap utuh
     * walau petugasnya dipilih manual.
     *
     * @return BelongsTo<User, $this>
     */
    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    /**
     * Total pcs seluruh item — angka yang dipakai di daftar dokumen.
     *
     * Dihitung lewat query, bukan `$this->items->sum()`, supaya tidak diam-diam
     * memuat seluruh relasi saat kolom tabel dibaca.
     */
    protected function totalPcs(): Attribute
    {
        return Attribute::make(
            get: fn (): int => (int) $this->items()->sum('qty'),
        );
    }

    /**
     * Staf gudang tujuan yang mencocokkan barang datang dengan form ini.
     *
     * @return BelongsTo<User, $this>
     */
    public function pemeriksa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_id');
    }

    /**
     * Masih menunggu staf gudang tujuan mencocokkan barang dengan form.
     */
    public function menungguVerifikasi(): bool
    {
        return $this->status === BufferRequestStatus::Dikirim;
    }

    /**
     * Barang datang tidak cocok dengan form — unitnya masih tertahan.
     */
    public function bermasalah(): bool
    {
        return $this->status === BufferRequestStatus::Selisih;
    }

    /**
     * Jumlah pcs yang BENAR-BENAR diterima gudang tujuan.
     *
     * Sebelum diverifikasi nilainya masih null, jadi angka yang dipakai untuk
     * laporan adalah `qty` (yang dikirim). Setelah diverifikasi, selisihnya
     * terlihat dari perbandingan `qty` vs `qty_diterima` per baris.
     */
    protected function totalPcsDiterima(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => $this->items()
                ->whereNotNull('qty_diterima')
                ->exists()
                ? (int) $this->items()->sum('qty_diterima')
                : null,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'lap_gudang_buffer' => 'boolean',
            'lap_gudang_siap_edar' => 'boolean',
            'status' => BufferRequestStatus::class,
            'verified_at' => 'datetime',
        ];
    }
}
