<?php

namespace Tests\Feature;

use App\Enums\BufferRequestStatus;
use App\Enums\GudangTipe;
use App\Enums\Role;
use App\Enums\StatusUnit;
use App\Enums\TipeMutasiBuffer;
use App\Filament\Resources\BufferRequests\Pages\CreateBufferRequest;
use App\Filament\Resources\BufferRequests\Pages\ListBufferRequests;
use App\Filament\Resources\BufferRequests\Schemas\BufferRequestForm;
use App\Filament\Resources\BufferStocks\BufferStockResource;
use App\Filament\Resources\BufferStocks\Pages\ListBufferStocks;
use App\Filament\Resources\BufferStocks\Pages\ViewBufferStock;
use App\Filament\Widgets\RingkasanBuffer;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\BufferRequest;
use App\Models\BufferStock;
use App\Models\BufferStockMovement;
use App\Models\Gudang;
use App\Models\Unit;
use App\Models\User;
use App\Support\PengambilanBuffer;
use Illuminate\Validation\ValidationException;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Halaman Stok Buffer & Form Pengambilan Buffer (Plan §2).
 *
 * Yang paling penting dikunci di sini adalah QTY YANG HIDUP. Angka stok di
 * halaman buffer bukan angka mati yang ikut ter-render sekali saat halaman
 * dibuka: ia dibaca ulang dari database, dan itulah yang membuat halaman ini
 * bisa dipakai untuk memutuskan "boleh ambil berapa".
 *
 * Karena itu tesnya bukan cuma "angka muncul", tapi tiga hal:
 *
 * 1. Jalur poll-nya benar-benar terpasang di HTML (`wire:poll.5s` pada field,
 *    `wire:poll.10s` pada tabel). Tanpa attribute itu, angka di layar tidak
 *    akan pernah bergerak sendiri walau closure-nya benar.
 * 2. Angka yang tampil adalah hasil pembacaan SAAT RENDER, bukan snapshot saat
 *    form dibuka — dibuktikan dengan mengubah stok dari luar form, lalu
 *    menyegarkan form dan melihat angkanya ikut berubah.
 * 3. Jalur poll yang dipakai browser (partiallyRenderSchemaComponent) benar-
 *    benar menghasilkan angka baru, bukan HTML basi.
 *
 * Ketiganya perlu: nomor 1 saja tidak menjamin angkanya segar, nomor 2 saja
 * tidak menjamin browser pernah memicunya, dan nomor 3 menutup celah "kok
 * setelah stok berubah angkanya masih lama".
 */
