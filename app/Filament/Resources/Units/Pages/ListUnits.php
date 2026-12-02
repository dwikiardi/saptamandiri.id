<?php

namespace App\Filament\Resources\Units\Pages;

use App\Filament\Concerns\DengarPerubahanUnit;
use App\Filament\Resources\Units\UnitResource;
use App\Models\FilterTersimpan;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListUnits extends ListRecords
{
    use DengarPerubahanUnit;

    protected static string $resource = UnitResource::class;

    protected static ?string $title = 'Stock Gudang Siap Edar PerArea';

    public function shouldDeselectAllRecordsWhenTableFiltered(): bool
    {
        return false;
    }

    /**
     * Kunci baris filter per tabel di tabel `filter_tersimpan`.
     */
    protected function kunciFilter(): string
    {
        return 'units.stock-gudang-siap-edar';
    }

    public function mount(): void
    {
        parent::mount();

        $this->pulihkanFilter();
    }

    /**
     * Dipanggil setiap filter berubah — termasuk saat filter dihapus.
     */
    protected function handleTableFilterUpdates(): void
    {
        parent::handleTableFilterUpdates();

        $this->simpanFilter();
    }

    /**
     * Filter yang terakhir dipakai user dipasang lagi saat halaman dibuka,
     * jadi tidak perlu disetel ulang tiap kali pindah menu atau login lagi.
     */
    protected function pulihkanFilter(): void
    {
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        $tersimpan = FilterTersimpan::query()
            ->where('user_id', $user->getKey())
            ->where('tabel', $this->kunciFilter())
            ->first();

        $state = $tersimpan?->filters ?? [];

        if (blank($state)) {
            return;
        }

        $this->tableFilters = $state;

        // Prefiks deferred ikut diisi: saat mount() tabel belum dibangun,
        // jadi hasDeferredFilters() belum bisa ditanya.
        $this->tableDeferredFilters = $state;
    }

    protected function simpanFilter(): void
    {
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        FilterTersimpan::query()->updateOrCreate(
            [
                'user_id' => $user->getKey(),
                'tabel' => $this->kunciFilter(),
            ],
            [
                'filters' => $this->tableDeferredFilters ?? $this->tableFilters ?? [],
            ],
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            // Unit tidak dibuat manual — lahir dari PengambilanBuffer saat
            // barang buffer diambil ke gudang cabang (lihat BufferRequests).
        ];
    }
}
