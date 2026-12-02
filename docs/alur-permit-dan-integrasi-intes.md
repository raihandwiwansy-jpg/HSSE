# Alur Izin Kerja Bertahap dan Integrasi InTes

Dokumen ini menjelaskan alur izin kerja di MS-HSSE setelah perubahan 1 Desember 2026, cara login lewat InTes, dan langkah memasangnya di server.

## Login

| Pengguna | Cara masuk | Akun dibuat oleh |
|---|---|---|
| Karyawan | Klik aplikasi HSSE di portal InTes | Otomatis saat pertama kali masuk, role `user` |
| Kontraktor | Halaman `/login` dengan email dan password | Kontraktor mendaftar sendiri di `/register`, lalu Admin HSE menyetujui. Admin HSE juga bisa membuatkan akun di Pengaturan > Master Data > Users |

- Portal InTes membuka HSSE dengan `?token=...&appId=...`. Frontend meneruskannya ke `/sso/verify`, lalu backend memverifikasi token ke `POST {PORTAL_API_URL}/api/sso/verify`.
- Akun lama dengan email yang sama dengan akun InTes otomatis tertaut saat login SSO pertama. Role yang sudah diatur di HSSE tidak berubah.
- Role (`admin`, `supervisor`, `audit`, `kasubag`) tetap diatur di HSSE, bukan di InTes.
- Akun kontraktor selalu ber-role `user` dan menyimpan nama perusahaan. Akun bisa dinonaktifkan tanpa dihapus.
- Pendaftaran terbuka (`POST /api/register`) dihapus. Kontraktor mendaftar lewat permintaan akun yang harus disetujui Admin HSE (lihat Registrasi akun kontraktor).
- Reset password hanya lewat Admin HSE (Users > Edit, isi kolom Password). Sesi lama akun itu langsung berakhir. Fitur lupa password dengan OTP dihapus.

Versi untuk pengguna, mencakup semua proses, ada di `Alur-Izin-Kerja-MS-HSSE.docx`. File itu dibuat dari `docs/generator/alur-proses.js` (`cd docs/generator && npm install && npm run build`); ubah teksnya di sana, bukan di Word.

## Pemilik lokasi

Setiap lokasi di Pengaturan > Master Data > Lokasi bisa punya satu atau beberapa pemilik lokasi, dipilih dari daftar karyawan InTes. Pemilik lokasi menyetujui izin kerja di lokasinya dan mengesahkan penutupannya.

Lokasi yang belum punya pemilik lokasi disetujui oleh pengguna ber-role `supervisor`, supaya izin tidak macet.

Satu lokasi boleh punya beberapa pemilik lokasi, misalnya satu orang per shift. Cukup salah satu yang menyetujui.

## Registrasi akun kontraktor

1. Kontraktor membuka `/register` dari halaman login dan mengisi: nama perusahaan, nama lengkap, NIK (16 angka), email, password, No. HP, nomor registrasi safety induction, serta lampiran **halaman depan dan halaman pengesahan kontrak/SPK/WO yang sudah ditandatangani** (wajib, satu file). Lampiran lain opsional, paling banyak 5 file. Tiap file PDF, JPG, atau PNG, paling besar 5 MB.
2. Sistem memberi **nomor permintaan** (`REQ-2026-00001`). Belum ada akun pada tahap ini.
3. Kontraktor mengecek status di `/register/status` dengan nomor permintaan dan email. Dua-duanya harus cocok.
4. Admin HSE membuka Pengaturan > Master Data > **Permintaan Akun**, memeriksa data dan lampiran, lalu **Setujui** atau **Tolak** dengan alasan. Alasan penolakan tampil di halaman cek status.
5. Saat disetujui, akun kontraktor (role `user`) dibuat dengan password yang diisi saat mendaftar, dan langsung bisa login.

Nomor registrasi safety induction dicocokkan dengan register Safety Induction setiap kali permintaan dibuka:

| Hasil | Arti |
|---|---|
| Induction berlaku | Nomor ada di register, atas NIK yang sama, belum habis |
| Induction kedaluwarsa | Nomor ada, NIK sama, masa berlaku sudah habis |
| No. Reg milik orang lain | Nomor ada, tetapi tercatat atas NIK lain |
| No. Reg tidak ditemukan | Nomor belum ada di register |

Hasil ini hanya peringatan. Keputusan tetap pada Admin HSE, karena register bisa saja belum diisi.

