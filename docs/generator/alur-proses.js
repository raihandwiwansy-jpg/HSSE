// Builds docs/Alur-Izin-Kerja-MS-HSSE.docx: the permit-to-work flow and the other
// processes of MS-HSSE, for the people who use the application.
//
//   cd docs/generator && npm install
//   node alur-proses.js ../Alur-Izin-Kerja-MS-HSSE.docx
//
// Edit the text here, not in Word: the .docx is generated.
const fs = require('fs');
const JSZip = require('jszip');
const {
  Document, Packer, Paragraph, TextRun, Table, TableRow, TableCell, WidthType, ShadingType,
  HeadingLevel, AlignmentType, LevelFormat, BorderStyle, Footer, PageNumber, VerticalAlign,
} = require('docx');

const FONT = 'Arial';
const WIDTH = 9026; // A4 with 1 inch margins, in DXA
const HEAD_FILL = 'E7EEF7';
const ACCENT = '1F4E79';
const BORDER = { style: BorderStyle.SINGLE, size: 4, color: 'A6A6A6' };
const BORDERS = { top: BORDER, bottom: BORDER, left: BORDER, right: BORDER };

/** Text with **bold** segments. */
function runs(text, base = {}) {
  return text.split(/(\*\*[^*]+\*\*)/).filter(Boolean).map((part) =>
    part.startsWith('**')
      ? new TextRun({ text: part.slice(2, -2), bold: true, font: FONT, ...base })
      : new TextRun({ text: part, font: FONT, ...base }));
}

const p = (text, opts = {}) => new Paragraph({ children: runs(text), spacing: { after: 120 }, ...opts });
const h1 = (text, opts = {}) => new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun({ text, font: FONT })], ...opts });
const h2 = (text) => new Paragraph({ heading: HeadingLevel.HEADING_2, children: [new TextRun({ text, font: FONT })] });
const bullet = (text) => new Paragraph({ numbering: { reference: 'bullets', level: 0 }, children: runs(text), spacing: { after: 60 } });
const spacer = () => new Paragraph({ children: [], spacing: { after: 120 } });

/** A part of the document ("Bagian B. ..."). */
const part = (text) => new Paragraph({
  keepNext: true,
  spacing: { before: 440, after: 160 },
  shading: { type: ShadingType.CLEAR, fill: ACCENT, color: 'auto' },
  children: [new TextRun({ text: `  ${text}`, font: FONT, bold: true, size: 26, color: 'FFFFFF' })],
});

// Each numbered list restarts at 1: one numbering definition per list.
const stepLists = [];
const steps = (items) => {
  const reference = `s${stepLists.length + 1}`;
  stepLists.push(reference);
  return items.map((text) => new Paragraph({ numbering: { reference, level: 0 }, children: runs(text), spacing: { after: 60 } }));
};

/**
 * A table whose rows never split. With keepTogether, Word also keeps the whole
 * table on one page: every row but the last is tied to the one after it.
 */
function table(widths, header, rows, keepTogether = false) {
  const cell = (text, width, isHead, keepNext) => new TableCell({
    width: { size: width, type: WidthType.DXA },
    borders: BORDERS,
    verticalAlign: VerticalAlign.TOP,
    margins: { top: 70, bottom: 70, left: 110, right: 110 },
    shading: isHead ? { type: ShadingType.CLEAR, fill: HEAD_FILL, color: 'auto' } : undefined,
    children: String(text).split('\n').map((line) =>
      new Paragraph({ children: runs(line, { size: 20, bold: isHead || undefined }), spacing: { after: 40 }, keepNext })),
  });
  return new Table({
    width: { size: WIDTH, type: WidthType.DXA },
    columnWidths: widths,
    rows: [
      new TableRow({ tableHeader: true, cantSplit: true, children: header.map((t, i) => cell(t, widths[i], true, keepTogether)) }),
      ...rows.map((row, r) => new TableRow({
        cantSplit: true,
        children: row.map((t, i) => cell(t, widths[i], false, keepTogether && r < rows.length - 1)),
      })),
    ],
  });
}

/** A process as a table of steps: who does what, and the status it leaves the record in. */
const flow = (rows) => table([520, 1700, 4606, 2200], ['No', 'Pelaku', 'Yang dilakukan', 'Status di aplikasi'],
  rows.map((row, index) => [String(index + 1), ...row]), true);

