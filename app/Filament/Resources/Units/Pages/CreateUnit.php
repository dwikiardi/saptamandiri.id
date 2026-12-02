<?php

namespace App\Filament\Resources\Units\Pages;

use App\Enums\StatusUnit;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Unit;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

/**
 * Langkah 1 flowchart: input barang masuk.
 *
 * Kode GB tidak diminta dari user — diisi Unit::booted() saat creating.
 * Satu baris `stock_movements` tipe `masuk` dicatat setelah unit tersimpan
 * supaya riwayatnya lengkap sejak awal.
 */
class CreateUnit extends CreateRecord
{
    protected static string $resource = UnitResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] = StatusUnit::Ready;
        $data['user_id'] = Auth::id();

        // Staff gudang tidak bisa memindahkan unit ke gudang lain walau field
        // gudang_id dimanipulasi dari sisi klien.
        $user = Auth::user();

        if ($user !== null && ! $user->bolehLihatSemua()) {
            $data['gudang_id'] = $user->gudang_id;
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var Unit $unit */
        $unit = $this->record;

        $unit->mutasi()->create([
            'tipe' => \App\Enums\TipeMutasi::Masuk,
            'gudang_tujuan_id' => $unit->gudang_id,
            'tanggal' => $unit->tanggal_masuk,
            'user_id' => Auth::id(),
            'catatan' => 'Barang masuk dicatat di gudang '.($unit->gudang?->nama ?? ''),
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Unit tercatat dengan Kode GB '.$this->record->kode_gb;
    }
}
