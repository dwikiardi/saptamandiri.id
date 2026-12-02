<?php

namespace App\Support;

use App\Enums\HasilPengiriman;
use App\Enums\StatusPembayaran;
use App\Enums\StatusPengiriman;
use App\Enums\StatusUnit;
use App\Enums\TipeMutasi;
use App\Models\Marketing;
use App\Models\Pengiriman;
use App\Models\PengirimanItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya pintu dokumen pengiriman ekspedisi.
 *
 * alur:
 *   kirim()   — logistik pilih unit Ready → unit jadi Dikirim (tidak bisa dijual
 *               selama di jalan, status di stok gudang tetap tercatat).
 *   lapor()   — setelah kembali: per GB isi Laku / Tidak Laku.
 *               Laku     → unit jadi Terjual + status_pembayaran menunggu_setoran
 *                          (masuk hitungan tagihan sales, kecuali diisi salesnya).
 *               Tidak Laku → unit balik Ready di gudang siap edar.
 *               Dokumen jadi Selesai kalau semua baris sudah dilaporkan.
 *
 * Semua dalam satu transaksi: kalau satu baris gagal, tidak ada setengah lapor.
 */
final class PengirimanCabang
{
    /**
     * @param  array<int, int>  $unitIds
     *
     * @throws ValidationException
     */
    public static function kirim(array $data, array $unitIds, ?User $user = null): Pengiriman
    {
        $user ??= Auth::user();

        if ($unitIds === []) {
            throw ValidationException::withMessages([
                'units' => 'Pilih minimal satu unit untuk dikirim.',
            ]);
        }

        return DB::transaction(function () use ($data, $unitIds, $user): Pengiriman {
            $units = Unit::query()
                ->whereIn('id', $unitIds)
                ->where('status', StatusUnit::Ready->value)
                ->lockForUpdate()
                ->get();

            if ($units->count() !== count($unitIds)) {
                throw ValidationException::withMessages([
                    'units' => 'Sebagian unit tidak tersedia atau bukan status Ready.',
                ]);
            }

            $pengiriman = Pengiriman::create([
                'tanggal' => $data['tanggal'],
                'gudang_id' => $data['gudang_id'],
                'customer_id' => $data['customer_id'] ?? null,
                'catatan' => $data['catatan'] ?? null,
                'status' => StatusPengiriman::Dikirim,
                'user_id' => $user?->id,
            ]);

            foreach ($units as $unit) {
                $pengiriman->items()->create([
                    'unit_id' => $unit->id,
                    'status' => HasilPengiriman::Dikirim,
                ]);

                $unit->forceFill(['status' => StatusUnit::Dikirim])->save();

                $unit->mutasi()->create([
                    'tipe' => TipeMutasi::KirimCabang,
                    'gudang_asal_id' => $unit->gudang_id,
                    'tanggal' => $data['tanggal'],
                    'user_id' => $user?->id,
                    'catatan' => 'Kirim ekspedisi '.($pengiriman->no),
                ]);
            }

            return $pengiriman;
        });
    }

    /**
     * Laporan hasil per GB: laku / tidak laku.
     *
     * @param  array<int, string>  $hasil  [pengiriman_item_id => 'laku'|'tidak_laku']
     *
     * @throws ValidationException
     */
    public static function lapor(Pengiriman $pengiriman, array $hasil, ?User $user = null): void
    {
        $user ??= Auth::user();

        DB::transaction(function () use ($pengiriman, $hasil, $user): void {
            $pengiriman->load('items');

            $adaLaku = false;

            foreach ($pengiriman->items as $item) {
                $pilihan = $hasil[$item->id] ?? null;

                // `Dipinjam` ikut bisa dilaporkan ulang: laporan pertama cuma
                // bilang "barang masih di luar", bukan hasil akhir. Unitnya
                // tetap berstatus Dikirim (masih aset, masih di luar gudang).
                if ($pilihan === null
                    || ! in_array($item->status, [HasilPengiriman::Dikirim, HasilPengiriman::Dipinjam], true)
                ) {
                    continue;
                }

                $statusBaru = HasilPengiriman::from($pilihan);
                $item->forceFill(['status' => $statusBaru])->save();

                $unit = Unit::query()->findOrFail($item->unit_id);

                if ($statusBaru === HasilPengiriman::Laku) {
                    $adaLaku = true;
                    $unit->forceFill([
                        'status' => StatusUnit::Terjual,
                        'tgl_terjual' => $unit->tgl_terjual ?? now()->toDateString(),
                        'status_pembayaran' => StatusPembayaran::BelumDiproses,
                    ])->save();

                    $unit->mutasi()->create([
                        'tipe' => TipeMutasi::Terjual,
                        'gudang_asal_id' => $unit->gudang_id,
                        'tanggal' => now()->toDateString(),
                        'user_id' => $user?->id,
                        'catatan' => 'Terjual via pengiriman '.($pengiriman->no),
                    ]);
                } elseif ($statusBaru === HasilPengiriman::Dipinjam) {
                    // Unit TETAP Dikirim: masih di luar, masih aset. Status
                    // "dipinjam" disimpan di item pengiriman, bukan di unit —
                    // kalau suatu saat balik, ekspedisi laporkan hasil akhirnya.
                } else {
                    $unit->forceFill(['status' => StatusUnit::Ready])->save();
                }
            }

            if ($pengiriman->sudahDilaporkan()) {
                $pengiriman->forceFill(['status' => StatusPengiriman::Selesai])->save();
            } else {
                $pengiriman->forceFill(['status' => StatusPengiriman::Lapor])->save();
            }

            if ($adaLaku) {
                Pemberitahuan::pengirimanLapor($pengiriman, $user);
            }
        });
    }
}
