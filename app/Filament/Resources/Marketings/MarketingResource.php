<?php

namespace App\Filament\Resources\Marketings;

use App\Filament\Concerns\AksesMaster;
use App\Filament\Resources\Marketings\Pages\CreateMarketing;
use App\Filament\Resources\Marketings\Pages\EditMarketing;
use App\Filament\Resources\Marketings\Pages\ListMarketings;
use App\Filament\Resources\Marketings\Schemas\MarketingForm;
use App\Filament\Resources\Marketings\Tables\MarketingsTable;
use App\Models\Marketing;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MarketingResource extends Resource
{
    use AksesMaster;

    protected static ?string $model = Marketing::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|\UnitEnum|null $navigationGroup = 'Data Referensi';

    protected static ?string $navigationLabel = 'Daftar Sales';

    protected static ?string $modelLabel = 'Marketing';

    protected static ?string $pluralModelLabel = 'Marketing';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return MarketingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MarketingsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    /**
     * withCount agar kolom "Pengguna" tidak memicu N+1 query.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('users');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMarketings::route('/'),
            'create' => CreateMarketing::route('/create'),
            'edit' => EditMarketing::route('/{record}/edit'),
        ];
    }
}
