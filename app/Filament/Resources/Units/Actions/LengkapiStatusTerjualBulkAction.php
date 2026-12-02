<?php

namespace App\Filament\Resources\Units\Actions;

use App\Enums\ViaPenjualan;
use App\Models\Customer;
use App\Models\Unit;
use App\Support\Ekspedisi;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bulk "Lengkapi Data Penjualan" antrean kerja Admin/Finance.
 *
 * Sales hanya memilih jalur saat "Tandai Terjual". Admin melengkapi blok
 * penjualan per GB di sini (Regular: angka model tinggal diperiksa; RS:
 * Nama PT/RS + No. Invoice + Nilai PPN 11%; Donasi: tujuan + harga bayar),
 * lalu data itu disimpan ke unit.
 *
 * Tidak ada pembuatan dokumen TRJ dan tidak ada perubahan status di sini.
 * PPN 11% per unit dihitung ulang oleh Unit::hitungBlok() saat simpan, jadi
 * price_list tetap dipakai. Unit yang kurang data DILEWATI dan dilaporkan,
 * bukan digagalkan.
 */
final class LengkapiStatusTerjualBulkAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('lengkapiStatusTerjualBulk')
            ->label('Lengkapi Data Penjualan')
            ->icon(Heroicon::OutlinedCalculator)
            ->color('info')
            ->deselectRecordsAfterCompletion()
            ->modalHeading('Lengkapi Data Penjualan')
            ->modalDescription('Isi data penjualan per GB (Nama PT/RS, No. Invoice, Nilai PPN 11% RS Invoice). Unit Regular/Donasi tidak butuh isian.')
            ->modalSubmitActionLabel('Simpan')
            ->modalWidth('7xl')
            ->visible(fn (): bool => (bool) auth()->user()?->bolehVerifikasiPembayaran())
            ->fillForm(fn (Collection $records): array => [
                'baris' => $records
                    ->filter(fn (Unit $u): bool => $u instanceof Unit && $u->blokAdminBisaDiisi())
                    ->map(fn (Unit $u): array => self::barisAwal($u))
                    ->values()
                    ->all(),
            ])
            ->schema([
                Repeater::make('baris')
                    ->hiddenLabel()
                    ->reorderable(false)
                    ->addable(false)
                    ->deletable(false)
                    ->itemLabel(fn (array $state): string => ($state['label'] ?? 'GB').' - '.($state['jenis'] ?? ''))
                    ->schema(static::blokPerUnit()),
            ])
            ->action(function (Collection $records, array $data): void {
                $berhasil = 0;
                $dilewati = 0;
                $baris = collect($data['baris'] ?? []);

                DB::transaction(function () use ($records, $baris, &$berhasil, &$dilewati): void {
                    foreach ($records as $unit) {
                        if (! $unit instanceof Unit || ! $unit->blokAdminBisaDiisi()) {
                            $dilewati++;

                            continue;
                        }

                        // Cocokkan lewat hidden unit_id, bukan urutan.
                        $isi = $baris->firstWhere('unit_id', (string) $unit->getKey()) ?? [];

                        if ($unit->via === ViaPenjualan::RS) {
                            // Trust boundary: wajib punya nomor invoice dan nilai PPN 11%.
                            if (blank($isi['no_invoice'] ?? null) || ($isi['nilai_ppn_11_rs'] ?? null) === null) {
                                $dilewati++;

                                continue;
                            }

                            $unit->fill([
                                'customer_id' => $isi['customer_id'] ?? null,
                                'no_invoice' => $isi['no_invoice'],
                                // Kunci mode manual agar hitungBlokRs() tidak
                                // menghitung ulang 11% dari angka ini.
                                'ppn_rs_manual' => true,
                                'nilai_ppn_11_rs' => $isi['nilai_ppn_11_rs'],
                            ]);
                        }

                        if ($unit->via === ViaPenjualan::Donasi) {
                            // Donasi tanpa rumus: diisi apa adanya oleh admin.
                            $unit->fill([
                                'ke_dokter_siapa' => $isi['ke_dokter_siapa'] ?? null,
                                'harga_yang_dibayar' => $isi['harga_yang_dibayar'] ?? null,
                            ]);
                        }

                        $unit->save(); // hitungBlok() jalan di saving()

                        // Simpan detail cabang ke tabel unit_cabang_details.
                        // Marketing fee dihitung dari angka yang BARU saja
                        // diisi — pakai model sementara, bukan relasi cache
                        // lama (updateOrCreate tidak menyentuh $unit->cabangDetail).
                        $detailData = [
                            'nama_pasien' => $isi['nama_pasien'] ?? null,
                            'nama_user' => $isi['nama_user'] ?? null,
                            'ekspedisi' => $isi['ekspedisi'] ?? null,
                            'ekspedisi_fee' => $isi['ekspedisi_fee'] ?? null,
                            'harga_kejual' => $isi['harga_kejual'] ?? null,
                            'user_fee' => $isi['user_fee'] ?? null,
                        ];
                        $detail = $unit->cabangDetail()->updateOrCreate(
                            ['unit_id' => $unit->getKey()],
                            $detailData
                        );
                        // Hitung marketing fee dengan data detail terbaru.
                        $hitung = clone $unit;
                        $hitung->setRelation('cabangDetail', $detail);
                        $detail->update(['marketing_fee' => $hitung->marketingFeeOtomatis()]);
                        $unit->setRelation('cabangDetail', $detail->fresh());

                        // hitungBlok() ulang dengan detail terbaru.
                        $unit->hitungBlok();
                        $unit->saveQuietly();

                        $unit->refresh();

                        if (! $unit->blokAdminLengkap()) {
                            $dilewati++;

                            continue;
                        }

                        $berhasil++;
                    }
                });

                Notification::make()
                    ->title($berhasil > 0
                        ? $berhasil.' GB data penjualan disimpan'.($dilewati > 0 ? " ({$dilewati} dilewati)" : '')
                        : 'Tidak ada GB yang bisa diproses')
                    ->status($berhasil > 0 ? 'success' : 'warning')
                    ->send();
            });
    }

    /**
     * Satu blok per unit; field isian hanya muncul untuk jalur RS.
     *
     * @return list<\Filament\Forms\Components\Component>
     */
    private static function blokPerUnit(): array
    {
        $via = fn (Get $get): ?ViaPenjualan => ViaPenjualan::tryFrom((string) ($get('via') ?? ''));
        $reg = fn (Get $get): bool => $via($get) === ViaPenjualan::Regular;
        $rs = fn (Get $get): bool => $via($get) === ViaPenjualan::RS;
        $donasi = fn (Get $get): bool => $via($get) === ViaPenjualan::Donasi;

        return [
            Hidden::make('unit_id')->dehydrated(),
            Hidden::make('label')->dehydrated(),
            Hidden::make('jenis')->dehydrated(),
            Hidden::make('via')->dehydrated(),

            // ---- Regular: angka sudah dihitung model, ditampilkan agar admin
            // bisa memeriksa. ----
            TextInput::make('nilai_ppn_11_reg')
                ->label('PPN 11% (Regular)')
                ->prefix('Rp')
                ->readOnly()
                ->dehydrated()
                ->visible($reg)
                ->helperText('Otomatis: Price List x PPN%.'),
            TextInput::make('tim_leader_reg')
                ->label('Tim / Leader (Regular)')
                ->prefix('Rp')
                ->readOnly()
                ->dehydrated()
                ->visible($reg),
            TextInput::make('total_ditransfer_reg')
                ->label('Total Transfer (Regular)')
                ->prefix('Rp')
                ->readOnly()
                ->dehydrated()
                ->visible($reg)
                ->helperText('Setor SMI PPN Tim/Leader (bila Tim Barat).'),

            // ---- Rumah Sakit: satu-satunya jalur yang perlu isian admin. ----
            Select::make('customer_id')
                ->label('Nama PT dan RS')
                ->options(fn (): array => Customer::query()
                    ->where('aktif', true)
                    ->orderBy('nama')
                    ->limit(500)
                    ->get()
                    ->mapWithKeys(fn (Customer $c): array => [$c->id => $c->label()])
                    ->all())
                ->searchable()
                ->visible($rs),

            TextInput::make('no_invoice')
                ->label('Nomer Invoice')
                ->maxLength(255)
                ->visible($rs),

            // Nilai PPN 11% dari invoice, diisi manual.
            TextInput::make('nilai_ppn_11_rs')
                ->label('Nilai PPN 11% RS Invoice')
                ->prefix('Rp')
                ->numeric()
                ->minValue(0)
                ->helperText('Isi manual: angka PPN 11% dari invoice RS.')
                ->visible($rs),

            // ---- Detail cabang (nama pasien/user, ekspedisi, fee, harga jual).
            // Kolom ini hidup di tabel unit_cabang_details (relasi HasOne).
            // Tampil untuk semua jalur supaya admin bisa isi data cabang.
            TextInput::make('nama_pasien')
                ->label('Nama Pasien')
                ->maxLength(255),
            TextInput::make('nama_user')
                ->label('Nama User')
                ->maxLength(255),
            Select::make('ekspedisi')
                ->label('Nama Ekspedisi')
                // Pilihan mengikuti daerah gudang unit baris ini (sheet Master).
                ->options(fn (Get $get): array => Ekspedisi::opsiUntukUnit($get('unit_id')))
                ->searchable()
                ->native(false),
            TextInput::make('ekspedisi_fee')
                ->label('Ekspedisi Fee')
                ->prefix('Rp')
                ->numeric()
                ->minValue(0),
            TextInput::make('harga_kejual')
                ->label('Harga Jual')
                ->prefix('Rp')
                ->numeric()
                ->minValue(0),
            TextInput::make('user_fee')
                ->label('Cabang')
                ->prefix('Rp')
                ->numeric()
                ->minValue(0),
            TextInput::make('marketing_fee')
                ->label('Marketing')
                ->prefix('Rp')
                ->readOnly()
                ->dehydrated()
                ->helperText('Otomatis: Harga Jual - Setor SMI - PPN - Cabang - Ekspedisi Fee.'),

            // ---- Donasi: tanpa rumus, diisi apa adanya. ----
            TextInput::make('ke_dokter_siapa')
                ->label('Donasi ke Dokter / Pihak')
                ->maxLength(255)
                ->visible($donasi),
            TextInput::make('harga_yang_dibayar')
                ->label('Harga yang Dibayar')
                ->prefix('Rp')
                ->numeric()
                ->minValue(0)
                ->visible($donasi),
        ];
    }

    /**
     * State awal baris hanya yang membawa nilai isian.
     *
     * @return array<string, mixed>
     */
    private static function barisAwal(Unit $unit): array
    {
        $rs = $unit->via === ViaPenjualan::RS;

        return [
            'unit_id' => (string) $unit->getKey(),
            // Identitas lengkap judul baris: kode barang RT/LT/Univ size.
            'label' => collect([
                $unit->kode_gb,
                $unit->barang?->nama,
                $unit->rt_lt_univ,
                $unit->size,
            ])->filter(fn (?string $v): bool => filled($v))->implode(' - '),
            'via' => $unit->via?->value,
            'jenis' => $unit->via?->getLabel() ?? '-',
            // Regular: angka sudah dihitung model (hitungBlok saat saving()),
            // tinggal ditampilkan supaya admin bisa memeriksa.
            'nilai_ppn_11_reg' => $unit->nilai_ppn_11_reg,
            'tim_leader_reg' => $unit->tim_leader_reg,
            'total_ditransfer_reg' => $unit->total_ditransfer_reg,
            'customer_id' => $rs ? $unit->customer_id : null,
            'nilai_ppn_11_rs' => $rs ? $unit->nilai_ppn_11_rs : null,
            'no_invoice' => $rs ? $unit->no_invoice : null,
            // Detail cabang diambil dari relasi HasOne (bisa null).
            'nama_pasien' => $unit->cabangDetail?->nama_pasien,
            'nama_user' => $unit->cabangDetail?->nama_user,
            'ekspedisi' => $unit->cabangDetail?->ekspedisi,
            'ekspedisi_fee' => $unit->cabangDetail?->ekspedisi_fee,
            'harga_kejual' => $unit->cabangDetail?->harga_kejual,
            'user_fee' => $unit->cabangDetail?->user_fee,
            'marketing_fee' => $unit->marketingFeeOtomatis(),
            'ke_dokter_siapa' => $unit->via === ViaPenjualan::Donasi ? $unit->ke_dokter_siapa : null,
            'harga_yang_dibayar' => $unit->via === ViaPenjualan::Donasi ? $unit->harga_yang_dibayar : null,
        ];
    }
}
