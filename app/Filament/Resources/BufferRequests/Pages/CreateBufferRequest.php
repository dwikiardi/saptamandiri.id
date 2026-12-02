<?php

namespace App\Filament\Resources\BufferRequests\Pages;

use App\Filament\Resources\BufferRequests\BufferRequestResource;
use App\Filament\Resources\BufferRequests\Schemas\BufferRequestForm;
use App\Models\User;
use App\Support\PengambilanBuffer;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan pengambilan buffer — seluruhnya lewat PengambilanBuffer::simpan().
 *
 * Halaman ini sengaja TIDAK memakai `handleRecordCreation` bawaan Filament
 * (yang cuma `Model::create($data)`): menyimpan pengambilan harus sekaligus
 * mencatat rinciannya, memotong stok buffer, memesan nomor Kode GB, melahirkan
 * unit di gudang tujuan, dan memberi tahu gudang tujuan bahwa ada barang masuk
 * untuk dicek. Itu semua dikerjakan service dalam satu transaksi, dan halaman
 * ini hanya menyerahkan data form ke sana.
 *
 * Stok di sini LANGSUNG bergerak — tidak ada langkah persetujuan di sisi buffer,
 * karena staf gudang buffer memang berhak mengeluarkan barang miliknya. Yang
 * belum terjadi adalah pengakuannya: unitnya lahir berstatus Menunggu Verifikasi,
 * jadi belum bisa dijual sampai staf gudang TUJUAN mencocokkannya dengan form.
 *
 * Karena stok diperiksa di dalam service, penolakan "stok tidak cukup" muncul
 * sebagai ValidationException dan tampil sebagai error di form — bukan 500.
 */
class CreateBufferRequest extends CreateRecord
{
    protected static string $resource = BufferRequestResource::class;

    protected static ?string $title = 'Pengambilan Buffer Baru';

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::Full;
    }

    protected function handleRecordCreation(array $data): Model
    {
        /** @var array<int, array<string, mixed>> $items */
        $items = $data['items'] ?? [];
        unset($data['items']);

        // Gudang asal dipaksa di sisi server untuk staf gudang. `->disabled()`
        // pada field-nya hanya menutup jalur UI; request bisa dikarang untuk
        // mengambil dari gudang buffer orang lain. Lihat penjelasan lengkap di
        // BufferRequestForm::gudangAsalSah().
        $data['gudang_buffer_id'] = BufferRequestForm::gudangAsalSah(
            filled($data['gudang_buffer_id'] ?? null) ? (int) $data['gudang_buffer_id'] : null,
        );

        if (($petugas = $data['petugas_id'] ?? null) !== null
            && ! User::query()->whereKey($petugas)->where('aktif', true)->exists()) {
            throw ValidationException::withMessages([
                'petugas_id' => 'Pilih petugas aktif yang akan menyerahkan barang.',
            ]);
        }

        // Tujuan dipaksa untuk staf gudang siap edar: dokumennya selalu masuk
        // ke gudangnya sendiri, apa pun yang dikirim form.
        if (($tujuan = BufferRequestForm::gudangTujuanTerkunci()) !== null) {
            $data['gudang_siap_edar_id'] = $tujuan;
        }

        // Toggle "Masuk Laporan" disembunyikan untuk staf gudang (hanya
        // supervisor/super admin yang melihatnya). Field tersembunyi tidak
        // ikut terkirim, jadi nilainya dipaksa true di sini — bukan
        // mengandalkan UI.
        if (! BufferRequestForm::bolehEditLaporan()) {
            $data['lap_gudang_buffer'] = true;
            $data['lap_gudang_siap_edar'] = true;
        }

        [$items, $barisTidakLengkap] = $this->pisahkanBaris($items);

        if ($barisTidakLengkap !== []) {
            throw ValidationException::withMessages([
                'items' => 'Baris '.implode(', ', $barisTidakLengkap)
                    .' belum lengkap — pilih nama barang, RT/LT/Univ, dan size, atau hapus barisnya.',
            ]);
        }

        return PengambilanBuffer::simpan($data, $items);
    }

    /**
     * Pisahkan baris yang layak disimpan dari yang belum lengkap.
     *
     * Aturannya:
     * - baris yang SAMA SEKALI kosong  → dibuang diam-diam (operator cuma
     *   meninggalkan baris tambahan yang tidak jadi dipakai);
     * - baris yang SETENGAH terisi     → dilaporkan sebagai error, karena
     *   membuangnya diam-diam membuat operator mengira barangnya ikut terkirim.
     *
     * Nomor baris yang dilaporkan memakai urutan yang dilihat operator (mulai
     * dari 1), bukan indeks array — pesan "baris 3" harus cocok dengan baris
     * ketiga di layar.
     *
     * @param  array<int|string, array<string, mixed>>  $items
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, int>}
     */
    private function pisahkanBaris(array $items): array
    {
        $layak = [];
        $tidakLengkap = [];
        $nomor = 0;

        foreach ($items as $item) {
            $nomor++;

            // Varian ditentukan ULANG di sisi server (id tersembunyi bisa
            // dikarang); kombinasi yang tidak ada di master dilaporkan.
            $varianId = BufferRequestForm::varianSah($item);
            // Satu baris = satu pcs: 1 kode GB = 1 unit fisik.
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

            // Simpan hasil resolusi, bukan id mentah dari form.
            $item['barang_varian_id'] = $varianId;
            $layak[] = $item;
        }

        return [$layak, $tidakLengkap];
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Pengambilan tersimpan — stok dipotong, barang dikirim ke gudang tujuan';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
