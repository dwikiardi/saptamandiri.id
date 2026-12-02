# Alur Pengguna — SMI App

Sumber kebenaran: `app/Enums/StatusUnit.php`. Siklus hidup satu unit aset:

```
Ready di Gudang
   │  (gudang) Tandai Terjual
   ▼
Menunggu Proses Admin
   │  (admin) Lengkapi Data Penjualan
   ▼
Selesai
   ┊  (admin) Tandai Sudah Transfer   ← jalur uang, jalan sendiri
   ▼
Sudah Transfer
```

Nilai `status` di database: `ready` · `terjual` · `menunggu_admin` · `completed`.
`terjual` dan `menunggu_admin` sama-sama dihitung "perlu tindakan admin".

---

## Siapa melihat apa

Scoping di `Unit::scopeUntukPengguna()` — bukan di masing-masing tabel, jadi
semua halaman ikut aturan yang sama.

- **gudang** — hanya unit di `gudang_id` miliknya. Akun gudang tanpa
  `gudang_id` melihat **nol** unit (`whereRaw('1 = 0')`), bukan semua unit.
- **marketing** — hanya unit dengan `marketing_id` miliknya. Tanpa
  `marketing_id`, juga nol.
- **admin**, **supervisor** — semua unit, tanpa batas.

---

## Langkah 1 — Gudang: Tandai Terjual

**Masuk dari:** menu *Aset (Ledger Unit)*.
**Tombol muncul kalau:** `status === Ready`.

Yang diisi gudang:

- Tanggal Terjual — wajib, default hari ini
- Jenis Penjualan — wajib: Regular / RS / Donasi, default Regular
- Marketing — wajib
- Pakai Tim / Leader — menentukan bonus 10% ikut dihitung
- Catatan

**Angka uang tidak muncul di sini.** Itu pembagian tugas dari Excel: kolom
Regular/RS diisi admin, bukan gudang. Gudang hanya mengisi apa yang dia tahu.

Yang terjadi saat simpan:

1. `status` → `menunggu_admin`
2. `status_pembayaran` → `belum_transfer`
3. `tim` diambil dari marketing yang dipilih
4. Baris `mutasi` dibuat: tipe `terjual`, gudang asal, tanggal, pelaku
5. **Lonceng database** ke semua admin + supervisor —
   *"Unit GB-00001 menunggu diproses"*, lengkap dengan tombol
   **Proses sekarang** yang melompat ke halaman *Menunggu Proses Admin*.

Notifikasi masuk database, bukan cuma toast — supaya admin tetap tahu walau
sedang tidak membuka panel.

---

## Langkah 2 — Admin: Lengkapi Data Penjualan

**Masuk dari:** menu *Menunggu Proses Admin* (ada badge jumlah antrean) atau
*Aset (Ledger Unit)*.
**Tombol "Lengkapi Data" muncul kalau:** status `terjual` atau `menunggu_admin`.

Formulir menampilkan blok sesuai **Jenis Penjualan** — blok lain sembunyi
sendiri, admin tidak perlu buka halaman terpisah.

**Jalur Regular**

- PPN 11% — otomatis, Price List × PPN%
- Tim / Leader — otomatis, Price List × 10%
- Total Transfer — otomatis, Setor SMI + PPN + (Tim/Leader bila dipakai)

**Jalur Rumah Sakit**

- Nama PT / RS — dari master Customer yang aktif
- No. Invoice
- Nilai Invoice
- Isi PPN manual — kalau mati, PPN dihitung otomatis 11% dari Nilai Invoice
- PPN 11% (RS) — read-only saat mode otomatis, bisa diketik saat manual
- Tim / Leader (RS)
- Total Transfer (RS)

**Jalur Donasi**

- Donasi ke Dokter / Pihak
- Harga yang Dibayar — belum ada rumus final dari klien, diisi apa adanya

**Semua jalur**

- Status Pembayaran
- Tanggal Transfer ke SMI

Yang terjadi saat simpan:

1. `Unit::hitungBlok()` menghitung ulang semua angka
2. Status jadi `completed` **hanya kalau** `Unit::blokAdminLengkap()` benar
3. Kalau ada kolom wajib yang kosong, status tetap `menunggu_admin` dan
   muncul peringatan — tidak ada unit yang diam-diam dianggap selesai
4. Toast untuk admin (umpan balik langsung)
5. **Lonceng database** ke gudang asal — *"unit selesai"*

Syarat "lengkap" per jalur (`Unit::blokAdminLengkap()`):

- Regular → `nilai_ppn_11_reg` dan `total_ditransfer_reg` terisi
- RS → `no_invoice`, `nilai_ppn_11_rs`, `total_ditransfer_rs` terisi
- Donasi → `ke_dokter_siapa` dan `harga_yang_dibayar` terisi

---

## Langkah 3 — Admin: Tandai Sudah Transfer

**Tombol muncul kalau:** `status_pembayaran === belum_transfer` **dan**
jalurnya Regular atau RS. Jalur Donasi tidak ikut — tidak ada uang masuk.

Efek: `status_pembayaran` → `sudah_transfer`, `tgl_transfer_ke_smi` diisi
hari ini. Gudang asal dapat lonceng.

