<?php

namespace App\Support;

use App\Enums\StatusPembayaran;
use App\Enums\StatusSetoran;
use App\Enums\StatusUnit;
use App\Models\Marketing;
use App\Models\Setoran;
use App\Models\Unit;
use App\Support\Pemberitahuan;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya pintu setoran sales.
 *
 * alur bisnis (sesuai Excel klien): gudang catat stok → admin isi data uang
 * per GB → SALES transfer ke SMI lalu menyerahkan bukti untuk satu/beberapa GB
 * → ADMIN/FINANCE verifikasi dokumen itu.
 *
 *   ajukan() — sales mengirim satu transfer; seluruh GB yang dicentang menjadi
 *              SATU dokumen dengan satu nomor (ST-00001). Inilah "ID transaksi".
 *   terima() — admin memverifikasi dokumen itu sekali; semua GB di dalamnya
 *              menjadi SudahTransfer.
 *
 * `tagih()` dipertahankan untuk alur tagihan per periode yang sudah ada.
 */
final class SetoranSales
{
    /**
     * Sales menyerahkan satu transfer untuk satu atau banyak GB.
     *
     * @param  array<int, int|string>  $unitIds
     *
     * @throws ValidationException
     */
    public static function ajukan(
        array $unitIds,
        ?string $buktiPath = null,
        ?string $tanggal = null,
        ?User $user = null,
    ): Setoran {
        $user ??= Auth::user();

        $ids = array_values(array_unique(array_filter(array_map('intval', $unitIds))));

        if ($ids === []) {
            throw ValidationException::withMessages([
                'unit_ids' => 'Pilih minimal satu GB yang ikut ditransfer.',
            ]);
        }

        return DB::transaction(function () use ($ids, $buktiPath, $tanggal, $user): Setoran {
            // Scope yang sama dengan modal sales: tanpa ini, id kiriman yang
            // sudah basi bisa menyeret GB milik sales lain ke dokumen ini.
            $units = Unit::query()
                ->untukPengguna($user)
                ->whereKey($ids)
                ->lockForUpdate()
                ->get();

            if ($units->isEmpty()) {
                throw ValidationException::withMessages([
                    'unit_ids' => 'GB yang dipilih tidak lagi tersedia untuk pembayaran ini.',
                ]);
            }

            // Satu transfer = satu pengirim. Kalau pilihan mencampur sales,
            // tolak daripada membuat dokumen yang pemiliknya ambigu.
            $marketingIds = $units->pluck('marketing_id')->unique();

            if ($marketingIds->count() > 1) {
                throw ValidationException::withMessages([
                    'unit_ids' => 'Satu transfer hanya boleh berisi GB dari satu sales.',
                ]);
            }

            // Batas kepercayaan: unit yang sudah diserahkan sales atau belum
            // dilengkapi admin tidak boleh masuk dokumen setoran baru.
            $sudah = $units->filter(
                fn (Unit $u): bool => in_array($u->status_pembayaran, [
                    StatusPembayaran::MenungguVerifikasi,
                    StatusPembayaran::SudahTransfer,
                    StatusPembayaran::BelumDiproses,
                ], true) || ! $u->blokAdminLengkap()
            );

            if ($sudah->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'unit_ids' => 'GB berikut tidak bisa diajukan lagi (sudah menunggu verifikasi / sudah transfer / belum diproses admin): '
                        .$sudah->pluck('kode_gb')->implode(', '),
                ]);
            }

            $tanggal ??= now()->toDateString();

            $setoran = Setoran::create([
                'marketing_id' => $marketingIds->first(),
                'periode_mulai' => $units->min(fn (Unit $u) => $u->tgl_terjual) ?? $tanggal,
                'periode_akhir' => $units->max(fn (Unit $u) => $u->tgl_terjual) ?? $tanggal,
                // ajukan() = sales SUDAH menyerahkan (boleh tanpa bukti). Jadi
                // dokumennya menunggu VERIFIKASI, bukan menunggu setoran —
                // kolom status di menu Pembayaran harus sejalan dengan
                // status_pembayaran GB di dalamnya.
                'status' => StatusSetoran::Diajukan,
                'bukti_transfer' => $buktiPath,
                'tgl_setor' => $tanggal,
                'user_id' => $user?->id,
            ]);

            $total = 0.0;

            foreach ($units as $unit) {
                $nilai = $unit->totalTransfer();
                $total += $nilai;

                $setoran->items()->create([
                    'unit_id' => $unit->id,
                    'nilai' => $nilai,
                ]);
            }

            $setoran->forceFill([
                'total' => $total,
                'jumlah_gb' => $units->count(),
            ])->save();

            // Sales MENYERAHKAN, bukan memverifikasi: status berhenti di
            // menunggu_verifikasi sampai admin memeriksa dokumen ini.
            Unit::query()
                ->whereKey($units->modelKeys())
                ->update([
                    'status_pembayaran' => StatusPembayaran::MenungguVerifikasi->value,
                    'bukti_transfer' => $buktiPath,
                    'tgl_transfer_ke_smi' => $tanggal,
                ]);

            return $setoran->refresh();
        });
    }

    /**
     * @throws ValidationException
     */
    public static function tagih(array $data, ?User $user = null): Setoran
    {
        $user ??= Auth::user();

        $marketing = Marketing::query()->find($data['marketing_id'] ?? null);

        if ($marketing === null) {
            throw ValidationException::withMessages([
                'marketing_id' => 'Sales (marketing) harus dipilih.',
            ]);
        }

        if (blank($data['periode_mulai'] ?? null) || blank($data['periode_akhir'] ?? null)) {
            throw ValidationException::withMessages([
                'periode_mulai' => 'Periode wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($data, $marketing, $user): Setoran {
            $units = Unit::query()
                ->where('marketing_id', $marketing->id)
                // Uang yang belum diverifikasi admin ikut ditagih: sales yang
                // sudah menyerahkan transfer tetap piutang sampai admin
                // memverifikasi buktinya.
                ->whereIn('status_pembayaran', [
                    StatusPembayaran::MenungguSetoran->value,
                    StatusPembayaran::MenungguVerifikasi->value,
                ])
                ->whereNotNull('tgl_terjual')
                ->whereBetween('tgl_terjual', [$data['periode_mulai'], $data['periode_akhir']])
                ->lockForUpdate()
                ->get();

            if ($units->isEmpty()) {
                throw ValidationException::withMessages([
                    'periode_mulai' => 'Tidak ada unit menunggu setoran untuk '.$marketing->nama
                        .' pada periode tersebut.',
                ]);
            }

            $setoran = Setoran::create([
                'marketing_id' => $marketing->id,
                'periode_mulai' => $data['periode_mulai'],
                'periode_akhir' => $data['periode_akhir'],
                'status' => StatusSetoran::Pending,
                'catatan' => $data['catatan'] ?? null,
                'user_id' => $user?->id,
            ]);

            $total = 0;

            foreach ($units as $unit) {
                $nilai = $unit->totalTransfer();
                $total += $nilai;

                $setoran->items()->create([
                    'unit_id' => $unit->id,
                    'nilai' => $nilai,
                ]);
            }

            $setoran->forceFill([
                'total' => $total,
                'jumlah_gb' => $units->count(),
            ])->save();

            return $setoran;
        });
    }

        /**
     * Admin/Finance mencatat satu transfer yang sudah masuk (mutasi).
     *
     * Alur klien: sales mengirim daftar GB + mutasi di grup WhatsApp,
     * admin mencocokkan lalu mencatatnya di sini. Karena ADMIN yang
     * memegang buktinya, dokumen lahir LUNAS dan seluruh GB-nya langsung
     * SudahTransfer — tidak ada tahap verifikasi kedua.
     *
     * @param  array<int, int|string>  $unitIds
     *
     * @throws ValidationException
     */
    public static function catat(
        array $unitIds,
        ?string $buktiPath = null,
        ?string $tanggal = null,
        ?User $user = null,
    ): Setoran {
        $user ??= Auth::user();

        $ids = array_values(array_unique(array_filter(array_map('intval', $unitIds))));

        if ($ids === []) {
            throw ValidationException::withMessages([
                'unit_ids' => 'Pilih minimal satu GB yang sudah transfer.',
            ]);
        }

        $setoran = DB::transaction(function () use ($ids, $buktiPath, $tanggal, $user): Setoran {
            $units = Unit::query()
                ->whereKey($ids)
                ->lockForUpdate()
                ->get();

            if ($units->isEmpty()) {
                throw ValidationException::withMessages([
                    'unit_ids' => 'GB yang dipilih tidak lagi tersedia untuk pembayaran ini.',
                ]);
            }

            //Satu transfer satu pengirim. Campuran sales membuat dokumen
            //yang pemiliknya ambigu.
            $marketingIds = $units->pluck('marketing_id')->unique();

            if ($marketingIds->count() > 1) {
                throw ValidationException::withMessages([
                    'unit_ids' => 'Satu transfer hanya boleh berisi GB dari satu sales.',
                ]);
            }

            //Batas kepercayaan: hanya GB yang blok adminnya sudah lengkap
            //dan uangnya belum pernah dicatat.
            $belumSiap = $units->filter(
                fn (Unit $u): bool => ! in_array($u->status_pembayaran, [
                    StatusPembayaran::MenungguSetoran,
                    StatusPembayaran::BelumTransfer,
                ], true)
            );

            if ($belumSiap->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'unit_ids' => 'GB berikut belum siap dibayar atau sudah pernah dicatat: '
                        .$belumSiap->pluck('kode_gb')->implode(', '),
                ]);
            }

            $tanggal ??= now()->toDateString();

            $setoran = Setoran::create([
                'marketing_id' => $marketingIds->first(),
                'periode_mulai' => $units->min(fn (Unit $u) => $u->tgl_terjual) ?? $tanggal,
                'periode_akhir' => $units->max(fn (Unit $u) => $u->tgl_terjual) ?? $tanggal,
                'status' => StatusSetoran::Lunas,
                'bukti_transfer' => $buktiPath,
                'tgl_setor' => $tanggal,
                'user_id' => $user?->id,
            ]);

            $total = 0.0;

            foreach ($units as $unit) {
                $nilai = $unit->totalTransfer();
                $total += $nilai;

                $setoran->items()->create([
                    'unit_id' => $unit->id,
                    'nilai' => $nilai,
                ]);
            }

            $setoran->forceFill([
                'total' => $total,
                'jumlah_gb' => $units->count(),
            ])->save();

            //Sama seperti verifikasi lama: uangnya masuk, unitnya selesai.
            Unit::query()
                ->whereKey($units->modelKeys())
                ->update([
                    'status_pembayaran' => StatusPembayaran::SudahTransfer->value,
                    'bukti_transfer' => $buktiPath,
                    'tgl_transfer_ke_smi' => $tanggal,
                    'status' => StatusUnit::Completed->value,
                ]);

            return $setoran->refresh();
        });

        Pemberitahuan::setoranLunas($setoran, $user);

        return $setoran;
    }

