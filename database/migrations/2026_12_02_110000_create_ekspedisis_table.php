<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master ekspedisi: dipakai dropdown "Lengkapi Data Penjualan".
 *
 * Sebelumnya daftar nama dikunci di App\Support\Ekspedisi::PETA, jadi
 * menambah kurir berarti deploy ulang. Sekarang daftarnya jadi data.
 */
return new class extends Migration
{
    /**
     * Daerah di PETA -> nama gudang. "jakarta" dan "ho" sama-sama pusat.
     *
     * @var array<string, string>
     */
    private const GUDANG = [
        'jakarta' => 'HO',
        'ho' => 'HO',
        'tangerang' => 'tangerang',
        'bandung' => 'bandung',
        'jogja' => 'jogja',
        'surabaya' => 'surabaya',
        'bali' => 'bali',
    ];

    public function up(): void
    {
        Schema::create('ekspedisis', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->unique();
            $table->foreignId('gudang_id')->nullable()->constrained('gudangs')->nullOnDelete();
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });

        // Isi awal dari PETA lama; gudang dicocokkan tanpakbesar-kecil.
        $gudang = DB::table('gudangs')
            ->get(['id', 'nama'])
            ->mapWithKeys(fn ($g) => [strtolower($g->nama) => $g->id])
            ->all();

        $sekarang = now();

        foreach (\App\Support\Ekspedisi::PETA as $daerah => $daftar) {
            $kunci = strtolower(self::GUDANG[$daerah] ?? $daerah);
            $gudangId = $gudang[$kunci] ?? null;

            foreach ($daftar as $nama) {
                if (DB::table('ekspedisis')->where('nama', $nama)->exists()) {
                    continue;
                }

                DB::table('ekspedisis')->insert([
                    'nama' => $nama,
                    'gudang_id' => $gudangId,
                    'aktif' => true,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ekspedisis');
    }
};