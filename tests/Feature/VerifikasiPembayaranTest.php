<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Filament\Resources\Penjualans\Pages\ListPenjualans;
use App\Filament\Resources\Setorans\SetoranResource;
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

/** Finance verifies sales' transfer; Sales submits it. */
class VerifikasiPembayaranTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (Role::cases() as $role) {
            \Spatie\Permission\Models\Role::findOrCreate($role->value, 'web');
        }
    }

    private function varian(): BarangVarian
    {
        $barang = Barang::factory()->create();

        return BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'VP'.fake()->unique()->numberBetween(1000, 9999),
            'nama_varian' => 'Varian Uji',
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
            'status' => StatusUnit::MenungguAdmin,
            'via' => ViaPenjualan::Regular,
            'tgl_terjual' => now(),
            'setor_smi' => 600_000,
            'status_pembayaran' => StatusPembayaran::MenungguVerifikasi,
        ], $atribut));
    }

    private function sales(): User
    {
        $marketing = Marketing::create(['nama' => 'Sales Uji']);

        return User::factory()->create([
            'role' => Role::Marketing,
            'marketing_id' => $marketing->id,
        ]);
    }

    public function test_finance_tidak_melihat_tombol_transfer_sales(): void
    {
        $unit = $this->unit(['status_pembayaran' => StatusPembayaran::MenungguSetoran]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(ListPenjualans::class)
            ->assertOk()
            ->assertActionHidden(TestAction::make('updatePembayaran')->table($unit));
    }

    public function test_sales_membuka_modal_transfer_tanpa_error(): void
    {
        $sales = $this->sales();
        $unit = $this->unit([
            'marketing_id' => $sales->marketing_id,
            'status_pembayaran' => StatusPembayaran::MenungguSetoran,
        ]);

        Livewire::actingAs($sales)
            ->test(ListPenjualans::class)
            ->assertActionVisible(TestAction::make('updatePembayaran')->table($unit))
            ->callTableAction('updatePembayaran', $unit)
            ->assertHasNoActionErrors();
    }

    public function test_finance_memverifikasi_pembayaran_yang_sales_serahkan(): void
    {
        $unit = $this->unit();

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(ListPenjualans::class)
            ->assertActionVisible(TestAction::make('tandaiSelesai')->table($unit))
            ->assertActionHidden(TestAction::make('updatePembayaran')->table($unit))
            ->callTableAction('tandaiSelesai', $unit, ['nominal_diterima' => 1_020_000])
            ->assertHasNoActionErrors();

        $unit->refresh();

        $this->assertSame(StatusPembayaran::SudahTransfer, $unit->status_pembayaran);
        $this->assertSame(StatusUnit::Completed, $unit->status);
        $this->assertSame('1020000.00', (string) $unit->nominal_diterima);
    }

    public function test_tombol_verifikasi_hanya_muncul_setelah_sales_mengajukan(): void
    {
        $unit = $this->unit(['status_pembayaran' => StatusPembayaran::MenungguSetoran]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(ListPenjualans::class)
            ->assertActionHidden(TestAction::make('tandaiSelesai')->table($unit));
    }

    public function test_sales_tidak_bisa_memverifikasi_transfernya_sendiri(): void
    {
        $sales = $this->sales();
        $unit = $this->unit([
            'marketing_id' => $sales->marketing_id,
            'status_pembayaran' => StatusPembayaran::MenungguVerifikasi,
        ]);

        Livewire::actingAs($sales)
            ->test(ListPenjualans::class)
            ->assertActionHidden(TestAction::make('tandaiSelesai')->table($unit));

        $this->assertSame(StatusPembayaran::MenungguVerifikasi, $unit->refresh()->status_pembayaran);
    }

    public function test_finance_bisa_membuka_menu_pembayaran(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->assertTrue(SetoranResource::canViewAny());
    }
}
