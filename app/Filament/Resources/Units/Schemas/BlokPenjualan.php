<?php

namespace App\Filament\Resources\Units\Schemas;

use App\Enums\StatusPembayaran;
use App\Enums\TimMarketing;
use App\Enums\ViaPenjualan;
use App\Models\Customer;
use App\Models\Marketing;
use App\Models\Setting;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Satu-satunya sumber kebenaran untuk field penjualan & rumusnya.
 *
 * Dipakai bersama oleh:
 * - form Unit (halaman ubah — admin mengoreksi data)
 * - action "Tandai Terjual" (langkah 2 flowchart, dilakukan gudang)
 * - action "Lengkapi Data Penjualan" (langkah 3 flowchart, dilakukan admin)
 *
 * Kalau rumus ditulis terpisah di masing-masing tempat, cepat atau lambat
 * akan menyimpang. Di sini semuanya memanggil hitungUlang() yang sama.
 */
class BlokPenjualan
{
    /**
     * Normalisasi nilai `via` menjadi enum, apa pun konteks state-nya.
     *
     * Kenapa perlu: komponen yang memakai `->options(ViaPenjualan::class)`
     * mendapat EnumStateCast dari Filament, jadi `$get('via')` mengembalikan
     * *objek* enum — bukan string. Tetapi action memakai `fillForm()` dengan
     * `$record->via?->value` (string), jadi state-nya string. Dua konteks ini
     * hidup berdampingan dan dulu membuat perbandingan
     * `self::pilihVia($get) === ViaPenjualan::Regular->value` selalu FALSE di form
     * (blok Regular/RS/Donasi tidak pernah muncul) sekaligus membuat
     * `=== ViaPenjualan::Regular` selalu FALSE di action.
     *
     * Membandingkan lewat helper ini aman untuk keduanya.
     */
    public static function pilihVia(Get $get): ?ViaPenjualan
    {
        $via = $get('via');

        return $via instanceof ViaPenjualan
            ? $via
            : ViaPenjualan::tryFrom((string) $via);
    }

    /**
     * Langkah 2 flowchart: gudang menandai unit terjual.
     *
     * Gudang hanya mengisi apa yang dia tahu (tanggal, jenis, marketing).
     * Angka uang tidak muncul di sini — itu urusan admin, sesuai pembagian
     * tugas di Excel: kolom Regular/RS diisi admin.
     *
     * @return array<int, mixed>
     */
    public static function tandaiTerjual(): array
    {
        return [
            DatePicker::make('tgl_terjual')
                ->label('Tanggal Terjual')
                ->native(false)
                ->displayFormat('d/m/Y')
                ->default(now())
                ->required(),
            Select::make('via')
                ->label('Jenis Penjualan')
                ->options(ViaPenjualan::class)
                ->default(ViaPenjualan::Regular->value)
                ->required()
                ->native(false),
            Select::make('marketing_id')
                ->label('Marketing')
                ->options(fn (): array => Marketing::query()
                    ->where('aktif', true)
                    ->orderBy('nama')
                    ->pluck('nama', 'id')
                    ->all())
                ->searchable()
                ->live()
                ->afterStateUpdated(fn (Set $set, Get $get) => self::hitungUlang($set, $get))
                ->required(),
            Textarea::make('catatan')
                ->label('Catatan')
                ->rows(2)
                ->columnSpanFull(),
        ];
    }