Bisa dikoreksi nanti lewat halaman ubah.

---

## Jalur samping — Batalkan Terjual

**Hanya admin & supervisor.** Untuk kasus gudang salah input.

Unit kembali ke `ready` dan seluruh blok penjualan dikosongkan: tanggal,
jenis, marketing, tim, customer, invoice, donasi, status pembayaran.
Gudang asal **wajib** diberi tahu — kalau tidak, dia mengira unitnya masih
di antrean admin.

---

## Rumus uang — satu tempat saja

Semua perhitungan ada di `Unit::hitungBlok()` (dipanggil dari
`Model::saving()`, jadi jalur tulis apa pun ikut: panel, import, CLI, API,
seeder). Form hanya menampilkan pratinjau lewat `BlokPenjualan::hitungUlang()`.

Kalau rumus ditulis terpisah di masing-masing tempat, cepat atau lambat akan
menyimpang. Nilai final selalu ditegakkan model saat simpan.

- PPN = Price List × `Setting::PPN_PERSEN`
- Tim/Leader = Price List × `Setting::PERSEN_TIM_LEADER`
- Total Transfer = Setor SMI + PPN + (Tim/Leader bila dipakai)

---

## Catatan teknis: dua konteks state yang berbeda

`BlokPenjualan` dipakai bersama oleh form Unit dan tiga action. Keduanya
memberi tipe state yang **berbeda** untuk `via`:

- **form** — komponen pakai `->options(ViaPenjualan::class)`, Filament memasang
  `EnumStateCast`, jadi `$get('via')` mengembalikan **objek enum**
- **action** — `fillForm()` mengisi `$record->via?->value` (string), jadi state
  berupa **string**

Karena itu semua perbandingan jalur harus lewat `BlokPenjualan::pilihVia($get)`
yang menormalkan keduanya jadi enum. Perbandingan langsung seperti
`$get('via') === ViaPenjualan::Regular->value` akan selalu `false` di form,
dan `=== ViaPenjualan::Regular` akan selalu `false` di action.

Dikunci oleh `tests/Feature/PenggunaResourceTest.php`.

---

## Peran marketing — aktif 2026-09-24

`SMI_MARKETING_AKSES_PANEL=true` sudah dinyalakan di `.env` produksi. 18 akun
marketing dibuat (satu per baris master `marketings`), username = nama marketing,
tertaut 1:1 lewat `users.marketing_id`.

**Yang marketing lihat:** satu menu saja, *Penjualan Saya*
(`DashboardMarketing`) — read-only. Ringkasan setahun, rincian per bulan,
daftar penjualan, dan unduh XLSX. Isinya **hanya unit dengan `marketing_id`
miliknya**.

**Yang marketing TIDAK lihat:** semua menu master (Barang, Marketing, Gudang,
Customer, Perantara, Pengguna), Pengaturan, Laporan, dan Aset/Ledger Unit.
Semuanya `canViewAny = false` / `canAccess = false`. Ini bukan sekadar menu
disembunyikan — URL-nya langsung ditolak (403), karena `Unit::scopeUntukPengguna()`
membatasi data di tingkat query, bukan di tingkat tampilan.

**Kenapa marketing tidak bisa "Tandai Terjual":** aksi itu milik gudang/admin.
Marketing menerima unit yang sudah ditugaskan kepadanya, tidak mengambil sendiri.

### ⚠ Gap yang belum ditutup — marketing tidak melihat stok

Marketing **tidak punya cara melihat stok siap edar.** Unit berstatus `ready`
belum punya `marketing_id` (memang belum terjual), sementara scope marketing
adalah `where marketing_id = <id miliknya>`. Hasilnya dashboard marketing
menampilkan **nol** untuk semua kartu, dan "Penjualan Saya" kosong — sampai ada
unit yang ditugaskan kepadanya.

Angka nyata saat ini: 5 unit `ready` (GB-3206, GB-3207, GB-3209, GB-3211,
GB-3217), **0** di antaranya punya marketing.

Dua kemungkinan arah, keduanya keputusan klien:

1. **Penugasan unit ke marketing** — tambah kolom/aksi supaya unit `ready` bisa
   ditugaskan ke marketing tertentu. Setelah itu dashboard-nya terisi.
2. **Tab "Stok Tersedia" read-only** — halaman baru yang menampilkan unit `ready`
   (tanpa membocorkan penjualan marketing lain), supaya marketing tahu apa yang
   bisa dijual.

Tanpa salah satu, akun marketing aktif tetapi tidak berguna.

### Catatan teknis: tes tidak boleh mewarisi `.env`

`phpunit.xml` memin `SMI_MARKETING_AKSES_PANEL=false`. Sebelum ini 4 tes
("setelan default mati", "marketing tidak bisa login", dst) membaca `.env`
produksi lewat `config()` — suite hanya hijau selama akses marketing dimatikan,
dan begitu flag dinyalakan di produksi, tes ikut merah padahal kode benar.
Tes yang butuh akses menyala memanggil
`config(['smi.marketing.akses_panel' => true])` sendiri.
