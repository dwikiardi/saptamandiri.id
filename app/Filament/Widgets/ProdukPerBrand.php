<?php

namespace App\Filament\Widgets;

use App\Models\Barang;
use App\Models\User;
use Filament\Widgets\ChartWidget;

/**
 * Sebaran jumlah produk per brand (Plan §B4).
 *
 * Hanya ditampilkan untuk role yang berwenang atas master data, sejalan
 * dengan trait AksesMaster.
 */
class ProdukPerBrand extends ChartWidget
{
    protected ?string $heading = 'Barang per Brand';

    protected static ?int $sort = 2;

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->bolehLihatSemua();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        // Satu query agregat — hindari N+1 (bandingkan BarangsTable::getEloquentQuery()).
        $perBrand = Barang::query()
            ->selectRaw('brand, COUNT(*) AS jumlah')
            ->groupBy('brand')
            ->orderByDesc('jumlah')
            ->pluck('jumlah', 'brand');

        return [
            'datasets' => [
                [
                    'label' => 'Jumlah barang',
                    'data' => $perBrand->values()->all(),
                    'backgroundColor' => '#f59e0b',
                ],
            ],
            'labels' => $perBrand->keys()->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
