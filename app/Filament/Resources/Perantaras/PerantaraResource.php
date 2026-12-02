<?php

namespace App\Filament\Resources\Perantaras;

use App\Filament\Concerns\AksesMaster;
use App\Filament\Resources\Perantaras\Pages\CreatePerantara;
use App\Filament\Resources\Perantaras\Pages\EditPerantara;
use App\Filament\Resources\Perantaras\Pages\ListPerantaras;
use App\Filament\Resources\Perantaras\Schemas\PerantaraForm;
use App\Filament\Resources\Perantaras\Tables\PerantarasTable;
use App\Models\Perantara;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PerantaraResource extends Resource
{
    use AksesMaster;

    protected static ?string $model = Perantara::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandThumbUp;

    protected static string|\UnitEnum|null $navigationGroup = 'Data Referensi';

    protected static ?string $navigationLabel = 'Perantara';

    protected static ?string $modelLabel = 'Perantara';

    protected static ?string $pluralModelLabel = 'Perantara';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return PerantaraForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PerantarasTable::configure($table);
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
            'index' => ListPerantaras::route('/'),
            'create' => CreatePerantara::route('/create'),
            'edit' => EditPerantara::route('/{record}/edit'),
        ];
    }
}