- Lampiran disimpan di disk `private` (`storage/app/private`), tidak bisa dibuka lewat URL. Hanya Admin HSE yang bisa membukanya dari layar permintaan.
- Batas kirim: 20 permintaan per 10 menit per alamat IP; cek status 30 kali per menit.
- Email yang sudah punya akun, atau sudah punya permintaan yang masih menunggu, ditolak saat mendaftar. Setelah ditolak Admin HSE, kontraktor boleh mendaftar lagi dengan email yang sama.

## Safety Induction

Menu **Safety Induction** (Admin HSE) adalah register induction: No. Reg, nama, NIK, kontraktor, tanggal induction, berlaku sampai. Satu baris untuk tiap kali induction, jadi orang yang induction dua kali punya dua baris dengan No. Reg berbeda.

- Kolom **Induction ke** menunjukkan urutan induction orang itu (misalnya `2 dari 2`). Klik untuk melihat seluruh riwayat NIK tersebut beserta No. Reg tiap induction.
- Status dihitung dari tanggal berlaku: **Berlaku**, **Segera habis** (30 hari terakhir), **Kedaluwarsa**. Hari terakhir masa berlaku masih dihitung berlaku.
- No. Reg baru disarankan otomatis mengikuti pola register (`134/INL/ID-SI/VIII/2025`): nomor urut berlanjut dalam satu tahun, bulan mengikuti tanggal induction. Nomor ini bisa diganti.
- **Impor Excel** membaca kolom No. Reg, Nama, NIK, Kontraktor, Tanggal Induction, Berlaku sampai. No. Reg yang sudah ada diperbarui. Tanda kutip di depan NIK dibuang. Tanggal berupa teks dengan garis miring dibaca menurut pola file itu sendiri (`21/7/2025` atau `7/21/2025`); bila ragu, pakai sel bertipe tanggal atau `YYYY-MM-DD`.

## Safety Patrol dan Safety Behavior

- Safety Behavior Observation bisa diisi semua pengguna, termasuk kontraktor. Kontraktor hanya melihat laporannya sendiri.
- Safety Patrol hanya untuk karyawan.

## Dropdown master data

Dropdown yang pilihannya berasal dari Master Data bisa dicari. Bila pilihan yang dicari belum ada, pengisi form bisa menambahkannya langsung dari dropdown lewat baris "Tambah ...".

| Daftar | Dipakai di | Yang boleh menambah dari dropdown |
|---|---|---|
| Peralatan | Form RWP | Semua pengguna |
| Bahaya | JSA, kolom tipe bahaya | Semua pengguna |
| Kategori Patrol | Form Safety Patrol | Semua pengguna |
| Lokasi | Form pengajuan izin, izin khusus, Safety Patrol dan Safety Behavior | Admin HSE saja |
| Departemen | Form GWP dan izin khusus | Tidak disimpan: pilihannya unit organisasi InTes, dan teks lain bisa dipakai langsung (misalnya nama CV) |

- Lokasi dibatasi karena lokasi baru belum punya pemilik lokasi. Kalau pemohon bisa membuat lokasi, izinnya tidak lewat pemilik lokasi yang sebenarnya.
- Nama yang sudah ada tidak digandakan, walaupun huruf besar-kecilnya berbeda: pilihan lama yang dipakai.
- Mengubah dan menghapus pilihan tetap hanya lewat Pengaturan > Master Data oleh Admin HSE.
- Endpoint: `POST /api/master-data/{type}/options` dengan isi `{"nama": "..."}`, dibatasi 30 permintaan per menit per pengguna.

## Kustomisasi form

Admin HSE mengubah isi form di Pengaturan > Master Data > **Kustomisasi Form**: butir checklist tiap form, kategori Safety Patrol dan Safety Behavior, dan field tambahan.

