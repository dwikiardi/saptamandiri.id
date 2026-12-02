<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status dokumen pengambilan buffer.
 *
 * Verifikasinya ada di UJUNG PENERIMA, bukan di ujung pengirim. Staf gudang
 * buffer tidak perlu minta izin untuk mengeluarkan barang miliknya — dia yang
 * memegang stoknya dan dia yang tahu jumlahnya. Yang perlu memastikan adalah
 * gudang yang MENERIMA: "barang yang masuk ini benar sesuai form, jumlahnya
 * benar?" Itu pertanyaan yang hanya bisa dijawab orang yang memegang barangnya.
 *
 * Karena itu alurnya:
 *
 *   Dikirim  →  Diterima   (staf gudang tujuan cocok: barang & jumlah sesuai)
 *            ↘  Selisih    (tidak cocok → admin/supervisor yang memutuskan)
 *
 * Tidak ada status "menunggu persetujuan" di sisi buffer, dan itu disengaja:
 * memotong stok buffer adalah keputusan pemilik stok, sementara memverifikasi
 * barang datang adalah pekerjaan penerima. Dua hal berbeda, dua orang berbeda.
 */
enum BufferRequestStatus: string implements HasColor, HasLabel
{
    case Dikirim = 'dikirim';
    case Diterima = 'diterima';
    case Selisih = 'selisih';

    public function getLabel(): string
    {
        return match ($this) {
            self::Dikirim => 'Menunggu Verifikasi Gudang',
            self::Diterima => 'Diterima & Dicek',
            self::Selisih => 'Selisih — Perlu Keputusan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Dikirim => 'warning',
            self::Diterima => 'success',
            self::Selisih => 'danger',
        };
    }

    /**
     * Masih menunggu staf gudang tujuan mencocokkan barang dengan form.
     */
    public function menungguVerifikasi(): bool
    {
        return $this === self::Dikirim;
    }

    /**
     * Barangnya tidak cocok dengan form — unit masih tertahan, admin yang
     * memutuskan diterima apa adanya atau dibatalkan.
     */
    public function bermasalah(): bool
    {
        return $this === self::Selisih;
    }
}
