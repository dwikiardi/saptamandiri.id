<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\TimMarketing;
use App\Enums\TipeMutasi;
use App\Enums\ViaPenjualan;
use App\Events\UnitBerubah;
use App\Support\KodeGb;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Ledger aset — satu baris = satu unit fisik (Plan §1.2).
 *
 * Dua hal yang sengaja TIDAK dilakukan di sini:
 *
 * 1. `kode_gb` tidak diisi user. Nomornya diambil dari App\Support\KodeGb di
 *    dalam transaksi penyimpanan (lihat booted()), sehingga tidak mungkin
 *    ada unit tanpa Kode GB atau nomor kembar.
 * 2. Rumus uang tidak dipercaya dari form. `hitungBlok()` dipanggil ulang saat
 *    saving, jadi angka di panel dan di database tidak bisa berbeda — sama
 *    seperti pola BarangVarian::booted().
 */
#[Fillable([
    'barang_id', 'barang_varian_id', 'gudang_id', 'penjualan_id',
    'tanggal_masuk', 'rt_lt_univ', 'size', 'brand',
    'no_po_pabrik', 'lot_number', 'lokasi_detail', 'tgl_dikirim',
    'status', 'tgl_terjual', 'via', 'marketing_id', 'tim',
    'price_list', 'setor_smi', 'harga_pokok', 'profit_smi',
    'nilai_ppn_11_reg', 'tim_leader_reg', 'total_ditransfer_reg',
    'customer_id', 'no_invoice', 'nilai_invoice', 'ppn_rs_manual',
    'nilai_ppn_11_rs', 'tim_leader_rs', 'total_ditransfer_rs',
    'dengan_tim_leader',
    'ke_dokter_siapa', 'harga_yang_dibayar',
    'status_pembayaran', 'tgl_transfer_ke_smi',
    'catatan', 'user_id',
    'bukti_transfer', 'nominal_diterima',
])]
class Unit extends Model
{
    use SoftDeletes;

    /**
     * Ambil snapshot harga dari varian yang dipilih.
     *
     * Dipanggil form (pratinjau langsung) maupun model (nilai final saat
     * simpan), sehingga keduanya tidak mungkin menyimpang.
     */
    public function ambilSnapshotHarga(): void
    {
        $varian = BarangVarian::query()->find($this->barang_varian_id);

        if ($varian === null) {
            return;
        }

        $this->price_list = $varian->price_list;
        $this->setor_smi = $varian->setor_smi;
        $this->harga_pokok = $varian->harga_pokok;
        $this->profit_smi = $varian->profit_smi;
    }

    /**
     * Hitung ulang seluruh kolom turunan sesuai blok jalurnya (Plan §1.2).
     *
     * Dipakai form sebagai pratinjau DAN dipanggil ulang saat saving.
     */
    public function hitungBlok(): void
    {
        $this->hitungBlokRegular();
        $this->hitungBlokRs();
    }

    /**
     * Regular: PPN 11% dari price list, bonus tim/leader 10% dari price list,
     * total transfer = setor SMI + PPN + (bonus bila skemanya pakai tim/leader).
     */
    public function hitungBlokRegular(): void
    {
        $persenPpn = Setting::angka(Setting::PPN_PERSEN);
        $persenTim = Setting::angka(Setting::PERSEN_TIM_LEADER);

        $priceList = (float) $this->price_list;

        $this->nilai_ppn_11_reg = round($priceList * $persenPpn / 100);
        // NB sheet: "Tim/Leader" 10% pricelist HANYA bila Tim Barat; selain itu 0.
        // Tidak lagi bergantung toggle — di sheet nilainya otomatis.
        $barat = $this->timMarketingBarat();
        $this->tim_leader_reg = $barat ? round($priceList * $persenTim / 100) : 0.0;
        $this->total_ditransfer_reg = round(
            (float) $this->setor_smi
            + (float) $this->nilai_ppn_11_reg
            + (float) $this->tim_leader_reg
        );
    }

    /**
     * Rumah Sakit: dua mode PPN (keputusan klien #1).
     *
     * - toggle OFF (default) → PPN dihitung dari `nilai_invoice` × 11%
     * - toggle ON            → admin mengisi `nilai_ppn_11_rs` sendiri, nilai
     *                          otomatis TIDAK menimpanya
     */
    public function hitungBlokRs(): void
    {
        $persenPpn = Setting::angka(Setting::PPN_PERSEN);
        $persenTim = Setting::angka(Setting::PERSEN_TIM_LEADER);

        if (! (bool) $this->ppn_rs_manual) {
            $this->nilai_ppn_11_rs = round((float) $this->nilai_invoice * $persenPpn / 100);
        }

        $barat = $this->timMarketingBarat();
        $this->tim_leader_rs = $barat ? round((float) $this->price_list * $persenTim / 100) : 0.0;
        $this->total_ditransfer_rs = round(
            (float) $this->setor_smi
            + (float) $this->nilai_ppn_11_rs
            + (float) $this->tim_leader_rs
        );
    }