const children = [
  new Paragraph({
    heading: HeadingLevel.TITLE,
    children: [new TextRun({ text: 'Alur Izin Kerja dan Proses Lain', font: FONT })],
  }),
  new Paragraph({
    spacing: { after: 60 },
    children: [new TextRun({ text: 'MS-HSSE, PT. Industri Nabati Lestari', font: FONT, size: 24, color: '404040' })],
  }),
  new Paragraph({
    spacing: { after: 200 },
    border: { bottom: { style: BorderStyle.SINGLE, size: 8, color: ACCENT, space: 6 } },
    children: [new TextRun({ text: 'Izin kerja mengikuti flowchart INLHO/HSE-DP/011. Berlaku untuk aplikasi versi 2 Desember 2026.', font: FONT, size: 20, color: '595959' })],
  }),

  p('Dokumen ini menjelaskan siapa melakukan apa di tiap proses MS-HSSE, dan status yang tampil di aplikasi pada tiap langkah.'),
  table([1500, 4526, 3000], ['Bagian', 'Isi', 'Untuk siapa'], [
    ['A', 'Izin kerja (Permit to Work)', 'Pemohon, HSSE, pemilik lokasi'],
    ['B', 'Akun kontraktor dan Safety Induction', 'Kontraktor, Admin HSE'],
    ['C', 'Laporan keselamatan: Safety Patrol, Safety Behavior, Insiden', 'Semua pengguna, Audit, Kasubag, Admin HSE'],
    ['D', 'Data kinerja: Man Hours dan HSSE KPI', 'Admin HSE, Kasubag'],
    ['E', 'Pengaturan: master data, kustomisasi form, hak akses menu', 'Admin HSE'],
  ]),

  // =====================================================================
  part('Bagian A. Izin kerja (Permit to Work)'),

  h1('1. Ringkasan'),
  p('Setiap pekerjaan dimulai dari satu **General Work Permit (GWP)**. Pemohon cukup mengisi data pekerjaannya. HSSE memeriksa permintaan itu, lalu menentukan izin khusus dan JSA yang wajib dilengkapi. Setelah form lengkap, HSSE memverifikasi dan pemilik lokasi menyetujui. Baru setelah itu izin berlaku.'),
  p('GWP, JSA, dan izin khusus untuk satu pekerjaan menjadi satu paket. Status, persetujuan, dan penutupan berlaku untuk seluruh paket.'),

  h1('2. Peran'),
  table([2100, 3100, 3826], ['Peran', 'Siapa', 'Tugas dalam izin kerja'], [
    ['Pemohon', 'Karyawan atau kontraktor yang akan bekerja', 'Mengajukan izin, mengisi form, melaporkan pekerjaan selesai'],
    ['HSSE (pemberi izin)', 'Pengguna dengan role Admin', 'Menentukan izin yang diwajibkan, memverifikasi form, mengesahkan penutupan'],
    ['Pemilik lokasi', 'Karyawan yang terdaftar sebagai pemilik lokasi di master lokasi', 'Menyetujui izin di lokasinya dan mengesahkan penutupan'],
  ]),
  spacer(),
  p('Satu lokasi boleh punya beberapa pemilik lokasi, misalnya satu orang per shift. Cukup salah satu yang menyetujui. Lokasi yang belum punya pemilik lokasi disetujui oleh pengguna dengan role Supervisor.'),

  h1('3. Cara masuk ke aplikasi'),
  table([2100, 3463, 3463], ['Pengguna', 'Cara masuk', 'Akun'], [
    ['Karyawan', 'Klik aplikasi HSSE di portal InTes', 'Terbentuk otomatis saat pertama kali masuk'],
    ['Kontraktor', 'Halaman login HSSE dengan email dan password', 'Mendaftar sendiri dari halaman login, lalu disetujui Admin HSE (Bagian B)'],
  ]),
  spacer(),
  p('Lupa password tidak bisa direset sendiri. Kontraktor menghubungi Admin HSE untuk dibuatkan password baru. Karyawan selalu bisa masuk lewat portal InTes.'),

  // The stage table is the core of this part: it stays on one page.
  h1('4. Tahapan'),
  table([520, 1750, 1500, 3256, 2000], ['No', 'Tahap', 'Pelaku', 'Yang dilakukan', 'Status di aplikasi'], [
    ['1', 'Permintaan', 'Pemohon', 'Mengisi judul, tanggal, jam, lokasi, deskripsi pekerjaan, dan peralatan (GWP bagian A dan B)', 'Draft'],
    ['2', 'Pemeriksaan', 'HSSE', 'Memilih izin khusus yang wajib dan menentukan apakah JSA wajib', 'Menunggu Pemeriksaan HSSE'],
    ['3', 'Isi form', 'Pemohon', 'Mengisi GWP bagian C dan D, JSA, dan form izin khusus', 'Pemohon Melengkapi Form'],
    ['4', 'Verifikasi', 'HSSE', 'Memeriksa form, melengkapi bagian HSSE, mencentang daftar verifikasi, lalu menyetujui', 'Menunggu Verifikasi HSSE'],
    ['5', 'Persetujuan', 'Pemilik lokasi', 'Memeriksa lokasi, lalu menyetujui', 'Menunggu Pemilik Lokasi'],
    ['6', 'Izin berlaku', 'Pemohon', 'Bekerja. Meminta validasi ulang bila pekerjaan berlanjut ke shift berikutnya', 'Izin Berlaku'],
    ['7', 'Pengesahan selesai', 'HSSE, lalu pemilik lokasi', 'Memeriksa area kerja dan mengesahkan penyelesaian', 'Menunggu Pengesahan HSSE\nMenunggu Pengesahan Pemilik Lokasi'],
    ['8', 'Selesai', '-', 'Izin diarsipkan', 'Selesai'],
  ], true),

  h1('5. Langkah per tahap'),

  h2('Tahap 1. Pemohon mengajukan permintaan'),
  ...steps([
    'Buka menu **Permit / Izin Kerja**, klik **Ajukan Izin Kerja**.',
    'Isi judul pekerjaan, tanggal, pukul mulai dan selesai, Dept/Bagian/CV, lokasi area kerja, deskripsi jenis pekerjaan, dan peralatan yang dipakai. Lokasi dipilih dari daftar yang bisa dicari; di bawahnya tampil nama pemilik lokasi yang akan menyetujui.',
    'Klik **Ajukan ke HSSE**. Permintaan yang belum lengkap bisa disimpan dulu dengan **Simpan Draft**.',
  ]),

  h2('Tahap 2. HSSE memeriksa permintaan'),
  ...steps([
    'Buka permit berstatus **Menunggu Pemeriksaan HSSE**.',
    'Centang izin khusus yang diperlukan: HWP (kerja panas), CSE (ruang terbatas), WHP (ketinggian), ELP (listrik), EWP (galian), LWP (pengangkatan), RWP (radiografi). Kosongkan bila cukup dengan GWP.',
    'Tentukan apakah JSA wajib diisi.',
    'Klik **Tetapkan Persyaratan**. Form izin khusus terbentuk untuk diisi pemohon.',
  ]),

  h2('Tahap 3. Pemohon melengkapi form'),
  ...steps([
    'Buka permit berstatus **Pemohon Melengkapi Form**. Daftar **Dokumen Izin** memuat semua form yang harus diisi.',
    'Isi GWP: daftar keselamatan untuk pemohon dan APD yang dipakai.',
    'Isi JSA: tahapan pekerjaan, bahaya, dan tindakan pengendaliannya. Tipe bahaya dipilih dari daftar; bila belum ada, ketik lalu pilih **Tambah**.',
    'Isi setiap izin khusus yang diwajibkan HSSE. Pada kolom Dept/Bagian/CV, kontraktor boleh mengetik nama perusahaannya lalu memilih **Pakai**.',
    'Setelah semua dokumen berstatus **Sudah diisi**, klik **Kirim Form ke HSSE**.',
  ]),

  h2('Tahap 4. HSSE memverifikasi form'),
  ...steps([
    'Buka permit berstatus **Menunggu Verifikasi HSSE**.',
    'Klik **Periksa** pada tiap dokumen untuk membaca isian pemohon dan melengkapi bagian HSSE, misalnya hasil gas testing.',
    'Centang semua butir verifikasi HSSE.',
    'Klik **Setujui**. Izin diteruskan ke pemilik lokasi.',
  ]),

  h2('Tahap 5. Pemilik lokasi menyetujui'),
  ...steps([
    'Buka permit bertanda **Perlu tindakan Anda** dengan status **Menunggu Pemilik Lokasi**.',
    'Periksa lokasi kerja.',
    'Klik **Setujui**. Status menjadi **Izin Berlaku** dan pekerjaan boleh dimulai.',
  ]),

  h2('Tahap 6. Pekerjaan berjalan'),
  p('Pemohon mencetak izin dari daftar Dokumen Izin dan memasangnya di lokasi kerja.'),
  p('GWP berlaku satu hari (3 shift). Bila pekerjaan berlanjut ke shift berikutnya:'),
  ...steps([
    'Pemohon memilih shift, tanggal, dan jam, lalu klik **Minta Validasi Ulang**.',
    'HSSE dan pemilik lokasi masing-masing klik **Sahkan Validasi Ulang** setelah memeriksa kondisi area.',
  ]),
  p('Satu GWP memuat paling banyak tiga validasi ulang, sesuai tabel bagian F pada form.'),

  h2('Tahap 7. Penutupan izin'),
  ...steps([
    'Pemohon memastikan area kerja bersih dan aman, lalu klik **Lapor Pekerjaan Selesai**.',
    'HSSE memeriksa area dan klik **Sahkan Penyelesaian**.',
    'Pemilik lokasi memeriksa area dan klik **Sahkan Penyelesaian**. Status menjadi **Selesai**.',
  ]),
  p('Bila area belum aman atau belum bersih, HSSE atau pemilik lokasi mengembalikan izin ke status Izin Berlaku dengan catatan hal yang harus dibereskan.'),

  h1('6. Dikembalikan atau ditolak'),
  bullet('**Dikembalikan:** HSSE dan pemilik lokasi dapat mengembalikan izin ke pemohon dengan catatan. Pemohon memperbaiki, lalu mengirim ulang.'),
  bullet('Saat mengembalikan form, HSSE dapat menambah atau mengurangi izin khusus yang diwajibkan.'),
  bullet('Bila pemilik lokasi mengembalikan izin, persetujuan HSSE batal. Form yang sudah diperbaiki diverifikasi ulang oleh HSSE.'),
  bullet('**Ditolak:** izin berhenti dengan status Ditolak. Untuk pekerjaan yang sama, pemohon mengajukan permintaan baru.'),
  bullet('Catatan pengembalian atau penolakan wajib diisi dan tampil di halaman permit.'),

  h1('7. Tanda tangan dan cetak'),
  bullet('Baris persetujuan pemilik lokasi dan pemberi izin pada form tidak diketik. Nama, jabatan, dan tanggal terisi saat orang tersebut menyetujui di aplikasi.'),
  bullet('Baris pemohon terisi dengan nama akun pemohon saat form dikirim, kecuali pemohon sudah mengetik nama penanggung jawabnya.'),
  bullet('Kolom paraf tetap kosong di aplikasi dan diisi tanda tangan basah pada lembar cetak.'),
  bullet('Setiap dokumen dalam paket (GWP, izin khusus, JSA) dapat dicetak dari daftar Dokumen Izin.'),
  bullet('Halaman permit memuat riwayat: siapa melakukan apa dan kapan.'),

  h1('8. Siapa melihat izin yang mana'),
  table([3000, 6026], ['Pengguna', 'Izin yang terlihat'], [
    ['Pemohon (role User)', 'Izin yang ia ajukan sendiri'],
    ['Pemilik lokasi', 'Izin di lokasi yang ia miliki, ditambah izin yang ia ajukan sendiri'],
    ['Admin HSE, Supervisor, Kasubag', 'Semua izin'],
  ]),
  spacer(),
  p('Draft hanya terlihat oleh pemohonnya. Izin yang sedang menunggu tindakan pengguna diberi tanda **Perlu tindakan Anda** di daftar permit.'),

  // =====================================================================
  part('Bagian B. Akun kontraktor dan Safety Induction'),

  h1('9. Registrasi akun kontraktor'),
  p('Kontraktor mendaftar sendiri. Akun baru ada setelah Admin HSE menyetujui permintaannya.', { keepNext: true }),
  flow([
    ['Kontraktor', 'Di halaman login, klik **Daftar akun kontraktor**. Mengisi data diri, nomor registrasi safety induction, dan melampirkan halaman depan serta halaman pengesahan kontrak/SPK/WO yang sudah ditandatangani.', '-'],
    ['Aplikasi', 'Memberi nomor permintaan, misalnya REQ-2026-00001.', 'Menunggu persetujuan'],
    ['Kontraktor', 'Kapan saja, klik **Cek status permintaan** di halaman login, lalu mengisi nomor permintaan dan email.', 'Menunggu persetujuan'],
    ['Admin HSE', 'Membuka Pengaturan > Master Data > **Permintaan Akun**, klik **Periksa**. Membaca data pemohon, hasil pencocokan safety induction, dan lampiran.', 'Menunggu persetujuan'],
    ['Admin HSE', '**Setujui**: akun kontraktor dibuat dan langsung bisa dipakai login.\n**Tolak**: wajib menulis alasan.', 'Disetujui\nDitolak'],
    ['Kontraktor', 'Bila disetujui, login dengan email dan password yang diisi saat mendaftar. Bila ditolak, membaca alasannya di halaman cek status, memperbaiki, lalu mendaftar lagi.', '-'],
  ]),
  spacer(),
  h2('Yang diisi kontraktor'),
  table([3000, 6026], ['Isian', 'Keterangan'], [
    ['Nama perusahaan, nama lengkap, No. HP', 'Wajib'],
    ['NIK', 'Wajib, 16 angka sesuai KTP. Dipakai untuk mencocokkan dengan register safety induction'],
    ['Email dan password', 'Wajib. Password paling sedikit 8 karakter. Email dipakai untuk login dan cek status'],
    ['Nomor registrasi safety induction', 'Wajib, misalnya 112/INL/ID-SI/VII/2025'],
    ['Halaman depan dan pengesahan kontrak/SPK/WO', 'Wajib, satu file'],
    ['Lampiran lain', 'Opsional, paling banyak 5 file'],
    ['Tempat dan tanggal lahir, jabatan, username', 'Opsional'],
  ]),
  spacer(),
  p('Lampiran berupa PDF, JPG, atau PNG, paling besar 5 MB per file. Lampiran hanya bisa dibuka Admin HSE dari layar permintaan.'),

  h2('Pencocokan nomor safety induction'),
  p('Setiap kali permintaan dibuka, nomor registrasi yang diisi kontraktor dicocokkan dengan register Safety Induction:'),
  table([3000, 6026], ['Hasil', 'Arti'], [
    ['Induction berlaku', 'Nomor ada di register, atas NIK yang sama, dan belum habis masa berlakunya'],
    ['Induction kedaluwarsa', 'Nomor ada dan NIK sama, tetapi masa berlakunya sudah habis'],
    ['No. Reg milik orang lain', 'Nomor ada, tetapi tercatat atas NIK lain'],
    ['No. Reg tidak ditemukan', 'Nomor belum ada di register'],
  ]),
  spacer(),
  p('Hasil ini peringatan untuk Admin HSE, bukan penolakan otomatis: register bisa saja belum diisi. Riwayat seluruh induction NIK tersebut ikut tampil di layar permintaan.'),
  p('Admin HSE tetap bisa membuat akun kontraktor secara langsung di Pengaturan > Master Data > Users, misalnya untuk pekerja tanpa KTP.'),

  h1('10. Safety Induction'),
  p('Menu **Safety Induction** adalah register induction yang dikelola Admin HSE. Satu baris mencatat satu kali induction: No. Reg, nama, NIK, kontraktor, tanggal induction, dan berlaku sampai. Orang yang mengikuti induction dua kali punya dua baris dengan No. Reg berbeda.'),
  h2('Mencatat induction'),
  ...steps([
    'Buka menu **Safety Induction**, klik **Catat Induction**.',
    'Isi nama, NIK, kontraktor, dan tanggal induction.',
    'Tentukan masa berlaku dengan tombol **6 bulan** atau **1 tahun**, atau isi tanggal berlaku sampai secara langsung.',
    'Periksa No. Reg. Aplikasi mengisi nomor berikutnya menurut pola register (134/INL/ID-SI/VIII/2025): nomor urut berlanjut dalam satu tahun, bulan mengikuti tanggal induction. Nomor ini bisa diganti.',
    'Klik **Simpan**.',
  ]),
  p('Register yang sudah ada di Excel dimasukkan lewat **Impor Excel**. Kolom yang dibaca: No. Reg, Nama, NIK, Kontraktor, Tanggal Induction, Berlaku sampai. No. Reg yang sudah ada diperbarui, yang belum ada ditambahkan.'),
  h2('Masa berlaku'),
  table([3000, 6026], ['Status', 'Arti'], [
    ['Berlaku', 'Masa berlaku masih lebih dari 30 hari'],
    ['Segera habis', 'Masa berlaku habis dalam 30 hari. Hari terakhir masih dihitung berlaku'],
    ['Kedaluwarsa', 'Masa berlaku sudah lewat'],
  ]),
  spacer(),
  h2('Riwayat per orang'),
  p('Kolom **Induction ke** menunjukkan urutan induction orang itu, misalnya "2 dari 2". Klik kolom tersebut untuk melihat seluruh induction NIK itu, dari yang pertama, lengkap dengan No. Reg dan masa berlaku masing-masing.'),

  // =====================================================================
  part('Bagian C. Laporan keselamatan'),

  h1('11. Safety Patrol'),
  p('Safety Patrol diisi karyawan, apa pun rolenya. Akun kontraktor tidak mengisi Safety Patrol.', { keepNext: true }),
  flow([
    ['Pelapor (karyawan)', 'Buka menu **Safety Patrol**, klik **Buat Laporan Baru**. Mengisi tanggal, waktu, kategori patrol, lokasi, observer, auditee, dan leader; mencentang temuan pada tiap kelompok checklist; menulis hasil observasi; bila perlu tindakan, mengisi tindakan perbaikan dan batas waktunya; melampirkan foto.', 'Menunggu'],
    ['Audit', 'Membuka laporan, klik **Review Laporan**, lalu **Setujui** atau **Tolak** dengan catatan.', 'Menunggu'],
    ['Admin HSE atau Kasubag', 'Membuka laporan, klik **Review Laporan**, lalu **Setujui** atau **Tolak** dengan catatan.', 'Menunggu'],
    ['Aplikasi', 'Setelah Audit dan Admin HSE/Kasubag sama-sama menyetujui, laporan ditutup.', 'Selesai'],
  ]),
  spacer(),
  bullet('Urutan review bebas: Audit boleh lebih dulu atau belakangan.'),
  bullet('Bila salah satu menolak, laporan tetap **Menunggu**. Pelapor memperbaiki laporannya; setelah diubah, laporan kembali menunggu review dari pihak yang menolak. Persetujuan pihak lain tetap berlaku.'),
  bullet('Pelapor dapat mengubah atau menghapus laporannya selama masih Menunggu. Admin HSE dapat mengubah atau menghapus kapan saja.'),
  bullet('Laporan dicetak dari halaman detail dengan **Cetak Laporan**. Admin HSE dan Kasubag dapat mengekspor PDF.'),
  bullet('Pelapor ber-role User hanya melihat laporannya sendiri.'),

  h1('12. Safety Behavior Observation'),
  p('Safety Behavior Observation diisi semua pengguna, termasuk kontraktor. Kontraktor hanya melihat laporannya sendiri.', { keepNext: true }),
  flow([
    ['Pelapor', 'Buka menu **Safety Behavior**, klik **Buat Laporan Baru**. Mengisi tanggal, waktu, lokasi, observer, dan auditee; menandai tiap butir pengamatan sebagai **Safe** atau **At Risk**; mengisi Observation Report: kategori perilaku, aktivitas yang dilakukan, alasan berisiko, dan tindakan perbaikan; melampirkan foto.', 'Menunggu'],
    ['Audit', '**Review Laporan**, lalu **Setujui** atau **Tolak** dengan catatan.', 'Menunggu'],
    ['Admin HSE atau Kasubag', '**Review Laporan**, lalu **Setujui** atau **Tolak** dengan catatan.', 'Menunggu'],
    ['Aplikasi', 'Setelah keduanya menyetujui, laporan ditutup.', 'Selesai'],
  ]),
  spacer(),
  p('Aturan penolakan, perubahan, penghapusan, dan cetak sama dengan Safety Patrol.'),

  h1('13. Laporan Insiden'),
  p('Laporan insiden dibuat Admin HSE atau Kasubag. Menu Insiden tampil untuk kedua role itu.', { keepNext: true }),
  flow([
    ['Admin HSE atau Kasubag', 'Buka menu **Insiden**, klik **Laporkan Insiden**. Mengisi judul, jenis (Kecelakaan, Near Miss, atau Unsafe Condition), lokasi, tanggal kejadian, deskripsi, dan foto.', 'Pending (Baru)'],
    ['Admin HSE', 'Memulai penyelidikan dan mengubah status di halaman detail.', 'Investigation'],
    ['Admin HSE', 'Setelah tindakan perbaikan selesai, mengubah status.', 'Resolved (Selesai)'],
    ['Admin HSE', 'Menutup kasus.', 'Closed (Ditutup)'],
  ]),
  spacer(),
  bullet('Hanya Admin HSE yang mengubah status dan menghapus laporan.'),
  bullet('Pembuat laporan dapat mengubah isinya selama status masih Pending.'),
  bullet('Admin HSE dan Kasubag dapat mengekspor laporan ke PDF dan Excel.'),

  // =====================================================================
  part('Bagian D. Data kinerja'),

  h1('14. Man Hours'),
  p('Rekap jam kerja diisi per bulan oleh Admin HSE atau Kasubag. Satu bulan hanya punya satu rekap.'),
  ...steps([
    'Buka menu **Man Hours**, pilih tahun, klik **Isi Rekap Bulan**.',
    'Pilih bulan, lalu isi untuk INL, kontraktor, dan outsourcing: jumlah manpower, jam kerja normal, dan jam overtime. Isi juga jam cuti sakit.',
    'Simpan. Aplikasi menghitung **Total Jam Kerja** (jam normal ditambah overtime) dan **Jam Kerja Aman** (total jam kerja dikurangi cuti sakit).',
  ]),
  p('Rekap bisa diubah, dihapus, dan diekspor ke Excel. Angka jam kerja aman tampil di dashboard.'),

  h1('15. HSSE KPI Performance'),
  p('Indikator kinerja HSSE diisi Admin HSE per minggu.'),
  ...steps([
    'Buka menu **HSSE KPI Performance**, tambah data.',
    'Isi nama minggu dan periodenya (tanggal mulai dan selesai).',
    'Isi jumlah tiap indikator. **Lagging**: Fatality, LTI, RWDC, MTC, FAC, Near Miss, Environmental Incident, Property Damage, Customer Formal Complaint. **Leading**: kegiatan seperti HSE Management Visit, Joint Safety Patrol, Toolbox Meeting, Emergency Drill, HSE Induction, dan HSE Training.',
    'Simpan. Aplikasi menjumlahkan per bulan dalam satu tahun dan menampilkannya di samping target tiap indikator.',
  ]),

  // =====================================================================
  part('Bagian E. Pengaturan'),

  h1('16. Master data dan pilihan dropdown'),
  table([2300, 3363, 3363], ['Data', 'Sumber', 'Dikelola di'], [
    ['Karyawan', 'Portal InTes. Akun terbentuk saat karyawan pertama kali masuk', 'InTes'],
    ['Departemen', 'Unit organisasi InTes. Teks lain bisa diketik langsung, misalnya nama CV', 'InTes'],
    ['Lokasi dan pemilik lokasi', 'Master Data HSSE. Pemilik dipilih dari karyawan InTes', 'Pengaturan > Master Data > Lokasi'],
    ['Peralatan, Bahaya, Kategori Patrol', 'Master Data HSSE', 'Pengaturan > Master Data > Referensi'],
    ['APD', 'Inventaris stok dan kadaluarsa APD', 'Pengaturan > Master Data > APD'],
  ]),
  spacer(),
  p('Semua dropdown di atas bisa dicari. Untuk Peralatan, Bahaya, dan Kategori Patrol, pengisi form dapat menambah pilihan yang belum ada langsung dari dropdown. Lokasi hanya dapat ditambah Admin HSE, karena lokasi baru belum punya pemilik lokasi.'),

  h1('17. Kustomisasi form'),
  p('Admin HSE mengubah isi form di Pengaturan > Master Data > **Kustomisasi Form**. Pilih form di bagian atas; daftar checklist dan field tambahan form itu tampil di bawahnya.'),
  table([2800, 6226], ['Form', 'Yang bisa diubah'], [
    ['Safety Patrol, Safety Behavior', 'Kategori (tambah, ganti nama, urutkan, nonaktifkan) dan butir tiap kategori'],
    ['GWP', 'Daftar check pemohon, daftar check HSSE, dan daftar APD'],
    ['HWP', 'Analisa bahaya (tiga kolom), PPE, peralatan lainnya, dan persyaratan lainnya'],
    ['CSE', 'Persyaratan yang diisi pemberi izin'],
    ['ELP', 'Isolasi checklist'],
    ['EWP', 'Bahaya-bahaya terkait'],
    ['RWP', 'Checklist radiografi, potensi bahaya, pencegahan, dan PPE'],
    ['WHP', 'Checklist ketinggian, pengamat safety, inspeksi peralatan, dan rencana penyelamatan'],
    ['Verifikasi HSSE', 'Butir yang wajib dicentang HSSE sebelum menyetujui tiap jenis izin'],
    ['Semua form, termasuk LWP', 'Field tambahan: teks, angka, tanggal, centang, atau pilihan'],
  ]),
  spacer(),
  h2('Mengubah butir checklist'),
  ...steps([
    'Pilih form. Pada daftar yang ingin diubah, ketik ulang teks butir, pindahkan dengan panah naik/turun, atau hapus dengan tanda silang.',
    'Untuk butir baru, ketik di kolom **Butir baru** lalu klik **Tambah**.',
    'Klik **Simpan**. Daftar yang sudah diubah diberi tanda "Sudah diubah dari bawaan" dan bisa dikembalikan dengan tombol **Kembalikan ke bawaan**.',
  ]),
  p('Pada Safety Patrol dan Safety Behavior, **Tambah kategori** membuat kelompok checklist baru. Kategori bisa diganti namanya, diurutkan, dan dinonaktifkan. Kategori bawaan tidak bisa dihapus, hanya dinonaktifkan.'),
  h2('Menambah field'),
  ...steps([
    'Pada bagian **Field tambahan**, klik **Tambah field**.',
    'Isi nama field dan pilih jenis isiannya. Untuk jenis pilihan, tulis pilihannya satu per baris, atau ambil dari master data (Lokasi, Departemen, Peralatan, Bahaya, Kategori Patrol, APD).',
    'Simpan. Field muncul di form pada bagian **Informasi Tambahan**, juga di halaman detail dan cetakan.',
  ]),
  h2('Aturan'),
  bullet('Perubahan berlaku untuk dokumen yang diisi setelahnya. Izin dan laporan yang sudah diisi tetap menampilkan daftar seperti saat diisi, di layar maupun di cetakan.'),
  bullet('Butir dikenali dari teksnya. Mengganti teks sebuah butir berarti butir itu menjadi butir baru untuk dokumen berikutnya.'),
  bullet('Susunan form resmi, nomor dokumen, baris tanda tangan, dan alur persetujuan tidak berubah.'),
  bullet('HSSE hanya bisa menyetujui izin setelah semua butir verifikasi untuk setiap izin dalam paket dicentang.'),
  bullet('Belum bisa diubah dari menu ini: pertanyaan Ya/Tidak pada LWP, tabel kewaspadaan pada EWP, dan kolom JSA.'),


  h1('18. Siapa membuka menu apa'),
  table([2626, 1000, 1150, 1000, 900, 1150, 1200], ['Menu', 'Admin HSE', 'Supervisor', 'Kasubag', 'Audit', 'Karyawan (User)', 'Kontraktor'], [
    ['Dashboard', 'Ya', 'Ya', 'Ya', 'Ya', 'Ya', 'Ya'],
    ['Permit / Izin Kerja', 'Ya', 'Ya', 'Ya', '-', 'Ya', 'Ya'],
    ['Insiden', 'Ya', '-', 'Ya', '-', '-', '-'],
    ['Man Hours', 'Ya', '-', 'Ya', '-', '-', '-'],
    ['Safety Patrol', 'Ya', 'Ya', 'Ya', 'Ya', 'Ya', '-'],
    ['Safety Behavior', 'Ya', 'Ya', 'Ya', 'Ya', 'Ya', 'Ya'],
    ['Safety Induction', 'Ya', '-', '-', '-', '-', '-'],
    ['HSSE KPI Performance', 'Ya', '-', '-', '-', '-', '-'],
    ['Master Data', 'Ya', '-', '-', '-', '-', '-'],
  ]),
  spacer(),
  p('Pemilik lokasi adalah karyawan ber-role User yang terdaftar sebagai pemilik suatu lokasi. Ia memakai menu Permit / Izin Kerja untuk menyetujui izin di lokasinya.'),

  h1('19. Yang diatur Admin HSE'),
  table([3400, 5626], ['Pengaturan', 'Tempat'], [
    ['Pemilik lokasi tiap lokasi', 'Pengaturan > Master Data > Lokasi > Atur Pemilik'],
    ['Permintaan akun kontraktor (setujui, tolak)', 'Pengaturan > Master Data > Permintaan Akun'],
    ['Akun kontraktor (buat, nonaktifkan)', 'Pengaturan > Master Data > Users'],
    ['Reset password', 'Pengaturan > Master Data > Users > Edit, isi kolom Password'],
    ['Role pengguna (Admin, Supervisor, Audit, Kasubag)', 'Pengaturan > Master Data > Users > Edit'],
    ['Register safety induction', 'Menu Safety Induction'],
    ['Pilihan Peralatan, Bahaya, Kategori Patrol', 'Pengaturan > Master Data > Referensi'],
    ['Butir checklist dan field tambahan tiap form', 'Pengaturan > Master Data > Kustomisasi Form'],
  ]),
  spacer(),
  p('Role diatur di HSSE, bukan di InTes. Karyawan yang baru pertama kali masuk mendapat role User.'),
];

