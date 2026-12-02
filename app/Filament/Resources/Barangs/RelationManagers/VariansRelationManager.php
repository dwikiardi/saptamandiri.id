<?php

namespace App\Filament\Resources\Barangs\RelationManagers;

use App\Models\Setting;
use App\Models\BarangVarian;
use App\Support\Rupiah;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Actions\ActionGroup;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Leek\FilamentRightClick\Menu\ContextMenuItem;

/**
 * Harga jual diatur per varian (Plan §1.1).
 *
 * `setor_smi` dan `profit_smi` tidak diisi manual — dihitung dari tarif di
 * halaman Pengaturan Tarif dan ditegakkan ulang oleh BarangVarian::booted(),
 * sehingga angka di panel dan di database tidak mungkin berbeda.
 *
 * `kode_varian` TIDAK lagi unik global: satu kode dipakai seluruh ukurannya
 * (MAF0002 = RT/LT × S/M/L/XL). Uniknya kombinasi `barang_id + kode_varian +
 * tipe_excel + size` — index `varians_kode_tipe_size_unik` dari migration
 * 2026_11_17_100000. Tipe dan Size wajib diisi di form karena keduanya bagian
 * dari identitas baris stok.
 */
class VariansRelationManager extends RelationManager
{
    protected static string $relationship = 'varians';

    protected static ?string $title = 'Varian Barang';

    protected static ?string $modelLabel = 'Varian';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('kode_varian')
                    ->label('Kode Varian')
                    ->required()
                    ->maxLength(255)
                    ->trim(),
                    // Kode TIDAK lagi wajib unik global: satu kode dipakai
                    // seluruh ukurannya (MAF0002 = RT/LT × S/M/L/XL, 8 varian).
                    // Yang unik: kombinasi kode + tipe + size (index DB).
                TextInput::make('nama_varian')
                    ->label('Nama Varian')
                    ->maxLength(255),
                TextInput::make('tipe_excel')
                    ->label('RT / LT / Univ')
                    ->required()
                    ->maxLength(255)
                    ->helperText('Dipakai sebagai bagian identitas varian/ukuran.'),
                TextInput::make('size')
                    ->label('Size / All Size')
                    ->required()
                    ->maxLength(255)
                    ->helperText('Satu kombinasi RT/LT/Univ + Size = satu baris stok.'),
                TextInput::make('price_list')
                    ->label('Price List')
                    ->numeric()
                    ->prefix('Rp')
                    ->default(0)
                    ->minValue(0)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, Get $get) => self::hitungUlang($set, $get)),
                TextInput::make('harga_beli_usd')
                    ->label('Harga Beli Pabrik ($)')
                    ->numeric()
                    ->prefix('$')
                    ->step('0.01')
                    ->default(0)
                    ->minValue(0)
                    ->helperText('Harga beli ke pabrik per pcs dalam dolar — kolom "harga beli ke pabrik ($)" di Excel.'),
                TextInput::make('harga_pokok')
                    ->label('Harga Pokok')
                    ->numeric()
                    ->prefix('Rp')
                    ->default(0)
                    ->minValue(0)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, Get $get) => self::hitungUlang($set, $get)),
                TextInput::make('setor_smi')
                    ->label('Setor SMI')
                    ->prefix('Rp')
                    ->default(0)
                    ->readOnly()
                    ->dehydrated()
                    ->helperText(fn (): string => 'Otomatis: Price List − (Price List × '
                        .Setting::angka(Setting::PERSEN_SETOR_SMI).'%)'),
                TextInput::make('profit_smi')
                    ->label('Profit SMI')
                    ->prefix('Rp')
                    ->default(0)
                    ->readOnly()
                    ->dehydrated()
                    ->helperText('Otomatis: Setor SMI − Harga Pokok'),
                // Ambang Status Stock — angka yang sama dengan kolom Stock
                // Tipis / Warning / Stock Aman di sheet Excel. Dipakai layar
                // Gudang Buffer Stock untuk mewarnai status per varian.
                TextInput::make('stock_tipis')
                    ->label('Stock Tipis (≤)')
                    ->numeric()
                    ->default(0)
                    ->minValue(0)
                    ->helperText('Sisa stok ≤ angka ini → merah.'),
                TextInput::make('stock_warning')
                    ->label('Stock Warning (≤)')
                    ->numeric()
                    ->default(0)
                    ->minValue(0)
                    ->helperText('Sisa stok ≤ angka ini → kuning.'),
                TextInput::make('stock_aman')
                    ->label('Stock Aman (≥)')
                    ->numeric()
                    ->default(0)
                    ->minValue(0)
                    ->helperText('Batas aman, hanya keterangan — di atas warning sudah hijau.'),
                Toggle::make('aktif')
                    ->label('Aktif')
                    ->default(true),
            ])
            ->columns(2);
    }

    /**
     * Pratinjau langsung di form; nilai akhir tetap dihitung model saat simpan.
     */
    private static function hitungUlang(Set $set, Get $get): void
    {
        $priceList = (float) ($get('price_list') ?? 0);
        $hargaPokok = (float) ($get('harga_pokok') ?? 0);
        $persen = Setting::angka(Setting::PERSEN_SETOR_SMI);

        $setor = round($priceList * (1 - $persen / 100));

        $set('setor_smi', $setor);
        $set('profit_smi', round($setor - $hargaPokok));
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nama_varian')
            ->defaultSort('kode_varian')
            ->columns([
                TextColumn::make('kode_varian')
                    ->label('Kode')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('rt_lt_univ')
                    ->label('RT / LT / Univ')
                    ->state(fn (BarangVarian $record): string => (string) ($record->tipe_excel ?? '—'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('size')
                    ->label('Size')
                    ->state(fn (BarangVarian $record): string => (string) ($record->size ?? '—'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('nama_varian')
                    ->label('Nama Varian')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('price_list')
                    ->label('Price List')
                    ->formatStateUsing(fn (mixed $state): string => Rupiah::format($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('setor_smi')
                    ->label('Setor SMI')
                    ->formatStateUsing(fn (mixed $state): string => Rupiah::format($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('harga_beli_usd')
                    ->label('Beli Pabrik ($)')
                    ->formatStateUsing(fn (mixed $state): string => '$ '.number_format((float) $state, 2, '.', ','))
                    ->alignEnd()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('harga_pokok')
                    ->label('Harga Pokok')
                    ->formatStateUsing(fn (mixed $state): string => Rupiah::format($state))
                    ->alignEnd()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('profit_smi')
                    ->label('Profit SMI')
                    ->formatStateUsing(fn (mixed $state): string => Rupiah::format($state))
                    ->alignEnd()
                    ->badge()
                    ->color('success')
                    ->sortable(),
                TextColumn::make('stock_tipis')
                    ->label('Stock Tipis')
                    ->numeric()
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('stock_warning')
                    ->label('Stock Warning')
                    ->numeric()
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('stock_aman')
                    ->label('Stock Aman')
                    ->numeric()
                    ->alignEnd()
                    ->toggleable(),
                IconColumn::make('aktif')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordUrl(null)
            ->recordActionsPosition(RecordActionsPosition::BeforeColumns)
            ->recordActions([
                ActionGroup::make([
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->contextMenuActions([
                ContextMenuItem::for(EditAction::make())->mirrors('edit'),
                ContextMenuItem::for(DeleteAction::make())->mirrors('delete'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