    /**
     * Blok admin — kolom yang di Excel diisi admin setelah barang terjual.
     *
     * @return array<int, mixed>
     */
    public static function lengkapiAdmin(): array
    {
        return [
            Select::make('via')
                ->label('Jenis Penjualan')
                ->options(ViaPenjualan::class)
                ->required()
                ->native(false)
                ->live()
                // Modal dibuka = pratinjau langsung terisi; tanpa ini angka
                // baru muncul setelah admin menyentuh dropdown.
                ->afterStateHydrated(fn (Set $set, Get $get) => self::hitungUlang($set, $get)),

            // ---- Blok Regular ----
            TextInput::make('nilai_ppn_11_reg')
                ->label('PPN 11% (Regular)')
                ->prefix('Rp')
                ->readOnly()
                ->dehydrated()
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::Regular)
                ->helperText('Otomatis: Price List × PPN%.'),
            TextInput::make('tim_leader_reg')
                ->label('Tim / Leader (Regular)')
                ->prefix('Rp')
                ->readOnly()
                ->dehydrated()
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::Regular),
            TextInput::make('total_ditransfer_reg')
                ->label('Total Transfer (Regular)')
                ->prefix('Rp')
                ->readOnly()
                ->dehydrated()
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::Regular)
                ->helperText('Setor SMI + PPN + (Tim/Leader bila dipakai).'),

            // ---- Blok Rumah Sakit ----
            Select::make('customer_id')
                ->label('Nama PT / RS')
                ->options(fn (): array => Customer::query()
                    ->where('aktif', true)
                    ->orderBy('nama')
                    ->limit(500)
                    ->get()
                    ->mapWithKeys(fn (Customer $c): array => [$c->id => $c->label()])
                    ->all())
                ->searchable()
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::RS),
            TextInput::make('no_invoice')
                ->label('No. Invoice')
                ->maxLength(255)
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::RS),
            TextInput::make('nilai_invoice')
                ->label('Nilai Invoice')
                ->prefix('Rp')
                ->numeric()
                ->minValue(0)
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Set $set, Get $get) => self::hitungUlang($set, $get))
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::RS),
            Toggle::make('ppn_rs_manual')
                ->label('Isi PPN manual')
                ->helperText('Jika mati, PPN dihitung otomatis 11% dari Nilai Invoice.')
                ->live()
                ->afterStateUpdated(fn (Set $set, Get $get) => self::hitungUlang($set, $get))
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::RS),
            TextInput::make('nilai_ppn_11_rs')
                ->label('PPN 11% (RS)')
                ->prefix('Rp')
                ->numeric()
                ->minValue(0)
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Set $set, Get $get) => self::hitungUlang($set, $get))
                ->readOnly(fn (Get $get): bool => ! (bool) $get('ppn_rs_manual'))
                ->dehydrated()
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::RS)
                ->helperText(fn (Get $get): string => (bool) $get('ppn_rs_manual')
                    ? 'Mode manual: isi sesuai angka di invoice RS.'
                    : 'Otomatis: Nilai Invoice × PPN%.'),
            TextInput::make('tim_leader_rs')
                ->label('Tim / Leader (RS)')
                ->prefix('Rp')
                ->readOnly()
                ->dehydrated()
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::RS),
            TextInput::make('total_ditransfer_rs')
                ->label('Total Transfer (RS)')
                ->prefix('Rp')
                ->readOnly()
                ->dehydrated()
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::RS)
                ->helperText('Setor SMI + PPN + (Tim/Leader bila dipakai).'),

            // ---- Blok Donasi ----
            TextInput::make('ke_dokter_siapa')
                ->label('Donasi ke Dokter / Pihak')
                ->maxLength(255)
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::Donasi),
            TextInput::make('harga_yang_dibayar')
                ->label('Harga yang Dibayar')
                ->prefix('Rp')
                ->numeric()
                ->minValue(0)
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::Donasi)
                ->helperText('Belum ada rumus final dari klien — diisi apa adanya.'),

            // ---- Pembayaran (semua jalur) ----
            Select::make('status_pembayaran')
                ->label('Status Pembayaran')
                ->options(StatusPembayaran::opsiTransfer())
                ->placeholder('Admin belum isi')
                ->native(false),
            DatePicker::make('tgl_transfer_ke_smi')
                ->label('Tanggal Transfer ke SMI')
                ->native(false)
                ->displayFormat('d/m/Y'),
        ];
    }

    /**
     * Pratinjau hitungan di form; nilai final tetap ditegakkan ulang oleh
     * Unit::hitungBlok() saat simpan, jadi keduanya tidak bisa berbeda.
     */
    public static function hitungUlang(Set $set, Get $get): void
    {
        $persenPpn = Setting::angka(Setting::PPN_PERSEN);
        $persenTim = Setting::angka(Setting::PERSEN_TIM_LEADER);

        $priceList = (float) ($get('price_list') ?? 0);
        $setorSmi = (float) ($get('setor_smi') ?? 0);

        // Jalur lain tidak dihitung — biar preview tidak menampilkan angka
        // milik blok yang sedang disembunyikan.
        $via = self::pilihVia($get);

        // NB sheet: "Tim/Leader" 10% pricelist HANYA bila marketing-nya Tim
        // Barat; selain itu 0 (termasuk Tengah/Timur dan tanpa marketing).
        $barat = self::timMarketingPratinjau($get) === TimMarketing::Barat;

        // Regular — hanya dihitung saat jalurnya Regular.
        if ($via === ViaPenjualan::Regular) {
            $ppnReg = round($priceList * $persenPpn / 100);
            $timReg = $barat ? round($priceList * $persenTim / 100) : 0.0;
            $set('nilai_ppn_11_reg', $ppnReg);
            $set('tim_leader_reg', $timReg);
            $set('total_ditransfer_reg', round($setorSmi + $ppnReg + $timReg));
        }

        // Rumah Sakit — mode otomatis tidak menimpa isian manual admin.
        if ($via === ViaPenjualan::RS) {
            $ppnRs = (bool) $get('ppn_rs_manual')
                ? (float) ($get('nilai_ppn_11_rs') ?? 0)
                : round((float) ($get('nilai_invoice') ?? 0) * $persenPpn / 100);

            $timRs = $barat ? round($priceList * $persenTim / 100) : 0.0;
            $set('nilai_ppn_11_rs', $ppnRs);
            $set('tim_leader_rs', $timRs);
            $set('total_ditransfer_rs', round($setorSmi + $ppnRs + $timRs));
        }
    }

    /**
     * Tim marketing untuk pratinjau form. Field form hanya punya
     * `marketing_id`, jadi timnya dibaca dari master — sama seperti
     * Unit::hitungBlok(), supaya pratinjau dan angka final tidak menyimpang.
     */
    private static function timMarketingPratinjau(Get $get): ?TimMarketing
    {
        $id = $get('marketing_id');

        if ($id === null || $id === '') {
            // Sebagian pemanggil menaruh tim langsung di state (mis. modal
            // Tandai Terjual yang mengirim labelnya sendiri).
            $tim = $get('tim');

            return $tim instanceof TimMarketing
                ? $tim
                : TimMarketing::tryFrom((string) $tim);
        }

        return Marketing::query()->find($id)?->tim;
    }
}
