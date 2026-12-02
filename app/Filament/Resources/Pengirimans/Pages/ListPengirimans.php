<?php

namespace App\Filament\Resources\Pengirimans\Pages;

use App\Filament\Resources\Pengirimans\PengirimanResource;
use Filament\Resources\Pages\ListRecords;

class ListPengirimans extends ListRecords
{
    protected static string $resource = PengirimanResource::class;

    protected static ?string $title = 'Pengiriman Ekspedisi';
}
