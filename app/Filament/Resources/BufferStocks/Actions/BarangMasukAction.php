<?php

namespace App\Filament\Resources\BufferStocks\Actions;

use App\Enums\GudangTipe;
use App\Filament\Resources\BufferStocks\BufferStockResource;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Support\KodePengambilanBuffer;
use App\Support\PengambilanBuffer;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Barang Masuk — mengikuti sheet "Barang Masuk" di Excel.
 *
 * Urutan isiannya sama dengan sheet: nomor penginputan (otomatis), tanggal
 * masuk, petugas (otomatis: user yang login), gudang, no. PO pabrik, lalu
 * baris-barisan barang (nama barang, RT/LT/Univ, size, brand, jumlah pcs) dan
 * catatan di bawah.
 *
 * Yang TIDAK ada di form, karena juga tidak ada di sheet: kurs dan harga
 * per pcs. Nilai belanja dihitung dari harga_pokok master varian — satu angka
 * per varian yang diatur di Data Referensi, sehingga tidak bisa berbeda antara
 * form dan laporan.
 *
 * Nomor penginputan (M…, mis. M02.01.26) dipakai SATU untuk seluruh form:
 * urutannya bertambah terus dan kembali ke 01 hanya saat tahun berganti.
 */
final class BarangMasukAction
{
    public static function make(): Action
    {
        return Action::make('barangMasuk')
            ->label('Barang Masuk')
            ->icon(Heroicon::OutlinedTruck)
            ->color('primary')
            ->modalHeading('Barang Masuk ke Gudang Buffer')
            ->modalDescription('Catat stok baru dari pabrik. Satu form = satu nomor penginputan, bisa berisi beberapa barang.')
            ->modalSubmitActionLabel('Simpan Stok')
            ->modalWidth('5xl')
            ->schema([
                Section::make('Info Penginputan')
                    ->schema([
                        TextInput::make('no_dokumen')
                            ->label('Nomor Penginputan Barang')
                            ->placeholder('Otomatis — '.KodePengambilanBuffer::format(2, (int) now()->format('n'), (int) now()->format('Y'), KodePengambilanBuffer::AWALAN_MASUK))
                            ->disabled()
                            ->dehydrated(false)
                            ->helperText('Terisi otomatis saat disimpan. Satu nomor untuk seluruh form.'),
                        DatePicker::make('tanggal')
                            ->label('Tanggal Masuk')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(now())
                            ->required(),
                        TextInput::make('petugas')
                            ->label('Petugas')
                            ->disabled()
                            ->dehydrated(false)
                            ->default(fn (): string => auth()->user()?->name ?? '—')
                            ->helperText('Terisi otomatis dari akun yang sedang masuk.'),
                        Select::make('gudang_id')
                            ->label('Gudang')
                            ->options(fn (): array => Gudang::query()
                                ->where('tipe', GudangTipe::Buffer)
                                ->where('aktif', true)
                                ->orderBy('nama')
                                ->pluck('nama', 'id')
                                ->all())
                            ->default(fn (): ?int => Gudang::query()
                                ->where('tipe', GudangTipe::Buffer)
                                ->where('aktif', true)
                                ->orderBy('nama')
                                ->value('id'))
                            ->required()
                            ->searchable(),
                        TextInput::make('no_po_pabrik')
                            ->label('No. PO Pabrik')
                            ->maxLength(255),
                    ])
                    ->columns(2),
                Section::make('Barang yang Masuk')
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->addActionLabel('Tambah Barang')
                            ->defaultItems(1)
                            ->reorderable(false)
                            ->cloneable()
                            ->columns(2)
                            ->schema([
                                // Dua langkah: pilih BARANG dulu (kode — nama,
                                // tanpa ukuran), lalu RT/LT/Univ dan Size masing-
                                // masing dropdown yang daftarnya mengikuti barang
                                // terpilih. Keduanya menentukan satu varian stok.
                                Select::make('barang_id')
                                    ->label('Nama Barang')
                                    ->options(fn (): array => Barang::query()
                                        ->where('aktif', true)
                                        ->orderBy('nama')
                                        ->pluck('keterangan', 'id')
                                        ->map(fn (?string $ket, int $id): string => trim((string) $ket) ?: "Barang #{$id}")
                                        ->all())
                                    ->required()
                                    ->searchable()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, Get $get): void {
                                        $set('rt_lt_univ', null);
                                        $set('size', null);
                                        $set('brand', Barang::query()->whereKey($get('barang_id'))->value('brand'));
                                    }),
                                Select::make('rt_lt_univ')
                                    ->label('RT / LT / Univ')
                                    ->options(fn (Get $get): array => self::pilihan($get('barang_id'), null))
                                    ->disabled(fn (Get $get): bool => blank($get('barang_id')))
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set): void {
                                        // Jenis ganti → size lama tidak lagi sah.
                                        $set('size', null);
                                    }),
                                Select::make('size')
                                    ->label('Size')
                                    ->options(fn (Get $get): array => self::pilihan($get('barang_id'), (string) $get('rt_lt_univ')))
                                    ->disabled(fn (Get $get): bool => blank($get('rt_lt_univ')))
                                    ->required(),
                                TextInput::make('brand')
                                    ->label('Brand')
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->helperText('Terisi otomatis dari barang yang dipilih.'),
                                TextInput::make('qty')
                                    ->label('Jumlah Pcs yang Masuk')
                                    ->numeric()
                                    ->required()
                                    ->minValue(1),
                            ]),
                        Html::make(function (Get $get): string {
                            $items = $get('items') ?? [];
                            $rp = 0.0;
                            $pcs = 0;

                            foreach ($items as $item) {
                                $varian = self::varianTerpilih($item);

                                if ($varian === null) {
                                    continue;
                                }

                                $qty = (int) ($item['qty'] ?? 0);
                                $rp += (float) $varian->harga_pokok * $qty;
                                $pcs += $qty;
                            }

                            return sprintf(
                                'Total: %s pcs · Nilai belanja Rp %s (dari harga pokok master)',
                                number_format($pcs),
                                number_format($rp, 0, ',', '.'),
                            );
                        }),
                    ])
                    ->live(),
                Textarea::make('catatan')
                    ->label('Catatan')
                    ->rows(2)
                    ->columnSpanFull(),
            ])
            ->visible(fn (): bool => BufferStockResource::bolehUbahStok())
            ->action(function (array $data): void {
                // Setiap baris di-resolve dari barang + RT/LT/Univ + Size.
                $items = [];

                foreach ($data['items'] ?? [] as $i => $item) {
                    $qty = (int) ($item['qty'] ?? 0);

                    if (blank($item['barang_id'] ?? null) && $qty < 1) {
                        continue;
                    }

                    $varian = self::varianTerpilih($item);

                    if ($varian === null) {
                        throw ValidationException::withMessages([
                            "items.{$i}.size" => 'Kombinasi barang + RT/LT/Univ + Size tidak ada di master varian.',
                        ]);
                    }

                    if ($qty < 1) {
                        throw ValidationException::withMessages([
                            "items.{$i}.qty" => 'Jumlah pcs minimal 1.',
                        ]);
                    }

                    $items[] = ['varian' => $varian, 'qty' => $qty];
                }

                if ($items === []) {
                    throw ValidationException::withMessages([
                        'items' => 'Minimal satu barang harus diisi (pilih barang, jenis, size, dan jumlah pcs).',
                    ]);
                }

                [$nomor, $totalRp, $totalPcs, $totalItems] = DB::transaction(function () use ($data, $items): array {
                    // Satu nomor M untuk seluruh form — dipesan di dalam
                    // transaksi ini supaya rollback ikut mengembalikannya.
                    $nomor = KodePengambilanBuffer::untukTanggal(
                        $data['tanggal'],
                        KodePengambilanBuffer::AWALAN_MASUK,
                    );

                    $totalRp = 0.0;
                    $totalPcs = 0;
                    $jumlahItem = 0;

                    foreach ($items as $item) {
                        $varian = $item['varian'];
                        $qty = $item['qty'];

                        PengambilanBuffer::tambahStok(
                            (int) $data['gudang_id'],
                            (int) $varian->id,
                            $qty,
                            [
                                'tanggal' => $data['tanggal'],
                                'no_po_pabrik' => $data['no_po_pabrik'] ?? null,
                                'no_dokumen' => $nomor,
                                'catatan' => filled($data['catatan'] ?? null)
                                    ? $data['catatan']
                                    : 'Barang masuk dari pabrik ('.$nomor.')',
                            ],
                        );

                        $totalRp += (float) $varian->harga_pokok * $qty;
                        $totalPcs += $qty;
                        $jumlahItem++;
                    }

                    return [$nomor, $totalRp, $totalPcs, $jumlahItem];
                });

                Notification::make()
                    ->title('Barang masuk tersimpan — '.$nomor)
                    ->body(sprintf(
                        '%s item, %s pcs. Nilai belanja Rp %s.',
                        number_format($totalItems),
                        number_format($totalPcs),
                        number_format($totalRp, 0, ',', '.'),
                    ))
                    ->success()
                    ->send();
            });
    }

    /**
     * Satu baris item form → satu varian: cari dari barang + jenis + size.
     */
    public static function varianTerpilih(array $item): ?BarangVarian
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
            ->first();
    }

    /**
     * Pilihan dropdown RT/LT/Univ dan Size, dibatasi barang terpilih.
     * Urut jenis RT → LT → Univ; size mengikuti urutan master.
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
}