    /**
     * NB sheet: "Tim/Leader" hanya terisi bila marketing-nya Tim Barat;
     * selain itu nilainya 0. Dibaca dari tim marketing (kolom `tim` unit
     * hanya salinan saat tandai terjual), jadi mengganti tim marketing
     * tidak bisa membuat angka lama menyimpang.
     */
    private function timMarketingBarat(): bool
    {
        $tim = $this->marketing_id !== null
            ? Marketing::query()->find($this->marketing_id)?->tim
            : null;

        return $tim === TimMarketing::Barat;
    }

    /**
     * Total yang harus ditransfer, mengikuti jalur penjualannya.
     */
    /**
     * Marketing fee otomatis (sheet `Stock Gudang Siap Edar PerArea`, AC13/AC14):
     * Harga Jual - Setor SMI - PPN 11% - Cabang - Ekspedisi Fee.
     * PPN mengikuti jalur: RS pakai PPN invoice, selain itu PPN regular.
     * Komponen yang kosong dianggap 0 (perilaku Excel); hasil null bila
     * Harga Jual belum diisi, supaya kolom tampil "-" bukan 0.
     */
    public function marketingFeeOtomatis(): ?float
    {
        $d = $this->cabangDetail;

        if ($d === null || $d->harga_kejual === null) {
            return null;
        }

        $ppn = $this->via === ViaPenjualan::RS
            ? (float) $this->nilai_ppn_11_rs
            : (float) $this->nilai_ppn_11_reg;

        return round(
            (float) $d->harga_kejual
            - (float) $this->setor_smi
            - $ppn
            - (float) $d->user_fee
            - (float) $d->ekspedisi_fee
        );
    }

    public function totalTransfer(): float
    {
        return (float) match ($this->via) {
            ViaPenjualan::RS => $this->total_ditransfer_rs,
            ViaPenjualan::Regular => $this->total_ditransfer_reg,
            // Donasi tidak punya PPN/tim leader; uang yang benar-benar
            // diterima adalah harga yang dibayar pembeli.
            ViaPenjualan::Donasi => $this->harga_yang_dibayar,
        };
    }

    /**
     * Kolom blok penjualan yang MASIH KOSONG untuk unit ini, dalam urutan
     * sheet — dipakai antrean Admin/Finance supaya admin tidak menebak
     * "data mana yang perlu dilengkapi".
     *
     * @return list<string>
     */
    public function kolomBelumLengkap(): array
    {
        $kolom = match ($this->via) {
            ViaPenjualan::RS => [
                'Nama PT/RS' => $this->customer_id,
                'No. Invoice' => $this->no_invoice,
                'Nilai PPn 11% RS' => $this->nilai_ppn_11_rs,
            ],
            ViaPenjualan::Regular => [
                'PPN 11%' => $this->nilai_ppn_11_reg,
                'Total Transfer' => $this->total_ditransfer_reg,
            ],
            ViaPenjualan::Donasi => [
                'Donasi ke Dokter' => $this->ke_dokter_siapa,
                'Harga Dibayar' => $this->harga_yang_dibayar,
            ],
            default => ['Jenis Penjualan' => null],
        };

        return array_keys(array_filter(
            $kolom,
            fn (mixed $nilai): bool => $nilai === null || $nilai === '',
        ));
    }

    /**
     * Ringkasan satu baris untuk kolom tabel: "Isi: …" atau "Lengkap".
     */
    public function ringkasBelumLengkap(): string
    {
        $kosong = $this->kolomBelumLengkap();

        return $kosong === [] ? 'Lengkap' : 'Isi: '.implode(', ', $kosong);
    }

    /**
     * Apakah unit ini sedang menunggu isian Admin/Finance — dipakai aksi
     * "Lengkapi Status Terjual" sebagai syarat, sekaligus diulang server-side
     * di dalam aksinya (UI dan penulis memakai aturan yang sama).
     */
    public function blokAdminBisaDiisi(): bool
    {
        return $this->status === StatusUnit::MenungguAdmin;
    }

