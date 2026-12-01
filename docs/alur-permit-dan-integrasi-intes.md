# Alur Izin Kerja Bertahap dan Integrasi InTes

Dokumen ini menjelaskan alur izin kerja di MS-HSSE setelah perubahan 1 Desember 2026, cara login lewat InTes, dan langkah memasangnya di server.

## Login

| Pengguna | Cara masuk | Akun dibuat oleh |
|---|---|---|
| Karyawan | Klik aplikasi HSSE di portal InTes | Otomatis saat pertama kali masuk, role `user` |
| Kontraktor | Halaman `/login` dengan email dan password | Admin HSE, di Pengaturan > Master Data > Users |

- Portal InTes membuka HSSE dengan `?token=...&appId=...`. Frontend meneruskannya ke `/sso/verify`, lalu backend memverifikasi token ke `POST {PORTAL_API_URL}/api/sso/verify`.
- Akun lama dengan email yang sama dengan akun InTes otomatis tertaut saat login SSO pertama. Role yang sudah diatur di HSSE tidak berubah.
- Role (`admin`, `supervisor`, `audit`, `kasubag`) tetap diatur di HSSE, bukan di InTes.
- Akun kontraktor selalu ber-role `user` dan menyimpan nama perusahaan. Akun bisa dinonaktifkan tanpa dihapus.
- Pendaftaran mandiri (`POST /api/register`) dihapus.
- Reset password hanya lewat Admin HSE (Users > Edit, isi kolom Password). Sesi lama akun itu langsung berakhir. Fitur lupa password dengan OTP dihapus.

Versi ringkas untuk pengguna ada di `Alur-Izin-Kerja-MS-HSSE.docx`.

## Pemilik lokasi

Setiap lokasi di Pengaturan > Master Data > Lokasi bisa punya satu atau beberapa pemilik lokasi, dipilih dari daftar karyawan InTes. Pemilik lokasi menyetujui izin kerja di lokasinya dan mengesahkan penutupannya.

Lokasi yang belum punya pemilik lokasi disetujui oleh pengguna ber-role `supervisor`, supaya izin tidak macet.

## Dropdown master data

Dropdown yang pilihannya berasal dari Master Data bisa dicari. Bila pilihan yang dicari belum ada, pengisi form bisa menambahkannya langsung dari dropdown lewat baris "Tambah ...".

| Daftar | Dipakai di | Yang boleh menambah dari dropdown |
|---|---|---|
| Departemen | Form GWP dan izin khusus | Semua pengguna |
| Peralatan | Form RWP | Semua pengguna |
| Bahaya | JSA, kolom tipe bahaya | Semua pengguna |
| Kategori Patrol | Form Safety Patrol | Semua pengguna |
| Lokasi | Form pengajuan izin, izin khusus, Safety Patrol dan Safety Behavior | Admin HSE saja |
| Personil, Risiko, Shift | Field tambahan dari Konfigurasi Field | Admin HSE saja |

- Lokasi dibatasi karena lokasi baru belum punya pemilik lokasi. Kalau pemohon bisa membuat lokasi, izinnya tidak lewat pemilik lokasi yang sebenarnya.
- Nama yang sudah ada tidak digandakan, walaupun huruf besar-kecilnya berbeda: pilihan lama yang dipakai.
- Mengubah dan menghapus pilihan tetap hanya lewat Pengaturan > Master Data oleh Admin HSE.
- Endpoint: `POST /api/master-data/{type}/options` dengan isi `{"nama": "..."}`, dibatasi 30 permintaan per menit per pengguna.

## Tahapan izin kerja

Mengikuti flowchart INLHO/HSE-DP/011. Satu paket izin terdiri dari satu GWP sebagai induk, ditambah JSA dan izin khusus yang diwajibkan HSSE.

| Status | Siapa | Yang dilakukan |
|---|---|---|
| `draft` | Pemohon | Mengisi permintaan: judul, tanggal, jam, lokasi, deskripsi pekerjaan, peralatan (GWP bagian A dan B) |
| `submitted` | HSSE | Memeriksa permintaan, memilih izin khusus (HWP, CSE, WHP, ELP, EWP, LWP, RWP) dan menentukan apakah JSA wajib |
| `need_forms` | Pemohon | Mengisi GWP bagian C (kolom pemohon) dan D, JSA, dan form izin khusus |
| `forms_submitted` | HSSE | Memeriksa form, melengkapi bagian HSSE, mencentang daftar verifikasi, lalu menyetujui sebagai pemberi izin |
| `hse_approved` | Pemilik lokasi | Menyetujui |
| `active` | Pemohon | Bekerja. Minta validasi ulang per shift (GWP bagian F), disahkan HSSE dan pemilik lokasi |
| `finish_reported` | HSSE | Mengesahkan penyelesaian setelah pemohon melapor selesai |
| `hse_closed` | Pemilik lokasi | Mengesahkan penyelesaian |
| `completed` | - | Arsip |
| `rejected` | - | Ditolak HSSE atau pemilik lokasi |

HSSE dan pemilik lokasi juga bisa mengembalikan izin ke pemohon dengan catatan. Bila pemilik lokasi mengembalikan, persetujuan HSSE batal dan form diverifikasi ulang.

