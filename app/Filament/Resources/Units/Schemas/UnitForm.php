<?php

namespace App\Filament\Resources\Units\Schemas;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Unit;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

/**
 * Form ledger unit (Plan §1.2).
 *
 * Halaman TAMBAH sengaja hanya memuat isian gudang + harga otomatis — persis
 * langkah 1 flowchart ("Input Barang Masuk" → status Ready). Blok penjualan
 * baru muncul di halaman UBAH dan di action, supaya staff gudang tidak
 * dihadapkan pada kolom yang bukan tugasnya.
 */
class UnitForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Barang Masuk')
                    ->description('Data fisik unit saat diterima di gudang. Kode GB diisi otomatis oleh sistem.')
                    ->schema([
                        DatePicker::make('tanggal_masuk')
                            ->label('Tanggal Masuk')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(now())
                            ->required(),
                        Select::make('gudang_id')
                            ->label('Lokasi Gudang')
                            ->options(fn (): array => Gudang::query()
                                ->where('aktif', true)
                                ->orderBy('nama')
                                ->pluck('nama', 'id')
                                ->all())
                            ->default(fn (): ?int => Auth::user()?->gudang_id)
                            ->disabled(fn (): bool => ! (Auth::user()?->bolehLihatSemua() ?? false))
                            ->dehydrated()
                            ->required()
                            ->searchable()
                            ->helperText(fn (): ?string => (Auth::user()?->bolehLihatSemua() ?? false)
                                ? null
                                : 'Terkunci ke gudang Anda.'),
                        Select::make('barang_id')
                            ->label('Barang')
                            ->options(fn (): array => Barang::query()
                                ->where('aktif', true)
                                ->orderBy('nama')
                                ->pluck('nama', 'id')
                                ->all())
                            ->required()
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                // Varian & harga ikut produk; pilihan lama harus dibuang
                                // supaya tidak ada kombinasi produk/varian yang tidak cocok.
                                $set('barang_varian_id', null);
                                $set('price_list', 0);
                                $set('setor_smi', 0);
                                $set('harga_pokok', 0);
                                $set('profit_smi', 0);
                            }),
                        Select::make('barang_varian_id')
                            ->label('Varian / Ukuran')
                            ->options(fn (Get $get): array => BarangVarian::query()
                                ->where('barang_id', $get('barang_id'))
                                ->where('aktif', true)
                                ->orderBy('kode_varian')
                                ->get()
                                ->mapWithKeys(fn (BarangVarian $v): array => [$v->id => $v->label()])
                                ->all())
                            ->disabled(fn (Get $get): bool => blank($get('barang_id')))
                            ->required()
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get): void {
                                $varian = BarangVarian::query()->find($get('barang_varian_id'));

                                if ($varian === null) {
                                    return;
                                }

                                $set('price_list', (float) $varian->price_list);
                                $set('setor_smi', (float) $varian->setor_smi);
                                $set('harga_pokok', (float) $varian->harga_pokok);
                                $set('profit_smi', (float) $varian->profit_smi);
                                $set('size', $varian->nama_varian);

                                BlokPenjualan::hitungUlang($set, $get);
                            })
                            ->helperText('Harga diambil otomatis dari varian yang dipilih.'),
                        TextInput::make('rt_lt_univ')
                            ->label('RT / LT / Univ')
                            ->maxLength(255),
                        TextInput::make('size')
                            ->label('Size')
                            ->maxLength(255),
                        TextInput::make('brand')
                            ->label('Brand')
                            ->maxLength(255)
                            ->helperText('Kosongkan untuk mengikuti brand produk.'),
                        TextInput::make('no_po_pabrik')
                            ->label('No. PO Pabrik')
                            ->maxLength(255),
                        TextInput::make('lot_number')
                            ->label('Lot Number')
                            ->maxLength(255),
                        TextInput::make('lokasi_detail')
                            ->label('Keterangan Lokasi')
                            ->maxLength(255)
                            ->helperText('Contoh: "HO,supri" — detail rak/petugas di dalam gudang.'),
                        DatePicker::make('tgl_dikirim')
                            ->label('Tanggal Dikirim')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->columns(2),

                Section::make('Harga (otomatis)')
                    ->description('Diambil dari varian saat unit dicatat, lalu disimpan sebagai snapshot — '
                        .'perubahan harga master di kemudian hari tidak mengubah laporan lama.')
                    ->schema([
                        TextInput::make('price_list')
                            ->label('Price List')
                            ->prefix('Rp')
                            ->readOnly()
                            ->dehydrated(),
                        TextInput::make('setor_smi')
                            ->label('Setor SMI')
                            ->prefix('Rp')
                            ->readOnly()
                            ->dehydrated(),
                        TextInput::make('harga_pokok')
                            ->label('Harga Pokok')
                            ->prefix('Rp')
                            ->readOnly()
                            ->dehydrated(),
                        TextInput::make('profit_smi')
                            ->label('Profit SMI')
                            ->prefix('Rp')
                            ->readOnly()
                            ->dehydrated(),
                    ])
                    ->columns(4),

                Section::make('Status & Penjualan (Gudang)')
                    ->description('Diisi saat unit terjual. Langkah ini memindahkan unit ke daftar tunggu admin.')
                    ->schema([
                        Select::make('status')
                            ->label('Status')
                            ->options(StatusUnit::class)
                            ->default(StatusUnit::Ready->value)
                            ->required()
                            ->native(false),
                        DatePicker::make('tgl_terjual')
                            ->label('Tanggal Terjual')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        Select::make('via')
                            ->label('Jenis Penjualan')
                            ->options(ViaPenjualan::class)
                            ->native(false)
                            ->live()
                            ->hiddenOn('edit'),
                        Select::make('marketing_id')
                            ->label('Marketing')
                            ->options(fn (): array => Marketing::query()
                                ->where('aktif', true)
                                ->orderBy('nama')
                                ->pluck('nama', 'id')
                                ->all())
                            ->searchable(),
                        TextInput::make('tim')
                            ->label('Tim')
                            ->maxLength(255)
                            ->readOnly()
                            ->dehydrated()
                            ->helperText('Terisi otomatis dari master marketing.'),
                        Toggle::make('dengan_tim_leader')
                            ->label('Pakai Tim / Leader')
                            ->live()
                            ->afterStateUpdated(fn (Set $set, Get $get) => BlokPenjualan::hitungUlang($set, $get))
                            ->hiddenOn('edit'),
                        Select::make('status_pembayaran')
                            ->label('Status Pembayaran')
                            ->options(StatusPembayaran::opsiTransfer())
                            ->placeholder('Admin belum isi')
                            ->native(false)
                            ->hiddenOn('edit'),
                    ])
                    ->columns(3)
                    ->visibleOn('edit'),

                Section::make('Blok Regular & Rumah Sakit (Admin)')
                    ->description('Kolom yang di Excel diisi admin. Angka dihitung sistem, tidak diketik manual.')
                    ->schema(BlokPenjualan::lengkapiAdmin())
                    ->columns(3)
                    ->visibleOn('edit'),

                Section::make('Catatan')
                    ->schema([
                        Textarea::make('catatan')
                            ->label('Catatan')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->visibleOn('edit'),
            ]);
    }

    /**
     * Isi field yang bergantung pada record saat halaman ubah dibuka.
     *
     * `brand` sengaja dibiarkan kosong bila di database memang kosong, supaya
     * helperText "mengikuti brand produk" tetap masuk akal.
     */
    public static function isiDariRecord(Unit $unit): array
    {
        return [
            'barang_id' => $unit->barang_id,
            'barang_varian_id' => $unit->barang_varian_id,
            'gudang_id' => $unit->gudang_id,
        ];
    }
}