- Checklist disimpan di tabel `form_lists` (`form`, `key`, `title`, `items`). Tabel diisi saat migrasi dari `be/database/data/form_lists.json`: 39 daftar, 275 butir, sama dengan yang dulu tertulis di kode frontend. Frontend tidak lagi menyimpan daftar butir; semuanya dibaca dari `GET /api/form-lists?form=...` lewat `fe/src/lib/formLists.ts`.
- Form: `gwp`, `hwp`, `cse`, `elp`, `ewp`, `rwp`, `whp`, `hse_verification` (butir verifikasi HSSE per jenis izin), `safety_patrol`, `safety_behavior`. Pada dua form terakhir seluruh kategori bisa ditambah, diganti nama, diurutkan, dan dinonaktifkan. Daftar form lain terikat pada tempat tertentu di form resmi, jadi hanya butirnya yang berubah.
- **Dokumen lama tidak ikut berubah.** Server menyimpan salinan daftar dan field tambahan ke dalam dokumen saat diisi: kunci `_lists` dan `_fields` di `detail_data` (izin, saat pemohon menyimpan form) dan di `observation_data` (Safety Patrol/Behavior). Nilai `_lists`/`_fields` dari klien selalu diganti server. Layar detail dan cetakan memakai salinan itu; dokumen tanpa salinan memakai daftar saat ini. Label yang tersimpan tetapi tidak ada di daftar tetap ditampilkan.
- Jawaban disimpan sebagai teks butir. Karena itu butir dalam satu daftar tidak boleh kembar, dan mengganti teks sebuah butir berarti butir baru untuk dokumen berikutnya.
- Bentuk simpan yang berubah: inisial persyaratan CSE (`checklist_inisial`, per label), isolasi checklist ELP (`checklist_isolasi`, per label, nilai `ya`/`tidak`), dan checklist WHP (label, bukan kunci pendek). Data lama dengan bentuk sebelumnya tetap terbaca.
- **Verifikasi HSSE diperiksa server**: `POST /api/permit/{id}/hse-verify` dengan keputusan setuju ditolak (422) bila ada butir verifikasi yang belum dicentang untuk salah satu izin dalam paket. Daftar butir saat itu ikut disimpan di `workflow_data.hse_verification.lists`.
- Field tambahan memakai tabel `master_permit_fields` (kolom baru `options` untuk pilihan sendiri). Nama field dibuat otomatis berawalan `extra_`. Pada form izin nilainya disimpan di `detail_data`, pada Safety Patrol/Behavior di `observation_data.extra`.
- Belum bisa dikustomisasi: pertanyaan Ya/Tidak pada LWP, tabel kewaspadaan EWP, dan kolom JSA.
- Endpoint admin: `GET /api/form-lists/forms`, `POST /api/form-lists` (kategori baru), `PUT /api/form-lists/{id}`, `PUT /api/form-lists/order`, `POST /api/form-lists/{id}/reset`, `DELETE /api/form-lists/{id}` (hanya kategori buatan sendiri).

Laporan Safety Patrol atau Safety Behavior yang ditolak salah satu reviewer kembali menunggu review pihak itu setelah pelapor mengubah laporannya. Sebelumnya laporan seperti itu tertahan selamanya.

### Cetakan izin: yang masih belum cocok dengan form

Ditemukan saat checklist dipindah ke database (2 Desember 2026) dan belum diperbaiki. Semuanya di `fe/src/components/permit/PermitPrintView.tsx`: cetakan membaca kunci `detail_data` yang berbeda dari yang disimpan form, sehingga bagian itu tercetak kosong.

- GWP: tanggal "Mengetahui Asisten HSSE" (`mengetahui_asisten_hse_tanggal`, form menyimpan `mengetahui_asisten_hsse_tanggal`).
- HWP: baris persetujuan bagian C dan D (`persetujuan_c_asisten_*`, `persetujuan_d_manager_*`; form menyimpan `persetujuan_d_hsse_*`, `persetujuan_d_asisten_*`). Kolom "Wajib" dan teks bahaya lainnya tidak dicetak.
- ELP: seluruh tabel persetujuan (`persetujuan_a_*` dst.; form menyimpan `elp_pj_*`, `elp_pemilik_*`, `elp_pemberi_*`, `elp_hsse_*`, `elp_asisten_*`, `elp_kasubag_*`).
- EWP: gambar diperiksa oleh, tabel kewaspadaan (bagian D), dokumen pendukung, frekuensi gas test, tabel gas test, paraf pemilik, dan nama pemberi izin.
- RWP dan WHP: checklist-nya ada di form tetapi tidak ada di cetakan.
- LWP: hanya dua dari tujuh pertanyaan Ya/Tidak yang dicetak, dan jawaban "tidak" tercetak sebagai centang.

## Master data dari InTes dan yang dihapus dari menu

