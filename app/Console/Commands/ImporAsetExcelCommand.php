<?php

namespace App\Console\Commands;

use App\Models\Unit;
use Database\Seeders\ImportAsetExcelSeeder;
use Illuminate\Console\Command;

/**
 * Impor / batalkan impor 13 unit aset dari Excel klien.
 *
 * Dipisah dari `db:seed` supaya bisa dijalankan di produksi tanpa risiko
 * menimpa data master, dan supaya ada jalan pulang yang jelas kalau angkanya
 * ternyata salah.
 *
 *   php artisan aset:import-excel           -> impor (idempotent)
 *   php artisan aset:import-excel --undo    -> hapus 13 unit hasil impor
 *   php artisan aset:import-excel --dry-run -> hitung saja, tidak menyimpan
 */
class ImporAsetExcelCommand extends Command
{
    protected $signature = 'aset:import-excel
                            {--undo : Hapus unit hasil impor beserta mutasinya}
                            {--dry-run : Tampilkan rencana tanpa menyimpan}';

    protected $description = 'Impor data aset dari Excel klien (Kode GB asli GB-1234 … GB-3219)';

    public function handle(): int
    {
        if ($this->option('dry-run')) {
            $ada = Unit::withTrashed()
                ->where('catatan', ImportAsetExcelSeeder::CATATAN)
                ->pluck('kode_gb')
                ->all();

            $this->info('Rencana impor 13 unit: GB-1234, GB-124, GB-986, GB-2096,');
            $this->info('GB-3206, GB-3207, GB-3209, GB-3211, GB-3212, GB-3213,');
            $this->info('GB-3215, GB-3217, GB-3219');
            $this->newLine();
            $this->info('Sudah ada di database ('.count($ada).'): '.implode(', ', $ada));

            return self::SUCCESS;
        }

        if ($this->option('undo')) {
            return $this->undo();
        }

        $this->call('db:seed', [
            '--class' => ImportAsetExcelSeeder::class,
            '--force' => true,
        ]);

        $total = Unit::query()
            ->where('catatan', ImportAsetExcelSeeder::CATATAN)
            ->count();

        $this->newLine();
        $this->info("Total unit hasil impor sekarang: {$total}");

        return self::SUCCESS;
    }

    private function undo(): int
    {
        $units = Unit::query()
            ->where('catatan', ImportAsetExcelSeeder::CATATAN)
            ->get();

        if ($units->isEmpty()) {
            $this->warn('Tidak ada unit hasil impor yang bisa dihapus.');

            return self::SUCCESS;
        }

        $kode = $units->pluck('kode_gb')->all();

        foreach ($units as $unit) {
            $unit->mutasi()->delete();
        }

        // forceDelete: baris impor dibuang sungguhan supaya Kode GB-nya bisa
        // dipakai ulang kalau nanti impor diulang setelah sumber diperbaiki.
        // Soft delete akan menahan unique index `kode_gb` dan bikin impor ulang
        // gagal dengan error yang membingungkan.
        Unit::withTrashed()->whereIn('id', $units->pluck('id'))->forceDelete();

        $this->info('Dihapus '.count($kode).' unit impor: '.implode(', ', $kode));
        $this->info('Unit tersisa: '.Unit::query()->count());

        return self::SUCCESS;
    }
}