    /**
     * Apakah blok admin sudah lengkap sehingga unit bisa di-Completed.
     */
    /**
     * Terjual tapi admin belum melengkapi blok penjualan (PPN/invoice/transfer).
     * Dipakai antrean admin, filter tabel, dan aksi "Lengkapi Status Terjual".
     */
    public function scopeMenungguIsianAdmin(Builder $query): Builder
    {
        return $query
            ->where('status', StatusUnit::MenungguAdmin)
            ->whereIn('status_pembayaran', [
                StatusPembayaran::BelumDiproses->value,
                StatusPembayaran::BelumTransfer->value,
            ])
            // Blok yang sudah lengkap bukan pekerjaan admin lagi.
            ->whereRaw('NOT (
                (via = \'regular\' and nilai_ppn_11_reg is not null and total_ditransfer_reg is not null)
                or (via = \'rs\' and no_invoice is not null and nilai_ppn_11_rs is not null and total_ditransfer_rs is not null)
                or (via = \'donasi\' and ke_dokter_siapa is not null and harga_yang_dibayar is not null)
            )');
    }

    /** Versi in-memory untuk record yang sudah dimuat. */
    public function menungguIsianAdmin(): bool
    {
        return $this->status === StatusUnit::MenungguAdmin
            && in_array($this->status_pembayaran, [
                StatusPembayaran::BelumDiproses,
                StatusPembayaran::BelumTransfer,
            ], true)
            && ! $this->blokAdminLengkap();
    }

    public function blokAdminLengkap(): bool
    {
        return match ($this->via) {
            ViaPenjualan::Regular => $this->nilai_ppn_11_reg !== null
                && $this->total_ditransfer_reg !== null,
            ViaPenjualan::RS => $this->no_invoice !== null
                && $this->nilai_ppn_11_rs !== null
                && $this->total_ditransfer_rs !== null,
            ViaPenjualan::Donasi => $this->ke_dokter_siapa !== null
                && $this->harga_yang_dibayar !== null,
            default => false,
        };
    }

    /**
     * @return BelongsTo<Barang, $this>
     */
    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class);
    }

    /**
     * @return BelongsTo<BarangVarian, $this>
     */
    public function varian(): BelongsTo
    {
        return $this->belongsTo(BarangVarian::class, 'barang_varian_id');
    }

    /**
     * @return BelongsTo<Penjualan, $this>
     */
    public function penjualan(): BelongsTo
    {
        return $this->belongsTo(Penjualan::class);
    }

    /**
     * @return BelongsTo<Gudang, $this>
     */
    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    /**
     * @return BelongsTo<Marketing, $this>
     */
    public function marketing(): BelongsTo
    {
        return $this->belongsTo(Marketing::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    /**
     * Detail lokal kolom cabang (hanya terisi untuk unit yang datanya ada di sheet cabang).
     *
     * @return HasOne<UnitCabangDetail, $this>
     */
    public function cabangDetail(): HasOne
    {
        return $this->hasOne(UnitCabangDetail::class);
    }

    public function mutasi(): HasMany
    {
        return $this->hasMany(StockMovement::class)->orderBy('tanggal');
    }

    /**
     * Batasi query ke data milik user (kecuali admin/supervisor).
     *
     * Dipakai Resource Unit sehingga role `gudang` tidak bisa melihat — apalagi
     * mengubah — aset gudang lain, walau URL-nya diketik langsung.
     *
     * Dua jenis pembatasan, karena dua role punya kunci yang berbeda:
     *  - `marketing` → dibatasi `marketing_id` (mereka tidak punya gudang)
     *  - `gudang`    → dibatasi `gudang_id`
     *
     * Marketing HARUS ditangani lebih dulu. Kalau tidak, `gudang_id`-nya yang
     * kosong akan jatuh ke `whereRaw('1 = 0')` dan marketing tidak melihat
     * data apa pun.
     */
    public function scopeUntukPengguna(Builder $query, ?User $user = null): Builder
    {
        $user ??= Auth::user();

        if (! $user instanceof User) {
            return $query;
        }

        // Admin (SuperAdmin) dan Supervisor melihat semua data — scoping
        // per gudang hanya untuk staff gudang / marketing yang memang
        // punya kunci masing-masing.
        if ($user->bolehLihatSemua()
            || in_array($user->role, [Role::Admin, Role::Supervisor], true)
        ) {
            return $query;
        }

        if ($user->role === Role::Marketing) {
            // Sales melihat (a) stok siap edar yang bisa ditawarkan — semua
            // gudang, karena ia tidak terikat satu gudang — dan (b) unit yang
            // ia jual sendiri, supaya riwayat & status transfernya tetap
            // terlihat di tabel yang sama. Unit terjual milik sales LAIN tetap
            // tidak terlihat: scoping per marketing_id dipertahankan.
            $id = $user->marketing_id;

            return $query->where(fn (Builder $q) => $q
                ->where('status', StatusUnit::Ready)
                ->when($id !== null, fn (Builder $q2) => $q2->orWhere('marketing_id', $id)));
        }

        if ($user->gudang_id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('gudang_id', $user->gudang_id);
    }

    /**
     * @param  Builder<Unit>  $query
     * @return Builder<Unit>
     */
    public function scopeSiapEdar(Builder $query): Builder
    {
        return $query->where('status', StatusUnit::Ready);
    }

    /**
     * @param  Builder<Unit>  $query
     * @return Builder<Unit>
     */
    public function scopeMenungguAdmin(Builder $query): Builder
    {
        return $query->whereIn('status', [StatusUnit::Terjual, StatusUnit::MenungguAdmin]);
    }

    /**
     * Kode GB diisi sistem; snapshot harga & blok hitungan ditegakkan ulang
     * saat simpan sehingga tidak mungkin menyimpang dari form.
     */
    protected static function booted(): void
    {
        static::creating(function (Unit $unit): void {
            if (blank($unit->kode_gb)) {
                $unit->kode_gb = KodeGb::berikutnya();
            }

            if (blank($unit->user_id)) {
                $unit->user_id = Auth::id();
            }
        });

        static::saving(function (Unit $unit): void {
            // Snapshot harga diambil di sini, BUKAN hanya di form. Kalau hanya
            // mengandalkan form, jalur tulis lain (import, CLI, API, seeder)
            // akan menghasilkan unit berharga Rp 0 — sudah terbukti saat uji.
            //
            // Hanya diambil saat unit baru atau saat variannya diganti. Pada
            // perubahan lain nilainya DIPERTAHANKAN, karena itu inti snapshot:
            // harga master boleh berubah, harga unit lama tidak ikut berubah.
            if (! $unit->exists || $unit->isDirty('barang_varian_id')) {
                $unit->ambilSnapshotHarga();
            }

            // Brand ikut master bila user tidak mengisinya sendiri.
            if (blank($unit->brand)) {
                $unit->brand = $unit->barang?->brand;
            }

            $unit->hitungBlok();
        });

        /*
        | Pemicu refresh tabel realtime (WebSocket, lihat App\Events\UnitBerubah).
        |
        | Dipasang di MODEL, bukan di tiap action, supaya semua jalur tulis ikut
        | memberi sinyal: panel, import Excel, artisan, seeder, API. Kalau hanya
        | dipasang di dua action Filament, unit yang berubah lewat impor tidak
        | akan pernah muncul di layar orang lain sampai polling 30 detik jatuh —
        | persis keluhan "tidak realtime" yang mau dihilangkan.
        |
        | `saved` menangkap create + update + restore (restore() memanggil save()).
        | `deleted` menangkap soft delete DAN force delete, karena forceDelete()
        | pada SoftDeletes memanggil delete() lebih dulu. Jadi dua hook ini sudah
        | menutup seluruh siklus hidup unit.
        |
        | Event-nya sengaja tidak membawa data unit apa pun — hanya "ada yang
        | berubah". Penerima memuat ulang datanya sendiri lewat query yang sudah
        | tersaring `untukPengguna()`, jadi gudang A tetap tidak bisa melihat
        | unit gudang B walau kanal siarannya sama.
        */
        static::saved(function (Unit $unit): void {
            UnitBerubah::dispatch();
        });

        static::deleted(function (Unit $unit): void {
            UnitBerubah::dispatch();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_masuk' => 'date',
            'tgl_dikirim' => 'date',
            'tgl_terjual' => 'date',
            'tgl_transfer_ke_smi' => 'date',
            'status' => StatusUnit::class,
            'via' => ViaPenjualan::class,
            'status_pembayaran' => StatusPembayaran::class,
            'nominal_diterima' => 'decimal:2',
            'ppn_rs_manual' => 'boolean',
            'dengan_tim_leader' => 'boolean',
            'price_list' => 'decimal:2',
            'setor_smi' => 'decimal:2',
            'harga_pokok' => 'decimal:2',
            'profit_smi' => 'decimal:2',
            'nilai_ppn_11_reg' => 'decimal:2',
            'tim_leader_reg' => 'decimal:2',
            'total_ditransfer_reg' => 'decimal:2',
            'nilai_invoice' => 'decimal:2',
            'nilai_ppn_11_rs' => 'decimal:2',
            'tim_leader_rs' => 'decimal:2',
            'total_ditransfer_rs' => 'decimal:2',
            'harga_yang_dibayar' => 'decimal:2',
        ];
    }
}
