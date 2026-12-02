<?php

namespace App\Filament\Resources\BufferRequests;

use App\Enums\GudangTipe;
use App\Enums\Role;
use App\Filament\Resources\BufferRequests\Pages\CreateBufferRequest;
use App\Filament\Resources\BufferRequests\Pages\ListBufferRequests;
use App\Filament\Resources\BufferRequests\Schemas\BufferRequestForm;
use App\Filament\Resources\BufferRequests\Tables\BufferRequestsTable;
use App\Filament\Resources\BufferStocks\BufferStockResource;
use App\Models\BufferRequest;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Form Pengambilan Buffer Stock (Plan §2).
 *
 * Halaman ini SENGAJA hanya punya "daftar" dan "tambah" — tidak ada ubah.
 *
 * Alasannya ada di sifat datanya: menyimpan pengambilan buffer bukan sekadar
 * menulis satu baris, ia memotong stok buffer dan melahirkan unit fisik baru
 * berkode GB di gudang siap edar. Kalau dokumennya bisa diubah belakangan,
 * perubahan itu harus membatalkan dulu semua efek sebelumnya lalu menghitung
 * ulang — dan setiap kesalahan di jalur itu menghasilkan stok yang tidak lagi
 * cocok dengan barang di rak.
 *
 * Jadi koreksinya satu arah: batalkan dokumennya (stok kembali, unit dibatalkan)
 * lalu buat dokumen baru. Sama seperti kebiasaan di gudang: kalau salah tulis di
 * surat jalan, surat lamanya dicabut dan dibuat surat pengganti — bukan dicoret
 * dan ditimpa.
 *
 * Verifikasinya ada di UJUNG PENERIMA: staf gudang buffer menyimpan pengambilan
 * dan stoknya langsung bergerak, lalu staf gudang TUJUAN mencocokkan barang yang
 * datang dengan form. Cocok → unit boleh dijual; tidak cocok → dokumen Selisih
 * dan admin/supervisor yang memutuskan. Karena itu daftar ini juga di-scope per
 * gudang: staf gudang buffer melihat dokumen gudangnya, staf gudang siap edar
 * melihat dokumen yang ditujukan ke gudangnya, admin/supervisor melihat semua.
 */
class BufferRequestResource extends Resource
{
    protected static ?string $model = BufferRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Gudang & Stok';

    protected static ?string $navigationLabel = 'Pengambilan Stok Buffer';

    protected static ?string $modelLabel = 'Pengambilan Buffer';

    protected static ?string $pluralModelLabel = 'Pengambilan Buffer';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'pengambilan-buffer';

    /**
     * TIDAK muncul di sidebar lagi.
     *
     * Form pengambilan sekarang jadi modal "Barang Keluar" di halaman Gudang
     * Buffer Stock, sesuai sheet Excel terbaru (satu menu gudang buffer). Route
     * & resource-nya tetap hidup supaya dokumen lama bisa dibuka lewat tautan
     * notifikasi dan URL langsung; yang dihapus hanya jalan masuknya dari menu.
     */
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Schema $schema): Schema
    {
        return BufferRequestForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BufferRequestsTable::configure($table);
    }

    /**
     * `withSum('items', 'qty')` supaya kolom Pcs di daftar tidak menembak satu
     * query per dokumen, dan `with([...])` supaya kolom gudang/pencatat/pemeriksa
     * juga tidak. Kolom Status menampilkan nama pemeriksa di deskripsinya —
     * tanpa eager load, itu jadi satu query tambahan per baris.
     *
     * Daftar ini di-scope per gudang, sama seperti Unit::untukPengguna():
     * - admin/supervisor → semua
     * - staf gudang buffer → dokumen yang KELUAR dari gudangnya
     * - staf gudang siap edar → dokumen yang MASUK ke gudangnya (antrean kerjanya)
     * - gudang_id kosong / role lain → tidak ada apa-apa (whereRaw('1 = 0')),
     *   bukan "semua" — akun tanpa gudang yang diam-diam bisa melihat seluruh
     *   pergerakan stok adalah kebocoran, bukan kenyamanan.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['gudangBuffer', 'gudangSiapEdar', 'pencatat', 'pemeriksa'])
            ->withSum('items', 'qty');

        $user = auth()->user();

        if (! $user instanceof User || $user->bolehLihatSemua()) {
            return $query;
        }

        if ($user->role !== Role::Gudang || $user->gudang_id === null) {
            return $query->whereRaw('1 = 0');
        }

        return match ($user->gudang?->tipe) {
            GudangTipe::Buffer => $query->where('gudang_buffer_id', $user->gudang_id),
            GudangTipe::SiapEdar => $query->where('gudang_siap_edar_id', $user->gudang_id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBufferRequests::route('/'),
            'create' => CreateBufferRequest::route('/create'),
        ];
    }

    public static function canViewAny(): bool
    {
        return BufferStockResource::bolehKerjaBuffer();
    }

    /**
     * Yang boleh MEMBUAT dokumen pengambilan = yang punya stok untuk dipindahkan.
     * Admin & supervisor bebas; staf gudang (buffer maupun siap edar) boleh
     * membuat dokumen untuk gudangnya sendiri — staf siap edar tujuan terkunci
     * ke gudangnya, staf buffer asal terkunci ke gudangnya.
     */
    public static function canCreate(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        if ($user->bolehLihatSemua()
            || in_array($user->role, [Role::Admin, Role::Supervisor], true)
        ) {
            return true;
        }

        return $user->role === Role::Gudang && $user->gudang_id !== null;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /**
     * Dipakai tombol Cetak & Batalkan di tabel.
     */
    public static function bolehKelola(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->bolehLihatSemua();
    }

    /**
     * Yang boleh MENGECEK barang datang: staf gudang yang menerimanya.
     *
     * Syaratnya `gudang_id` user sama dengan gudang TUJUAN dokumen itu — bukan
     * sekadar role `gudang`. Staf gudang buffer tidak ikut: dia yang mengirim, dan
     * verifikasi yang dikerjakan pengirim tidak memverifikasi apa pun.
     *
     * Admin/supervisor ikut, karena merekalah yang memutuskan saat selisih dan
     * kadang memang harus bisa menutup dokumen sendiri.
     */
    public static function bolehVerifikasi(BufferRequest $record): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        if ($user->bolehLihatSemua()) {
            return true;
        }

        return $user->role === Role::Gudang
            && $user->gudang_id !== null
            && (int) $user->gudang_id === (int) $record->gudang_siap_edar_id;
    }
}
