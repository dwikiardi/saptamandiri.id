<?php

namespace App\Filament\Resources\TargetPenjualans\Pages;

use App\Filament\Resources\TargetPenjualans\TargetPenjualanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTargetPenjualans extends ListRecords
{
    protected static string $resource = TargetPenjualanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
