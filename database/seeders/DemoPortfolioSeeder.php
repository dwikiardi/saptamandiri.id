<?php

namespace Database\Seeders;

use App\Enums\StatusPembayaran;
use App\Enums\StatusSetoran;
use App\Enums\StatusUnit;
use App\Enums\TimMarketing;
use App\Enums\TipeMutasi;
use App\Enums\ViaPenjualan;
use App\Models\BarangVarian;
use App\Models\Customer;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Penjualan;
use App\Models\Setoran;
use App\Models\Unit;
use App\Models\UnitCabangDetail;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data demo untuk screenshot & portofolio.
 *
 * Pengaman: menolak jalan kalau nama database tidak mengandung "shot" atau
 * "demo", dan MENGHAPUS seluruh data transaksi di dalamnya. Jangan pernah
 * dijalankan di database produksi.
 *
 * Jalankan: php artisan db:seed --class=DemoPortfolioSeeder --force
 */
class DemoPortfolioSeeder extends Seeder
{
    public function run(): void
    {
        $db = DB::connection()->getDatabaseName();

        if (! str_contains($db, 'shot') && ! str_contains($db, 'demo')) {
            $this->command?->error("Ditolak: '{$db}' bukan database demo (nama wajib memuat 'shot'/'demo').");

            return;
        }

        DB::transaction(function (): void {
            foreach ([
                'unit_cabang_details', 'stock_movements', 'buffer_stock_movements',
                'buffer_request_items', 'buffer_requests', 'buffer_stocks',
                'setoran_items', 'setorans', 'pengiriman_items', 'pengirimans',
                'penjualans', 'targets', 'units',
            ] as $tabel) {
                DB::table($tabel)->delete();
            }

            $variants = BarangVarian::query()->get();
            $gudangs = Gudang::query()->where('tipe', 'siap_edar')->orderBy('id')->get();
            $marketings = Marketing::query()->orderBy('id')->get();
            $customers = Customer::query()->orderBy('id')->get();
            $users = User::query()->whereNotNull('gudang_id')->get();
            $adminId = User::query()->where('role', 'super_admin')->value('id');

            if ($variants->isEmpty() || $gudangs->isEmpty() || $marketings->isEmpty()) {
                $this->command?->error('Master data (barang/varian/gudang/marketing) belum ada.');

                return;
            }

            mt_srand(20261203);

            $namaPasien = ['Budi Santoso', 'Siti Aminah', 'Agus Setiawan', 'Dewi Lestari', 'Rizky Pratama', 'Nur Aisyah', 'Hendra Wijaya', 'Maya Kartika'];
            $dokter = ['dr. Andi Kusuma, Sp.OT', 'dr. Retno Wulandari, Sp.OT', 'dr. Bambang Suryo, Sp.OT', 'dr. Fitri Handayani, Sp.OT'];

            $pool = array_merge(
                array_fill(0, 150, StatusUnit::Ready),
                array_fill(0, 92, StatusUnit::Completed),
                array_fill(0, 34, StatusUnit::MenungguAdmin),
                array_fill(0, 26, StatusUnit::Dikirim),
                array_fill(0, 24, StatusUnit::Terjual),
            );
            shuffle($pool);

            $kode = 1;
            $terjualPerMarketing = [];
            $unitIds = [];

            foreach ($pool as $status) {
                $varian = $variants->random();
                $gudang = $gudangs->random();
                $marketing = $marketings->random();
                $masuk = now()->subDays(mt_rand(10, 260))->startOfDay();

                $data = [
                    'barang_id' => $varian->barang_id,
                    'barang_varian_id' => $varian->id,
                    'gudang_id' => $gudang->id,
                    'tanggal_masuk' => $masuk,
                    'rt_lt_univ' => $varian->tipe_excel,
                    'size' => $varian->size,
                    'brand' => $varian->barang?->nama,
                    'lokasi_detail' => 'Rak '.chr(mt_rand(65, 70)).'-'.mt_rand(1, 9),
                    'status' => $status,
                    'price_list' => $varian->price_list,
                    'setor_smi' => $varian->setor_smi,
                    'harga_pokok' => $varian->harga_pokok,
                    'profit_smi' => $varian->profit_smi,
                    'user_id' => $adminId,
                ];

                if (in_array($status, [StatusUnit::Dikirim], true)) {
                    $data['tgl_dikirim'] = $masuk->copy()->addDays(mt_rand(2, 20));
                }

                if (in_array($status, [StatusUnit::Terjual, StatusUnit::MenungguAdmin, StatusUnit::Completed], true)) {
                    $jual = now()->subDays(mt_rand(1, 170))->startOfDay();
                    $via = match (true) {
                        mt_rand(1, 100) <= 68 => ViaPenjualan::Regular,
                        mt_rand(1, 100) <= 72 => ViaPenjualan::RS,
                        default => ViaPenjualan::Donasi,
                    };

                    $data = array_merge($data, [
                        'tgl_terjual' => $jual,
                        'via' => $via,
                        'marketing_id' => $marketing->id,
                        'tim' => $marketing->tim,
                        'dengan_tim_leader' => $marketing->tim === TimMarketing::Barat,
                        'status_pembayaran' => $status === StatusUnit::Completed
                            ? StatusPembayaran::SudahTransfer
                            : StatusPembayaran::BelumTransfer,
                        'tgl_transfer_ke_smi' => $status === StatusUnit::Completed
                            ? $jual->copy()->addDays(mt_rand(3, 25))
                            : null,
                    ]);

                    if ($via === ViaPenjualan::RS) {
                        $customer = $customers->random();
                        $data['customer_id'] = $customer->id;
                        $data['no_invoice'] = 'INV/'.strtoupper(substr(str_replace(' ', '', $customer->badan_usaha), 0, 3)).'/'.$jual->format('Ym').'/'.str_pad((string) mt_rand(1, 300), 4, '0', STR_PAD_LEFT);
                        $data['nilai_invoice'] = (float) $varian->price_list * 1.11;
                    }

                    if ($via === ViaPenjualan::Donasi) {
                        $data['ke_dokter_siapa'] = $dokter[array_rand($dokter)];
                        $data['harga_yang_dibayar'] = (float) $varian->price_list;
                    }

                    $unit = Unit::query()->create($data);
                    $unit->refresh();

                    $hargaJual = $via === ViaPenjualan::RS
                        ? (float) $unit->total_ditransfer_rs
                        : (float) $unit->total_ditransfer_reg;

                    UnitCabangDetail::query()->create([
                        'unit_id' => $unit->id,
                        'harga_kejual' => $via === ViaPenjualan::Donasi
                            ? (float) $unit->harga_yang_dibayar
                            : round($hargaJual),
                        'nama_pasien' => $namaPasien[array_rand($namaPasien)],
                        'nama_user' => $marketing->nama,
                        'user_fee' => round((float) $unit->price_list * 0.02),
                        'ekspedisi' => 'JNE',
                        'ekspedisi_fee' => mt_rand(3, 9) * 10000,
                    ]);

                    if ($status !== StatusUnit::MenungguAdmin) {
                        $terjualPerMarketing[$marketing->id][$jual->format('Y-m')][] = $unit->id;
                    }

                    $unitIds[] = $unit->id;
                } else {
                    $unit = Unit::query()->create($data);
                    $unitIds[] = $unit->id;
                }

                DB::table('stock_movements')->insert([
                    'unit_id' => $unit->id,
                    'tipe' => TipeMutasi::Masuk->value,
                    'gudang_asal_id' => null,
                    'gudang_tujuan_id' => $gudang->id,
                    'tanggal' => $masuk,
                    'user_id' => $adminId,
                    'catatan' => 'Barang masuk dari pabrik (data demo)',
                    'created_at' => $masuk,
                    'updated_at' => $masuk,
                ]);

                $kode++;
            }

            // Penjualan (dokumen) per marketing per bulan.
            $urutan = 1;
            foreach ($terjualPerMarketing as $marketingId => $perBulan) {
                foreach ($perBulan as $bulan => $ids) {
                    $total = Unit::query()->whereIn('id', $ids)->sum('price_list');

                    $penjualan = Penjualan::query()->create([
                        'no' => 'PJ-'.str_pad((string) $urutan, 4, '0', STR_PAD_LEFT),
                        'marketing_id' => $marketingId,
                        'tgl_terjual' => Carbon::createFromFormat('Y-m', $bulan)->endOfMonth()->startOfDay(),
                        'jumlah_gb' => count($ids),
                        'catatan' => 'Penjualan '.Carbon::createFromFormat('Y-m', $bulan)->translatedFormat('F Y'),
                        'user_id' => $adminId,
                    ]);

                    Unit::query()->whereIn('id', $ids)->update(['penjualan_id' => $penjualan->id]);
                    $urutan++;
                }
            }

            // Setoran sales per marketing per bulan.
            $noSetor = 1;
            foreach (Unit::query()->whereNotNull('penjualan_id')->where('status', StatusUnit::Completed)->get()->groupBy(fn (Unit $u) => $u->marketing_id.'|'.$u->tgl_terjual->format('Y-m')) as $grup) {
                [$marketingId, $bulan] = explode('|', $grup->first()->marketing_id.'|'.$grup->first()->tgl_terjual->format('Y-m'));

                Setoran::query()->create([
                    'no' => 'ST-'.str_pad((string) $noSetor, 4, '0', STR_PAD_LEFT),
                    'marketing_id' => (int) $marketingId,
                    'periode_mulai' => Carbon::createFromFormat('Y-m', $bulan)->startOfMonth(),
                    'periode_akhir' => Carbon::createFromFormat('Y-m', $bulan)->endOfMonth(),
                    'total' => (float) $grup->sum('total_ditransfer_reg'),
                    'jumlah_gb' => $grup->count(),
                    'status' => $noSetor % 3 === 0 ? StatusSetoran::Lunas : StatusSetoran::Diajukan,
                    'tgl_setor' => Carbon::createFromFormat('Y-m', $bulan)->endOfMonth()->addDays(mt_rand(1, 9)),
                    'catatan' => 'Setoran '.Carbon::createFromFormat('Y-m', $bulan)->translatedFormat('F Y'),
                    'user_id' => $adminId,
                ]);
                $noSetor++;
            }

            // Target penjualan tahunan per marketing.
            foreach ($marketings as $marketing) {
                for ($bulan = 1; $bulan <= 12; $bulan++) {
                    DB::table('targets')->insert([
                        'marketing_id' => $marketing->id,
                        'tahun' => (int) now()->year,
                        'bulan' => $bulan,
                        'nilai' => mt_rand(18, 45) * 10_000_000,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });

        $this->command?->info('Data demo dibuat: '.Unit::query()->count().' unit, '.Penjualan::query()->count().' penjualan, '.Setoran::query()->count().' setoran.');
    }
}
