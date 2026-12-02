<?php

namespace Tests\Feature;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Filament\Resources\Units\Pages\ListUnits;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Unit;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Plan §F5 — pemberitahuan antar-role.
 *
 * Alur klien punya dua titik serah-terima: gudang menyerahkan unit ke admin,
 * lalu admin mengembalikan hasilnya ke gudang. Yang dikunci di sini:
 *
 * 1. Penerimanya BENAR — bukan sekadar "ada notifikasi".
 * 2. Gudang lain TIDAK ikut menerima (itu gangguan, bukan informasi).
 * 3. Pengirim tidak menerima notifikasinya sendiri.
 *
 * Nomor 2 yang paling mudah rusak tanpa terlihat: query tanpa filter gudang
 * tetap "berhasil" dan notifikasinya tetap muncul — hanya salah orang.
 */
class NotifikasiTest extends TestCase
{
    use RefreshDatabase;

    private function varian(): BarangVarian
    {
        $barang = Barang::factory()->create();

        return BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'NTF'.fake()->unique()->numberBetween(1000, 9999),
            'nama_varian' => 'Varian Notifikasi',
            'price_list' => 1_000_000,
            'harga_pokok' => 200_000,
        ]);
    }

    private function unit(array $atribut = []): Unit
    {
        $varian = $this->varian();

        return Unit::create(array_merge([
            'barang_id' => $varian->barang_id,
            'barang_varian_id' => $varian->id,
            'gudang_id' => Gudang::factory()->create()->id,
            'tanggal_masuk' => now(),
            'status' => StatusUnit::Ready,
        ], $atribut));
    }

    private function jumlahNotifikasi(User $user): int
    {
        return $user->refresh()->notifications()->count();
    }

    // ------------------------------------------------------------------
    // Gudang → admin
    // ------------------------------------------------------------------

    public function test_tandai_terjual_memberi_tahu_admin_dan_supervisor(): void
    {
        $gudang = Gudang::factory()->create();
        $unit = $this->unit(['gudang_id' => $gudang->id]);

        $admin = User::factory()->admin()->create();
        $supervisor = User::factory()->supervisor()->create();
        $operator = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);
        $marketing = Marketing::factory()->create();

        Livewire::actingAs($operator)
            ->test(ListUnits::class)
            ->callAction(
                TestAction::make('tandaiTerjual')->table($unit),
                [
                    'tgl_terjual' => now()->toDateString(),
                    'via' => ViaPenjualan::Regular->value,
                    'marketing_id' => $marketing->id,
                    'dengan_tim_leader' => false,
                ],
            )
            ->assertHasNoActionErrors();

        $this->assertSame(1, $this->jumlahNotifikasi($admin), 'Admin harus menerima notifikasi unit baru.');
        $this->assertSame(1, $this->jumlahNotifikasi($supervisor), 'Supervisor juga memantau antrean admin.');

        // Operator gudang yang mengerjakan sendiri tidak perlu diberi tahu
        // bahwa dia baru saja mengerjakannya.
        $this->assertSame(0, $this->jumlahNotifikasi($operator));

        $this->assertStringContainsString(
            $unit->kode_gb,
            (string) $admin->refresh()->notifications()->first()->data['title'],
        );
    }

    public function test_admin_di_gudang_lain_tidak_ikut_menerima(): void
    {
        $gudang = Gudang::factory()->create();
        $unit = $this->unit(['gudang_id' => $gudang->id]);

        $operator = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);
        $gudangLain = User::factory()->gudang()->create([
            'gudang_id' => Gudang::factory()->create()->id,
        ]);
        $marketing = Marketing::factory()->create();

        Livewire::actingAs($operator)
            ->test(ListUnits::class)
            ->callAction(
                TestAction::make('tandaiTerjual')->table($unit),
                [
                    'tgl_terjual' => now()->toDateString(),
                    'via' => ViaPenjualan::Regular->value,
                    'marketing_id' => $marketing->id,
                    'dengan_tim_leader' => false,
                ],
            );

        $this->assertSame(
            0,
            $this->jumlahNotifikasi($gudangLain),
            'Notifikasi admin TIDAK boleh bocor ke gudang lain.',
        );
    }

    // ------------------------------------------------------------------
    // Admin → gudang
    // ------------------------------------------------------------------

    public function test_lengkapi_data_memberi_tahu_gudang_asal_saja(): void
    {
        $gudang = Gudang::factory()->create();
        $unit = $this->unit([
            'gudang_id' => $gudang->id,
            'status' => StatusUnit::MenungguAdmin,
            'via' => ViaPenjualan::Regular,
        ]);

        $admin = User::factory()->admin()->create();
        $operator = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);
        $gudangLain = User::factory()->gudang()->create([
            'gudang_id' => Gudang::factory()->create()->id,
        ]);

        Livewire::actingAs($admin)
            ->test(ListUnits::class)
            ->callAction(
                TestAction::make('lengkapiPenjualan')->table($unit),
                ['via' => ViaPenjualan::Regular->value],
            )
            ->assertHasNoActionErrors();

        $this->assertSame(StatusUnit::Completed, $unit->refresh()->status);
        $this->assertSame(1, $this->jumlahNotifikasi($operator), 'Gudang asal harus tahu unitnya selesai.');
        $this->assertSame(0, $this->jumlahNotifikasi($gudangLain), 'Gudang lain tidak boleh menerima.');
        $this->assertSame(0, $this->jumlahNotifikasi($admin), 'Admin tidak menerima notifikasinya sendiri.');
    }

    public function test_tandai_transfer_memberi_tahu_gudang(): void
    {
        $gudang = Gudang::factory()->create();
        $unit = $this->unit([
            'gudang_id' => $gudang->id,
            'status' => StatusUnit::Completed,
            'via' => ViaPenjualan::Regular,
            'status_pembayaran' => StatusPembayaran::BelumTransfer,
        ]);

        $admin = User::factory()->admin()->create();
        $operator = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);

        Livewire::actingAs($admin)
            ->test(ListUnits::class)
            ->callAction(TestAction::make('tandaiTransfer')->table($unit))
            ->assertHasNoActionErrors();

        $this->assertSame(StatusPembayaran::SudahTransfer, $unit->refresh()->status_pembayaran);
        $this->assertSame(1, $this->jumlahNotifikasi($operator));
    }

    public function test_batalkan_terjual_memberi_tahu_gudang(): void
    {
        $gudang = Gudang::factory()->create();
        $unit = $this->unit([
            'gudang_id' => $gudang->id,
            'status' => StatusUnit::MenungguAdmin,
            'via' => ViaPenjualan::Regular,
            'status_pembayaran' => StatusPembayaran::BelumTransfer,
        ]);

        $admin = User::factory()->admin()->create();
        $operator = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);

        Livewire::actingAs($admin)
            ->test(ListUnits::class)
            ->callAction(TestAction::make('batalkanTerjual')->table($unit))
            ->assertHasNoActionErrors();

        $this->assertSame(StatusUnit::Ready, $unit->refresh()->status);
        $this->assertSame(1, $this->jumlahNotifikasi($operator), 'Pembalikan keputusan gudang wajib diberitahukan.');
    }

    // ------------------------------------------------------------------
    // Kondisi tepi — jangan sampai error hanya karena tidak ada penerima
    // ------------------------------------------------------------------

    public function test_tidak_error_saat_gudang_tidak_punya_operator_aktif(): void
    {
        $gudang = Gudang::factory()->create();
        $unit = $this->unit([
            'gudang_id' => $gudang->id,
            'status' => StatusUnit::MenungguAdmin,
            'via' => ViaPenjualan::Regular,
        ]);

        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(ListUnits::class)
            ->callAction(
                TestAction::make('lengkapiPenjualan')->table($unit),
                ['via' => ViaPenjualan::Regular->value],
            )
            ->assertHasNoActionErrors();

        $this->assertSame(StatusUnit::Completed, $unit->refresh()->status);
    }

    public function test_operator_nonaktif_tidak_menerima_notifikasi(): void
    {
        $gudang = Gudang::factory()->create();
        $unit = $this->unit([
            'gudang_id' => $gudang->id,
            'status' => StatusUnit::MenungguAdmin,
            'via' => ViaPenjualan::Regular,
        ]);

        $admin = User::factory()->admin()->create();
        $nonaktif = User::factory()->gudang()->nonaktif()->create(['gudang_id' => $gudang->id]);

        Livewire::actingAs($admin)
            ->test(ListUnits::class)
            ->callAction(
                TestAction::make('lengkapiPenjualan')->table($unit),
                ['via' => ViaPenjualan::Regular->value],
            );

        $this->assertSame(0, $this->jumlahNotifikasi($nonaktif), 'Akun nonaktif tidak boleh dibanjiri notifikasi.');
    }
}
