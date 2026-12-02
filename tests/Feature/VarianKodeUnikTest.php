<?php

namespace Tests\Feature;

use App\Filament\Resources\Barangs\Pages\EditBarang;
use App\Filament\Resources\Barangs\RelationManagers\VariansRelationManager;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * `kode_varian` adalah "Kode_Unik" barang di gudang (flowchart SMI:
 * TABLE_GUDANG.Kode_Unik sebagai Unique Key), jadi ia unik **global** —
 * bukan hanya unik di dalam satu produk.
 *
 * Constraint-nya sudah ada di database (`barang_varians_kode_varian_unique`,
 * migration 2026_09_22_070000), tetapi form `VariansRelationManager` tidak
 * punya validasi apa pun. Akibatnya admin yang mengetik kode duplikat menabrak
 * `SQLSTATE[23000] ... Duplicate entry ... for key
 * 'barang_varians_kode_varian_unique'` — error SQL mentah, bukan pesan yang
 * bisa dimengerti (terbukti di laravel.log 2026-09-26 11:46, untuk create
 * maupun update).
 *
 * Test ini menjaga agar penolakan terjadi di lapisan validasi form, sehingga
 * pesannya berbahasa Indonesia dan admin tahu apa yang harus diperbaiki.
 *
 * CATATAN COLLATION (penting bila menambah test di sini):
 * Produksi memakai MariaDB dengan `kode_varian` bercollation
 * `utf8mb4_unicode_ci` — perbandingannya case-INSENSITIVE dan PAD SPACE.
 * Test suite memakai SQLite yang case-SENSITIVE dan tidak PAD SPACE.
 * Akibatnya perbandingan "KB-JZ-F2" vs "kb-jz-f2" berperilaku beda di kedua
 * lingkungan: di produksi rule `unique()` sudah menangkapnya (query-nya ikut
 * case-insensitive), di SQLite tidak. Karena itu test di sini sengaja TIDAK
 * menguji duplikat beda huruf besar/kecil — test semacam itu akan hijau di
 * produksi tapi merah di suite, dan sebaliknya menyesatkan.
 * Yang diuji adalah hal yang berlaku di kedua driver: keunikan lintas produk,
 * penolakan duplikat, dan pemangkasan spasi (`->trim()`).
 */
class VarianKodeUnikTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function form(Barang $barang, array $data): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::actingAs($this->admin())
            ->test(VariansRelationManager::class, [
                'ownerRecord' => $barang,
                'pageClass' => EditBarang::class,
            ])
            ->callTableAction('create', data: $data);
    }

    /**
     * @return array<int, string> semua pesan error, apa pun bentuk key-nya
     */
    private function pesan(\Livewire\Features\SupportTesting\Testable $komponen): array
    {
        return collect($komponen->errors()->toArray())->flatten()->all();
    }

    private function varianLain(string $kode): BarangVarian
    {
        return BarangVarian::create([
            'barang_id' => Barang::factory()->create()->id,
            'kode_varian' => $kode,
            'nama_varian' => 'Sudah Ada',
            'price_list' => 1_000_000,
            'harga_pokok' => 100_000,
        ]);
    }

    public function test_kode_varian_duplikat_ditolak_dengan_pesan_form_bukan_error_sql(): void
    {
        $this->varianLain('DUP1');

        $barang = Barang::factory()->create();

        $komponen = $this->form($barang, [
            'kode_varian' => 'DUP1',
            'nama_varian' => 'Duplikat',
            'price_list' => 1_000_000,
            'harga_pokok' => 100_000,
        ]);

        $komponen->assertHasTableActionErrors(['kode_varian']);

        $this->assertSame(1, BarangVarian::count(), 'varian duplikat tidak boleh tersimpan');
        $this->assertNull(
            BarangVarian::where('barang_id', $barang->id)->first(),
            'tidak ada varian baru di produk ini',
        );
    }

    public function test_pesan_error_menyebut_kode_yang_bentrok_dan_menjelaskan_keunikannya(): void
    {
        $this->varianLain('MWKFS03');

        $komponen = $this->form(Barang::factory()->create(), [
            'kode_varian' => 'MWKFS03',
            'nama_varian' => 'Varian Uji',
        ]);

        $pesan = $this->pesan($komponen);

        $this->assertCount(1, $pesan);
        $this->assertStringContainsString('MWKFS03', $pesan[0], 'admin harus tahu kode mana yang bentrok');
        $this->assertStringContainsString('sudah dipakai', $pesan[0]);
        $this->assertStringContainsString('seluruh produk', $pesan[0], 'jelaskan bahwa keunikannya global');
    }

    /**
     * Aturan bisnis intinya: kode unik LINTAS produk, bukan per produk.
     * Inilah yang membuat kolom ini layak jadi Kode_Unik gudang.
     */
    public function test_keunikan_berlaku_lintas_produk_bukan_hanya_di_dalam_satu_produk(): void
    {
        $produkA = Barang::factory()->create();
        $produkB = Barang::factory()->create();

        $this->form($produkA, ['kode_varian' => 'SAMA1', 'nama_varian' => 'Di Produk A'])
            ->assertHasNoTableActionErrors();

        $this->assertSame(1, BarangVarian::count(), 'kode baru pertama harus tersimpan');

        // Produk B memakai kode yang sudah dipakai produk A -> harus ditolak.
        $this->form($produkB, ['kode_varian' => 'SAMA1', 'nama_varian' => 'Di Produk B'])
            ->assertHasTableActionErrors(['kode_varian']);

        $this->assertSame(1, BarangVarian::count());
        $this->assertNull(BarangVarian::where('barang_id', $produkB->id)->first());
    }

    public function test_ubah_varian_tanpa_mengganti_kode_tetap_bisa_disimpan(): void
    {
        $barang = Barang::factory()->create();
        $varian = BarangVarian::factory()->for($barang)->create([
            'kode_varian' => 'TETAP1',
            'nama_varian' => 'Nama Lama',
        ]);

        Livewire::actingAs($this->admin())
            ->test(VariansRelationManager::class, [
                'ownerRecord' => $barang,
                'pageClass' => EditBarang::class,
            ])
            ->callTableAction('edit', $varian, data: [
                'kode_varian' => 'TETAP1',
                'nama_varian' => 'Nama Baru',
                'price_list' => 2_000_000,
                'harga_pokok' => 500_000,
            ])
            ->assertHasNoTableActionErrors();

        $varian->refresh();

        $this->assertSame('Nama Baru', $varian->nama_varian);
        $this->assertSame('TETAP1', $varian->kode_varian);
    }

    public function test_ubah_varian_ke_kode_milik_varian_lain_ditolak(): void
    {
        $this->varianLain('PUNYA2');

        $barang = Barang::factory()->create();
        $varian = BarangVarian::factory()->for($barang)->create(['kode_varian' => 'ASAL1']);

        Livewire::actingAs($this->admin())
            ->test(VariansRelationManager::class, [
                'ownerRecord' => $barang,
                'pageClass' => EditBarang::class,
            ])
            ->callTableAction('edit', $varian, data: [
                'kode_varian' => 'PUNYA2',
                'nama_varian' => 'Bajakan',
            ])
            ->assertHasTableActionErrors(['kode_varian']);

        $this->assertSame('ASAL1', $varian->refresh()->kode_varian, 'kode lama harus bertahan');
    }

    public function test_kode_varian_wajib_diisi(): void
    {
        $this->form(Barang::factory()->create(), [
            'kode_varian' => '',
            'nama_varian' => 'Tanpa Kode',
        ])->assertHasTableActionErrors(['kode_varian']);

        $this->assertSame(0, BarangVarian::count());
    }

    /**
     * Spasi di ujung harus dipangkas SEBELUM divalidasi.
     *
     * Tanpa `->trim()`, kode ber-spasi depan seperti " KB-JZ-F2" lolos validasi
     * unique DAN lolos constraint database: MariaDB memakai collation
     * utf8mb4_unicode_ci yang PAD SPACE (spasi **belakang** diabaikan) tetapi
     * spasi **depan** tetap dianggap karakter berbeda. Hasilnya baris kembar
     * yang tak terlihat — "KB-JZ-F2" dan " KB-JZ-F2" hidup berdampingan
     * (terbukti via probe langsung ke MariaDB produksi).
     */
    public function test_spasi_di_ujung_kode_dipangkas_sebelum_divalidasi(): void
    {
        $this->varianLain('DUP1');

        foreach ([' DUP1', 'DUP1 ', '  DUP1  '] as $kode) {
            $komponen = $this->form(Barang::factory()->create(), [
                'kode_varian' => $kode,
                'nama_varian' => 'Uji Spasi',
            ]);

            $komponen->assertHasTableActionErrors(['kode_varian']);

            $this->assertSame(
                1,
                BarangVarian::count(),
                "kode [{$kode}] harus ditolak sebagai duplikat setelah dipangkas",
            );
        }
    }

    /**
     * Nilai yang tersimpan harus sudah dipangkas, bukan hanya divalidasi.
     */
    public function test_kode_tersimpan_tanpa_spasi_pembungkus(): void
    {
        $barang = Barang::factory()->create();

        $this->form($barang, ['kode_varian' => '  BERSIH1  ', 'nama_varian' => 'Uji'])
            ->assertHasNoTableActionErrors();

        $this->assertSame('BERSIH1', BarangVarian::where('barang_id', $barang->id)->value('kode_varian'));
    }
}
