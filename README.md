# SMI — Sistem Manajemen Stok & Penjualan Alat Kesehatan

Aplikasi admin untuk distributor alat kesehatan: mencatat barang masuk dari pabrik,
mendistribusikannya ke gudang siap edar di tiap daerah, mencatat penjualan sales,
memverifikasi setoran, dan menyajikan laporan penjualan per daerah, per brand, dan
per periode.

Dibangun dengan **Laravel 13** dan **Filament 5**, dengan pengujian Pest untuk alur
stok, penjualan, setoran, dan hak akses.

![Dasbor](docs/screenshots/dashboard.png)

## Daftar Isi

- [Fitur](#fitur)
- [Tangkapan Layar](#tangkapan-layar)
- [Alur Bisnis](#alur-bisnis)
- [Peran & Hak Akses](#peran--hak-akses)
- [Teknologi](#teknologi)
- [Instalasi](#instalasi)
- [Pengujian](#pengujian)
- [Struktur Penting](#struktur-penting)

## Fitur

**Gudang & stok**

- Barang masuk dari pabrik dengan satu nomor penginputan untuk banyak varian sekaligus.
- Buffer stock terpusat: stok hanya boleh berubah lewat dokumen resmi, bukan diedit langsung.
- Pengambilan buffer ke gudang siap edar menerbitkan kode GB unik per pcs.
- Verifikasi penerimaan di gudang tujuan: cocok, selisih, atau dibatalkan, lengkap dengan riwayat mutasi.
- Kartu stok per barang dan rekap stok nasional lintas gudang.

**Penjualan**

- Pencatatan penjualan per sales, per gudang, per rumah sakit/pembeli, dan per perantara.
- Target penjualan bulanan per sales dengan indikator realisasi.
- Pengiriman via ekspedisi, dengan daftar ekspedisi yang bisa dikelola sendiri.

**Setoran**

- Setoran sales diverifikasi admin sebelum diakui.
- Transfer massal: satu setoran menghasilkan satu dokumen ST per sales.
- Status piutang dan nilai yang belum disetor terlihat langsung di dasbor.

**Laporan**

- Total aset per gudang, kartu stok, barang terjual per kode dan size.
- Laporan piutang, penjualan marketing (terjual vs tersetor).
- Sales bulanan nasional per daerah, bulan ke bulan, tahun ke tahun.
- Laporan cabang Bali, target vs realisasi.

**Lainnya**

- Hak akses per menu dan per peran, dapat diatur dari panel.
- Notifikasi real-time (Laravel Reverb + WebSocket).
- Ekspor tabel ke Excel/CSV lewat antrean pekerja.

## Tangkapan Layar

| Dasbor | Stok gudang siap edar nasional |
| --- | --- |
| ![Dasbor](docs/screenshots/dashboard.png) | ![Stok nasional](docs/screenshots/stock-nasional.png) |

| Riwayat setoran | Barang terjual berjalan |
| --- | --- |
| ![Setoran](docs/screenshots/setoran.png) | ![Barang terjual](docs/screenshots/barang-terjual.png) |

| Laporan | Data referensi ekspedisi |
| --- | --- |
| ![Laporan](docs/screenshots/laporan.png) | ![Ekspedisi](docs/screenshots/ekspedisi.png) |

![Halaman masuk](docs/screenshots/login.png)

## Alur Bisnis

```
Pabrik ──barang masuk (M…)──► Gudang Buffer ──pengambilan (BR…)──► Gudang Siap Edar
                                                                        │
                                                              penjualan (sales)
                                                                        │
                                                            setoran (ST…) ──► verifikasi admin
```

1. **Barang masuk.** Staf gudang buffer mencatat penerimaan barang dengan satu nomor
   penginputan (contoh `M02.01.26`). Satu dokumen bisa memuat banyak varian; nilai
   belanja dihitung dari harga pokok master, bukan diketik ulang.
2. **Pengambilan buffer.** Stok buffer dipotong dan unit fisik baru lahir di gudang
   tujuan, satu unit per pcs dengan kode GB sendiri. Semuanya dalam satu transaksi:
   kalau stok kurang atau nomor gagal, tidak ada yang setengah jadi.
3. **Verifikasi penerimaan.** Staf gudang tujuan mencocokkan barang datang dengan
   dokumen. Cocok berarti unit jadi siap jual; tidak cocok berarti dokumen selisih
   dan unit tetap tertahan sampai diputuskan.
4. **Penjualan & setoran.** Sales mencatat penjualan, lalu menyetor ke SMI. Admin
   memverifikasi setoran; setelah itu piutang berkurang dan laporan ikut bergerak.

Aturan yang dipegang: **stok tidak pernah diubah langsung di tabel unit**. Semua
pergerakan lewat dokumen masuk, pengambilan, atau penyesuaian yang tercatat.

## Peran & Hak Akses

| Peran | Wewenang utama |
| --- | --- |
| Super Admin | Seluruh sistem, termasuk pengaturan tarif dan akses menu |
| Admin | Verifikasi setoran, laporan, data referensi |
| Supervisor | Keputusan dokumen selisih, pemantauan penjualan |
| Gudang | Barang masuk, pengambilan buffer, verifikasi penerimaan |
| Logistik | Pengiriman via ekspedisi |
| Marketing | Penjualan dan setoran miliknya sendiri |

Hak akses per menu disimpan di tabel permission dan bisa dicabut per peran tanpa
mengubah kode.

## Teknologi

- PHP 8.4, Laravel 13
- Filament 5 (panel admin), Livewire, Alpine.js, Tailwind CSS
- MySQL/MariaDB
- Laravel Reverb untuk notifikasi real-time
- Spatie Laravel Permission untuk peran dan izin
- Pest untuk pengujian

## Instalasi

```bash
git clone git@github.com:dwikiardi/saptamandiri.id.git
cd saptamandiri.id

composer install
cp .env.example .env
php artisan key:generate

# sesuaikan kredensial database di .env, lalu:
php artisan migrate --seed
php artisan storage:link

php artisan serve
```

Panel admin tersedia di `/app`. Antrean untuk ekspor dan notifikasi:

```bash
php artisan queue:work
php artisan reverb:start
```

## Pengujian

```bash
php artisan test
```

Pengujian mencakup alur buffer stock, penjualan, setoran massal, laporan, dan
pembatasan akses per peran.

## Struktur Penting

```
app/
├── Filament/
│   ├── Pages/            Dasbor, laporan, stok nasional, pengaturan
│   └── Resources/        Barang, unit, gudang, penjualan, setoran, ekspedisi, …
├── Models/               Barang, BarangVarian, Unit, BufferStock, Penjualan, Setoran, …
├── Support/
│   ├── PengambilanBuffer.php   Satu-satunya pintu perubahan stok buffer
│   ├── SetoranSales.php        Aturan setoran dan piutang
│   └── KodeBuffer.php          Penomoran dokumen (M…, BR…, PK…, ST…)
└── Enums/                Peran, status unit, tipe mutasi
database/
├── migrations/
└── seeders/              Termasuk DemoPortfolioSeeder untuk data contoh
tests/Feature/            Pengujian alur bisnis
```

---

Dibangun dan dirawat oleh [Luma Solution](https://github.com/dwikiardi).