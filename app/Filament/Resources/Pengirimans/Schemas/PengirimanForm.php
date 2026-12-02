<?php

namespace App\Filament\Resources\Pengirimans\Schemas;

use App\Enums\StatusUnit;
use App\Models\Customer;
use App\Models\Gudang;
use App\Models\Unit;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class PengirimanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 3])
            ->schema([
                Group::make([
                    Section::make('Dokumen Pengiriman')
                        ->schema([
                            TextInput::make('no')
                                ->label('No. Pengiriman')
                                ->placeholder('Otomatis — PK-00001')
                                ->disabled(),
                            DatePicker::make('tanggal')
                                ->label('Tanggal')
                                ->native(false)
                                ->displayFormat('d/m/Y')
                                ->default(now())
                                ->required(),
                            Select::make('gudang_id')
                                ->label('Dari Gudang Siap Edar')
                                ->options(fn () => Gudang::query()
                                    ->where('tipe', 'siap_edar')
                                    ->where('aktif', true)
                                    ->orderBy('nama')
                                    ->pluck('nama', 'id')
                                    ->all())
                                ->searchable()
                                ->required()
                                ->live()
                                ->afterStateUpdated(function ($state, callable $set): void {
                                    $set('unit_ids', []);
                                }),
                            Select::make('customer_id')
                                ->label('Client / RS')
                                ->options(fn () => Customer::query()
                                    ->where('aktif', true)
                                    ->orderBy('nama')
                                    ->pluck('nama', 'id')
                                    ->all())
                                ->searchable()
                                ->placeholder('Pilih client (opsional)'),
                            Textarea::make('catatan')
                                ->label('Catatan')
                                ->rows(4)
                                ->columnSpanFull(),
                        ]),
                ])->columnSpan(['default' => 1, 'lg' => 1]),

                Group::make([
                    Section::make('Pilih Unit yang Dikirim (status Ready)')
                        ->schema([
                            Repeater::make('unit_ids')
                                ->hiddenLabel()
                                ->addActionLabel('Tambah Unit')
                                ->reorderable(false)
                                ->schema([
                                    Select::make('unit_id')
                                        ->label('Unit')
                                        ->placeholder('Cari kode GB...')
                                        ->options(fn (callable $get) => Unit::query()
                                            ->untukPengguna()
                                            ->where('status', StatusUnit::Ready)
                                            ->where('gudang_id', $get('gudang_id'))
                                            ->get()
                                            ->mapWithKeys(fn ($u) => [$u->id => "{$u->kode_gb} — {$u->barang?->nama} ({$u->varian?->nama_varian})"]))
                                        ->searchable()
                                        ->required(),
                                ])
                                ->columns(2),
                        ]),
                ])->columnSpan(['default' => 1, 'lg' => 2]),
            ]);
    }
}
