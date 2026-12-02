<?php

namespace Database\Seeders;

use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Customer;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Perantara;
use App\Models\Setting;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Impor seluruh data master SMI dari database/data/*.json.
 *
 * Idempotent: aman dijalankan berulang di produksi. Kunci pencocokan memakai
 * kolom natural (nama) atau `sumber_no` (nomor baris Excel) supaya data yang
 * sudah ada diperbarui, bukan diduplikasi.
 */
class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedGudangs();
        $this->seedMarketings();
        $this->seedBarangs();
        $this->seedCustomers();
        $this->seedPerantaras();
        $this->seedSettings();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function data(string $nama): array
    {
        $path = database_path("data/{$nama}.json");

        if (! is_file($path)) {
            throw new RuntimeException("Berkas data master tidak ditemukan: {$path}");
        }

        $isi = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        return is_array($isi) ? $isi : [];
    }

    private function seedGudangs(): void
    {
        foreach ($this->data('gudangs') as $baris) {
            Gudang::updateOrCreate(['nama' => $baris['nama']], $baris);
        }
    }

    private function seedMarketings(): void
    {
        foreach ($this->data('marketings') as $baris) {
            Marketing::updateOrCreate(['nama' => $baris['nama']], $baris);
        }
    }

    private function seedBarangs(): void
    {
        foreach ($this->data('barangs') as $produk) {
            /** @var array<int, array<string, mixed>> $varians */
            $varians = $produk['varians'] ?? [];
            unset($produk['varians']);

            $barang = Barang::updateOrCreate(['nama' => $produk['nama']], $produk);

            foreach ($varians as $varian) {
                BarangVarian::updateOrCreate(
                    ['sumber_no' => $varian['sumber_no']],
                    $varian + ['barang_id' => $barang->id],
                );
            }
        }
    }

    private function seedCustomers(): void
    {
        foreach ($this->data('customers') as $baris) {
            Customer::updateOrCreate(['sumber_no' => $baris['sumber_no']], $baris);
        }
    }

    private function seedPerantaras(): void
    {
        foreach ($this->data('perantaras') as $baris) {
            Perantara::updateOrCreate(['nama' => $baris['nama']], $baris);
        }
    }

    /**
     * firstOrCreate: nilai tarif yang sudah diubah admin TIDAK ditimpa.
     */
    private function seedSettings(): void
    {
        foreach (Setting::DEFAULTS as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
