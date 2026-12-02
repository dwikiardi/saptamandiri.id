<?php

namespace Database\Seeders;

use App\Models\Unit;
use App\Models\UnitCabangDetail;
use Illuminate\Database\Seeder;

/**
 * Kolom lokal cabang Bali dari Excel (sheet `gudang bali,awan`).
 *
 * PENTING soal cakupan: dari 6 unit Bali di Excel, HANYA `GB-124` yang kolom
 * lokalnya terisi. Sisanya kosong. Jadi seeder ini sengaja hanya mengisi satu
 * baris — mengisi yang lain berarti mengarang angka.
 *
 * Nilai yang ada di Excel untuk GB-124:
 *   Harga Kejual = 5.374.500 · nama user = "gung duta" · ekspedisi = "Abah"
 *   (nama pasien, user fee, ekspedisi fee, marketing fee: kosong di Excel)
 *
 * Idempotent: `updateOrCreate` berdasarkan `unit_id`.
 */
class CabangBaliExcelSeeder extends Seeder
{
    public function run(): void
    {
        $unit = Unit::query()->where('kode_gb', 'GB-124')->first();

        if ($unit === null) {
            $this->command?->warn('GB-124 tidak ditemukan — jalankan aset:import-excel dulu.');

            return;
        }

        UnitCabangDetail::query()->updateOrCreate(
            ['unit_id' => $unit->id],
            [
                'harga_kejual' => 5374500,
                'nama_pasien' => null,
                'nama_user' => 'gung duta',
                'user_fee' => null,
                'ekspedisi' => 'Abah',
                'ekspedisi_fee' => null,
                'marketing_fee' => null,
            ],
        );

        $this->command?->info('Detail cabang Bali untuk GB-124 siap.');
    }
}