- **Karyawan**: tab Karyawan dihapus. Karyawan berasal dari InTes dan mendapat akun saat pertama kali masuk. Angka karyawan di dashboard adalah jumlah karyawan aktif di InTes (`GET {PORTAL_API_URL}/api/sso/employees`); bila portal tidak bisa dihubungi, angkanya 0 dan dashboard tetap tampil.
- **Departemen**: diambil dari unit organisasi InTes (`GET {PORTAL_API_URL}/api/sso/organization-units`, hanya unit aktif, disimpan sementara 10 menit). Bila InTes tidak bisa dihubungi, daftar lama di tabel `master_departemen` dipakai.
- **Referensi** tinggal Peralatan, Bahaya, dan Kategori Patrol. Personil, Risiko, Checklist, Shift, dan Kategori Perilaku dihapus dari menu karena tidak dibaca form mana pun; kartu Lokasi dan APD dihapus karena sudah punya tab sendiri. Tabelnya tidak dihapus dan masih bisa dibaca lewat API, tetapi tidak bisa diubah lagi.
- Kategori yang dipilih di form Safety Patrol sekarang ikut tersimpan (kolom `safety_patrols.kategori`).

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
3. Buat akun kontraktor, atau biarkan kontraktor mendaftar sendiri lalu setujui permintaannya.

Lampiran permintaan akun butuh folder yang bertahan saat container dibuat ulang. Di `docker-compose.yml` server, service `hsse-be` punya dua volume:

```yaml
    volumes:
      - hsse-storage:/var/www/html/storage/app/public
      - hsse-private:/var/www/html/storage/app/private
```

dan `be/Dockerfile` membuat folder `storage/app/private` sebelum `chown`, supaya volume baru langsung dimiliki `www-data`. Kedua file itu tidak ada di git.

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
- Master data ikut diisi: 7 APD (stok tersedia, stok habis, kadaluarsa, lewat tanggal tetapi masih aktif, non-aktif), 7 Peralatan, 10 Bahaya, dan 5 Kategori Patrol.
- `DemoInductionSeeder` (dijalankan otomatis di akhir `DemoDataSeeder`) mengisi 6 catatan Safety Induction, termasuk satu orang yang induction dua kali, dan 6 permintaan akun kontraktor: empat menunggu (induction berlaku, No. Reg tidak ditemukan, kedaluwarsa, milik orang lain), satu disetujui (`doni.kontraktor@demo.test`), satu ditolak. Seeder ini bisa dijalankan sendiri tanpa mengulang izin demo: `php artisan db:seed --class=DemoInductionSeeder`.
- Kustomisasi form ikut dicontohkan: satu kategori tambahan di Safety Patrol (`Demo - Kendaraan dan Alat Berat`) dan satu field tambahan (`Demo - Kondisi cuaca`), keduanya terisi pada laporan Safety Patrol demo.
- Data demo dikenali dari email `@demo.test`, lokasi dan master data berawalan `Demo - `, dan No. Reg induction berawalan `DEMO-`. Data lain tidak disentuh, baik saat dibuat ulang maupun dihapus.
- Di container produksi: `docker exec -u www-data -e DEMO_PASSWORD=... hsse-be-app php artisan db:seed --class=DemoDataSeeder --force`. Pakai `-u www-data`: container berjalan sebagai root, dan lampiran demo yang ditulis root membuat folder `storage/app/private/account-requests` tidak bisa ditulisi proses web, sehingga pendaftaran kontraktor gagal menyimpan lampiran. Bila terlanjur: `docker exec hsse-be-app chown -R www-data:www-data storage/app/private`.

## Menjalankan test

```bash
cd be
php vendor/bin/phpunit
```

Test memakai SQLite in-memory (`phpunit.xml`), jadi tidak menyentuh database kerja.

- `tests/Feature/PermitWorkflowTest.php`: alur izin dari permintaan sampai arsip, pengembalian, penolakan, dan siapa boleh melihat apa.
- `tests/Feature/SsoLoginTest.php`: login SSO, akun kontraktor, reset password, pemilik lokasi, Safety Patrol dan Safety Behavior.
- `tests/Feature/DemoDataSeederTest.php`: seeder demo menghasilkan tiap tahap dan kasus, bisa dijalankan ulang, dan bisa dihapus.
- `tests/Feature/MasterOptionTest.php`: menambah pilihan dari dropdown, siapa boleh menambah ke daftar mana, nama yang sudah ada tidak digandakan, departemen dan jumlah karyawan dari InTes.
- `tests/Feature/AccountRequestTest.php`: permintaan akun kontraktor dari pengiriman, lampiran, cek status, sampai disetujui atau ditolak.
- `tests/Feature/SafetyInductionTest.php`: register Safety Induction, urutan induction per NIK, masa berlaku, nomor berikutnya, dan impor Excel.
- `tests/Feature/FormListTest.php`: daftar bawaan form, perubahan butir dan kategori oleh admin, salinan daftar di dalam dokumen, dan verifikasi HSSE yang harus lengkap.
