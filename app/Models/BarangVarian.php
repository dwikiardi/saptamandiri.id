<?php

namespace App\Models;

use Database\Factories\BarangVarianFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'barang_id', 'kode_varian', 'nama_varian', 'size', 'tipe_excel',
    'price_list', 'setor_smi', 'harga_pokok', 'harga_beli_usd', 'profit_smi',
    'stock_tipis', 'stock_warning', 'stock_aman',
    'sumber_no', 'aktif',
])]
class BarangVarian extends Model
{
    /** @use HasFactory<BarangVarianFactory> */
    use HasFactory;

    /**
     * Warna kolom "Status Stock" di layar buffer, mengikuti ambang per varian
     * yang diisi admin (angka Excel: kolom Stock Tipis/Warning/Stock Aman).
     *
     * Batasnya inklusif di kedua sisi: sisa 7 dengan ambang tipis 7 masih
     * dihitung tipis — itu memang arti "sisa 7 langsung merah" yang diminta.
     */
    public static function warnaStatus(int $qty, int $tipis, int $warning): string
    {
        if ($qty <= $tipis) {
            return 'danger';
        }

        if ($qty <= $warning) {
            return 'warning';
        }

        return 'success';
    }

    /**
     * Label status yang sepadan dengan warnaStatus() — dipakai sebagai teks
     * kolom, karena warna saja tidak terbaca oleh yang buta warna / screen
     * reader.
     */
    public static function labelStatus(int $qty, int $tipis, int $warning): string
    {
        return match (self::warnaStatus($qty, $tipis, $warning)) {
            'danger' => 'Stock Tipis',
            'warning' => 'Warning',
            default => 'Stock Aman',
        };
    }

    /**
     * @return BelongsTo<Barang, $this>
     */
    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class);
    }

    /**
     * Setor SMI = Price List − (Price List × % setor SMI).
     * Tarif diambil dari Setting, jadi bisa diubah admin tanpa deploy.
     */
    public function hitungSetorSmi(): float
    {
        $persen = Setting::angka(Setting::PERSEN_SETOR_SMI);

        return round((float) $this->price_list * (1 - $persen / 100));
    }

    /**
     * Profit SMI = Setor SMI − Harga Pokok.
     */
    public function hitungProfitSmi(): float
    {
        return round($this->hitungSetorSmi() - (float) $this->harga_pokok);
    }

    /**
     * setor_smi & profit_smi selalu dihitung ulang saat disimpan, sehingga
     * tidak mungkin menyimpang walau data masuk dari import, form, atau API.
     * Rumus ini sudah diverifikasi cocok 100% dengan 46 baris Excel sumber.
     */
    protected static function booted(): void
    {
        static::saving(function (BarangVarian $varian): void {
            $varian->setor_smi = $varian->hitungSetorSmi();
            $varian->profit_smi = $varian->hitungProfitSmi();
        });

        // Varian baru/aktif kembali harus langsung punya baris stok 0 di setiap
        // gudang buffer, supaya ia muncul di daftar Gudang Buffer Stock sejak
        // hari pertama — bukan baru muncul setelah ada barang masuk.
        static::saved(function (BarangVarian $varian): void {
            if ($varian->aktif) {
                BufferStock::pastikanBarisVarian((int) $varian->id);
            }
        });
    }

    /**
     * Label untuk dropdown: "MAF0002 — AFO Leaf Spring (RT/S)".
     *
     * Tipe + ukuran WAJIB ikut: satu kode sekarang dipakai seluruh ukurannya
     * (MAF0002 = RT/LT × S/M/L/XL), jadi kode saja tidak cukup untuk memilih
     * baris stok yang benar.
     */
    public function label(): string
    {
        $ukuran = trim(($this->tipe_excel ?? '').'/'.($this->size ?? ''), '/');

        return trim($this->kode_varian.' — '.$this->nama_varian.($ukuran ? ' ('.$ukuran.')' : ''), ' —');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_list' => 'decimal:2',
            'setor_smi' => 'decimal:2',
            'harga_pokok' => 'decimal:2',
            'harga_beli_usd' => 'decimal:2',
            'profit_smi' => 'decimal:2',
            'aktif' => 'boolean',
        ];
    }
}
