<?php

namespace App\Filament\Resources\BufferRequests\Schemas;

use App\Enums\GudangTipe;
use App\Enums\Role;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\BufferStock;
use App\Models\Gudang;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component as Livewire;

/**
 * Form Pengambilan Buffer Stock (Plan §2) — halaman TAMBAH.
 *
 * Bentuknya mengikuti form Excel klien: satu dokumen berisi beberapa baris
 * (barang, RT/LT/Univ, size), lalu dicentang mau masuk laporan gudang buffer
 * dan/atau laporan gudang siap edar.
 *
 * SATU BARIS = SATU PCS. Tidak ada kolom jumlah: satu kode GB memang satu unit
 * fisik, jadi baris yang butuh 3 pcs diisi tiga baris. Kolom qty dihapus dari
 * form supaya angka yang diisi tidak bisa berbeda dari jumlah unit yang lahir —
 * satu sumber kebenaran, bukan dua.
 *
 * STOK DI SINI HIDUP, dan itu inti halaman ini:
 *
 * - Setiap baris menampilkan "Stok buffer tersedia: N pcs" di bawah pilihan
 *   varian, dengan `->poll('5s')` pada komponennya. Jadi kalau staff gudang
 *   lain baru menyimpan pengambilan, angka di baris yang sedang diisi ini ikut
 *   turun sendiri — tanpa reload, tanpa menutup form.
 *
 * Angka yang ditampilkan di sini bukan penentu akhir: PengambilanBuffer tetap
 * memeriksa ulang stok di dalam transaksi. Form hanya membuat operator tidak
 * terkejut; database yang memutuskan. Tanpa pemeriksaan kedua itu, dua orang
 * yang mengisi form bersamaan sama-sama melihat "stok cukup" dan stok jadi
 * minus.
 */