const numbered = (reference) => ({
  reference,
  levels: [{ level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 500, hanging: 300 } } } }],
});

const doc = new Document({
  creator: 'MS-HSSE',
  title: 'Alur Izin Kerja dan Proses Lain MS-HSSE',
  styles: {
    default: {
      document: { run: { font: FONT, size: 22 } },
      title: { run: { font: FONT, size: 40, bold: true, color: ACCENT }, paragraph: { spacing: { before: 0, after: 80 }, keepNext: true } },
      heading1: { run: { font: FONT, size: 28, bold: true, color: ACCENT }, paragraph: { spacing: { before: 320, after: 140 }, keepNext: true } },
      heading2: { run: { font: FONT, size: 23, bold: true, color: '262626' }, paragraph: { spacing: { before: 220, after: 100 }, keepNext: true } },
    },
  },
  numbering: {
    config: [
      { reference: 'bullets', levels: [{ level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 500, hanging: 300 } } } }] },
      ...stepLists.map(numbered),
    ],
  },
  sections: [{
    properties: { page: { margin: { top: 1440, bottom: 1440, left: 1440, right: 1440 } } },
    footers: {
      default: new Footer({
        children: [new Paragraph({
          alignment: AlignmentType.CENTER,
          children: [
            new TextRun({ text: 'Alur Izin Kerja dan Proses Lain MS-HSSE  ·  Halaman ', font: FONT, size: 16, color: '7F7F7F' }),
            new TextRun({ children: [PageNumber.CURRENT], font: FONT, size: 16, color: '7F7F7F' }),
          ],
        })],
      }),
    },
    children,
  }],
});

// docx-js adds a "restart at 1" override to every list. Each list here already has
// its own definition, and Word renders the override as "1, 1, 2, 3" on some lists.
Packer.toBuffer(doc)
  .then((buffer) => JSZip.loadAsync(buffer))
  .then(async (zip) => {
    const xml = await zip.file('word/numbering.xml').async('string');
    zip.file('word/numbering.xml', xml.replace(/<w:lvlOverride[^>]*>\s*<w:startOverride[^>]*\/>\s*<\/w:lvlOverride>/g, ''), { createFolders: false });
    return zip.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE' });
  })
  .then((buffer) => {
    fs.writeFileSync(process.argv[2], buffer);
    console.log('written', process.argv[2], buffer.length);
  });
