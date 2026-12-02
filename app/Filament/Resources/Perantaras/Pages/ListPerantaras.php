<?php

namespace App\Filament\Resources\Perantaras\Pages;

use App\Filament\Resources\Perantaras\PerantaraResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPerantaras extends ListRecords
{
    protected static string $resource = PerantaraResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