/**
     * Admin/Finance memverifikasi dokumen: satu klik menutup semua GB di dalamnya.
     *
     * $buktiPath opsional — bukti biasanya sudah diunggah sales saat ajukan();
     * parameter ini hanya untuk dokumen lama yang buktinya baru masuk sekarang.
     *
     * @throws ValidationException
     */
    public static function terima(Setoran $setoran, ?string $buktiPath = null, ?User $user = null): void
    {
        $user ??= Auth::user();

        if ($setoran->status === StatusSetoran::Lunas) {
            throw ValidationException::withMessages([
                'bukti_transfer' => 'Setoran '.$setoran->no.' sudah ditandai lunas.',
            ]);
        }

        // Dokumen yang tidak punya GB tertagih (mis. sudah dikosongkan) tidak
        // boleh ditutup — verifikasi harus mengubah sesuatu.
        if ($setoran->items()->count() === 0) {
            throw ValidationException::withMessages([
                'bukti_transfer' => 'Setoran '.$setoran->no.' tidak berisi GB.',
            ]);
        }

        DB::transaction(function () use ($setoran, $buktiPath): void {
            $setoran->forceFill([
                'status' => StatusSetoran::Lunas,
                'bukti_transfer' => $buktiPath ?? $setoran->bukti_transfer,
                'tgl_setor' => $setoran->tgl_setor ?? now()->toDateString(),
            ])->save();

            $unitIds = $setoran->items()->pluck('unit_id');

            Unit::query()
                ->whereIn('id', $unitIds)
                ->update([
                    'status_pembayaran' => StatusPembayaran::SudahTransfer->value,
                    'tgl_transfer_ke_smi' => $setoran->tgl_setor?->toDateString() ?? now()->toDateString(),
                    // Verifikasi = unit selesai, sama seperti aksi per-GB lama.
                    'status' => StatusUnit::Completed->value,
                ]);
        });

        Pemberitahuan::setoranLunas($setoran->refresh(), $user);
    }

    /**
     * GB di dalam satu dokumen, untuk ditampilkan di modal verifikasi.
     *
     * @return Collection<int, Unit>
     */
    public static function unitDokumen(Setoran $setoran): Collection
    {
        return Unit::query()
            ->whereIn('id', $setoran->items()->pluck('unit_id'))
            ->orderBy('kode_gb')
            ->get();
    }
}