Baris tanda tangan di form (pemohon, pemilik lokasi, pemberi izin) tidak diketik. Nama, jabatan, dan tanggal terisi saat orang tersebut menyetujui di aplikasi.

Pengguna ber-role `user` hanya melihat izin miliknya dan izin di lokasi yang ia miliki.

## Pemasangan di server

### 1. Daftarkan HSSE di InTes

Di portal InTes, tambahkan aplikasi HSSE dengan mode `sso` dan URL frontend HSSE. Catat ID aplikasinya.

### 2. Variabel lingkungan

Backend (`be/.env`):

```env
PORTAL_API_URL=https://portal.inl.co.id
SSO_APP_ID=<id aplikasi HSSE di InTes>
SSO_INTERNAL_TOKEN=<sama dengan SSO_INTERNAL_TOKEN di backend InTes>
# Isi false bila portal memakai sertifikat internal
PORTAL_VERIFY_SSL=true
```

Frontend (`fe/.env.local`, dibaca saat build; boleh dikosongkan karena nilai bawaannya sudah `https://portal.inl.co.id`):

```env
NEXT_PUBLIC_PORTAL_URL=https://portal.inl.co.id
```

### 3. Migrasi dan build

Di server 223 HSSE berjalan sebagai dua container Docker (`hsse-be-app`, `hsse-fe-app`) dari `docker-compose.yml` di folder proyek. `be/.env` dan `fe/.env.local` dibaca saat container dibuat; `NEXT_PUBLIC_*` dibaca saat image frontend di-build.

Cadangkan database lebih dulu (produksi memakai PostgreSQL). Migrasi melepas batasan nilai lama pada kolom `permits.status` dan memetakan status lama:

| Status lama | Status baru |
|---|---|
| `supervisor_approved` | `forms_submitted` |
| `supervisor_rejected`, `hse_rejected` | `rejected` |
| `hse_approved` | `active` |
| `work_ready` | `finish_reported` |

```bash
cd /home/ict-production/Documents/HSSE
git pull
docker compose up -d --build
docker exec hsse-be-app php artisan migrate --force
```

### 4. Setelah terpasang

1. Admin HSE masuk lewat portal InTes. Pastikan email akun admin di HSSE sama dengan email di InTes agar role admin terbawa.
2. Atur pemilik lokasi tiap lokasi.
3. Buat akun kontraktor.

## Data demo

`DemoDataSeeder` membuat satu akun per peran dan satu izin kerja untuk tiap tahap dan tiap kasus (23 paket GWP), ditambah laporan Safety Patrol dan Safety Behavior di tiap status review. Datanya dibuat dengan menjalankan controller asli sebagai pelaku yang benar, jadi sama dengan hasil pemakaian aplikasi.

```bash
php artisan db:seed --class=DemoDataSeeder        # buat, atau buat ulang
php artisan db:seed --class=DemoDataPurgeSeeder   # hapus
```

| Akun | Peran |
|---|---|
| `hse@demo.test` | Admin HSSE |
| `kontraktor@demo.test` | Pemohon, kontraktor |
| `karyawan@demo.test` | Pemohon, karyawan |
| `pemilik@demo.test` | Pemilik lokasi Refinery dan Tank Farm |
| `pemilik2@demo.test` | Pemilik lokasi Tank Farm |
| `supervisor@demo.test` | Supervisor, menyetujui izin di lokasi tanpa pemilik |
| `audit@demo.test` | Audit |
| `kasubag@demo.test` | Kasubag |

- Password bawaan `demo12345`. Di server produksi seeder menolak jalan tanpa `DEMO_PASSWORD`, karena akun demo termasuk akun admin.
- Master data ikut diisi: 7 APD (stok tersedia, stok habis, kadaluarsa, lewat tanggal tetapi masih aktif, non-aktif), 6 Personil, 7 Peralatan, 10 Bahaya, 7 Risiko, 8 Checklist, dan 5 Kategori Patrol. Departemen, Shift, dan Kategori Perilaku tidak diisi karena sudah punya data bawaan dari tombol seed di Master Data.
- Data demo dikenali dari email `@demo.test`, lokasi berawalan `Demo - `, dan master data yang namanya berawalan `Demo - ` (untuk Checklist, kolom item). Data lain tidak disentuh, baik saat dibuat ulang maupun dihapus.
- Di container produksi: `docker exec -e DEMO_PASSWORD=... hsse-be-app php artisan db:seed --class=DemoDataSeeder --force`.

## Menjalankan test

```bash
cd be
php vendor/bin/phpunit
```

Test memakai SQLite in-memory (`phpunit.xml`), jadi tidak menyentuh database kerja.

- `tests/Feature/PermitWorkflowTest.php`: alur izin dari permintaan sampai arsip, pengembalian, penolakan, dan siapa boleh melihat apa.
- `tests/Feature/SsoLoginTest.php`: login SSO, akun kontraktor, reset password, pemilik lokasi, Safety Patrol dan Safety Behavior.
- `tests/Feature/DemoDataSeederTest.php`: seeder demo menghasilkan tiap tahap dan kasus, bisa dijalankan ulang, dan bisa dihapus.
- `tests/Feature/MasterOptionTest.php`: menambah pilihan dari dropdown, siapa boleh menambah ke daftar mana, dan nama yang sudah ada tidak digandakan.
