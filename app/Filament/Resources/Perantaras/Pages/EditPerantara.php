<?php

namespace App\Filament\Resources\Perantaras\Pages;

use App\Filament\Resources\Perantaras\PerantaraResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPerantara extends EditRecord
{
    protected static string $resource = PerantaraResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
