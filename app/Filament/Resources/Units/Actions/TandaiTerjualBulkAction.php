<?php

namespace App\Filament\Resources\Units\Actions;

use App\Enums\Role;
use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\TipeMutasi;
use App\Enums\ViaPenjualan;
use App\Models\Customer;
use App\Models\Marketing;
use App\Models\Unit;
use App\Models\User;
use App\Support\Pemberitahuan;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Bulk "Tandai Terjual" — form modal mengikuti sheet "Input Barang Terjual".
 *
 * Centang N unit → muncul N blok form di dalam repeater. Tiap blok:
 * - Kode Unik diketik / dicopy-paste; Nama Barang, RT/LT/Univ, Size, Lot
 *   Number terisi OTOMATIS dari unit yang dicentang (readonly, persis sheet).
 * - Regular/RS/Donasi = pilihan; blok tambahan muncul DI BAWAHNYA sesuai
 *   pilihan (Regular: hanya marketing; RS: Nama PT/RS + No. Invoice + Nilai
 *   PPN 11% RS; Donasi: Donasi ke Dokter) — urutan sesuai sheet kiri.
 * - Nama Marketing dipilih SATU kali untuk semua GB yang dicentang (bukan
 *   per blok); Tim ikut marketing dan tampil sebagai teks di bawah picker.
 * - Tim/Leader dihitung model: 10% pricelist hanya bila marketing Tim
 *   Barat, selain itu 0 (sheet NB-5) — tidak ada toggle lagi.
 */
