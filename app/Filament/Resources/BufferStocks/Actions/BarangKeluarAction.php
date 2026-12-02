<?php

namespace App\Filament\Resources\BufferStocks\Actions;

use App\Enums\GudangTipe;
use App\Filament\Resources\BufferStocks\BufferStockResource;
use App\Filament\Resources\BufferRequests\Schemas\BufferRequestForm;
use App\Models\Gudang;
use App\Support\PengambilanBuffer;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Barang keluar dari gudang buffer — dulu halaman terpisah "Pengambilan Stok
 * Buffer", sekarang satu modal di halaman Stok Buffer.
 *
 * Modal ini memakai ulang `BufferRequestForm::fields()` apa adanya, jadi semua
 * aturan yang sudah terbukti (gudang asal terkunci per peran, stok tersedia
 * hidup, maxValue dari stok) tetap berlaku — tidak ada form kedua yang bisa
 * menyimpang dari yang pertama.
 *
 * Penyimpanannya juga tetap lewat `PengambilanBuffer::simpan()`: memotong stok
 * buffer dan melahirkan unit MenungguVerifikasi di gudang siap edar HARUS tetap
 * satu transaksi. Karena itu di sini TIDAK ada penulisan stok sendiri-sendiri.
 */
final class BarangKeluarAction
{
    public static function make(): Action
    {
        return Action::make('barangKeluar')
            ->label('Barang Keluar')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->modalHeading('Barang Keluar dari Gudang Buffer')
            ->modalDescription('Catat pengambilan stok buffer ke gudang siap edar. Stok langsung terpotong; unit di gudang tujuan menunggu verifikasi.')
            ->modalSubmitActionLabel('Simpan')
            ->modalWidth('7xl')
            ->visible(fn (): bool => BufferStockResource::bolehKerjaBuffer())
            ->fillForm(fn (): array => [
                'tanggal' => now(),
                'lap_gudang_buffer' => true,
                'lap_gudang_siap_edar' => true,
                // Modal ini DIPASANG DI HALAMAN Stok Buffer (ListBufferStocks):
                // keterangan stok membaca `gudang_buffer_id`. Tanpa nilai awal,
                // field-nya kosong saat modal dibuka dan pembacaan itu menjadi
                // gudang 0 → "varian ini kosong", padahal barangnya ada.
                // Urutannya sama dengan default field-nya: gudang terkunci milik
                // staf buffer, kalau tidak ada gudang buffer aktif pertama.
                // Untuk staf gudang, nilai ini ditimpa gudangAsalSah() saat simpan.
                'gudang_buffer_id' => BufferRequestForm::gudangAsalTerkunci()
                    ?? Gudang::query()
                        ->where('tipe', GudangTipe::Buffer)
                        ->where('aktif', true)
                        ->orderBy('nama')
                        ->value('id'),
            ])
            ->schema([Grid::make(['default' => 1, 'lg' => 3])->schema(BufferRequestForm::fields())])
            ->action(function (array $data): void {
                $items = $data['items'] ?? [];
                unset($data['items']);

                // Disamakan dengan CreateBufferRequest: peran yang tidak berhak
                // memilih gudang dipaksa di sisi server, bukan oleh form.
                $data['gudang_buffer_id'] = BufferRequestForm::gudangAsalSah(
                    filled($data['gudang_buffer_id'] ?? null) ? (int) $data['gudang_buffer_id'] : null,
                );

                if (($tujuan = BufferRequestForm::gudangTujuanTerkunci()) !== null) {
                    $data['gudang_siap_edar_id'] = $tujuan;
                }

                if (! BufferRequestForm::bolehEditLaporan()) {
                    $data['lap_gudang_buffer'] = true;
                    $data['lap_gudang_siap_edar'] = true;
                }

                [$items, $tidakLengkap] = self::pisahkanBaris($items);

                if ($tidakLengkap !== []) {
                    throw ValidationException::withMessages([
                        'items' => 'Baris '.implode(', ', $tidakLengkap)
                            .' belum lengkap — pilih nama barang, RT/LT/Univ, dan size, atau hapus barisnya.',
                    ]);
                }

                $request = PengambilanBuffer::simpan($data, $items);

                $pcs = (int) ($request->items()->sum('qty'));

                Notification::make()
                    ->title('Pengambilan tersimpan')
                    ->body($request->no.' — '.$pcs.' pcs. Stok buffer terpotong, barang dikirim ke gudang siap edar.')
                    ->success()
                    ->send();
            });
    }

    /**
     * Aturan yang sama dengan CreateBufferRequest::pisahkanBaris(): baris kosong
     * dibuang, baris setengah terisi dilaporkan. Membuang baris setengah terisi
     * diam-diam membuat operator mengira barangnya ikut terkirim.
     *
     * @param  array<int|string, array<string, mixed>>  $items
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, int>}
     */
    private static function pisahkanBaris(array $items): array
    {
        $layak = [];
        $tidakLengkap = [];
        $nomor = 0;

        foreach ($items as $item) {
            $nomor++;

            // Field ID tersembunyi tidak dipercaya; cocokkan terhadap pilihan.
            $varianId = BufferRequestForm::varianSah($item);
            $item['qty'] = 1;

            $adaJejak = filled($varianId)
                || filled($item['barang_id'] ?? null)
                || filled($item['size'] ?? null);

            if (! $adaJejak) {
                continue;
            }

            if (blank($varianId)) {
                $tidakLengkap[] = $nomor;

                continue;
            }

            // Simpan hasil resolve agar service memakai varian yang divalidasi.
            $item['barang_varian_id'] = $varianId;
            $layak[] = $item;
        }

        return [$layak, $tidakLengkap];
    }
}
