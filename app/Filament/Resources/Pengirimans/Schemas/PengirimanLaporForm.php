<?php

namespace App\Filament\Resources\Pengirimans\Schemas;

use App\Enums\HasilPengiriman;
use App\Models\Pengiriman;
use Filament\Forms\Components\Radio;
use Filament\Schemas\Components\Section;

class PengirimanLaporForm
{
    /**
     * @return array<int, mixed>
     */
    public static function components(Pengiriman $record): array
    {
        $record->loadMissing('items.unit.barang', 'items.unit.varian');

        $components = [];

        foreach ($record->items as $item) {
            if (! in_array($item->status, [HasilPengiriman::Dikirim, HasilPengiriman::Dipinjam], true)) {
                continue;
            }

            $unit = $item->unit;
            $label = "{$unit->kode_gb} — ".($unit->barang?->nama ?? '?')
                .' ('.($unit->varian?->nama_varian ?? '-').')';

            $components[] = Radio::make("hasil_{$item->id}")
                ->label($label)
                ->options([
                    'laku' => 'Laku',
                    'tidak_laku' => 'Tidak Laku',
                    'dipinjam' => 'Masih Dipinjam',
                ])
                ->required()
                ->inline();
        }

        if ($components === []) {
            return [
                Section::make('Semua unit sudah dilaporkan')
                    ->schema([]),
            ];
        }

        return [
            Section::make('Isi hasil per unit (Laku / Tidak Laku)')
                ->schema($components)
                ->columns(2),
        ];
    }
}