final class TandaiTerjualBulkAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('tandaiTerjualBulk')
            ->label('Tandai Terjual')
            ->icon(Heroicon::OutlinedShoppingCart)
            ->color('warning')
            ->deselectRecordsAfterCompletion()
            ->modalHeading('Input Barang Terjual')
            ->modalDescription('Satu blok form per unit yang dicentang — mengikuti sheet Input Barang Terjual. Unit yang bukan Ready dilewati.')
            ->modalSubmitActionLabel('Tandai Terjual')
            ->modalWidth('7xl')
            ->visible(function (): bool {
                $user = Auth::user();

                return $user instanceof User
                    && ($user->bolehLihatSemua() || $user->role === Role::Gudang);
            })
            ->fillForm(fn (Collection $records): array => [
                'baris' => $records
                    ->filter(fn (Unit $unit): bool => $unit->status === StatusUnit::Ready)
                    ->map(fn (Unit $unit): array => static::barisAwal($unit))
                    ->values()
                    ->all(),
            ])
            ->schema([
                // Nama Marketing SATU kali untuk semua GB tercentang — bukan
                // per blok. Tim otomatis mengikuti (teks di bawah picker).
                Select::make('marketing_id')
                    ->label('Nama Marketing')
                    ->options(fn (): array => Marketing::query()
                        ->where('aktif', true)
                        ->orderBy('nama')
                        ->pluck('nama', 'id')
                        ->all())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Set $set, $state): void {
                        $set('tim', Marketing::query()->find($state)?->tim?->value);
                    })
                    ->helperText(fn (Get $get): string => filled($get('tim'))
                        ? 'Tim: '.$get('tim')
                        : 'Tim: otomatis dari nama marketing')
                    ->required(),

                Hidden::make('tim')->dehydrated(),

                Repeater::make('baris')
                    ->hiddenLabel()
                    ->reorderable(false)
                    ->addable(false)
                    ->deletable(false)
                    ->itemLabel(fn (array $state): string => ($state['label'] ?? 'unit').' — '.($state['via_label'] ?? 'Regular'))
                    ->schema(static::blokPerUnit()),
            ])
            ->action(function (Collection $records, array $data): void {
                $user = Auth::user();
                $baris = collect($data['baris'] ?? []);
                $marketingId = $data['marketing_id'] ?? null;
                $marketing = Marketing::query()
                    ->whereKey($marketingId)
                    ->where('aktif', true)
                    ->first();
                $berhasil = 0;
                $dilewati = 0;

                if ($marketing === null) {
                    Notification::make()->title('Pilih nama marketing yang aktif')->danger()->send();

                    return;
                }

                DB::transaction(function () use ($records, $baris, $user, $marketing, &$berhasil, &$dilewati): void {
                    // Tidak ada dokumen TRJ di sini: nomor TRJ baru dibuat
                    // admin SETELAH blok penjualan tiap GB dilengkapi (satu
                    // TRJ per sales), sesuai alur yang diminta.
                    foreach ($records as $unit) {
                        if (! $unit instanceof Unit
                            || $unit->status !== StatusUnit::Ready
                            || ! static::bolehTandai($unit, $user)
                        ) {
                            $dilewati++;

                            continue;
                        }

                        // Blok form unit ini: dicocokkan lewat hidden unit_id,
                        // bukan urutan, supaya tidak mungkin tertukar.
                        $isi = $baris->firstWhere('unit_id', (string) $unit->getKey());

                        if ($isi === null) {
                            $dilewati++;

                            continue;
                        }

                        $unit->fill([
                            'tgl_terjual' => $isi['tgl_terjual'] ?? now()->toDateString(),
                            'via' => $isi['via'],
                            'marketing_id' => $marketing->id,
                            'tim' => $marketing->tim?->value,

                            // Blok tambahan per jalur (sesuai sheet).
                            'customer_id' => $isi['customer_id'] ?? null,
                            'no_invoice' => $isi['no_invoice'] ?? null,
                            'nilai_invoice' => $isi['nilai_invoice'] ?? null,
                            'nilai_ppn_11_rs' => $isi['nilai_ppn_11_rs'] ?? null,
                            'ke_dokter_siapa' => $isi['ke_dokter_siapa'] ?? null,
                            'harga_yang_dibayar' => $isi['harga_yang_dibayar'] ?? null,

                            'catatan' => $isi['catatan'] ?? null,
                            'status' => StatusUnit::MenungguAdmin,
                            'status_pembayaran' => StatusPembayaran::BelumTransfer,
                        ]);

                        $unit->save();

                        $unit->mutasi()->create([
                            'tipe' => TipeMutasi::Terjual,
                            'gudang_asal_id' => $unit->gudang_id,
                            'tanggal' => $unit->tgl_terjual,
                            'user_id' => $user?->id,
                            'catatan' => 'Ditandai terjual (massal) oleh '.($unit->via?->getLabel() ?? ''),
                        ]);

                        Pemberitahuan::unitMenungguAdmin($unit);

                        $berhasil++;
                    }

                });

                Notification::make()
                    ->title($berhasil > 0
                        ? $berhasil.' unit ditandai terjual — menunggu proses admin'
                            .($dilewati > 0 ? ", {$dilewati} dilewati" : '')
                        : 'Tidak ada unit Ready yang bisa ditandai terjual')
                    ->status($berhasil > 0 ? 'success' : 'warning')
                    ->send();
            });
    }

    /**
     * Satu blok form = satu unit tercentang, urutan kolom sesuai sheet
     * "Input Barang Terjual" (kiri): Kode Unik, Nama Barang, RT/LT/Univ,
     * Size, Lot Number, Regular/RS/Donasi + blok tambahannya, Nama
     * Marketing, Tim, Tgl Terjual.
     *
     * @return array<int, mixed>
     */
    private static function blokPerUnit(): array
    {
        return [
            // Kode Unik = satu-satunya input baris ini (sheet: "ketik manual /
            // copy-paste"). Detail unit (nama, RT/LT/Univ, size, lot) BUKAN
            // form lagi — tampil sebagai teks keterangan di bawah kode.
            Hidden::make('unit_id')->dehydrated(),
            // Identitas unit lengkap ada di JUDUL baris (kode — kode barang -
            // nama barang - RT/LT/Univ - size , lot): field Kode Unik tidak
            // lagi dirender, sama seperti modal Lengkapi.
            Hidden::make('label')->dehydrated(),
            Hidden::make('via_label')->dehydrated(),

            Select::make('via')
                ->label('Regular / RS / Donasi')
                ->options(ViaPenjualan::class)
                ->default(ViaPenjualan::Regular->value)
                ->native(false)
                ->live()
                ->helperText(fn (Get $get): ?string => self::pilihVia($get) === ViaPenjualan::RS
                    ? 'Jalur RS: kelengkapan (Nama PT/RS, Nomer Invoice, Nilai Invoice) diisi Admin/Finance setelah barang masuk Barang Terjual.'
                    : null)
                ->afterStateUpdated(function (Set $set, Get $get): void {
                    // Ganti jalur = kosongkan blok jalur lain, supaya nilai
                    // basi jalur sebelumnya tidak ikut kesimpan.
                    $set('customer_id', null);
                    $set('no_invoice', null);
                    $set('nilai_invoice', null);
                    $set('nilai_ppn_11_rs', null);
                    $set('ppn_rs_manual', false);
                    $set('ke_dokter_siapa', null);
                    $set('harga_yang_dibayar', null);
                })
                ->required(),

            // ---- RS: tidak ada field untuk sales ----
            // Kelengkapan RS (Nama PT/RS, No. Invoice, Nilai Invoice) diisi
            // Admin/Finance lewat "Lengkapi Status Terjual"; fieldnya tidak
            // dirender di form sales supaya tidak ada kolom abu-abu yang
            // disalahartikan sebagai isian. Keterangannya muncul di bawah
            // pilihan Jenis Penjualan.

            // ---- Blok tambahan jalur Donasi ----
            TextInput::make('ke_dokter_siapa')
                ->label('Donasi ke Dokter')
                ->helperText('Nama lengkap dokternya.')
                ->maxLength(255)
                ->visible(fn (Get $get): bool => self::pilihVia($get) === ViaPenjualan::Donasi),

            DatePicker::make('tgl_terjual')
                ->label('Tgl Terjual')
                ->native(false)
                ->displayFormat('d/m/Y')
                ->default(now())
                ->required(),

            TextInput::make('catatan')
                ->label('Catatan')
                ->columnSpanFull(),
        ];
    }

    /**
     * Isi awal satu blok dari unit tercentang: kolom "otomatis" diisi dari
     * unit (readonly di sheet), sisanya default.
     *
     * Nama Barang kini satu baris TEKS gabungan (bukan 4 input terpisah):
     * "MAF0002 - Elife AFO Leaf Spring - RT - S , 2025-05" sebagai keterangan
     * di bawah input Kode Unik.
     *
     * @return array<string, mixed>
     */
    private static function barisAwal(Unit $unit): array
    {
        $kode = trim((string) ($unit->varian?->kode_varian !== null ? $unit->varian->kode_varian.' - ' : '').($unit->barang?->nama ?? ''));

        return [
            'unit_id' => (string) $unit->getKey(),
            // Judul baris: GB — kode barang - nama barang - RT/LT/Univ - size , lot.
            'label' => $unit->kode_gb.' — '.implode(' - ', array_filter([
                $kode,
                $unit->rt_lt_univ,
                $unit->size,
            ], fn ($v): bool => filled($v))).(filled($unit->lot_number) ? ' , '.$unit->lot_number : ''),
            'via' => ViaPenjualan::Regular->value,
            'via_label' => ViaPenjualan::Regular->getLabel(),
            'marketing_id' => null,
            'tim' => null,
            'tgl_terjual' => now()->toDateString(),
        ];
    }

    /** Normalisasi `via` string/enum — sama polanya dengan BlokPenjualan. */
    private static function pilihVia(Get $get): ?ViaPenjualan
    {
        $via = $get('via');

        return $via instanceof ViaPenjualan
            ? $via
            : ViaPenjualan::tryFrom((string) $via);
    }

    /** Sama dengan aksi per baris: super admin lintas gudang, staff gudang miliknya. */
    private static function bolehTandai(Unit $unit, ?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if ($user->bolehLihatSemua()) {
            return true;
        }

        return $user->role === Role::Gudang
            && $user->gudang_id !== null
            && (int) $user->gudang_id === (int) $unit->gudang_id;
    }
}
