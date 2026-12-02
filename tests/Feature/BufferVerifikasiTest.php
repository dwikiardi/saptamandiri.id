<?php

namespace Tests\Feature;

use App\Enums\BufferRequestStatus;
use App\Enums\GudangTipe;
use App\Enums\Role;
use App\Enums\StatusUnit;
use App\Filament\Resources\BufferRequests\BufferRequestResource;
use App\Filament\Resources\BufferRequests\Pages\ListBufferRequests;
use App\Filament\Resources\Units\Pages\ListUnits;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\BufferRequest;
use App\Models\BufferStock;
use App\Models\Gudang;
use App\Models\Unit;
use App\Models\User;
use App\Support\PengambilanBuffer;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Alur pengambilan buffer SETELAH verifikasi barang masuk dihapus.
 *
 * 1. Barang keluar dari buffer LANGSUNG diakui: dokumen lahir `Diterima` dan
 *    unit lahir `Ready` (boleh dijual). Tidak ada lagi langkah "verifikasi barang
 *    masuk" di gudang siap edar — kalau status itu muncul lagi, berarti seseorang
 *    membalik alurnya tanpa sadar.
 * 2. Jalan verifikasi manual (`konfirmasiTerima`, tombolnya) tetap ada tapi
 *    tidak pernah aktif pada dokumen baru: dokumen baru langsung Diterima, dan
 *    `konfirmasiTerima()` menolak dokumen yang sudah Diterima.
 * 3. Pembatalan tetap memeriksa unit yang sudah bergerak.
 */
class BufferVerifikasiTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------
    // Pembantu
    // -----------------------------------------------------------------

    private function gudangBuffer(): Gudang
    {
        return Gudang::factory()->buffer()->create();
    }

    private function gudangSiapEdar(): Gudang
    {
        return Gudang::factory()->create(['tipe' => GudangTipe::SiapEdar]);
    }

    private function varian(): BarangVarian
    {
        $barang = Barang::factory()->create(['nama' => 'E-LIFE Daily Oa Knee Brace']);

        return BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'MWKFS'.fake()->unique()->numberBetween(10, 99),
            'nama_varian' => 'D1 Walker 11 inch (Short)',
            'tipe_excel' => 'D1',
            'price_list' => 1_000_000,
            'harga_pokok' => 200_000,
            'aktif' => true,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function supervisor(): User
    {
        return User::factory()->supervisor()->create();
    }

    private function stafGudang(Gudang $gudang): User
    {
        return User::factory()->gudang()->create(['gudang_id' => $gudang->id]);
    }

    private function isiStok(Gudang $gudang, BarangVarian $varian, int $qty): BufferStock
    {
        PengambilanBuffer::tambahStok($gudang->id, $varian->id, $qty);

        return BufferStock::query()
            ->where('gudang_id', $gudang->id)
            ->where('barang_varian_id', $varian->id)
            ->firstOrFail();
    }

    /**
     * Kirim barang dari buffer ke gudang siap edar — stok langsung bergerak,
     * unitnya langsung Ready; tidak ada langkah verifikasi.
     */
    private function kirim(Gudang $buffer, Gudang $tujuan, BarangVarian $varian, int $qty): BufferRequest
    {
        return PengambilanBuffer::simpan([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $tujuan->id,
            'no_po_pabrik' => 'PO/BUFFER/1',
        ], [
            [
                'barang_id' => $varian->barang_id,
                'barang_varian_id' => $varian->id,
                'rt_lt_univ' => 'Univ',
                'size' => 'Short',
                'qty' => $qty,
            ],
        ]);
    }

    // =================================================================
    // 1. Barang keluar: stok bergerak, unit langsung Ready
    // =================================================================

    public function test_simpan_langsung_memotong_stok_dan_melahirkan_unit_ready(): void
    {
        $buffer = $this->gudangBuffer();
        $tujuan = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 10);

        $dokumen = $this->kirim($buffer, $tujuan, $varian, 4);

        // Tanpa verifikasi barang masuk: dokumen langsung Diterima.
        $this->assertSame(BufferRequestStatus::Diterima, $dokumen->status);
        $this->assertNotNull($dokumen->verified_at);

        $this->assertSame(
            6,
            BufferStock::qtyUntuk($buffer->id, $varian->id),
            'Stok buffer harus langsung berkurang — staf gudang buffer berhak mengeluarkan barangnya.',
        );

        $unit = Unit::query()->where('gudang_id', $tujuan->id)->get();

        $this->assertCount(4, $unit);
        $this->assertSame(
            [StatusUnit::Ready],
            $unit->pluck('status')->unique()->all(),
            'Unit harus lahir Ready — tidak ada lagi verifikasi barang masuk.',
        );
        $this->assertSame(
            [true],
            $unit->pluck('status')->unique()->map(fn (StatusUnit $s): bool => $s->bolehDijual())->all(),
        );
        $this->assertSame(4, (int) $dokumen->items()->sum('qty_diterima'));
    }

    public function test_baris_mencatat_rentang_kode_gb_karena_nomor_dipesan_saat_barang_keluar(): void
    {
        $buffer = $this->gudangBuffer();
        $tujuan = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 10);

        $dokumen = $this->kirim($buffer, $tujuan, $varian, 3);
        $baris = $dokumen->items()->firstOrFail();

        $this->assertNotNull($baris->kode_gb_awal, 'Nomor GB dipesan saat barang keluar, jadi rentangnya sudah terisi.');
        $this->assertSame(3, $dokumen->items()->sum('qty'));
        $this->assertSame(3, $baris->qty_diterima, 'Tanpa verifikasi, diterima = dikirim.');
    }

    // =================================================================
    // 2. Gerbang jual — unit baru langsung bisa dijual
    // =================================================================

    public function test_unit_baru_langsung_bisa_ditandai_terjual(): void
    {
        // Aksi per baris sudah dihapus (diganti bulk + checkbox); yang diperiksa
        // sekarang tombol BULK-nya tersedia untuk staf gudang penerima.
        $buffer = $this->gudangBuffer();
        $tujuan = $this->gudangSiapEdar();
        $varian = $this->varian();
        $staf = $this->stafGudang($tujuan);

        $this->isiStok($buffer, $varian, 10);

        $this->kirim($buffer, $tujuan, $varian, 2);

        $unit = Unit::query()->where('gudang_id', $tujuan->id)->firstOrFail();

        $this->assertSame(StatusUnit::Ready, $unit->status);

        Livewire::actingAs($staf)
            ->test(ListUnits::class)
            ->assertTableBulkActionVisible('tandaiTerjualBulk');
    }

    public function test_konfirmasi_manual_ditolak_karena_dokumen_sudah_diterima(): void
    {
        // Jalan verifikasi manual sengaja TIDAK dihidupkan kembali: dokumen
        // baru lahir Diterima, dan konfirmasi kedua ditolak. Kalau suatu saat
        // ini lulus, berarti ada dokumen yang kembali menunggu verifikasi.
        $buffer = $this->gudangBuffer();
        $tujuan = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 10);

        $dokumen = $this->kirim($buffer, $tujuan, $varian, 2);

        $this->expectException(ValidationException::class);

        PengambilanBuffer::konfirmasiTerima($dokumen);
    }

    // =================================================================
    // 4. Selisih tidak lagi dijumpai pada dokumen baru
    // =================================================================

    public function test_tidak_ada_dokumen_baru_yang_menunggu_verifikasi(): void
    {
        $buffer = $this->gudangBuffer();
        $tujuan = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 10);
        $this->kirim($buffer, $tujuan, $varian, 2);

        $this->assertSame(
            0,
            BufferRequest::query()->where('status', BufferRequestStatus::Dikirim)->count(),
            'Tidak boleh ada dokumen baru yang berstatus Menunggu Verifikasi Gudang.',
        );
        $this->assertSame(
            0,
            Unit::query()->where('status', StatusUnit::MenungguVerifikasi)->count(),
            'Tidak boleh ada unit baru yang berstatus Menunggu Verifikasi Gudang.',
        );
    }
    // =================================================================
    // 4. Selisih — ditahan, bukan diperbaiki sendiri
    // =================================================================

    // =================================================================
    // 5. Tombol verifikasi tidak ditawarkan lagi
    // =================================================================

    public function test_kelas_aksi_verifikasi_sudah_dihapus(): void
    {
        // Pintu verifikasi lama (per dokumen & massal) harus benar-benar hilang
        // dari kode, bukan sekadar disembunyikan status. Kalau kelasnya kembali
        // ada, berarti alurnya dibalik tanpa sadar.
        $this->assertFileDoesNotExist(app_path('Filament/Resources/BufferRequests/Actions/KonfirmasiTerimaAction.php'));
        $this->assertFileDoesNotExist(app_path('Filament/Resources/BufferRequests/Actions/KonfirmasiTerimaBulkAction.php'));
        $this->assertFileDoesNotExist(app_path('Filament/Resources/Units/Actions/VerifikasiBulkAction.php'));
    }

    // =================================================================
    // 6. Daftar dibatasi per gudang
    // =================================================================

    public function test_daftar_dibatasi_sesuai_gudang_pengguna(): void
    {
        $bufferA = $this->gudangBuffer();
        $bufferB = $this->gudangBuffer();
        $tujuanA = $this->gudangSiapEdar();
        $tujuanB = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($bufferA, $varian, 10);
        $this->isiStok($bufferB, $varian, 10);

        $keA = $this->kirim($bufferA, $tujuanA, $varian, 1);
        $keB = $this->kirim($bufferB, $tujuanB, $varian, 1);

        // Staf buffer A: hanya dokumen yang KELUAR dari gudangnya.
        $this->actingAs($this->stafGudang($bufferA));
        $this->assertSame([$keA->id], BufferRequestResource::getEloquentQuery()->pluck('id')->all());

        // Staf gudang tujuan B: hanya dokumen yang MASUK ke gudangnya — inilah
        // antrean kerjanya.
        $this->actingAs($this->stafGudang($tujuanB));
        $this->assertSame([$keB->id], BufferRequestResource::getEloquentQuery()->pluck('id')->all());

    }

    public function test_akun_gudang_tanpa_gudang_tidak_melihat_apa_pun(): void
    {
        // Akun rusak (role gudang, gudang_id kosong) harus melihat NOL dokumen,
        // bukan semua. Salah di sini berarti seluruh pergerakan stok perusahaan
        // terbuka untuk satu akun yang salah setel.
        $buffer = $this->gudangBuffer();
        $tujuan = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 10);
        $this->kirim($buffer, $tujuan, $varian, 1);

        $this->actingAs(User::factory()->gudang()->create(['gudang_id' => null]));

        $this->assertSame([], BufferRequestResource::getEloquentQuery()->pluck('id')->all());
    }

    // =================================================================
    // 7. Notifikasi
    // =================================================================

    public function test_barang_keluar_tidak_mengirim_notifikasi_verifikasi(): void
    {
        // Dulu gudang tujuan dikabari "barang masuk — perlu dicek". Tanpa
        // verifikasi, kabar itu tidak punya kelanjutan: tidak boleh dikirim.
        $buffer = $this->gudangBuffer();
        $tujuan = $this->gudangSiapEdar();
        $varian = $this->varian();

        $stafTujuan = $this->stafGudang($tujuan);

        $this->isiStok($buffer, $varian, 10);
        $this->kirim($buffer, $tujuan, $varian, 2);

        $this->assertDatabaseMissing('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $stafTujuan->id,
        ]);
    }

    public function test_barang_keluar_tidak_mengabari_pengaju_lagi(): void
    {
        // Tanpa verifikasi tidak ada kabar "sudah diterima" menyusul — pengaju
        // tidak perlu notifikasi bahwa dia sendiri baru saja mengirim.
        $buffer = $this->gudangBuffer();
        $tujuan = $this->gudangSiapEdar();
        $varian = $this->varian();
        $stafBuffer = $this->stafGudang($buffer);

        $this->isiStok($buffer, $varian, 10);

        PengambilanBuffer::simpan([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $tujuan->id,
        ], [
            [
                'barang_id' => $varian->barang_id,
                'barang_varian_id' => $varian->id,
                'size' => 'Short',
                'qty' => 2,
            ],
        ], $stafBuffer);

        $this->assertDatabaseMissing('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $stafBuffer->id,
        ]);
    }

    // =================================================================
    // 8. Pembatalan dokumen
    // =================================================================

    public function test_dokumen_baru_masih_bisa_dibatalkan(): void
    {
        // Unit lahir Ready dan belum bergerak lebih jauh, jadi dokumennya masih
        // bisa dibatalkan: stok buffer kembali, unitnya hilang.
        $buffer = $this->gudangBuffer();
        $tujuan = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 10);

        $dokumen = $this->kirim($buffer, $tujuan, $varian, 4);

        PengambilanBuffer::batalkan($dokumen);

        $this->assertSame(10, BufferStock::qtyUntuk($buffer->id, $varian->id));
        $this->assertSame(0, Unit::query()->where('gudang_id', $tujuan->id)->count());
    }

    public function test_pembatalan_ditolak_kalau_unitnya_sudah_terjual(): void
    {
        $buffer = $this->gudangBuffer();
        $tujuan = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 10);

        $dokumen = $this->kirim($buffer, $tujuan, $varian, 4);

        Unit::query()->where('gudang_id', $tujuan->id)->firstOrFail()
            ->update(['status' => StatusUnit::Terjual, 'tgl_terjual' => now()]);

        $this->expectException(ValidationException::class);

        PengambilanBuffer::batalkan($dokumen);
    }

    // =================================================================
    // 9. Peran akun
    // =================================================================

    public function test_role_yang_dipakai_helper_sesuai_harapan(): void
    {
        // Penjaga kecil: tes di atas bergantung pada factory role yang benar.
        // Kalau `gudang()` diam-diam menghasilkan role lain, seluruh pengujian
        // izin di atas jadi tidak bermakna tanpa satu pun gagal.
        $this->assertSame(Role::Gudang, $this->stafGudang($this->gudangSiapEdar())->role);
        $this->assertSame(Role::Admin, $this->admin()->role);
        $this->assertSame(Role::Supervisor, $this->supervisor()->role);
    }
}
