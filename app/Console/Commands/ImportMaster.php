<?php

namespace App\Console\Commands;

use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Customer;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Perantara;
use App\Models\Setting;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Console\Command;

/**
 * Impor data master SMI (Plan §F1).
 *
 * Semua data bersumber dari database/data/*.json, hasil normalisasi
 * /root/smi-project/source/*.json. Idempotent — aman dijalankan berulang.
 */
class ImportMaster extends Command
{
    protected $signature = 'smi:import-master';

    protected $description = 'Impor data master SMI (barang, marketing, gudang, PT/RS, perantara, tarif)';

    public function handle(): int
    {
        $this->components->info('Mengimpor data master SMI…');

        $this->call('db:seed', [
            '--class' => MasterDataSeeder::class,
            '--force' => true,
        ]);

        $this->newLine();
        $this->components->twoColumnDetail('<fg=gray>Master</>', '<fg=gray>Jumlah</>');
        $this->components->twoColumnDetail('Gudang', (string) Gudang::count());
        $this->components->twoColumnDetail('Marketing', (string) Marketing::count());
        $this->components->twoColumnDetail('Barang', (string) Barang::count());
        $this->components->twoColumnDetail('Varian barang', (string) BarangVarian::count());
        $this->components->twoColumnDetail('PT / RS', (string) Customer::count());
        $this->components->twoColumnDetail('Perantara', (string) Perantara::count());
        $this->components->twoColumnDetail('Pengaturan tarif', (string) Setting::count());

        $this->newLine();
        $this->components->info('Selesai.');

        return self::SUCCESS;
    }
}