class BufferUiTest extends TestCase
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

    private function varian(string $nama = 'D1 Walker 11 inch (Short)'): BarangVarian
    {
        $barang = Barang::factory()->create(['nama' => 'E-LIFE Daily Oa Knee Brace']);

        return BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'MWKFS'.fake()->unique()->numberBetween(10, 99),
            'nama_varian' => $nama,
            'tipe_excel' => 'RT',
            'size' => 'S',
            'price_list' => 1_000_000,
            'harga_pokok' => 200_000,
            'aktif' => true,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function stafBuffer(Gudang $gudang): User
    {
        return User::factory()->gudang()->create(['gudang_id' => $gudang->id]);
    }

    /**
     * Staf gudang yang ditempel ke gudang CABANG (siap_edar), bukan buffer.
     * Inilah bentuk akun `gudang` (id 265) di produksi: role=gudang, tapi
     * gudangnya cabang bali.
     */
    private function stafCabang(Gudang $gudang): User
    {
        return User::factory()->gudang()->create(['gudang_id' => $gudang->id]);
    }

    /**
     * Isi stok buffer lewat jalur resmi, supaya riwayatnya sekalian ada.
     */
    private function isiStok(Gudang $gudang, BarangVarian $varian, int $qty): BufferStock
    {
        PengambilanBuffer::tambahStok($gudang->id, $varian->id, $qty, [
            'tanggal' => now()->toDateString(),
        ]);

        return BufferStock::query()
            ->where('gudang_id', $gudang->id)
            ->where('barang_varian_id', $varian->id)
            ->firstOrFail();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function isianPengambilan(Gudang $buffer, Gudang $siapEdar, BarangVarian $varian, int $qty): array
    {
        // Satu baris = satu pcs: mengambil N pcs berarti N baris, masing-masing
        // satu kode GB. Form tidak lagi punya kolom jumlah.
        $baris = [];

        for ($i = 0; $i < $qty; $i++) {
            $baris[] = [
                'barang_id' => $varian->barang_id,
                'barang_varian_id' => $varian->id,
                'rt_lt_univ' => $varian->tipe_excel,
                'size' => $varian->size,
            ];
        }

        return [
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $siapEdar->id,
            'items' => $baris,
        ];
    }

    /**
     * Verifikasi barang masuk sudah DIHAPUS: tidak ada lagi tombol konfirmasi.
     * Helper ini tinggal menegaskan dokumennya memang sudah Diterima sejak lahir,
     * supaya tes yang dulu memanggil verifikasi tetap memeriksa hal yang benar.
     */
    private function konfirmasiLewatTombol(BufferRequest $dokumen): void
    {
        $this->assertSame(
            BufferRequestStatus::Diterima,
            $dokumen->fresh()->status,
            'Barang keluar dari buffer harus langsung Diterima — tidak ada langkah verifikasi lagi.',
        );
    }

    // =================================================================
    // 1. QTY HIDUP — jalur poll terpasang di HTML
    // =================================================================

    public function test_tabel_stok_buffer_menyegar_sendiri_tiap_10_detik(): void
    {
        $html = Livewire::actingAs($this->admin())->test(ListBufferStocks::class)->html();

        $this->assertStringContainsString(
            'wire:poll.10s',
            $html,
            'Tabel Stok Buffer harus punya polling sendiri, kalau tidak angka stok di layar beku.',
        );
    }

    public function test_field_varian_di_form_pengambilan_punya_jalur_poll_5_detik(): void
    {
        $html = Livewire::actingAs($this->admin())->test(CreateBufferRequest::class)->html();

        $this->assertStringContainsString(
            'wire:poll.5s',
            $html,
            'Pilihan Size harus poll 5 detik agar angka stok di keterangan tetap hidup.',
        );

        $this->assertStringContainsString(
            'partiallyRenderSchemaComponent',
            $html,
            'Attribute poll harus menunjuk ke partial render, bukan sekadar hiasan.',
        );
    }

    // =================================================================
    // 2. QTY HIDUP — angkanya dibaca saat render, bukan snapshot
    // =================================================================

    public function test_stok_yang_tampil_di_form_dibaca_ulang_dari_database(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 100);

        $page = Livewire::actingAs($this->admin())->test(CreateBufferRequest::class);

        $page->fillForm($this->isianPengambilan($buffer, $siapEdar, $varian, 3));

        // Form ini berisi 3 baris varian yang sama (satu baris = satu pcs), jadi
        // tiap baris menampilkan sisa setelah baris LAIN dipakai: 100 - 2 = 98.
        $page->assertSee('Stok buffer tersedia: 98 pcs (dari 100 pcs, 2 pcs dipakai baris lain di form ini)', escape: false);

        // Stok berubah dari "orang lain" — bukan lewat form yang sedang dibuka ini.
        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 50, [
            'tanggal' => now()->toDateString(),
        ]);

        // Inilah yang terjadi di browser saat poll 5 detik menyala.
        $page->call('$refresh');

        $page->assertSee('Stok buffer tersedia: 148 pcs (dari 150 pcs, 2 pcs dipakai baris lain di form ini)', escape: false);
    }

    /**
     * Pintu masuk utama ke form adalah modal di halaman Stok Buffer.
     * Gudang asal harus langsung terisi dari default field (gudang buffer aktif
     * pertama, atau gudang staf buffer yang terkunci). Jika action fillForm
     * tidak menyetel field ini, helper text membaca gudang 0 dan menampilkan
     * "varian ini kosong" walau qty buffer sebenarnya ada.
     */
    public function test_modal_barang_keluar_memuat_stok_dari_gudang_default(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();
        $this->isiStok($buffer, $varian, 35);

        $page = Livewire::actingAs($this->admin())
            ->test(ListBufferStocks::class)
            ->mountAction(TestAction::make('barangKeluar'));

        $this->assertSame(
            $buffer->id,
            (int) $page->get('mountedActions.0.data.gudang_buffer_id'),
            'Gudang asal modal harus punya nilai sebelum operator menyentuh pilihan gudang.',
        );

        $page->set('mountedActions.0.data.gudang_siap_edar_id', $siapEdar->id);
        $page->set('mountedActions.0.data.items.0.barang_id', $varian->barang_id);
        $page->set('mountedActions.0.data.items.0.rt_lt_univ', $varian->tipe_excel);
        $page->set('mountedActions.0.data.items.0.size', $varian->size);
        $page->set('mountedActions.0.data.items.0.barang_varian_id', $varian->id);

        $schema = $page->instance()->getSchema('mountedActionSchema0');
        $this->assertNotNull($schema);
        $this->assertStringContainsString('Stok buffer tersedia: 35 pcs', $schema->toHtml());
        $this->assertStringNotContainsString('varian ini kosong', $schema->toHtml());
    }

    /**
     * Angka "tersedia" harus turun saat baris barang DITAMBAH, tanpa menunggu
     * simpan. Satu baris = satu pcs, jadi 3 baris varian sama memakan 3 pcs.
     */
    public function test_menambah_baris_mengurangi_stok_yang_ditampilkan(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 5);

        $baris = fn (): array => [
            'barang_id' => $varian->barang_id,
            'rt_lt_univ' => $varian->tipe_excel,
            'size' => $varian->size,
        ];

        $page = Livewire::actingAs($this->admin())->test(CreateBufferRequest::class);

        // Tiga baris varian sama: 5 - 2 = 3 pcs tersisa untuk baris ini.
        $page->fillForm([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $siapEdar->id,
            'items' => [$baris(), $baris(), $baris()],
        ]);

        $page->assertSee('Stok buffer tersedia: 3 pcs (dari 5 pcs, 2 pcs dipakai baris lain di form ini)', escape: false);

        // Tambah satu baris lagi → sisa 2 pcs.
        $page->call('$refresh');
        $page->fillForm([
            'items' => [$baris(), $baris(), $baris(), $baris()],
        ]);

        $page->assertSee('Stok buffer tersedia: 2 pcs (dari 5 pcs, 3 pcs dipakai baris lain di form ini)', escape: false);
    }

    /**
     * Kalau baris lain menghabiskan stok, jangan tampilkan angka positif palsu.
     */
    public function test_baris_lain_menghabiskan_stok_ditampilkan_nol(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 2);

        $baris = [
            'barang_id' => $varian->barang_id,
            'rt_lt_univ' => $varian->tipe_excel,
            'size' => $varian->size,
        ];

        $page = Livewire::actingAs($this->admin())->test(CreateBufferRequest::class);

        $page->fillForm([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $siapEdar->id,
            'items' => [$baris, $baris, $baris],
        ]);

        $page->assertSee('Stok buffer tersedia: 0 pcs — 2 pcs sudah dipakai baris lain di form ini.', escape: false);
    }

    public function test_jalur_poll_yang_dipakai_browser_menghasilkan_angka_baru(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 100);

        $page = Livewire::actingAs($this->admin())->test(CreateBufferRequest::class);
        $page->fillForm($this->isianPengambilan($buffer, $siapEdar, $varian, 3));

        // Ambil kunci komponen persis seperti yang ditulis di HTML — kalau
        // jalur ini putus, tesnya gagal, bukan diam-diam lolos.
        preg_match_all(
            "/partiallyRenderSchemaComponent\\('([^']+)'\\)/",
            $page->html(),
            $cocok,
        );

        $kunci = collect($cocok[1] ?? [])
            ->first(fn (string $k): bool => str_contains($k, 'items.0.size'));

        $this->assertNotNull(
            $kunci,
            'Field size harus punya kunci poll; tanpa itu angka stok tidak pernah menyegar di browser.',
        );

        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 50, [
            'tanggal' => now()->toDateString(),
        ]);

        $page->call('partiallyRenderSchemaComponent', $kunci);

        /** @var array<string, mixed> $partials */
        $partials = $page->effects['partials'] ?? [];

        $this->assertStringContainsString(
            '150 pcs',
            json_encode($partials),
            'Partial render dari poll harus membawa angka stok terbaru, bukan HTML basi.',
        );
    }

    public function test_varian_tanpa_stok_diberi_peringatan_bukan_angka_menyesatkan(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();

        $page = Livewire::actingAs($this->admin())->test(CreateBufferRequest::class);
        $page->fillForm($this->isianPengambilan($buffer, $siapEdar, $varian, 1));

        $page->assertSee('Stok buffer varian ini kosong', escape: false);
    }

    // =================================================================
    // 3. Stok buffer dari halaman Stok Buffer
    // =================================================================

    public function test_barang_masuk_dari_halaman_membuat_baris_stok_baru(): void
    {
        $buffer = $this->gudangBuffer();
        $varian = $this->varian();

        Livewire::actingAs($this->admin())
            ->test(ListBufferStocks::class)
            ->mountAction('barangMasuk')
            ->fillForm([
                'gudang_id' => $buffer->id,
                'barang_id' => $varian->barang_id,
                'barang_varian_id' => $varian->id,
                'qty' => 25,
                'tanggal' => now()->toDateString(),
            ])
            ->callMountedAction();

        $this->assertSame(
            25,
            BufferStock::qtyUntuk($buffer->id, $varian->id),
            'Stok buffer harus bertambah sejumlah yang diisi.',
        );

        $gerak = BufferStockMovement::query()->latest('id')->first();
        $this->assertSame(TipeMutasiBuffer::Masuk, $gerak->tipe);
        $this->assertSame(25, $gerak->qty_sesudah);
        $this->assertSame(0, $gerak->qty_sebelum);
    }

    public function test_penyesuaian_menyetel_stok_ke_angka_hitung_ulang(): void
    {
        $buffer = $this->gudangBuffer();
        $varian = $this->varian();
        $stok = $this->isiStok($buffer, $varian, 40);

        Livewire::actingAs($this->admin())
            ->test(ListBufferStocks::class)
            ->mountAction(TestAction::make('penyesuaianStok')->table($stok))
            ->fillForm([
                'qty_baru' => 37,
                'tanggal' => now()->toDateString(),
                'catatan' => 'hasil stock opname 26/09',
            ])
            ->callMountedAction();

        $this->assertSame(37, (int) $stok->refresh()->qty);

        $gerak = BufferStockMovement::query()->latest('id')->first();
        $this->assertSame(TipeMutasiBuffer::Penyesuaian, $gerak->tipe);
        $this->assertSame(40, $gerak->qty_sebelum);
        $this->assertSame(37, $gerak->qty_sesudah);
    }

    public function test_penyesuaian_wajib_beralasan(): void
    {
        $buffer = $this->gudangBuffer();
        $varian = $this->varian();
        $stok = $this->isiStok($buffer, $varian, 40);

        Livewire::actingAs($this->admin())
            ->test(ListBufferStocks::class)
            ->mountAction(TestAction::make('penyesuaianStok')->table($stok))
            ->fillForm([
                'qty_baru' => 37,
                'tanggal' => now()->toDateString(),
                'catatan' => '',
            ])
            ->callMountedAction()
            ->assertHasFormErrors(['catatan']);

        $this->assertSame(40, (int) $stok->refresh()->qty);
    }

    // =================================================================
    // 4. Pengambilan dari halaman
    // =================================================================

    public function test_pengambilan_dari_halaman_memotong_stok_dan_melahirkan_unit(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 10);

        Livewire::actingAs($this->admin())
            ->test(CreateBufferRequest::class)
            ->fillForm($this->isianPengambilan($buffer, $siapEdar, $varian, 4))
            ->call('create')
            ->assertHasNoFormErrors();

        // BARANG KELUAR: stok buffer langsung bergerak, dokumen lahir Diterima,
        // dan unitnya lahir Ready — tidak ada langkah verifikasi barang masuk.
        $dokumen = BufferRequest::query()->firstOrFail();

        $this->assertSame('K01.'.now()->format('m.y'), $dokumen->no);
        $this->assertSame(BufferRequestStatus::Diterima, $dokumen->status);
        $this->assertSame(
            6,
            BufferStock::qtyUntuk($buffer->id, $varian->id),
            'Stok buffer harus langsung berkurang sejumlah yang diambil.',
        );

        $unit = Unit::query()->where('gudang_id', $siapEdar->id)->get();
        $this->assertCount(4, $unit, 'Empat pcs = empat unit berkode GB.');
        $this->assertSame(
            [StatusUnit::Ready],
            $unit->pluck('status')->unique()->all(),
            'Unit langsung Ready — boleh dijual tanpa langkah verifikasi.',
        );
        $this->assertNotNull($dokumen->verified_at);

        $unit = Unit::query()->where('gudang_id', $siapEdar->id)->get();

        $this->assertCount(4, $unit, 'Empat pcs = empat unit berkode GB.');
        $this->assertSame(
            $dokumen->items()->firstOrFail()->kode_gb_awal,
            $unit->first()->kode_gb,
            'Kode GB unit harus mulai dari kode awal yang dicatat di rincian.',
        );
        $this->assertSame([StatusUnit::Ready], $unit->pluck('status')->unique()->all());
    }

    public function test_baris_kosong_di_repeater_diabaikan_bukan_bikin_gagal(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 10);

        // Satu baris = satu pcs: mengambil 2 pcs berarti 2 baris. Baris kedua
        // sengaja dibiarkan kosong — hal biasa yang harus diabaikan, bukan
        // menggagalkan dokumen.
        $isian = $this->isianPengambilan($buffer, $siapEdar, $varian, 1);
        $isian['items'][0]['qty'] = 1;
        $isian['items'][1] = $isian['items'][0];
        $isian['items'][2] = [
            'barang_id' => null,
            'barang_varian_id' => null,
            'rt_lt_univ' => null,
            'size' => null,
            'qty' => null,
        ];

        Livewire::actingAs($this->admin())
            ->test(CreateBufferRequest::class)
            ->fillForm($isian)
            ->call('create')
            ->assertHasNoFormErrors();

        $dokumen = BufferRequest::query()->firstOrFail();

        $this->assertSame(2, $dokumen->items()->count(), 'Baris kosong tidak boleh ikut tersimpan.');

        $this->konfirmasiLewatTombol($dokumen);

        $this->assertSame(
            8,
            BufferStock::qtyUntuk($buffer->id, $varian->id),
            'Yang terpotong hanya 2 pcs — baris kosong tidak boleh ikut dihitung.',
        );
    }

    public function test_pengambilan_melebihi_stok_ditolak_tanpa_menyisakan_apa_pun(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 3);

        Livewire::actingAs($this->admin())
            ->test(CreateBufferRequest::class)
            ->fillForm($this->isianPengambilan($buffer, $siapEdar, $varian, 5))
            ->call('create')
            ->assertHasFormErrors();

        $this->assertSame(3, BufferStock::qtyUntuk($buffer->id, $varian->id), 'Stok tidak boleh tersentuh.');
        $this->assertSame(0, BufferRequest::query()->count(), 'Dokumen gagal tidak boleh tersimpan.');
        $this->assertSame(0, Unit::query()->count(), 'Tidak boleh ada unit setengah jadi.');
    }

    public function test_pembatalan_mengembalikan_stok_dan_membatalkan_unit(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 10);

        Livewire::actingAs($this->admin())
            ->test(CreateBufferRequest::class)
            ->fillForm($this->isianPengambilan($buffer, $siapEdar, $varian, 4))
            ->call('create');

        $dokumen = BufferRequest::query()->firstOrFail();

        // Batalkan hanya masuk akal setelah stoknya benar-benar bergerak, jadi
        // dokumennya disetujui lebih dulu — persis alur di produksi.
        $this->konfirmasiLewatTombol($dokumen);

        $this->assertSame(6, BufferStock::qtyUntuk($buffer->id, $varian->id));

        Livewire::actingAs($this->admin())
            ->test(ListBufferRequests::class)
            ->mountAction(TestAction::make('batalkan')->table($dokumen))
            ->callMountedAction();

        $this->assertSame(
            10,
            BufferStock::qtyUntuk($buffer->id, $varian->id),
            'Stok buffer harus kembali penuh setelah pembatalan.',
        );
        $this->assertSoftDeleted($dokumen);
        $this->assertSame(
            0,
            Unit::query()->where('gudang_id', $siapEdar->id)->where('status', StatusUnit::Ready)->count(),
        );
    }

    public function test_pembatalan_ditolak_kalau_ada_unit_yang_sudah_keluar(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 10);

        Livewire::actingAs($this->admin())
            ->test(CreateBufferRequest::class)
            ->fillForm($this->isianPengambilan($buffer, $siapEdar, $varian, 4))
            ->call('create');

        $dokumen = BufferRequest::query()->firstOrFail();

        $this->konfirmasiLewatTombol($dokumen);

        // Salah satu unitnya sudah terjual — membatalkan sekarang akan menghapus
        // jejak penjualan yang sungguh terjadi.
        Unit::query()->where('gudang_id', $siapEdar->id)->firstOrFail()
            ->update(['status' => StatusUnit::Terjual, 'tgl_terjual' => now()]);

        Livewire::actingAs($this->admin())
            ->test(ListBufferRequests::class)
            ->mountAction(TestAction::make('batalkan')->table($dokumen))
            ->callMountedAction()
            ->assertNotified();

        $this->assertNull($dokumen->fresh()->deleted_at, 'Dokumen tidak boleh ikut terhapus.');
        $this->assertSame(
            6,
            BufferStock::qtyUntuk($buffer->id, $varian->id),
            'Stok tidak boleh dikembalikan kalau pembatalan gagal.',
        );
    }

    // =================================================================
    // 5. Hak akses
    // =================================================================

    public function test_marketing_tidak_bisa_membuka_halaman_buffer(): void
    {
        $marketing = User::factory()->marketing()->create();

        $this->actingAs($marketing)
            ->get(ListBufferStocks::getUrl())
            ->assertForbidden();

        $this->actingAs($marketing)
            ->get(ListBufferRequests::getUrl())
            ->assertForbidden();
    }

    public function test_staf_cabang_boleh_melihat_tapi_tidak_boleh_mengambil(): void
    {
        $cabang = $this->gudangSiapEdar();
        $staf = $this->stafBuffer($cabang);

        $this->actingAs($staf)->get(ListBufferStocks::getUrl())->assertOk();
        $this->actingAs($staf)->get(ListBufferRequests::getUrl())->assertOk();
        $this->actingAs($staf)->get(CreateBufferRequest::getUrl())->assertForbidden();
    }

    public function test_staf_cabang_tidak_boleh_mengunci_gudang_cabangnya_sebagai_asal(): void
    {
        // Regresi: `gudangAsalTerkunci()` dulu mengembalikan gudang user apa pun
        // asal role-nya Gudang — termasuk gudang CABANG. Akibatnya field "Dari
        // Gudang Buffer" terkunci ke gudang siap edar (yang bahkan tidak ada di
        // daftar options-nya), dan `gudangAsalSah()` memaksa nilai itu di server.
        $cabang = $this->gudangSiapEdar();
        $buffer = $this->gudangBuffer();
        $staf = $this->stafCabang($cabang);

        $this->actingAs($staf);
        $this->assertNull(
            BufferRequestForm::gudangAsalTerkunci(),
            'Gudang cabang (siap_edar) tidak boleh dikunci sebagai asal pengambilan.',
        );
        $this->assertSame(
            (int) $buffer->id,
            BufferRequestForm::gudangAsalSah((int) $buffer->id),
            'Gudang bertipe buffer tetap sah dipakai sebagai asal.',
        );

        // Yang terkunci cuma untuk staf gudang BUFFER, dan nilainya gudangnya sendiri.
        $stafBuffer = $this->stafBuffer($buffer);
        $this->actingAs($stafBuffer);
        $this->assertSame((int) $buffer->id, BufferRequestForm::gudangAsalTerkunci());
    }

    public function test_gudang_cabang_ditolak_sebagai_asal_pengambilan(): void
    {
        // Lapis kedua: kalaupun id gudang cabang dikirim langsung ke server
        // (request dikarang, atau admin salah pilih), `gudangAsalSah()` menolak
        // sebagai error validasi — bukan diam-diam mencatat stok keluar cabang.
        $cabang = $this->gudangSiapEdar();
        $staf = $this->stafCabang($cabang);

        $this->actingAs($staf);

        try {
            BufferRequestForm::gudangAsalSah((int) $cabang->id);
            $this->fail('Gudang cabang seharusnya ditolak sebagai asal pengambilan.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.gudang_buffer_id', $e->errors());
        }
    }

    public function test_halaman_daftar_pengambilan_punya_tombol_buat_untuk_admin(): void
    {
        // Regresi: Filament 5 TIDAK menambahkan CreateAction sendiri ke halaman
        // daftar — tiap halaman harus mendeklarasikan getHeaderActions(). Tanpa
        // itu halaman daftar tampil kosong tanpa satu pun jalan masuk, walau
        // canCreate() = true dan rute /create hidup. Persis keluhan "pakai akun
        // admin kok gabisa": admin bisa membuka menunya, tapi tidak ada tombol.
        $this->actingAs($this->admin());
        $html = $this->get(ListBufferRequests::getUrl())->assertOk()->getContent();

        $this->assertTrue(
            $this->adaTautanKe($html, CreateBufferRequest::getUrl()),
            'Halaman daftar pengambilan harus punya tautan ke halaman tambah.',
        );
    }

    public function test_staf_cabang_tidak_dilihatkan_tombol_buat_pengambilan(): void
    {
        // Sisi sebaliknya: yang memang TIDAK boleh mengambil jangan diberi tombol.
        // Halaman tetap boleh dibuka (mereka perlu melihat dokumennya).
        $cabang = $this->gudangSiapEdar();
        $staf = $this->stafCabang($cabang);

        $this->actingAs($staf);
        $html = $this->get(ListBufferRequests::getUrl())->assertOk()->getContent();

        $this->assertFalse(
            $this->adaTautanKe($html, CreateBufferRequest::getUrl()),
            'Staf gudang cabang tidak boleh diberi tautan tambah pengambilan.',
        );
    }

    /**
     * Apakah HTML benar-benar memuat <a href> ke URL itu?
     *
     * Dipakai alih-alih `assertSee($url)` karena tombol yang tidak berhak dilihat
     * tetap bisa meninggalkan jejaknya di HTML: Filament menyimpan konfigurasi
     * action — termasuk URL-nya — di atribut `wire:snapshot` sebagai JSON. Saat
     * tombol "Buat" dideklarasikan tanpa dikunci visibilitasnya, URL /create
     * memang muncul di HTML untuk staf cabang yang tidak boleh memakainya,
     * sehingga `assertDontSee` gagal walaupun tombolnya jelas terlihat. Parsing
     * DOM hanya melihat elemen sungguhan; isi atribut JSON tidak terbaca sebagai
     * markup.
     */
    private function adaTautanKe(string $html, string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $dom = new \DOMDocument();

        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        return (new \DOMXPath($dom))->query('//a[contains(@href, "'.$path.'")]')->length > 0;
    }

    public function test_halaman_daftar_stok_buffer_punya_tombol_barang_masuk(): void
    {
        // Halaman ini memakai action sendiri (bukan CreateAction) karena baris
        // stok tidak boleh dibuat lewat CRUD biasa. Pola yang sama harus ada,
        // kalau tidak gudang tidak punya cara memasukkan stok sama sekali.
        $buffer = $this->gudangBuffer();
        $staf = $this->stafBuffer($buffer);

        $this->actingAs($staf)
            ->get(ListBufferStocks::getUrl())
            ->assertOk()
            ->assertSee('Barang Masuk');
    }

    public function test_staf_gudang_buffer_boleh_mengambil_barang(): void
    {
        $buffer = $this->gudangBuffer();
        $staf = $this->stafBuffer($buffer);

        $this->actingAs($staf)->get(CreateBufferRequest::getUrl())->assertOk();

        // Yang berhak juga harus benar-benar DIBERI tombolnya di halaman daftar.
        $html = $this->get(ListBufferRequests::getUrl())->assertOk()->getContent();
        $this->assertTrue(
            $this->adaTautanKe($html, CreateBufferRequest::getUrl()),
            'Staf gudang buffer harus melihat tautan tambah pengambilan.',
        );
    }

    public function test_staf_gudang_tidak_bisa_mengambil_dari_buffer_lain(): void
    {
        $bufferSendiri = $this->gudangBuffer();
        $bufferLain = $this->gudangBuffer();
        $tujuan = $this->gudangSiapEdar();
        $staf = $this->stafBuffer($bufferSendiri);
        $varian = $this->varian();

        $this->isiStok($bufferSendiri, $varian, 5);
        $this->isiStok($bufferLain, $varian, 9);

        // Form sengaja diisi gudang buffer LAIN — persis seperti request yang
        // dikarang. Field-nya terkunci di tampilan, tapi state tetap terkirim,
        // jadi satu-satunya penjaga yang berarti ada di sisi server.
        Livewire::actingAs($staf)
            ->test(CreateBufferRequest::class)
            ->fillForm($this->isianPengambilan($bufferLain, $tujuan, $varian, 2))
            ->call('create')
            ->assertHasNoFormErrors();

        $dokumen = BufferRequest::query()->firstOrFail();

        $this->assertSame(
            $bufferSendiri->id,
            (int) $dokumen->gudang_buffer_id,
            'Gudang asal harus dipaksa ke gudang staf sendiri, apa pun yang dikirim form.',
        );

        // Disetujui dulu supaya efek stoknya benar-benar terjadi — di situlah
        // terlihat gudang mana yang stoknya bergerak.
        $this->konfirmasiLewatTombol($dokumen);

        $this->assertSame(
            9,
            BufferStock::qtyUntuk($bufferLain->id, $varian->id),
            'Stok gudang buffer lain tidak boleh tersentuh.',
        );

        $this->assertSame(
            3,
            BufferStock::qtyUntuk($bufferSendiri->id, $varian->id),
            'Yang terpotong harus stok gudang staf sendiri.',
        );
    }

    // =================================================================
    // 6. Cetak
    // =================================================================

    public function test_cetak_butuh_login(): void
    {
        $buffer = $this->gudangBuffer();
        $siapEdar = $this->gudangSiapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 5);

        $dokumen = PengambilanBuffer::simpan(
            $this->isianPengambilan($buffer, $siapEdar, $varian, 2),
            $this->isianPengambilan($buffer, $siapEdar, $varian, 2)['items'],
        );

        $this->get(route('pengambilan-buffer.cetak', ['record' => $dokumen]))->assertRedirect();

        $this->actingAs(User::factory()->marketing()->create())
            ->get(route('pengambilan-buffer.cetak', ['record' => $dokumen]))
            ->assertForbidden();

        $this->actingAs($this->admin())
            ->get(route('pengambilan-buffer.cetak', ['record' => $dokumen]))
            ->assertOk()
            ->assertSee('Form Pengambilan Buffer Stock')
            ->assertSee($dokumen->no)
            ->assertSee($varian->size);
    }

    // =================================================================
    // 7. Dashboard
    // =================================================================

    public function test_kartu_dashboard_menampilkan_total_aset_buffer_stock(): void
    {
        $buffer = $this->gudangBuffer();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 156);

        Livewire::actingAs($this->admin())
            ->test(RingkasanBuffer::class)
            ->assertSee('Total Aset Buffer Stock')
            ->assertSee('156 pcs');
    }

    public function test_kartu_buffer_tidak_muncul_untuk_marketing(): void
    {
        // Gerbangnya diuji langsung, bukan lewat HTTP: dashboard marketing
        // adalah halaman terpisah (DashboardMarketing) dan `/app` memang 403
        // untuk mereka — jadi 403 di sini tidak membuktikan apa pun soal kartu.
        $this->actingAs(User::factory()->marketing()->create());
        $this->assertFalse(RingkasanBuffer::canView(), 'Marketing tidak boleh melihat kartu buffer.');

        $this->actingAs($this->admin());
        $this->assertTrue(RingkasanBuffer::canView(), 'Admin harus melihat kartu buffer.');
    }

    public function test_halaman_riwayat_menampilkan_jejak_perubahan_stok(): void
    {
        $buffer = $this->gudangBuffer();
        $varian = $this->varian();
        $stok = $this->isiStok($buffer, $varian, 12);

        $this->actingAs($this->admin())
            ->get(ViewBufferStock::getUrl(['record' => $stok]))
            ->assertOk()
            ->assertSee('Riwayat Stok');
    }

    public function test_role_gudang_dan_admin_boleh_masuk_stok_buffer(): void
    {
        $buffer = $this->gudangBuffer();
        $staf = $this->stafBuffer($buffer);

        $this->assertTrue(
            $this->bolehUbahStokSebagai($staf),
            'Staf gudang buffer harus boleh menambah stok gudangnya sendiri.',
        );

        $this->assertTrue(
            $this->bolehUbahStokSebagai(User::factory()->supervisor()->create()),
            'Supervisor harus boleh menambah stok.',
        );

        $this->assertFalse(
            $this->bolehUbahStokSebagai($this->stafBuffer($this->gudangSiapEdar())),
            'Staf cabang tidak boleh menggeser angka stok buffer pusat.',
        );

        $this->assertFalse(
            $this->bolehUbahStokSebagai(User::factory()->marketing()->create()),
            'Marketing tidak boleh menggeser angka stok.',
        );
    }

    private function bolehUbahStokSebagai(User $user): bool
    {
        // Cukup actingAs: gerbangnya membaca auth()->user() langsung.
        $this->actingAs($user);

        return BufferStockResource::bolehUbahStok();
    }
}
