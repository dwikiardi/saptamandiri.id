<?php

namespace App\Support;

use App\Enums\BufferRequestStatus;
use App\Enums\Role;
use App\Enums\StatusUnit;
use App\Enums\TipeMutasi;
use App\Enums\TipeMutasiBuffer;
use App\Models\BarangVarian;
use App\Models\BufferRequest;
use App\Models\BufferRequestItem;
use App\Models\BufferStock;
use App\Models\BufferStockMovement;
use App\Models\Unit;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya pintu yang boleh mengubah stok buffer.
 *
 * Kenapa dipusatkan di sini, bukan ditulis langsung di Resource/action:
 * mengambil barang dari buffer menyentuh EMPAT hal sekaligus —
 *   1. angka stok buffer turun,
 *   2. dokumen pengambilan + rinciannya tercatat,
 *   3. unit fisik baru lahir di gudang siap edar (satu per pcs, berkode GB),
 *   4. riwayat audit stok bertambah.
 * Kalau salah satu saja terlewat, stok dan daftar aset jadi tidak sinkron dan
 * tidak ada cara menemukan di mana salahnya. Semua langkah dijalankan dalam
 * SATU transaksi: kalau nomor Kode GB gagal atau stok kurang, tidak ada yang
 * setengah jadi.
 *
 * Stok selalu dikunci (lockForUpdate) sebelum dibaca. Tanpa kunci, dua orang
 * yang mengambil barang yang sama di detik yang sama bisa dua-duanya lolos
 * pengecekan "stok cukup" — dan stok berakhir minus.
 *
 * VERIFIKASINYA ADA DI UJUNG PENERIMA, bukan di ujung pengirim:
 *
 *   simpan()           — staf gudang buffer mengeluarkan barang. Stok dipotong,
 *                        Kode GB dipesan, unit lahir di gudang tujuan — semuanya
 *                        di sini, satu transaksi. Dokumen berstatus Dikirim.
 *   konfirmasiTerima() — staf gudang TUJUAN mencocokkan barang datang dengan
 *                        form. Cocok → dokumen Diterima dan unit jadi Ready
 *                        (boleh dijual). Tidak cocok → dokumen Selisih, unit
 *                        tetap tertahan.
 *   putuskanSelisih()  — admin/supervisor memutuskan dokumen Selisih: diterima
 *                        apa adanya, atau dibatalkan.
 *
 * Kenapa di penerima, bukan di pengirim: staf gudang buffer memegang stoknya dan
 * tahu persis apa yang dia keluarkan — meminta dia mengajukan izin ke atasannya
 * untuk barangnya sendiri hanya menambah langkah tanpa menambah pemeriksaan.
 * Yang benar-benar perlu dipastikan adalah sisi yang MENERIMA: "barang yang
 * masuk ini benar sesuai form, jumlahnya benar?" Pertanyaan itu hanya bisa
 * dijawab orang yang memegang barangnya.
 *
 * Karena stok sudah bergerak sejak simpan(), dokumen berstatus apa pun boleh
 * dibatalkan — dengan satu syarat keras yang dijaga di batalkan(): tidak ada
 * unit hasilnya yang sudah keluar dari status Ready/MenungguVerifikasi.
 * Membatalkan pengambilan yang unitnya sudah terjual berarti menghapus jejak
 * penjualan yang sungguh terjadi.
 */
