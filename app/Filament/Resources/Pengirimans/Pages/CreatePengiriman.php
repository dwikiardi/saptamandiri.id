<?php

namespace App\Filament\Resources\Pengirimans\Pages;

use App\Enums\StatusUnit;
use App\Filament\Resources\Pengirimans\PengirimanResource;
use App\Filament\Resources\Pengirimans\Schemas\PengirimanForm;
use App\Models\Unit;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CreatePengiriman extends CreateRecord
{
    protected static string $resource = PengirimanResource::class;

    protected static ?string $title = 'Buat Pengiriman Ekspedisi';

    protected static bool $canCreateAnother = false;

    public function form(Schema $schema): Schema
    {
        return PengirimanForm::configure($schema);
    }

    protected function handleRecordCreation(array $data): \Illuminate\Database\Eloquent\Model
    {
        $unitIds = collect($data['unit_ids'] ?? [])->filter()->unique()->values()->all();

        if (empty($unitIds)) {
            throw ValidationException::withMessages(['unit_ids' => 'Pilih minimal satu unit.']);
        }

        return \App\Support\PengirimanCabang::kirim($data, $unitIds, Auth::user());
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Pengiriman ekspedisi dicatat.';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
