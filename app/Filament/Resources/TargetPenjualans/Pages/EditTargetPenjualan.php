<?php

namespace App\Filament\Resources\TargetPenjualans\Pages;

use App\Filament\Resources\TargetPenjualans\TargetPenjualanResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTargetPenjualan extends EditRecord
{
    protected static string $resource = TargetPenjualanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
