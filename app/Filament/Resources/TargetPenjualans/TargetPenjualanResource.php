<?php

namespace App\Filament\Resources\TargetPenjualans;

use App\Filament\Concerns\AksesMaster;
use App\Filament\Resources\TargetPenjualans\Pages\CreateTargetPenjualan;
use App\Filament\Resources\TargetPenjualans\Pages\EditTargetPenjualan;
use App\Filament\Resources\TargetPenjualans\Pages\ListTargetPenjualans;
use App\Filament\Resources\TargetPenjualans\Schemas\TargetPenjualanForm;
use App\Filament\Resources\TargetPenjualans\Tables\TargetPenjualansTable;
use App\Models\TargetPenjualan;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class TargetPenjualanResource extends Resource
{
    use AksesMaster;

    protected static ?string $model = TargetPenjualan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Data Referensi';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return TargetPenjualanForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TargetPenjualansTable::configure($table);
    }

    /** Hanya Super Admin yang boleh mengelola target penjualan. */
    protected static function bolehAksesMaster(): bool
    {
        $user = auth()->user();

        return $user instanceof \App\Models\User && $user->bolehLihatSemua();
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTargetPenjualans::route('/'),
            'create' => CreateTargetPenjualan::route('/create'),
            'edit' => EditTargetPenjualan::route('/{record}/edit'),
        ];
    }
}
