<?php

namespace App\Filament\Pages;

use App\Models\Gudang;
use App\Models\Marketing;
use App\Support\Laporan\DefinisiLaporan;
use App\Support\Laporan\FilterLaporan;
use App\Support\KursDolar;
use App\Support\Laporan\LaporanService;
use App\Support\Laporan\PenulisXlsx;
use App\Filament\Concerns\AksesTerbatas;
use App\Support\Rupiah;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Halaman Laporan (Plan §4) — 12 laporan dari sheet Excel klien.
 *
 * Kenapa tabelnya HTML biasa, bukan tabel Filament:
 * beberapa laporan punya puluhan kolom (matriks marketing = 49 kolom, admin
 * sales = 32 kolom). Tabel Filament dengan kolom sebanyak itu tidak terbaca.
 * Tabel HTML dengan scroll horizontal justru meniru pengalaman Excel yang
 * sudah dikenal staff, dan kolom header bisa dikelompokkan per bulan.
 *
 * Batas akses: mengikuti aturan yang sudah ada di ledger. Role yang tidak
 * berhak melihat semua gudang (mis. `gudang`) otomatis terkunci ke gudangnya
 * sendiri — laporan tidak boleh jadi celah untuk melihat data gudang lain.
 */
class Laporan extends Page
{
    use AksesTerbatas;

    /**
     * Gudang BOLEH membuka laporan — tetapi tetap terkunci ke gudangnya
     * sendiri (lihat bolehPilihGudang() & kunciGudangSesuaiAkses()). Ini
     * perilaku yang sudah disetujui di paket F4.
     *
     * Marketing TIDAK boleh: laporan memuat data seluruh perusahaan.
     *
     * @return array<int, \App\Enums\Role>
     */
    protected static function roleYangBoleh(): array
    {
        return [\App\Enums\Role::SuperAdmin, \App\Enums\Role::Admin, \App\Enums\Role::Gudang];
    }

    protected string $view = 'filament.pages.laporan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Laporan';

    protected static ?string $navigationLabel = 'Laporan';

    public string $laporan = 'total-aset';

    public ?int $tahun = null;

    public ?int $bulan = null;

    public ?int $gudang_id = null;

    public ?int $marketing_id = null;

    public function mount(): void
    {
        $this->tahun = (int) date('Y');
        $this->kunciGudangSesuaiAkses();
    }

    /**
     * Daftar laporan untuk dropdown, dikelompokkan.
     *
     * @return array<string, array<string, string>>
     */
    public function pilihanLaporan(): array
    {
        $keluar = [];

        foreach (DefinisiLaporan::daftar() as $kunci => $meta) {
            $keluar[$meta['kelompok']][$kunci] = $meta['label'];
        }

        return $keluar;
    }

    /**
     * @return array<int, int>
     */
    public function pilihanTahun(): array
    {
        return app(LaporanService::class)->tahunTersedia();
    }

    /**
     * @return array<int, string>
     */
    public function pilihanBulan(): array
    {
        return LaporanService::NAMA_BULAN;
    }

    /**
     * @return array<int, string>
     */
    public function pilihanGudang(): array
    {
        return Gudang::query()->orderBy('nama')->pluck('nama', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    public function pilihanMarketing(): array
    {
        return Marketing::query()->orderBy('nama')->pluck('nama', 'id')->all();
    }

    /**
     * Apakah user boleh memilih gudang selain miliknya.
     */
    public function bolehPilihGudang(): bool
    {
        $user = Auth::user();

        return $user === null || $user->bolehLihatSemua();
    }

    /**
     * Laporan yang sudah dihitung, siap dirender blade.
     *
     * @return array{judul: string, kelompok: string, kolom: array<int, array<string, mixed>>, baris: \Illuminate\Support\Collection<int, array<string, mixed>>, catatan: ?string}
     */
    public function laporanAktif(): array
    {
        return app(DefinisiLaporan::class)->bangun($this->laporan, $this->filter());
    }

    /**
     * @return array<string, mixed>
     */
    public function ringkasan(): array
    {
        return app(LaporanService::class)->ringkasan($this->filter());
    }

    /**
     * Total kolom untuk footer tabel.
     *
     * @param  array<int, array<string, mixed>>  $kolom
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $baris
     * @return array<string, float>
     */
    public function totalKolom(array $kolom, $baris): array
    {
        $kunci = array_values(array_map(
            fn (array $k): string => $k['kunci'],
            array_filter($kolom, fn (array $k): bool => (bool) ($k['total'] ?? false))
        ));

        return app(LaporanService::class)->total($baris, $kunci);
    }

    /**
     * Format satu sel sesuai tipe kolomnya.
     */
    public function formatNilai(array $kolom, mixed $nilai): string
    {
        if ($nilai === null || $nilai === '') {
            return '-';
        }

        return match ($kolom['tipe']) {
            'rupiah' => Rupiah::angka($nilai),
            'pcs' => Rupiah::angka($nilai),
            'persen' => Rupiah::angka($nilai, 2).' %',
            'usd' => '$ '.Rupiah::angka($nilai, 2),
            default => (string) $nilai,
        };
    }

    /**
     * Kelompokkan kolom jadi header bertingkat (untuk laporan yang punya grup
     * bulan). Kolom tanpa `grup` jadi kolom tunggal.
     *
     * @param  array<int, array<string, mixed>>  $kolom
     * @return array<int, array{label: ?string, span: int, kolom: array<int, array<string, mixed>>}>
     */
    public function kelompokKolom(array $kolom): array
    {
        $keluar = [];
        $i = 0;

        while ($i < count($kolom)) {
            $grup = $kolom[$i]['grup'] ?? null;

            if ($grup === null) {
                $keluar[] = ['label' => null, 'span' => 1, 'kolom' => [$kolom[$i]]];
                $i++;

                continue;
            }

            $anggota = [];
            while ($i < count($kolom) && ($kolom[$i]['grup'] ?? null) === $grup) {
                $anggota[] = $kolom[$i];
                $i++;
            }

            $keluar[] = ['label' => $grup, 'span' => count($anggota), 'kolom' => $anggota];
        }

        return $keluar;
    }

    /**
     * Unduh laporan yang sedang dibuka sebagai XLSX.
     */
    public function unduh(): BinaryFileResponse
    {
        $laporan = $this->laporanAktif();

        $namaBerkas = 'laporan-'.$this->laporan
            .($this->tahun !== null ? '-'.$this->tahun : '')
            .($this->bulan !== null ? '-'.str_pad((string) $this->bulan, 2, '0', STR_PAD_LEFT) : '')
            .'.xlsx';

        $path = Storage::disk('local')->path('laporan/'.$namaBerkas);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        app(PenulisXlsx::class)->tulis($laporan, $path);

        return response()->download($path, $namaBerkas)->deleteFileAfterSend(true);
    }

    private function filter(): FilterLaporan
    {
        return new FilterLaporan(
            tahun: $this->tahun,
            bulan: $this->bulan,
            gudangId: $this->gudang_id,
            marketingId: $this->marketing_id,
        );
    }

    /**
     * Role yang tidak berhak melihat semua gudang dikunci ke gudangnya sendiri.
     */
    private function kunciGudangSesuaiAkses(): void
    {
        if ($this->bolehPilihGudang()) {
            return;
        }

        $this->gudang_id = Auth::user()?->gudang_id;
    }
}