class BufferRequestForm
{
    public static function fields(): array
    {
        return [
            // SIDEBAR KIRI
            Group::make([
                Section::make('Dokumen Pengambilan')
                    ->schema([
                        TextInput::make('no')
                            ->label('No. Pengambilan')
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->placeholder('Otomatis — K02.01.26'),
                        DatePicker::make('tanggal')
                            ->label('Tanggal')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(now())
                            ->required(),
                        Select::make('petugas_id')
                            ->label('Petugas')
                            ->options(fn (): array => User::query()
                                ->where('aktif', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->default(fn (): ?int => Auth::id())
                            ->searchable()
                            ->helperText('Terisi otomatis dari akun yang sedang masuk; bisa diganti kalau yang menyerahkan barang orang lain.'),
                        Select::make('gudang_buffer_id')
                            ->label(fn (): string => BufferRequestForm::gudangAsalTerkunci() !== null
                                ? 'Dari Gudang Buffer (terkunci)'
                                : 'Dari Gudang Buffer')
                            ->options(fn (): array => Gudang::query()
                                ->where('tipe', GudangTipe::Buffer)
                                ->where('aktif', true)
                                ->orderBy('nama')
                                ->pluck('nama', 'id')
                                ->all())
                            ->default(fn (): ?int => BufferRequestForm::gudangAsalTerkunci()
                                ?? Gudang::query()
                                    ->where('tipe', GudangTipe::Buffer)
                                    ->where('aktif', true)
                                    ->orderBy('nama')
                                    ->value('id'))
                            ->disabled(fn (): bool => BufferRequestForm::gudangAsalTerkunci() !== null)
                            ->dehydrated()
                            ->required()
                            ->searchable()
                            ->live(),
                        Select::make('gudang_siap_edar_id')
                            ->label(fn (): string => BufferRequestForm::gudangTujuanTerkunci() !== null
                                ? 'Ke Gudang Siap Edar (terkunci)'
                                : 'Ke Gudang Siap Edar')
                            ->options(fn (): array => Gudang::query()
                                ->where('tipe', GudangTipe::SiapEdar)
                                ->where('aktif', true)
                                ->orderBy('nama')
                                ->pluck('nama', 'id')
                                ->all())
                            ->default(fn (): ?int => BufferRequestForm::gudangTujuanTerkunci())
                            ->disabled(fn (): bool => BufferRequestForm::gudangTujuanTerkunci() !== null)
                            ->dehydrated()
                            ->required()
                            ->searchable(),
                    ]),

                Section::make('Laporan')
                    ->schema([
                        // Centang laporan hanya Supervisor/Super Admin yang
                        // melihat & mengubah. Untuk staf lain nilainya dipaksa
                        // true di server (CreateBufferRequest) — form tidak
                        // menampilkan apa pun yang tidak bisa dia kendalikan.
                        Toggle::make('lap_gudang_buffer')
                            ->label('Masuk Laporan Gudang Buffer (barang keluar)')
                            ->default(true)
                            ->inline(false)
                            ->visible(fn (): bool => BufferRequestForm::bolehEditLaporan()),
                        Toggle::make('lap_gudang_siap_edar')
                            ->label('Masuk Laporan Gudang Siap Edar (barang masuk)')
                            ->default(true)
                            ->inline(false)
                            ->visible(fn (): bool => BufferRequestForm::bolehEditLaporan()),
                        Textarea::make('catatan')
                            ->label('Catatan')
                            ->rows(4)
                            ->columnSpanFull(),
                    ]),
            ])->columnSpan(['default' => 1, 'lg' => 1]),

            // MAIN CONTENT KANAN
            Group::make([
                Section::make('Barang yang Diambil')
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->addActionLabel('Tambah Baris Barang')
                            ->defaultItems(1)
                            ->reorderable(false)
                            ->cloneable()
                            ->columns(2)
                            ->schema([
                                Select::make('barang_id')
                                    ->label('Nama Barang')
                                    ->options(fn (): array => Barang::query()
                                        ->where('aktif', true)
                                        ->orderBy('nama')
                                        ->get()
                                        ->mapWithKeys(fn (Barang $barang): array => [
                                            $barang->id => trim($barang->keterangan ?: $barang->nama),
                                        ])
                                        ->all())
                                    ->searchable()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, Get $get): void {
                                        $set('barang_varian_id', null);
                                        $set('rt_lt_univ', null);
                                        $set('size', null);
                                        $set('brand', Barang::query()->whereKey($get('barang_id'))->value('brand'));
                                    }),
                                Select::make('rt_lt_univ')
                                    ->label('RT/LT/Univ')
                                    ->options(fn (Get $get): array => static::pilihan($get('barang_id'), null))
                                    ->disabled(fn (Get $get): bool => blank($get('barang_id')))
                                    ->required(fn (Get $get): bool => static::barisBerjejak($get))
                                    ->live()
                                    ->afterStateUpdated(function (Set $set): void {
                                        $set('size', null);
                                        $set('barang_varian_id', null);
                                    }),
                                Select::make('size')
                                    ->label('Size')
                                    ->options(fn (Get $get): array => static::pilihan($get('barang_id'), (string) $get('rt_lt_univ')))
                                    ->disabled(fn (Get $get): bool => blank($get('rt_lt_univ')))
                                    ->required(fn (Get $get): bool => static::barisBerjejak($get))
                                    ->live()
                                    ->poll('5s')
                                    ->helperText(fn (Get $get, Livewire $livewire): string => static::keteranganStok($get, $livewire))
                                    ->afterStateUpdated(function (Set $set, Get $get): void {
                                        // Varian yang disimpan diturunkan dari
                                        // barang + jenis + size; field di bawah
                                        // hanya tempat menyimpannya.
                                        $set('barang_varian_id', static::resolveVarianId([
                                            'barang_id' => $get('barang_id'),
                                            'rt_lt_univ' => $get('rt_lt_univ'),
                                            'size' => $get('size'),
                                        ]));
                                    }),
                                TextInput::make('brand')
                                    ->label('Brand')
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->helperText('Terisi otomatis dari barang yang dipilih.'),
                                TextInput::make('barang_varian_id')
                                    ->hidden()
                                    ->dehydrated(),
                                TextInput::make('no_po_pabrik')
                                    ->label('NO.PO Pabrik')
                                    ->maxLength(255),
                                TextInput::make('kode_gb')
                                    ->label('Kode Unik (GB)')
                                    ->maxLength(255)
                                    ->placeholder('Kosong = auto GB-XXXXX')
                                    ->helperText('Satu kode GB = satu pcs. Kosong = sistem generate otomatis.'),
                                TextInput::make('lot_number')
                                    ->label('Lot Number')
                                    ->maxLength(255),
                            ]),
                    ]),
            ])->columnSpan(['default' => 1, 'lg' => 2]),
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'lg' => 3])->schema(static::fields());
    }

    /**
     * Gudang buffer yang TERKUNCI untuk user ini, kalau ia staf gudang.
     *
     * Staf gudang buffer tidak boleh memilih gudang asal: kalau boleh, ia bisa
     * mengeluarkan barang dari gudang buffer orang lain — stok gudang lain
     * berkurang tanpa sepengetahuan penanggung jawabnya. Admin & supervisor
     * bebas memilih (mereka yang menangani kasus antar-gudang).
     *
     * Staff cabang (gudang siap edar) tidak pernah sampai ke sini: mereka tidak
     * punya izin membuka form pengambilan sama sekali — barang keluar dari
     * buffer dicatat oleh staf buffer yang memang menyerahkannya.
     *
     * Tujuan pengiriman justru TIDAK dikunci untuk staf buffer: mengirim barang
     * ke cabang mana pun adalah pekerjaannya.
     */
    public static function gudangAsalTerkunci(): ?int
    {
        $user = Auth::user();

        if (! $user instanceof User || $user->bolehLihatSemua()) {
            return null;
        }

        if ($user->role !== Role::Gudang) {
            return null;
        }

        $gudang = $user->gudang;

        // Gudang CABANG (siap_edar) bukan sumber buffer.
        //
        // Tanpa cek tipe ini, staf gudang cabang "mengunci" field `Dari Gudang
        // Buffer` ke gudang cabangnya sendiri — gudang yang bahkan tidak ada di
        // daftar `options()` (daftar itu difilter `tipe = Buffer`). Karena
        // field-nya `disabled()` + `dehydrated()` dan `gudangAsalSah()` memaksa
        // nilai terkunci di sisi server, dokumennya akan tercatat sebagai
        // pengambilan DARI gudang siap edar. Hanya tipe Buffer yang boleh dikunci.
        if ($gudang === null || $gudang->tipe !== GudangTipe::Buffer) {
            return null;
        }

        return (int) $gudang->id;
    }

    /**
     * Gudang asal yang SAH, apa pun yang dikirim form.
     *
     * `->disabled()` pada field gudang asal hanya menutup jalur UI — state-nya
     * tetap ikut terkirim (`dehydrated()`), dan itu memang yang diinginkan
     * supaya field terkunci tidak dianggap kosong. Tetapi request bisa dikarang:
     * siapa pun bisa mengirim `data.gudang_buffer_id` milik gudang lain. Karena
     * itu gudang asal staf gudang DIPAKSA di sini, di sisi server, bukan sekadar
     * dikunci di tampilan.
     *
     * Ditaruh di form (bukan di PengambilanBuffer) karena ini aturan tentang
     * siapa yang sedang mengisi form, bukan aturan tentang stok. Service-nya
     * tetap bisa dipanggil importer/konsol tanpa peran user.
     *
     * Yang dikembalikan DIJAMIN gudang bertipe Buffer Stock yang aktif. Dulu
     * fungsi ini mengembalikan `$diminta` apa adanya, jadi gudang siap edar pun
     * lolos jadi "gudang asal buffer" — stok akan tercatat keluar dari cabang.
     * Sekarang nilai yang tidak sah ditolak sebagai error validasi form.
     */
    public static function gudangAsalSah(?int $diminta): ?int
    {
        $asal = static::gudangAsalTerkunci() ?? $diminta;

        if ($asal === null) {
            return null;
        }

        $sah = Gudang::query()
            ->whereKey($asal)
            ->where('tipe', GudangTipe::Buffer)
            ->where('aktif', true)
            ->exists();

        if (! $sah) {
            throw ValidationException::withMessages([
                'data.gudang_buffer_id' => 'Gudang asal harus gudang Buffer Stock yang aktif.',
            ]);
        }

        return (int) $asal;
    }

    /**
     * Centang "Masuk Laporan" hanya milik Supervisor/Super Admin.
     *
     * Staf gudang cukup mencatat barangnya; keputusan dokumen ini masuk
     * laporan mana adalah urusan supervisor. Untuk staf lain nilainya
     * dipaksa true di server (CreateBufferRequest), jadi form yang
     * menyembunyikan togglennya bukan satu-satunya pengaman.
     */
    public static function bolehEditLaporan(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && ($user->bolehLihatSemua() || $user->role === Role::Supervisor);
    }

    /**
     * Gudang siap_edar yang TERKUNCI untuk user ini, kalau ia staf gudang.
     *
     * Staf gudang siap_edar tidak boleh memilih tujuan lain: kalau boleh, ia
     * bisa mengirim dokumen ke gudang tujuan lain tanpa sepengetahuan
     * penanggung jawabnya. Admin & supervisor bebas memilih (mereka yang
     * menangani kasus antar-gudang).
     *
     * Tujuan dikunci hanya untuk staf gudang siap_edar; staf gudang buffer
     * tidak terpengaruh: mereka bebas memilih tujuan (perannya mengeluarkan
     * barang dari buffer).
     */
    public static function gudangTujuanTerkunci(): ?int
    {
        $user = Auth::user();

        if (! $user instanceof User || $user->bolehLihatSemua()) {
            return null;
        }

        if ($user->role !== Role::Gudang) {
            return null;
        }

        $gudang = $user->gudang;

        if ($gudang === null || $gudang->tipe !== GudangTipe::SiapEdar) {
            return null;
        }

        return (int) $gudang->id;
    }

    /**
     * True when repeater row has started (prevents required errors on blank rows).
     */
    public static function barisBerjejak(Get $get): bool
    {
        return filled($get('barang_id'))
            || filled($get('rt_lt_univ'))
            || filled($get('size'));
    }

    /**
     * Dropdown RT/LT/Univ & Size, dibatasi barang terpilih — aturan sama dengan
     * BarangMasukAction::pilihan(): jenis urut RT → LT → Univ, size urut master.
     *
     * @return array<string, string>
     */
    public static function pilihan(mixed $barangId, ?string $tipe): array
    {
        if (blank($barangId)) {
            return [];
        }

        $rows = BarangVarian::query()
            ->where('barang_id', $barangId)
            ->where('aktif', true)
            ->orderBy('id')
            ->get();

        if ($tipe === null) {
            $urut = ['RT' => 0, 'LT' => 1, 'Univ' => 2];

            return $rows->pluck('tipe_excel')->filter()->unique()
                ->sortBy(fn (string $t): int => $urut[$t] ?? 99)
                ->mapWithKeys(fn (string $t): array => [$t => $t])
                ->all();
        }

        return $rows->where('tipe_excel', $tipe)
            ->pluck('size')
            ->filter()
            ->unique()
            ->mapWithKeys(fn (string $s): array => [$s => $s])
            ->all();
    }

    /**
     * barang + RT/LT/Univ + size → id varian, atau null bila kombinasinya tidak
     * ada di master. Dipakai form DAN penyimpan (CreateBufferRequest,
     * BarangKeluarAction) supaya field tersembunyi tidak bisa dikarang.
     */
    public static function resolveVarianId(array $item): ?int
    {
        $barangId = $item['barang_id'] ?? null;
        $tipe = $item['rt_lt_univ'] ?? null;
        $size = $item['size'] ?? null;

        if (blank($barangId) || blank($tipe) || blank($size)) {
            return null;
        }

        return BarangVarian::query()
            ->where('barang_id', $barangId)
            ->where('tipe_excel', $tipe)
            ->where('size', $size)
            ->where('aktif', true)
            ->value('id');
    }

    /**
     * Varian SAH untuk satu baris: id yang dikirim form dipakai HANYA kalau
     * benar-benar ada, aktif, dan cocok barangnya; kalau tidak, diturunkan dari
     * barang + jenis + size. null = baris belum lengkap.
     */
    public static function varianSah(array $item): ?int
    {
        $barangId = $item['barang_id'] ?? null;
        $varianId = $item['barang_varian_id'] ?? null;

        if (filled($varianId)) {
            $sah = BarangVarian::query()
                ->whereKey($varianId)
                ->where('aktif', true)
                ->when(filled($barangId), fn ($q) => $q->where('barang_id', $barangId))
                ->value('id');

            if ($sah !== null) {
                return (int) $sah;
            }
        }

        return static::resolveVarianId($item);
    }

    /**
     * Gudang buffer yang sedang dipilih di dokumen.
     *
     * Dibaca dengan dua cara karena posisi field-nya relatif terhadap baris
     * repeater: `../../` naik dari field → baris → repeater → induk form. Kalau
     * struktur internal repeater berubah, pembacaan dari komponen Livewire
     * (`data.`) jadi jaring pengamannya — tanpa itu, angka stok bisa diam-diam
     * terbaca dari gudang yang salah, dan itu lebih buruk daripada error.
     */
    private static function gudangBufferTerpilih(Get $get, Livewire $livewire): int
    {
        $dariBaris = $get('../../gudang_buffer_id');

        if (filled($dariBaris)) {
            return (int) $dariBaris;
        }

        return (int) (data_get($livewire, 'data.gudang_buffer_id') ?? 0);
    }

    /**
     * Stok buffer yang tersedia untuk varian di baris ini.
     */
    private static function stokTersedia(Get $get, Livewire $livewire): int
    {
        $varianId = static::varianBaris($get);

        if (blank($varianId)) {
            return 0;
        }

        return BufferStock::qtyUntuk(static::gudangBufferTerpilih($get, $livewire), $varianId);
    }

    /**
     * Varian yang sedang dipilih di baris ini.
     */
    private static function varianBaris(Get $get): ?int
    {
        $varianId = static::resolveVarianId([
            'barang_id' => $get('barang_id'),
            'rt_lt_univ' => $get('rt_lt_univ'),
            'size' => $get('size'),
        ]) ?? $get('barang_varian_id');

        return blank($varianId) ? null : (int) $varianId;
    }

    /**
     * Berapa pcs yang SUDAH "dipesan" baris LAIN dengan varian sama.
     *
     * Satu baris = satu pcs, jadi tiap baris lain yang variannya sama memakan
     * satu nomor dari stok yang sama. Tanpa angka ini, tiga baris untuk varian
     * yang stoknya 2 pcs semuanya menampilkan "tersedia 2 pcs" — operator baru
     * tahu kurang saat menyimpan, padahal sudah kelihatan sejak di form.
     *
     * @param  array<int|string, array<string, mixed>|null>  $items
     */
    public static function dipakaiBarisLain(array $items, ?int $varianId): int
    {
        if ($varianId === null) {
            return 0;
        }

        $jumlah = 0;

        foreach ($items as $baris) {
            if (! is_array($baris)) {
                continue;
            }

            if (static::resolveVarianId($baris) !== $varianId) {
                continue;
            }

            $jumlah++;
        }

        // Baris yang sedang ditampilkan ikut terhitung — kurangi dirinya sendiri.
        return max(0, $jumlah - 1);
    }

    /**
     * Angka stok yang ditampilkan: stok nyata dikurangi baris lain di form ini.
     *
     * Ini angka SEMACAM preview saja — `PengambilanBuffer` tetap memeriksa stok
     * di dalam transaksi. Yang dikurangi hanya yang terlihat, bukan DB.
     */
    private static function stokTampil(Get $get, Livewire $livewire): int
    {
        $varianId = static::varianBaris($get);

        if ($varianId === null) {
            return 0;
        }

        $stok = BufferStock::qtyUntuk(static::gudangBufferTerpilih($get, $livewire), $varianId);
        $dipakai = static::dipakaiBarisLain((array) $get('../../items'), $varianId);

        return max(0, $stok - $dipakai);
    }

    /**
     * Keterangan di bawah pilihan size — angka yang bergerak sendiri.
     */
    private static function keteranganStok(Get $get, Livewire $livewire): string
    {
        if (blank($get('size'))) {
            return '';
        }

        $varianId = static::varianBaris($get);

        if ($varianId === null) {
            return '';
        }

        $stok = BufferStock::qtyUntuk(static::gudangBufferTerpilih($get, $livewire), $varianId);
        $dipakai = static::dipakaiBarisLain((array) $get('../../items'), $varianId);
        $sisa = max(0, $stok - $dipakai);

        if ($sisa <= 0) {
            return $stok > 0
                ? "Stok buffer tersedia: 0 pcs — {$dipakai} pcs sudah dipakai baris lain di form ini."
                : 'Stok buffer varian ini kosong — pengambilan akan ditolak.';
        }

        return $dipakai > 0
            ? "Stok buffer tersedia: {$sisa} pcs (dari {$stok} pcs, {$dipakai} pcs dipakai baris lain di form ini)"
            : "Stok buffer tersedia: {$stok} pcs";
    }
}
