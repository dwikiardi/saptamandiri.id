<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu kode varian = SATU baris ukuran, bukan satu produk.
 *
 * Di sheet "Gudang Buffer Stock", "MAF0002 - AFO Leaf Spring" berdiri di
 * DELAPAN baris — RT S/M/L/XL dan LT S/M/L/XL — dan tiap baris menyimpan
 * stok serta ambang Status Stock sendiri. Jadi baris Excel = varian aplikasi.
 *
 * Aplikasi sebelumnya hanya punya satu varian per kode, sehingga ukuran lain
 * tidak punya stok sendiri. Migrasi ini mengembangkan tiap kode jadi seluruh
 * kombinasi (tipe × size) dari Excel — 207 baris — tanpa menyentuh stok,
 * unit, atau dokumen yang sudah ada: varian yang sekarang sudah duduk di
 * kombinasi yang benar, jadi cukup kombinasi yang belum ada yang dibuat.
 *
 * Idempoten: kombinasi yang sudah ada hanya ambangnya disegarkan dari Excel.
 */
return new class extends Migration
{
    /** @var array<int, array{0:string,1:?float,2:?float,3:?float,4:array<int, array<int, mixed>>}> */
    private const EXCEL = [
        ["KB-JZ-F2", 8.0, 865000.0, 155000.0, [["Univ","XS",5,10,15],["Univ","S",5,10,15],["Univ","M",5,10,15],["Univ","L",5,10,15],["Univ","XL",5,10,15]]],
        ["KB-SZ-B11", 14.0, 600000.0, 167000.0, [["Univ","S",10,15,20],["Univ","M",10,15,20],["Univ","L",10,15,20]]],
        ["KB-SZ-B12", 12.0, 920000.0, 220000.0, [["Univ","RT",10,15,20],["Univ","LT",10,15,20]]],
        ["KB-SZ-B3", 50.0, 4350000.0, 1040000.0, [["Univ","All Size",5,10,15]]],
        ["KB-XZ-A18", 46.0, 2200000.0, 835000.0, [["Univ","7",5,10,15],["Univ","8",5,10,15],["Univ","9",5,10,15],["Univ","10",5,10,15],["Univ","11",5,10,15],["Univ","12",5,10,15],["Univ","13",5,10,15],["Univ","14",5,10,15]]],
        ["KB-XZ-A29", 17.5, 1208000.0, 290000.0, [["RT","S",5,10,15],["RT","M",5,10,15],["RT","L",5,10,15],["RT","XL",5,10,15],["LT","S",5,10,15],["LT","M",5,10,15],["LT","L",5,10,15],["LT","XL",5,10,15]]],
        ["KB-XZ-B10", 11.0, 1250000.0, 300000.0, [["Univ","XS",10,15,20],["Univ","S",15,20,25],["Univ","M",45,60,70],["Univ","L",60,80,110],["Univ","XL",45,60,70],["Univ","2XL",20,25,30],["Univ","3XL",15,20,25]]],
        ["KB-XZ-C16", 15.0, 1950000.0, 265000.0, [["Univ","XS",15,20,25],["Univ","S",15,20,25],["Univ","M",25,30,45],["Univ","L",25,30,45],["Univ","XL",20,25,30],["Univ","2XL",15,20,25],["Univ","3XL",10,15,20],["Univ","4XL",10,15,20]]],
        ["KB-XZ-C17", 7.7, 1458000.0, 335000.0, [["RT","XS",10,15,20],["RT","S",15,15,20],["RT","M",15,20,25],["RT","L",15,20,25],["RT","XL",15,20,25],["RT","2XL",10,15,20],["RT","3XL",10,15,20],["RT","4XL",10,15,20],["LT","XS",10,15,20],["LT","S",15,15,20],["LT","M",15,20,25],["LT","L",15,20,25],["LT","XL",15,20,25],["LT","2XL",10,15,20],["LT","3XL",10,15,20],["LT","4XL",10,15,20]]],
        ["KB-XZ-D1", 9.5, 400000.0, 127000.0, [["Univ","S",5,10,15],["Univ","M",5,10,15],["Univ","L",5,10,15],["Univ","XL",5,10,15],["Univ","2XL",5,10,15]]],
        ["KB-XZ-D2", 11.5, 600000.0, 171000.0, [["Univ","S",5,10,15],["Univ","M",4,6,9],["Univ","L",10,15,20],["Univ","XL",10,15,20],["Univ","2XL",10,15,20]]],
        ["MAF0002", 7.0, 954000.0, 171000.0, [["RT","S",7,10,15],["RT","M",7,10,15],["RT","L",7,10,15],["RT","XL",7,10,15],["LT","S",7,10,15],["LT","M",7,10,15],["LT","L",7,10,15],["LT","XL",7,10,15]]],
        ["MAN0061", 4.75, 950000.0, 103500.0, [["RT","XS",10,15,20],["RT","S",10,15,20],["RT","M",10,15,20],["RT","L",10,15,20],["LT","XS",10,15,20],["LT","S",10,15,20],["LT","M",10,15,20],["LT","L",10,15,20]]],
        ["MANDI01", 12.1, 1138000.0, 266250.0, [["Univ","All Size",15,20,25]]],
        ["MANQF01", 15.0, 1500000.0, 327000.0, [["Univ","S",45,60,70],["Univ","M",40,50,70],["Univ","L",15,20,30],["Univ","XL",10,15,25]]],
        ["MARAB01", 20.5, 2750000.0, 421500.0, [["Univ","S",15,20,25],["Univ","M",20,25,30],["Univ","L",15,20,25],["Univ","XL",5,10,15]]],
        ["MARFM07", 8.55, 825000.0, 187200.0, [["Univ","All Size",20,30,35]]],
        ["MCH0004", 50.95, 5297000.0, 1112400.0, [["Univ","S",5,8,10],["Univ","M",5,8,10],["Univ","L",5,8,10],["Univ","XL",5,8,10]]],
        ["MCO0001", 2.95, 385000.0, 66750.0, [["Univ","XS",0,0,0],["Univ","S",35,50,70],["Univ","M",30,35,50],["Univ","L",10,15,20],["Univ","XL",0,0,0]]],
        ["MCOAJ02", 19.2, 1659000.0, 385750.0, [["Univ","All Size",10,10,15]]],
        ["MCT0001", 52.25, 4500000.0, 1044500.0, [["Univ","All Size",5,10,15]]],
        ["MEL0050", 1.95, 250000.0, 43500.0, [["Univ","All Size",30,49,70]]],
        ["MELPO02", 24.25, 2385000.0, 500750.0, [["RT","All Size",10,20,30],["LT","All Size",10,20,30]]],
        ["MELPO04", 37.9, 3554000.0, 822500.0, [["Univ","RT",10,15,20],["Univ","LT",10,15,20]]],
        ["MHPPO02", 65.15, 5925000.0, 1422000.0, [["Univ","REGULAR",7,15,20],["Univ","LARGE",2,6,10]]],
        ["MKNNP74", 13.95, 1850000.0, 238250.0, [["Univ","S",15,20,25],["Univ","M",30,40,50],["Univ","L",40,50,80],["Univ","XL",30,40,50],["Univ","2XL",20,25,40]]],
        ["MKNOA03", 63.85, 6083000.0, 1453000.0, [["RT","S",5,8,10],["RT","M",10,15,20],["RT","L",10,15,20],["RT","XL",5,8,10],["LT","S",5,8,10],["LT","M",10,15,20],["LT","L",10,15,20],["LT","XL",5,8,10]]],
        ["MKNOA06", 41.25, 4033000.0, 911000.0, [["Univ","RT",10,15,24],["Univ","LT",10,15,24]]],
        ["MKNOA07", 25.4, 2720000.0, 571000.0, [["RT","S",7,10,15],["RT","M",7,10,15],["RT","L",7,10,15],["RT","XL",7,10,15],["LT","S",7,10,15],["LT","M",7,10,15],["LT","L",7,10,15],["LT","XL",7,10,15]]],
        ["MKNPO05", 32.85, 2785000.0, 798000.0, [["Univ","All Size",150,200,250]]],
        ["MKNPO08", 63.85, 4355000.0, 1243000.0, [["Univ","All Size",70,85,110]]],
        ["MNS0001", 12.15, 1271000.0, 222750.0, [["Univ","S",10,15,20],["Univ","M",10,15,20]]],
        ["MSH0061", 8.6, 835000.0, 177000.0, [["Univ","S",10,15,20],["Univ","M",10,15,20],["Univ","L",5,10,15],["Univ","XL",5,10,15]]],
        ["MSI0002", 3.8, 500000.0, 77750.0, [["Univ","S",5,10,20],["Univ","M",10,15,20],["Univ","L",10,15,20],["Univ","XL",5,10,15]]],
        ["MSI0007", 8.35, 825000.0, 173250.0, [["Univ","XS",3,8,10],["Univ","S",5,8,10],["Univ","M",6,10,15],["Univ","L",5,8,10],["Univ","XL",5,8,10],["Univ","2XL",5,8,10]]],
        ["MWAPL03", 58.35, 5000000.0, 1371000.0, [["Univ","All Size",5,10,20]]],
        ["MWAQF01", 24.0, 2345000.0, 526850.0, [["Univ","S",40,50,70],["Univ","M",80,110,140],["Univ","L",80,110,140],["Univ","XL",35,40,60],["Univ","2XL",15,20,30]]],
        ["MWAQF02", 39.75, 3890000.0, 875500.0, [["Univ","S",15,20,25],["Univ","M",15,20,25],["Univ","L",20,25,30],["Univ","XL",15,20,25],["Univ","2XL",10,15,20]]],
        ["MWATL01", 20.25, 2880000.0, 582750.0, [["Univ","S",25,35,50],["Univ","M",35,45,65],["Univ","L",30,35,50],["Univ","XL",13,15,20]]],
        ["MWKFS03-11", 31.85, 3411000.0, 774500.0, [["Univ","S",90,100,140],["Univ","M",90,120,140],["Univ","L",40,50,70],["Univ","XL",6,10,15]]],
        ["MWKFS03-17", 34.45, 3583000.0, 835000.0, [["Univ","S",30,40,60],["Univ","M",30,50,65],["Univ","L",20,30,40],["Univ","XL",4,10,15]]],
        ["MWKUN90", 24.3, 3375000.0, 520750.0, [["Univ","S",10,15,20],["Univ","M",10,15,20],["Univ","L",10,15,20]]],
        ["MWRF01", 4.4, 570000.0, 97000.0, [["RT","S",25,30,40],["RT","M",15,20,25],["RT","L",10,15,20],["LT","S",25,30,40],["LT","M",15,20,25],["LT","L",10,15,20]]],
        ["MWRF02", 6.65, 695000.0, 193000.0, [["RT","S",10,15,20],["RT","M",10,15,20],["RT","L",10,15,20],["LT","S",10,15,20],["LT","M",10,15,20],["LT","L",10,15,20]]],
        ["MWRQF01", 13.2, 1228000.0, 270000.0, [["RT","S",30,40,50],["RT","M",25,35,50],["RT","L",20,25,40],["RT","XL",10,15,20],["LT","S",25,35,55],["LT","M",25,35,50],["LT","L",20,25,30],["LT","XL",10,15,20]]],
        ["MWRQF02", 13.95, 1360000.0, 349200.0, [["RT","S",15,20,30],["RT","M",15,20,30],["RT","L",10,20,30],["RT","XL",10,20,30],["LT","S",15,20,30],["LT","M",15,20,30],["LT","L",10,20,30],["LT","XL",10,20,30]]],
    ];

    public function up(): void
    {
        // Kode dipakai bersama banyak ukuran: kuncinya (barang, kode, tipe, size).
        // Dijaga idempoten: percobaan yang gagal di tengah bisa meninggalkan
        // sebagian index sudah terhapus.
        $adaIndex = function (string $nama): bool {
            // MySQL/MariaDB: SHOW INDEX. SQLite (tes): PRAGMA index_list.
            $driver = DB::getDriverName();

            if ($driver === 'sqlite') {
                return collect(DB::select("PRAGMA index_list('barang_varians')"))
                    ->contains(fn ($i): bool => $i->name === $nama);
            }

            return collect(DB::select('SHOW INDEX FROM barang_varians'))
                ->contains(fn ($i): bool => $i->Key_name === $nama);
        };

        Schema::table('barang_varians', function (Blueprint $table) use ($adaIndex): void {
            if ($adaIndex('barang_varians_kode_varian_unique')) {
                $table->dropUnique('barang_varians_kode_varian_unique');
            }

            if ($adaIndex('varians_unik')) {
                // `varians_unik` menopang FK barang_id, jadi buat index
                // pengganti SEBELUM drop — MariaDB menolak drop index yang
                // dipakai foreign key.
                $table->index('barang_id');
                $table->dropUnique('varians_unik');
            }

            if (! $adaIndex('varians_kode_tipe_size_unik')) {
                $table->unique(['barang_id', 'kode_varian', 'tipe_excel', 'size'], 'varians_kode_tipe_size_unik');
            }
        });

        DB::transaction(function (): void {
            foreach (self::EXCEL as [$kode, $usd, $priceList, $pokok, $combos]) {
                $induk = \App\Models\BarangVarian::query()->where('kode_varian', $kode)->first();

                if ($induk === null) {
                    continue;
                }

                foreach ($combos as [$tipe, $size, $tipis, $warning, $aman]) {
                    $varian = \App\Models\BarangVarian::query()->firstOrCreate(
                        [
                            'barang_id' => $induk->barang_id,
                            'kode_varian' => $kode,
                            'tipe_excel' => $tipe,
                            'size' => $size,
                        ],
                        [
                            'nama_varian' => $induk->nama_varian,
                            'price_list' => $priceList ?? $induk->price_list,
                            'setor_smi' => $induk->setor_smi,
                            'harga_pokok' => $pokok ?? $induk->harga_pokok,
                            'harga_beli_usd' => $usd ?? $induk->harga_beli_usd,
                            'profit_smi' => $induk->profit_smi,
                            'stock_tipis' => $tipis,
                            'stock_warning' => $warning,
                            'stock_aman' => $aman,
                            'sumber_no' => null,
                            'aktif' => true,
                        ],
                    );

                    // Ambang dari Excel selalu disegarkan, termasuk pada baris
                    // induk yang sudah ada — itulah angka yang dipakai layar.
                    $varian->forceFill([
                        'stock_tipis' => $tipis,
                        'stock_warning' => $warning,
                        'stock_aman' => $aman,
                    ])->save();
                }
            }

            // Setiap varian aktif harus punya baris stok 0 supaya muncul di
            // daftar Gudang Buffer Stock walau belum pernah menerima barang.
            foreach (\App\Models\Gudang::query()->where('tipe', \App\Enums\GudangTipe::Buffer)->pluck('id') as $gudangId) {
                \App\Models\BufferStock::pastikanBarisGudang((int) $gudangId);
            }
        });
    }

    public function down(): void
    {
        Schema::table('barang_varians', function (Blueprint $table): void {
            $table->dropUnique('varians_kode_tipe_size_unik');
            $table->unique('kode_varian', 'barang_varians_kode_varian_unique');
        });
    }
};