final class PengambilanBuffer
{
    /**
     * Catat pengambilan buffer: potong stok, pesan Kode GB, lahirkan unit.
     *
     * Seluruh efek samping pengambilan terjadi di sini, karena staf gudang buffer
     * memang berhak mengeluarkan barang miliknya. Yang BELUM terjadi adalah
     * Barang langsung diakui: dokumen lahir Diterima dan unit Ready.
     *
     * Kalau ada satu baris yang gagal (stok kurang, nomor Kode GB gagal), seluruh
     * transaksi dibatalkan: tidak ada dokumen, tidak ada stok terpotong, tidak ada
     * unit lahir.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $items
     *
     * @throws ValidationException bila stok buffer tidak cukup
     */
    public static function simpan(array $data, array $items, ?User $user = null): BufferRequest
    {
        $user ??= Auth::user();

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Minimal satu barang harus diisi dalam pengambilan ini.',
            ]);
        }

        return DB::transaction(function () use ($data, $items, $user): BufferRequest {
            $request = BufferRequest::create([
                'no' => $data['no'] ?? null,
                'tanggal' => $data['tanggal'],
                // PO & lot kini milik BARIS (lihat buffer_request_items); nilai di
                // kepala dokumen diisi dari baris pertama sebagai ringkasan supaya
                // daftar dokumen & laporan lama yang membaca kolom ini tetap ada
                // isinya. Dokumen tanpa baris tidak punya PO — dan itu sah.
                'no_po_pabrik' => $items[0]['no_po_pabrik'] ?? ($data['no_po_pabrik'] ?? null),
                'lot_number' => $items[0]['lot_number'] ?? ($data['lot_number'] ?? null),
                'gudang_buffer_id' => $data['gudang_buffer_id'],
                'gudang_siap_edar_id' => $data['gudang_siap_edar_id'],
                'lap_gudang_buffer' => (bool) ($data['lap_gudang_buffer'] ?? true),
                'lap_gudang_siap_edar' => (bool) ($data['lap_gudang_siap_edar'] ?? true),
                'catatan' => $data['catatan'] ?? null,
                'user_id' => $user?->id,
                // Petugas menurut form bisa berbeda dari akun yang menekan simpan.
                'petugas_id' => $data['petugas_id'] ?? $user?->id,
                // Barang yang keluar dari buffer LANGSUNG diakui: tidak ada lagi
                // langkah "verifikasi barang masuk" di gudang siap edar, jadi
                // dokumennya lahir Diterima dan unitnya lahir Ready. Kalau
                // nanti pemeriksaan fisik mau ditegakkan lagi, ubah di sini —
                // bukan dengan menambah tombol yang bisa terlupa ditekan.
                'status' => BufferRequestStatus::Diterima,
                'verified_at' => now(),
                'verified_by_id' => $user?->id,
                'catatan_verifikasi' => 'Otomatis diterima saat barang keluar dari buffer.',
            ]);

            // Diperiksa lebih dulu supaya dokumen yang mustahil ditolak sejak awal
            // dengan pesan yang menyebut variannya — bukan gagal di tengah jalan
            // setelah sebagian baris terlanjur ditulis.
            self::periksaStokCukup((int) $request->gudang_buffer_id, $items);

            foreach ($items as $item) {
                self::prosesBaris($request, $item, $user);
            }

            $request->load('gudangBuffer', 'gudangSiapEdar', 'pencatat', 'petugas');

            return $request;
        });
    }

    /**
     * Konfirmasi terima oleh staf gudang tujuan: cocokkan barang datang dengan form.
     *
     * `$qtyDiterima` dipetakan per id baris. Baris yang tidak dikirim dianggap
     * diterima sejumlah yang diminta — staf gudang cukup mengisi baris yang
     * memang berbeda, bukan mengetik ulang seluruh dokumen. Form yang memaksa
     * mengetik ulang semua angka justru membuat orang menekan "sesuai semua"
     * tanpa benar-benar menghitung, dan verifikasi yang dikerjakan asal-asalan
     * lebih berbahaya daripada tidak ada verifikasi.
     *
     * Dua hasil:
     * - Semua cocok → dokumen Diterima, unit jadi Ready (boleh dijual), pengaju
     *   di gudang buffer dikabari.
     * - Ada beda    → dokumen Selisih, unit TETAP MenungguVerifikasi, dan
     *   admin/supervisor dikabari untuk memutuskan. Selisih sengaja TIDAK
     *   "diperbaiki sendiri" di sini: stok buffer sudah terpotong sejumlah yang
     *   dikirim, jadi menyesuaikannya diam-diam akan membuat stok buffer tidak
     *   lagi cocok dengan fisik tanpa ada yang menyetujuinya.
     *
     * @param  array<int, int|string>  $qtyDiterima  [buffer_request_item_id => qty]
     *
     * @throws ValidationException
     */
    public static function konfirmasiTerima(
        BufferRequest $request,
        array $qtyDiterima = [],
        ?string $catatan = null,
        ?User $user = null,
    ): void {
        $user ??= Auth::user();

        if (! $request->menungguVerifikasi()) {
            throw ValidationException::withMessages([
                'status' => 'Pengambilan '.$request->no.' sudah diverifikasi ('.$request->status->getLabel().') — tidak bisa dikonfirmasi dua kali.',
            ]);
        }

        DB::transaction(function () use ($request, $qtyDiterima, $catatan, $user): void {
            $request->load('items.barang');

            $rincianSelisih = [];

            foreach ($request->items as $item) {
                $diterima = array_key_exists($item->id, $qtyDiterima)
                    ? (int) $qtyDiterima[$item->id]
                    : (int) $item->qty;

                if ($diterima < 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Jumlah diterima tidak boleh minus.',
                    ]);
                }

                $item->forceFill(['qty_diterima' => $diterima])->save();

                if ($diterima !== (int) $item->qty) {
                    $rincianSelisih[] = ($item->barang?->nama ?? 'Barang').' '.$item->size
                        .': dikirim '.$item->qty.' pcs, diterima '.$diterima.' pcs';
                }
            }

            if ($rincianSelisih !== []) {
                $request->forceFill([
                    'status' => BufferRequestStatus::Selisih,
                    'verified_at' => now(),
                    'verified_by_id' => $user?->id,
                    'catatan_verifikasi' => $catatan,
                    'catatan_selisih' => implode("\n", $rincianSelisih),
                ])->save();


                return;
            }

            // Cocok: baru sekarang unitnya diakui siap jual.
            self::lepaskanUnit($request);

            $request->forceFill([
                'status' => BufferRequestStatus::Diterima,
                'verified_at' => now(),
                'verified_by_id' => $user?->id,
                'catatan_verifikasi' => $catatan,
            ])->save();

            self::kabariPengaju(
                $request,
                'Pengambilan '.$request->no.' diterima gudang tujuan',
                'Barang sudah dicek dan cocok dengan form. Unitnya sudah bisa dijual.',
                'success',
            );
        });
    }

    /**
     * Keputusan admin/supervisor atas dokumen Selisih.
     *
     * Dua pilihan saja, dan keduanya jujur:
     * - diterima apa adanya → unit dilepas jadi Ready, dokumen Diterima. Catatan
     *   selisihnya TIDAK dihapus — itu bukti barangnya memang kurang.
     * - dibatalkan          → seluruh efek dikembalikan lewat batalkan().
     *
     * @throws ValidationException
     */
    public static function putuskanSelisih(
        BufferRequest $request,
        bool $terima,
        ?string $catatan = null,
        ?User $user = null,
    ): void {
        $user ??= Auth::user();

        if (! $request->bermasalah()) {
            throw ValidationException::withMessages([
                'status' => 'Pengambilan '.$request->no.' tidak dalam status selisih ('.$request->status->getLabel().') — tidak ada yang perlu diputuskan.',
            ]);
        }

        if (! $terima) {
            self::batalkan($request, $user);

            return;
        }

        DB::transaction(function () use ($request, $catatan, $user): void {
            self::lepaskanUnit($request);

            $request->forceFill([
                'status' => BufferRequestStatus::Diterima,
                'verified_by_id' => $user?->id,
                'catatan_verifikasi' => self::gabungCatatan($request->catatan_verifikasi, $catatan),
            ])->save();

            self::kabariPengaju(
                $request,
                'Selisih '.$request->no.' diterima apa adanya',
                'Admin memutuskan barangnya diterima meski jumlahnya tidak cocok dengan form.',
                'warning',
            );
        });
    }

    /**
     * Lepaskan unit hasil pengambilan ini supaya boleh dijual.
     *
     * Hanya menyentuh unit yang MASIH MenungguVerifikasi. Unit yang sudah Ready
     * tidak diapa-apakan: menimpanya kembali ke Ready akan merusak status unit
     * yang mungkin sudah bergerak lebih jauh di jalur lain.
     */
    private static function lepaskanUnit(BufferRequest $request): int
    {
        $request->load('items');

        $jumlah = 0;

        foreach ($request->items as $item) {
            $jumlah += self::unitDariItem($item, $request)
                ->where('status', StatusUnit::MenungguVerifikasi)
                ->update(['status' => StatusUnit::Ready->value]);
        }

        return $jumlah;
    }

    /**
     * Tambah stok buffer (barang datang dari pabrik ke gudang buffer).
     */
    public static function tambahStok(
        int $gudangId,
        int $varianId,
        int $qty,
        array $meta = [],
        ?User $user = null,
    ): BufferStockMovement {
        $user ??= Auth::user();

        if ($qty < 1) {
            throw ValidationException::withMessages([
                'qty' => 'Jumlah stok masuk harus minimal 1 pcs.',
            ]);
        }

        $varian = BarangVarian::query()->find($varianId);

        if ($varian === null) {
            throw ValidationException::withMessages([
                'qty' => 'Varian yang dipilih tidak ditemukan di master barang.',
            ]);
        }

        return DB::transaction(function () use ($gudangId, $varian, $qty, $meta, $user): BufferStockMovement {
            // Eager load lebih dulu supaya pesan riwayat di bawah bisa menyebut
            // nama barang/ukuran, bukan id.
            $stok = self::kunciStok($gudangId, (int) $varian->barang_id, (int) $varian->id);
            $stok->load('barang', 'varian');

            $meta['catatan'] ??= 'Stok masuk dari pabrik';

            return self::catat(
                $stok,
                TipeMutasiBuffer::Masuk,
                $stok->qty + $qty,
                $meta,
                $user,
            );
        });
    }

    /**
     * Penyesuaian stok ke angka tertentu (hasil hitung ulang gudang / koreksi).
     *
     * Dipisah dari tambahStok supaya angka koreksi tidak menyamar sebagai
     * barang masuk dari pabrik — kalau tercampur, laporan penerimaan barang
     * jadi tidak bisa dipercaya.
     */
    public static function sesuaikan(
        int $stokId,
        int $qtyBaru,
        array $meta = [],
        ?User $user = null,
    ): BufferStockMovement {
        $user ??= Auth::user();

        if ($qtyBaru < 0) {
            throw ValidationException::withMessages([
                'qty' => 'Stok buffer tidak boleh minus.',
            ]);
        }

        return DB::transaction(function () use ($stokId, $qtyBaru, $meta, $user): BufferStockMovement {
            /** @var BufferStock $stok */
            $stok = BufferStock::query()->lockForUpdate()->findOrFail($stokId);
            $stok->load('barang', 'varian');

            $meta['catatan'] ??= 'Penyesuaian stok oleh operator';

            return self::catat($stok, TipeMutasiBuffer::Penyesuaian, $qtyBaru, $meta, $user);
        });
    }

    /**
     * Batalkan pengambilan: kembalikan stok, batalkan unit.
     *
     * Boleh dipakai untuk dokumen berstatus apa pun, karena stok sudah bergerak
     * sejak simpan(). Satu syarat keras: tidak ada unit hasil pengambilan ini
     * yang sudah keluar dari Ready/MenungguVerifikasi (terjual / sedang diproses
     * admin). Membatalkannya berarti menghapus jejak penjualan yang sungguh
     * terjadi — kerusakan datanya jauh lebih mahal daripada dokumen salah yang
     * dibiarkan terlihat.
     *
     * `MenungguVerifikasi` ikut dianggap "belum bergerak": unit seperti itu baru
     * sampai di gudang tujuan dan belum diakui siapa pun, jadi membatalkannya
     * memang mengembalikan keadaan seperti sebelum pengambilan. Kalau status ini
     * tidak ikut dihitung, dokumen yang unitnya belum sempat diverifikasi akan
     * mustahil dibatalkan — dan satu-satunya jalan keluar adalah mengubah data
     * langsung di database.
     */
    public static function batalkan(BufferRequest $request, ?User $user = null): void
    {
        $user ??= Auth::user();

        DB::transaction(function () use ($request, $user): void {
            $request->load('items');

            foreach ($request->items as $item) {
                $unit = self::unitDariItem($item, $request);

                $sudahKeluar = (clone $unit)
                    ->whereNotIn('status', [StatusUnit::Ready->value, StatusUnit::MenungguVerifikasi->value])
                    ->count();

                if ($sudahKeluar > 0) {
                    throw ValidationException::withMessages([
                        'no' => "Pengambilan {$request->no} tidak bisa dibatalkan — {$sudahKeluar} unit sudah keluar dari status Ready.",
                    ]);
                }

                $unit->get()->each(fn (Unit $satu) => $satu->delete());

                $stok = self::kunciStok(
                    (int) $request->gudang_buffer_id,
                    (int) $item->barang_id,
                    (int) $item->barang_varian_id,
                );
                $stok->load('barang', 'varian');

                self::catat($stok, TipeMutasiBuffer::Penyesuaian, $stok->qty + $item->qty, [
                    'tanggal' => now()->toDateString(),
                    'catatan' => 'Pembatalan pengambilan '.$request->no,
                    'buffer_request_id' => $request->id,
                    'kode_gb_awal' => $item->kode_gb_awal,
                    'kode_gb_akhir' => $item->kode_gb_akhir,
                ], $user);
            }

            $request->delete();
        });
    }

    /**
     * Periksa seluruh baris muat atau tidak, SEBELUM satu baris pun ditulis.
     *
     * Dua hal yang dijaga di sini:
     *
     * 1. Jumlah diminta dihitung PER VARIAN, bukan per baris. Satu dokumen boleh
     *    memuat varian yang sama dua kali (mis. beda RT/LT/Univ); kalau tiap
     *    baris diperiksa sendiri-sendiri, 3 + 3 pcs di atas stok 5 akan lolos
     *    dua-duanya — dan baru meledak di tengah transaksi, setelah sebagian
     *    baris terlanjur ditulis.
     * 2. Pemeriksaan ini HANYA MEMBACA dan dijalankan SEBELUM satu baris pun
     *    ditulis, supaya dokumen yang mustahil langsung ditolak dengan pesan
     *    yang menyebut variannya. Pengecekan otoritatifnya tetap di prosesBaris(),
     *    di dalam kunci baris stok — angka di sini bisa sudah basi.
     *
     * @param  array<int, array<string, mixed>>  $items
     *
     * @throws ValidationException
     */
    private static function periksaStokCukup(int $gudangId, array $items): void
    {
        /** @var array<int, int> $dimintaPerVarian */
        $dimintaPerVarian = [];

        foreach ($items as $item) {
            $varianId = (int) ($item['barang_varian_id'] ?? 0);
            // Satu baris = satu pcs kalau qty tidak dikirim (form baru tidak
            // punya kolom jumlah lagi).
            $qty = (int) ($item['qty'] ?? 1);

            if ($varianId < 1) {
                throw ValidationException::withMessages([
                    'items' => 'Ada baris yang variannya tidak ditemukan di master barang.',
                ]);
            }

            if ($qty < 1) {
                throw ValidationException::withMessages([
                    'items' => 'Jumlah pcs tiap baris minimal 1.',
                ]);
            }

            $dimintaPerVarian[$varianId] = ($dimintaPerVarian[$varianId] ?? 0) + $qty;
        }

        foreach ($dimintaPerVarian as $varianId => $qty) {
            $varian = BarangVarian::query()->find($varianId);

            if ($varian === null) {
                throw ValidationException::withMessages([
                    'items' => 'Ada baris yang variannya tidak ditemukan di master barang.',
                ]);
            }

            $tersedia = BufferStock::qtyUntuk($gudangId, (int) $varianId);

            if ($tersedia < $qty) {
                throw ValidationException::withMessages([
                    'items' => 'Stok buffer '.$varian->label()
                        .' tidak cukup: tersedia '.$tersedia.' pcs, diminta '.$qty.' pcs.',
                ]);
            }
        }
    }

    /**
     * Eksekusi satu baris rincian: tulis barisnya, potong stok, pesan rentang
     * Kode GB, lahirkan unit.
     *
     * Membaca ulang stok DI DALAM kunci. Antara form dibuka dan tombol simpan
     * ditekan, staf gudang lain bisa saja sudah mengambil barang yang sama —
     * angka yang terlihat di layar tidak boleh dipercaya sebagai penentu.
     *
     * @param  array<string, mixed>  $item
     */
    private static function prosesBaris(BufferRequest $request, array $item, ?User $user): void
    {
        /** @var BarangVarian $varian */
        $varian = BarangVarian::query()->findOrFail($item['barang_varian_id']);

        $qty = (int) ($item['qty'] ?? 1);

        $stok = self::kunciStok((int) $request->gudang_buffer_id, (int) $varian->barang_id, (int) $varian->id);
        $stok->load('barang', 'varian');

        if ($stok->qty < $qty) {
            throw ValidationException::withMessages([
                'items' => 'Stok buffer '.$stok->label()
                    .' tidak cukup: tersedia '.$stok->qty.' pcs, diminta '.$qty.' pcs.',
            ]);
        }

        // Kode GB manual dari form. Form hanya mengizinkan SATU kode per baris
        // (satu kode = satu pcs); jumlah kode tetap dicocokkan dengan qty supaya
        // pemanggil program yang mengirim beberapa pcs tidak lolos diam-diam.
        $manualKodeGb = array_filter(array_map('trim', explode(',', (string) ($item['kode_gb'] ?? ''))));
        $kodeGbList = [];

        if ($manualKodeGb !== []) {
            // Validasi: jumlah manual harus sama qty
            if (count($manualKodeGb) !== $qty) {
                throw ValidationException::withMessages([
                    'items' => "Baris {$varian->label()}: isi {$qty} kode GB (dipisah koma), terisi " . count($manualKodeGb) . '.',
                ]);
            }
            // Validasi unik di DB
            $existing = Unit::query()->whereIn('kode_gb', $manualKodeGb)->pluck('kode_gb')->all();
            if ($existing !== []) {
                throw ValidationException::withMessages([
                    'items' => 'Kode GB sudah dipakai: ' . implode(', ', $existing),
                ]);
            }
            $kodeGbList = $manualKodeGb;
        } else {
            // Auto-generate berurutan (fallback)
            $rentang = KodeGb::rentang($qty);
            for ($n = $rentang['nomor_awal']; $n <= $rentang['nomor_akhir']; $n++) {
                $kodeGbList[] = KodeGb::format($n);
            }
        }

        $kodeGbAwal = $kodeGbList[0];
        $kodeGbAkhir = $kodeGbList[$qty - 1];

        /** @var BufferRequestItem $baris */
        $baris = $request->items()->create([
            'barang_id' => $varian->barang_id,
            'barang_varian_id' => $varian->id,
            'rt_lt_univ' => $item['rt_lt_univ'] ?? null,
            'size' => $item['size'] ?? $varian->nama_varian,
            'no_po_pabrik' => $item['no_po_pabrik'] ?? $request->no_po_pabrik,
            'lot_number' => $item['lot_number'] ?? $request->lot_number,
            'qty' => $qty,
            // Tidak ada lagi pencocokan fisik di gudang tujuan: barang yang
            // dicatat keluar dianggap diterima sejumlah yang dikirim.
            'qty_diterima' => $qty,
            'kode_gb_awal' => $kodeGbAwal,
            'kode_gb_akhir' => $kodeGbAkhir,
        ]);

        for ($i = 0; $i < $qty; $i++) {
            self::lahirkanUnit($request, $baris, $varian, $kodeGbList[$i], $user);
        }

        self::catat($stok, TipeMutasiBuffer::Keluar, $stok->qty - $qty, [
            'tanggal' => $request->tanggal?->toDateString() ?? now()->toDateString(),
            'no_po_pabrik' => $request->no_po_pabrik,
            'buffer_request_id' => $request->id,
            'kode_gb_awal' => $kodeGbAwal,
            'kode_gb_akhir' => $kodeGbAkhir,
            'catatan' => 'Diambil to gudang '.($request->gudangSiapEdar?->nama ?? '').' ('.$request->no.')',
        ], $user);
    }

    /**
     * Lahirkan satu unit fisik berkode GB di gudang siap edar.
     *
     * Unit lahir langsung `Ready` — boleh dijual — karena gudang siap edar tidak
     * lagi mengerjakan langkah verifikasi barang masuk. Pencocokan fisik barang
     * dilakukan di gudang buffer sebelum barang dikeluarkan, di situ juga stok
     * terpotong, jadi tidak ada pemeriksaan kedua yang perlu ditunggu.
     *
     * `kode_gb` diisi lewat properti, BUKAN lewat Unit::create(): kolom itu
     * sengaja tidak mass-assignable (form tidak boleh menentukannya). Kalau
     * ditulis di array create(), nilainya akan diabaikan diam-diam dan unit
     * mendapat nomor lain dari KodeGb::berikutnya() — dokumen pengambilan lalu
     * mencetak rentang yang tidak cocok dengan unit yang benar-benar lahir.
     */
    private static function lahirkanUnit(
        BufferRequest $request,
        BufferRequestItem $baris,
        BarangVarian $varian,
        string $kodeGb,
        ?User $user,
    ): Unit {
        $unit = new Unit([
            'barang_id' => $varian->barang_id,
            'barang_varian_id' => $varian->id,
            'gudang_id' => $request->gudang_siap_edar_id,
            'tanggal_masuk' => $request->tanggal,
            'rt_lt_univ' => $baris->rt_lt_univ,
            'size' => $baris->size,
            'no_po_pabrik' => $baris->no_po_pabrik ?? $request->no_po_pabrik,
            'lot_number' => $baris->lot_number ?? $request->lot_number,
            'status' => StatusUnit::Ready,
            'user_id' => $user?->id,
        ]);

        $unit->kode_gb = $kodeGb;
        $unit->save();

        // Jejak audit per unit: dari buffer ke siap edar (TipeMutasi::Pindah
        // memang disiapkan untuk konsep buffer stock ini).
        $unit->mutasi()->create([
            'tipe' => TipeMutasi::Pindah,
            'gudang_asal_id' => $request->gudang_buffer_id,
            'gudang_tujuan_id' => $request->gudang_siap_edar_id,
            'tanggal' => $request->tanggal,
            'user_id' => $user?->id,
            'catatan' => 'Diambil dari buffer stock ('.$request->no.')',
        ]);

        return $unit;
    }

    /**
     * Kunci baris stok buffer, buat bila belum ada.
     *
     * `lockForUpdate` pada SELECT; kalau barisnya belum ada dan dua permintaan
     * membuatnya bersamaan, unique index (gudang_id, barang_varian_id) yang
     * jadi penjaga terakhir — bukan sesuatu yang bisa dilewati diam-diam.
     */
    private static function kunciStok(int $gudangId, int $barangId, int $varianId): BufferStock
    {
        return BufferStock::query()
            ->lockForUpdate()
            ->firstOrCreate(
                ['gudang_id' => $gudangId, 'barang_varian_id' => $varianId],
                ['barang_id' => $barangId, 'qty' => 0],
            );
    }

    /**
     * Unit yang lahir dari satu baris pengambilan.
     *
     * Dibandingkan sebagai RENTANG TEKS. Aman karena Kode GB selalu 5 digit
     * zero-padded: urutan teks = urutan angka ("GB-00009" < "GB-00010").
     *
     * @return Builder<Unit>
     */
    private static function unitDariItem(BufferRequestItem $item, BufferRequest $request): Builder
    {
        return Unit::query()
            ->where('gudang_id', $request->gudang_siap_edar_id)
            ->where('barang_varian_id', $item->barang_varian_id)
            ->whereBetween('kode_gb', [$item->kode_gb_awal, $item->kode_gb_akhir]);
    }

    /**
     * Ubah qty stok + tulis riwayatnya. Satu-satunya tempat `qty` ditulis.
     *
     * @param  array<string, mixed>  $meta
     */
    private static function catat(
        BufferStock $stok,
        TipeMutasiBuffer $tipe,
        int $qtySesudah,
        array $meta,
        ?User $user,
    ): BufferStockMovement {
        $sebelum = $stok->qty;
        $stok->qty = $qtySesudah;
        $stok->save();

        return BufferStockMovement::create([
            'buffer_stock_id' => $stok->id,
            'gudang_id' => $stok->gudang_id,
            'barang_id' => $stok->barang_id,
            'barang_varian_id' => $stok->barang_varian_id,
            'tipe' => $tipe,
            'qty' => abs($qtySesudah - $sebelum),
            'qty_sebelum' => $sebelum,
            'qty_sesudah' => $qtySesudah,
            'tanggal' => $meta['tanggal'] ?? now()->toDateString(),
            'no_po_pabrik' => $meta['no_po_pabrik'] ?? null,
            'no_dokumen' => $meta['no_dokumen'] ?? null,
            'buffer_request_id' => $meta['buffer_request_id'] ?? null,
            'kode_gb_awal' => $meta['kode_gb_awal'] ?? null,
            'kode_gb_akhir' => $meta['kode_gb_akhir'] ?? null,
            'catatan' => $meta['catatan'] ?? null,
            'user_id' => $user?->id,
        ]);
    }

    /**
     * Staf gudang pada satu gudang tertentu.
     *
     * Dipakai untuk memberi tahu sisi PENERIMA. Kalau gudangnya tidak punya akun
     * aktif, hasilnya kosong — dan notifikasi tanpa penerima memang lebih baik
     * tidak dikirim sama sekali daripada disiarkan ke semua gudang, karena gudang
     * lain tidak bisa berbuat apa-apa dengan informasi itu.
     *
     * @return Collection<int, User>
     */
    public static function stafGudang(int $gudangId): Collection
    {
        return User::query()
            ->where('role', Role::Gudang->value)
            ->where('aktif', true)
            ->where('gudang_id', $gudangId)
            ->orderBy('name')
            ->get();
    }

    /**
     * Role yang memutuskan dokumen selisih — sama dengan yang boleh membatalkan.
     *
     * @return Collection<int, User>
     */
    public static function pemutus(): Collection
    {
        return User::query()
            ->whereIn('role', [Role::SuperAdmin->value, Role::Admin->value])
            ->where('aktif', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * Kabari pengaju (dan verifikator lain) bahwa keputusan sudah diambil.
     *
     * Hanya ke pengaju: verifikator yang memutuskan sudah tahu hasilnya, dan
     * menyiarkan hasil keputusan ke semua orang hanya menambah bising.
     */
    private static function kabariPengaju(BufferRequest $request, string $judul, string $isi, string $warna): void
    {
        $pengaju = $request->pencatat;

        if (! $pengaju instanceof User) {
            return;
        }

        Notification::make()
            ->title($judul)
            ->body($isi)
            ->icon($warna === 'success' ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedXCircle)
            ->iconColor($warna)
            ->sendToDatabase($pengaju);
    }



    /**
     * Gabungkan catatan lama dengan catatan verifikator.
     */
    private static function gabungCatatan(?string $lama, ?string $baru): ?string
    {
        if (blank($baru)) {
            return $lama;
        }

        return blank($lama) ? $baru : $lama."\n\n".$baru;
    }
}
