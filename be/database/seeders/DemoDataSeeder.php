<?php

namespace Database\Seeders;

use App\Http\Controllers\PermitController;
use App\Http\Controllers\SafetyBehaviorController;
use App\Http\Controllers\SafetyPatrolController;
use App\Models\Apd;
use App\Models\FormList;
use App\Models\Location;
use App\Models\MasterBahaya;
use App\Models\MasterChecklist;
use App\Models\MasterKategoriPatrol;
use App\Models\MasterPeralatan;
use App\Models\MasterPermitField;
use App\Models\MasterPersonil;
use App\Models\MasterRisiko;
use App\Models\Permit;
use App\Models\SafetyBehavior;
use App\Models\SafetyPatrol;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Demo data: one account per role, and a permit in every stage and case of the
 * flow, plus safety patrol and safety behavior reports in every review state,
 * an APD inventory, the reference lists behind the form dropdowns, and (through
 * DemoInductionSeeder) safety induction records and contractor account requests.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *   php artisan db:seed --class=DemoDataPurgeSeeder     (remove it again)
 *
 * Permits and safety reports are produced by calling the real controllers as
 * the right actor, so they are exactly what using the application would have
 * produced.
 * Running it again replaces the previous demo data.
 */
class DemoDataSeeder extends Seeder
{
    /** Demo accounts are recognised by this email domain. */
    const EMAIL_DOMAIN = '@demo.test';

    /** Demo locations are recognised by this prefix, so real locations are never touched. */
    const LOCATION_PREFIX = 'Demo - ';

    /** Demo master data carries the same prefix, so it shows as demo in every list and dropdown. */
    const MASTER_PREFIX = 'Demo - ';

    /** Master tables this seeder fills, with the column that carries the prefix. */
    const MASTER_MODELS = [
        Apd::class => 'nama',
        MasterPeralatan::class => 'nama',
        MasterBahaya::class => 'nama',
        MasterKategoriPatrol::class => 'nama',
    ];

    /**
     * Lists that left the Master Data menu. Nothing is seeded into them any
     * more; they are only here so demo rows of an earlier run still get removed.
     */
    const RETIRED_MASTER_MODELS = [
        MasterPersonil::class => 'nama',
        MasterRisiko::class => 'nama',
        MasterChecklist::class => 'item',
    ];

    private Carbon $clock;

    /** The real "now", taken before the clock is moved around. */
    private Carbon $realNow;

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, Location> */
    private array $locations = [];

    /** @var array<int, array{string, string, string}> */
    private array $summary = [];

    public function run()
    {
        $password = self::demoPassword();
        $this->realNow = Carbon::now('Asia/Jakarta');

        self::purge();
        $this->seedUsers($password);
        $this->seedLocations();
        $this->seedMasterData();
        $this->seedFormCustomization();

        try {
            $this->seedPermits();
            $this->seedSafetyReports();
        } finally {
            Carbon::setTestNow();
        }

        $registrations = (new DemoInductionSeeder())->seed($password, $this->users['hse']);

        if ($this->command) {
            $this->command->info('Akun demo (password: ' . $password . ')');
            $this->command->table(['Email', 'Peran'], collect($this->users)->map(fn (User $u, string $key) => [
                $u->email, $u->name,
            ])->values()->all());
            $this->command->info('Izin kerja demo');
            $this->command->table(['No. Permit', 'Status', 'Kasus'], $this->summary);
            $this->command->info('Master data demo (awalan "' . trim(self::MASTER_PREFIX) . '")');
            $this->command->table(['Tabel', 'Jumlah'], collect(self::MASTER_MODELS)->map(fn (string $column, string $model) => [
                (new $model())->getTable(), $model::where($column, 'like', self::MASTER_PREFIX . '%')->count(),
            ])->values()->all());
            $this->command->info('Safety induction demo: ' . $registrations['inductions'] . ' catatan');
            $this->command->info('Permintaan akun kontraktor demo');
            $this->command->table(['No. Permintaan', 'Email', 'Status', 'Kasus'], $registrations['requests']);
        }
    }

    /** Remove everything this seeder created. */
    public static function purge(): void
    {
        DemoInductionSeeder::purge();

        self::purgeUsers(User::where('email', 'like', '%' . self::EMAIL_DOMAIN)->pluck('id')->all());
        Location::where('name', 'like', self::LOCATION_PREFIX . '%')->get()->each->delete();

        foreach (self::MASTER_MODELS + self::RETIRED_MASTER_MODELS as $model => $column) {
            $model::where($column, 'like', self::MASTER_PREFIX . '%')->delete();
        }

        // The demo category and extra field of Kustomisasi Form. Shipped lists are never touched.
        FormList::where('is_default', false)->where('title', 'like', self::MASTER_PREFIX . '%')->delete();
        MasterPermitField::where('field_label', 'like', self::MASTER_PREFIX . '%')->delete();
    }

    /** Remove accounts together with the permits and safety reports they made. */
    public static function purgeUsers(array $userIds): void
    {
        if (!$userIds) {
            return;
        }

        // Special permits go with their GWP (foreign key cascade).
        Permit::whereIn('user_id', $userIds)->whereNull('parent_id')->get()->each->delete();
        SafetyPatrol::whereIn('user_id', $userIds)->delete();
        SafetyBehavior::whereIn('user_id', $userIds)->delete();
        User::whereIn('id', $userIds)->get()->each(function (User $user) {
            $user->tokens()->delete();
            $user->delete();
        });
    }

    /**
     * The demo accounts share one known password. On a production server that
     * would hand out an admin login, so there it must be chosen explicitly.
     */
    public static function demoPassword(): string
    {
        $password = env('DEMO_PASSWORD');

        if (!$password && app()->environment('production')) {
            throw new RuntimeException(
                'Di server produksi, tentukan password akun demo lewat DEMO_PASSWORD, misalnya: '
                . 'DEMO_PASSWORD=... php artisan db:seed --class=' . class_basename(static::class) . ' --force'
            );
        }

        return $password ?: 'demo12345';
    }

    // ------------------------------------------------------------------
    // Accounts and locations
    // ------------------------------------------------------------------

    private function seedUsers(string $password): void
    {
        $accounts = [
            // key => [name, role, extra attributes]
            'hse' => ['Demo Admin HSSE', 'admin', ['jabatan' => 'HSSE Officer', 'departemen' => 'HSSE', 'employee_id' => 'demo-emp-hse']],
            // The NIK ties the account to its record in the safety induction register (DemoInductionSeeder).
            'kontraktor' => ['Demo Kontraktor (Pemohon)', 'user', ['tipe_akun' => 'kontraktor', 'perusahaan' => 'CV Maju Jaya Teknik', 'jabatan' => 'Foreman', 'departemen' => 'CV Maju Jaya Teknik', 'nik' => DemoInductionSeeder::CONTRACTOR_NIK]],
            'karyawan' => ['Demo Karyawan (Pemohon)', 'user', ['jabatan' => 'Teknisi Maintenance', 'departemen' => 'Maintenance', 'employee_id' => 'demo-emp-karyawan']],
            'pemilik' => ['Demo Pemilik Lokasi Refinery', 'user', ['jabatan' => 'Supervisor Refinery', 'departemen' => 'Refinery', 'employee_id' => 'demo-emp-pemilik-1']],
            'pemilik2' => ['Demo Pemilik Lokasi Tank Farm', 'user', ['jabatan' => 'Leader Tank Farm', 'departemen' => 'Tank Farm', 'employee_id' => 'demo-emp-pemilik-2']],
            'supervisor' => ['Demo Supervisor', 'supervisor', ['jabatan' => 'Supervisor Produksi', 'departemen' => 'Produksi', 'employee_id' => 'demo-emp-supervisor']],
            'audit' => ['Demo Audit', 'audit', ['jabatan' => 'Auditor Internal', 'departemen' => 'Audit', 'employee_id' => 'demo-emp-audit']],
            'kasubag' => ['Demo Kasubag', 'kasubag', ['jabatan' => 'Kasubag', 'departemen' => 'Sistem & IT', 'employee_id' => 'demo-emp-kasubag']],
        ];

        foreach ($accounts as $key => [$name, $role, $extra]) {
            $this->users[$key] = User::create($extra + [
                'name' => $name,
                'username' => 'demo_' . $key,
                'email' => $key . self::EMAIL_DOMAIN,
                'password' => Hash::make($password),
                'role' => $role,
                'tipe_akun' => 'karyawan',
                'is_active' => true,
            ]);
        }
    }

    private function seedLocations(): void
    {
        $locations = [
            // key => [name, owner account keys]
            'refinery' => ['Refinery', ['pemilik']],
            // Two owners: either of them can approve.
            'tankfarm' => ['Tank Farm', ['pemilik', 'pemilik2']],
            // No owner: the supervisor role approves.
            'workshop' => ['Workshop Maintenance', []],
        ];

        foreach ($locations as $key => [$name, $owners]) {
            $location = Location::create(['name' => self::LOCATION_PREFIX . $name]);
            foreach ($owners as $owner) {
                $user = $this->users[$owner];
                $location->owners()->create([
                    'employee_id' => $user->employee_id,
                    'nama' => $user->name,
                    'jabatan' => $user->jabatan,
                    'unit' => $user->departemen,
                    'email' => $user->email,
                ]);
            }
            $this->locations[$key] = $location;
        }
    }

    // ------------------------------------------------------------------
    // Master data: APD inventory and the reference lists behind the dropdowns
    // ------------------------------------------------------------------

    private function seedMasterData(): void
    {
        $prefix = self::MASTER_PREFIX;
        $today = $this->realNow->copy()->startOfDay();

        // APD: one item for every stock and expiry state the APD tab, the
        // dashboard and the expiry report tell apart.
        $apd = [
            // [kode, nama, stok, satuan, tanggal kadaluarsa, status]
            ['DEMO-APD-01', 'Helmet', 120, 'Pcs', null, 'aktif'],
            ['DEMO-APD-02', 'Safety shoes', 45, 'Pasang', null, 'aktif'],
            ['DEMO-APD-03', 'Safety Harness', 12, 'Unit', $today->copy()->addMonths(8), 'aktif'],
            // Out of stock.
            ['DEMO-APD-04', 'Sarung tangan', 0, 'Pasang', null, 'aktif'],
            // Past its date and marked so.
            ['DEMO-APD-05', 'Masker respirator', 30, 'Pcs', $today->copy()->subDays(20), 'kadaluarsa'],
            // Past its date but still marked active: only the expiry report catches it.
            ['DEMO-APD-06', 'Goggle', 8, 'Pcs', $today->copy()->subDays(3), 'aktif'],
            ['DEMO-APD-07', 'Ear Muff', 15, 'Pcs', null, 'nonaktif'],
        ];
        foreach ($apd as [$kode, $nama, $stok, $satuan, $kadaluarsa, $status]) {
            Apd::create([
                'kode' => $kode, 'nama' => $prefix . $nama, 'stok' => $stok, 'satuan' => $satuan,
                'tanggal_kadaluarsa' => $kadaluarsa ? $kadaluarsa->toDateString() : null, 'status' => $status,
            ]);
        }

        // The RWP form picks its equipment from this list.
        $peralatan = [
            // [nama, tipe, spesifikasi]
            ['Kamera gamma Ir-192', 'Radiografi', 'Sumber isotop Iridium-192'],
            ['Pesawat X-ray portabel', 'Radiografi', 'Tabung sinar-X dengan panel kendali jarak jauh'],
            ['Surveymeter', 'Alat ukur radiasi', 'Pengukur laju dosis di batas area'],
            ['Multi gas detector', 'Alat ukur gas', 'O2, LEL, CO, H2S'],
            ['Mesin las SMAW', 'Pengelasan', 'Las busur listrik elektroda terbungkus'],
            ['Gerinda tangan', 'Perkakas listrik', 'Dilengkapi pelindung batu gerinda'],
            ['Scaffolding', 'Akses ketinggian', 'Dipasang dan diperiksa scaffolder'],
        ];
        foreach ($peralatan as [$nama, $tipe, $spesifikasi]) {
            MasterPeralatan::create(['nama' => $prefix . $nama, 'tipe' => $tipe, 'spesifikasi' => $spesifikasi]);
        }

        // The JSA "identifikasi bahaya" dropdown. The first three are the ones
        // the demo JSA uses (see jsaRows).
        $bahaya = [
            // [nama, kategori, deskripsi]
            ['Energi tersimpan', 'Fisik', 'Tekanan, listrik, atau panas yang tersisa di peralatan'],
            ['Mekanis', 'Fisik', 'Terjepit, tertimpa, terpotong, atau terkena benda terlempar'],
            ['Housekeeping', 'Lingkungan kerja', 'Material, alat, atau ceceran yang tertinggal di area kerja'],
            ['Listrik', 'Fisik', 'Sengatan listrik atau busur api'],
            ['Kebakaran dan ledakan', 'Fisik', 'Percikan api atau panas di dekat bahan mudah terbakar'],
            ['Jatuh dari ketinggian', 'Fisik', 'Orang atau benda jatuh saat bekerja di ketinggian'],
            ['Atmosfer berbahaya', 'Kimia', 'Kekurangan oksigen, gas beracun, atau gas mudah terbakar di ruang terbatas'],
            ['Bahan kimia', 'Kimia', 'Kontak, terhirup, atau tumpahan bahan kimia'],
            ['Radiasi', 'Fisik', 'Paparan radiasi pengion saat pekerjaan radiografi'],
            ['Ergonomi', 'Ergonomi', 'Mengangkat beban secara manual dan posisi kerja janggal'],
        ];
        foreach ($bahaya as [$nama, $kategori, $deskripsi]) {
            MasterBahaya::create(['nama' => $prefix . $nama, 'kategori' => $kategori, 'deskripsi' => $deskripsi]);
        }

        // The Safety Patrol form picks its category from this list.
        foreach (['APD', 'Housekeeping', 'Prosedur kerja', 'Peralatan dan perkakas', 'Kondisi lingkungan'] as $nama) {
            MasterKategoriPatrol::create(['nama' => $prefix . $nama]);
        }
    }

    // ------------------------------------------------------------------
    // Kustomisasi Form: a category and an extra field admin HSE added
    // ------------------------------------------------------------------

    /** Key of the Safety Patrol category the demo adds, and name of the extra field. */
    const DEMO_CATEGORY = 'demo_kendaraan_alat_berat';
    const DEMO_FIELD = 'extra_demo_kondisi_cuaca';

    private function seedFormCustomization(): void
    {
        // The shipped lists are in the table from the migration; a fresh test database has them too.
        FormList::seedDefaults();

        FormList::create([
            'form' => 'safety_patrol',
            'key' => self::DEMO_CATEGORY,
            'title' => self::MASTER_PREFIX . 'Kendaraan dan Alat Berat',
            'items' => [
                'Forklift melaju melebihi batas kecepatan area',
                'Operator tidak memakai sabuk pengaman',
                'Alat berat beroperasi tanpa pemandu (signalman)',
            ],
            'meta' => ['lainnya' => true],
            'urutan' => (int) FormList::where('form', 'safety_patrol')->max('urutan') + 1,
            'is_active' => true,
            'is_default' => false,
        ]);

        MasterPermitField::create([
            'permit_type' => 'safety_patrol',
            'field_name' => self::DEMO_FIELD,
            'field_label' => self::MASTER_PREFIX . 'Kondisi cuaca',
            'field_type' => 'dropdown',
            'options' => ['Cerah', 'Berawan', 'Hujan'],
            'is_required' => false,
            'urutan' => 1,
        ]);
    }

    // ------------------------------------------------------------------
    // Permits: every stage and every way a permit can get there
    // ------------------------------------------------------------------

    private function seedPermits(): void
    {
        // --- draft
        $this->startAt(0, '07:10');
        $id = $this->request('kontraktor', 'refinery', 'Penggantian gasket flange line CPO', 'Membuka flange, mengganti gasket, mengencangkan kembali.', 'Kunci pas, torque wrench, gasket baru', false);
        $this->note($id, 'Draft, belum diajukan');

        $this->startAt(1, '08:00');
        $id = $this->request('kontraktor', 'tankfarm', 'Pembersihan tangki timbun', 'Pembersihan endapan di dalam tangki timbun.', 'Pompa lumpur, selang, blower');
        $this->review($id, 'return', [], true, 'Sebutkan nomor tangki dan jalur masuknya. Lampirkan juga rencana ventilasi.');
        $this->note($id, 'Draft, dikembalikan HSSE dari tahap pemeriksaan');

        // --- submitted
        $this->startAt(0, '07:30');
        $id = $this->request('karyawan', 'refinery', 'Perbaikan pompa transfer P-101', 'Membongkar pompa, mengganti mechanical seal, memasang kembali.', 'Kunci pas, bearing puller, chain block');
        $this->note($id, 'Menunggu pemeriksaan HSSE');

        // --- need_forms
        $this->startAt(0, '06:45');
        $id = $this->request('kontraktor', 'refinery', 'Pengelasan support pipa steam', 'Memotong support lama dan mengelas support baru pada jalur steam.', 'Mesin las, gerinda, blender potong');
        $this->review($id, 'require', ['hwp'], true, 'Siapkan fire watcher dan APAR di lokasi.');
        $this->note($id, 'Pemohon melengkapi form, belum ada yang diisi (HWP + JSA)');

        $this->startAt(1, '09:00');
        $id = $this->request('kontraktor', 'tankfarm', 'Inspeksi dalam tangki deodorizer', 'Masuk ke dalam tangki untuk inspeksi visual dan pengukuran ketebalan dinding.', 'Lampu explosion proof, thickness gauge, tripod');
        $this->review($id, 'require', ['cse', 'whp'], true);
        $this->fill($id, true, true, []);
        $this->note($id, 'Pemohon melengkapi form, sebagian sudah diisi (GWP dan JSA sudah, CSE dan WHP belum)');

        $this->startAt(1, '07:15');
        $id = $this->request('karyawan', 'refinery', 'Penggantian kabel panel MCC', 'Mengganti kabel power dari panel MCC ke motor blower.', 'Tang kabel, megger, multimeter');
        $this->review($id, 'require', ['elp'], true);
        $this->fill($id);
        $this->submitForms($id);
        $this->verify($id, 'return', 'JSA belum mencantumkan bahaya sengatan listrik. Panel berada di platform, jadi izin ketinggian ikut diwajibkan.', ['elp', 'whp']);
        $this->note($id, 'Pemohon melengkapi form, dikembalikan HSSE saat verifikasi (izin WHP ditambahkan)');

        $this->startAt(2, '08:30');
        $id = $this->request('kontraktor', 'refinery', 'Pengecatan struktur pipe rack', 'Membersihkan karat dan mengecat ulang struktur pipe rack.', 'Scaffolding, sikat kawat, kuas, cat');
        $this->review($id, 'require', ['whp'], true);
        $this->fill($id);
        $this->submitForms($id);
        $this->verify($id, 'approve');
        $this->ownerDecide($id, 'pemilik', 'return', 'Jadwal bentrok dengan loading minyak. Geser ke shift 2.');
        $this->note($id, 'Pemohon melengkapi form, dikembalikan pemilik lokasi');

        // --- forms_submitted
        $this->startAt(0, '06:30');
        $id = $this->request('kontraktor', 'tankfarm', 'Pemotongan plat lantai platform', 'Memotong plat lantai yang keropos dan memasang plat baru.', 'Blender potong, mesin las, gerinda');
        $this->review($id, 'require', ['hwp'], true);
        $this->fill($id);
        $this->submitForms($id);
        $this->note($id, 'Menunggu verifikasi HSSE (GWP + HWP + JSA)');

        $this->startAt(0, '07:00');
        $id = $this->request('karyawan', 'workshop', 'Pembersihan saluran drainase', 'Mengangkat endapan dan sampah dari saluran drainase workshop.', 'Sekop, gerobak dorong');
        $this->review($id, 'require', [], false, 'Cukup GWP. JSA tidak diwajibkan.');
        $this->fill($id);
        $this->submitForms($id);
        $this->note($id, 'Menunggu verifikasi HSSE (GWP saja, tanpa izin khusus dan tanpa JSA)');

        // --- hse_approved
        $this->startAt(0, '06:15');
        $id = $this->request('kontraktor', 'refinery', 'Perbaikan valve steam header', 'Mengganti packing valve dan mengelas bonnet yang bocor.', 'Mesin las, kunci pipa, packing');
        $this->review($id, 'require', ['hwp'], true);
        $this->fill($id);
        $this->submitForms($id);
        $this->verify($id, 'approve', 'Pastikan header sudah diisolasi dan didinginkan.');
        $this->note($id, 'Menunggu persetujuan pemilik lokasi');

        $this->startAt(0, '06:50');
        $id = $this->request('karyawan', 'workshop', 'Perbaikan atap workshop', 'Mengganti lembaran atap yang bocor.', 'Tangga, bor, safety harness, lembaran atap');
        $this->review($id, 'require', ['whp'], true);
        $this->fill($id);
        $this->submitForms($id);
        $this->verify($id, 'approve');
        $this->note($id, 'Menunggu persetujuan, lokasi tanpa pemilik (disetujui role Supervisor)');

        // --- active
        $this->startAt(0, '06:00');
        $id = $this->approved('karyawan', 'refinery', 'Penggantian bearing motor blower', 'Melepas motor, mengganti bearing, memasang dan alignment.', 'Bearing puller, dial indicator, kunci pas', []);
        $this->note($id, 'Izin berlaku, pekerjaan baru dimulai');

        $this->startAt(1, '06:00');
        $id = $this->approved('kontraktor', 'refinery', 'Perbaikan heat exchanger E-201', 'Membuka cover, membersihkan tube, mengelas tube yang bocor.', 'Mesin las, hydrojet, chain block', ['hwp']);
        $this->tick('+9 hours');
        $this->revalidationRequest($id, 2);
        $this->note($id, 'Izin berlaku, validasi ulang shift 2 menunggu HSSE dan pemilik lokasi');

        $this->startAt(1, '06:10');
        $id = $this->approved('kontraktor', 'tankfarm', 'Pemasangan scaffolding tangki', 'Memasang scaffolding untuk akses inspeksi atap tangki.', 'Pipa scaffolding, clamp, papan', ['whp'], 'pemilik2');
        $this->tick('+9 hours');
        $this->revalidationRequest($id, 2);
        $this->revalidationApprove($id, 'hse');
        $this->note($id, 'Izin berlaku, validasi ulang sudah disahkan HSSE, menunggu pemilik lokasi');

        $this->startAt(1, '06:20');
        $id = $this->approved('karyawan', 'refinery', 'Overhaul gearbox agitator', 'Membongkar gearbox, mengganti gear dan seal, mengisi oli.', 'Chain block, kunci pas, bearing heater', []);
        $this->tick('+9 hours');
        $this->revalidationRequest($id, 2);
        $this->revalidationApprove($id, 'hse');
        $this->revalidationApprove($id, 'pemilik');
        $this->tick('+8 hours');
        $this->revalidationRequest($id, 3);
        $this->revalidationApprove($id, 'pemilik');
        $this->revalidationApprove($id, 'hse');
        $this->note($id, 'Izin berlaku, dua validasi ulang (shift 2 dan 3) sudah lengkap');

        $this->startAt(1, '06:30');
        $id = $this->approved('kontraktor', 'refinery', 'Penggantian pipa drain', 'Memotong pipa drain yang keropos dan memasang pipa baru.', 'Gerinda potong, mesin las, kunci pipa', ['hwp']);
        $this->tick('+7 hours');
        $this->reportFinish($id);
        $this->close($id, 'hse', 'return', 'Sisa potongan pipa dan kawat las masih di area. Bersihkan dulu.');
        $this->note($id, 'Izin berlaku lagi, laporan selesai dikembalikan HSSE karena area belum bersih');

        // --- closing
        $this->startAt(1, '06:40');
        $id = $this->approved('karyawan', 'tankfarm', 'Kalibrasi flow meter', 'Melepas flow meter, kalibrasi di workshop, memasang kembali.', 'Kunci pas, alat kalibrasi', []);
        $this->tick('+6 hours');
        $this->reportFinish($id);
        $this->note($id, 'Pekerjaan dilaporkan selesai, menunggu pengesahan HSSE');

        $this->startAt(2, '06:40');
        $id = $this->approved('karyawan', 'refinery', 'Perbaikan lampu penerangan area', 'Mengganti armatur dan kabel lampu penerangan area proses.', 'Tangga, tang, multimeter', ['elp']);
        $this->tick('+5 hours');
        $this->reportFinish($id);
        $this->close($id, 'hse');
        $this->note($id, 'Menunggu pengesahan pemilik lokasi (HSSE sudah mengesahkan)');

        // --- completed
        $this->startAt(4, '06:30');
        $id = $this->approved('kontraktor', 'tankfarm', 'Pengelasan nozzle tangki T-05', 'Mengelas nozzle baru pada dinding tangki kosong yang sudah dibersihkan.', 'Mesin las, gerinda, gas detector', ['hwp'], 'pemilik2');
        $this->tick('+8 hours');
        $this->reportFinish($id);
        $this->close($id, 'hse');
        $this->close($id, 'pemilik2');
        $this->note($id, 'Selesai dan diarsipkan (GWP + HWP + JSA)');

        $this->startAt(6, '06:30');
        $id = $this->approved('kontraktor', 'refinery', 'Perbaikan dalam vessel bleacher', 'Masuk vessel, mengganti agitator blade dan memperbaiki instalasi sensor.', 'Tripod, SCBA, lampu explosion proof, mesin las', ['cse', 'whp', 'elp']);
        $this->tick('+9 hours');
        $this->revalidationRequest($id, 2);
        $this->revalidationApprove($id, 'hse');
        $this->revalidationApprove($id, 'pemilik');
        $this->tick('+6 hours');
        $this->reportFinish($id);
        $this->close($id, 'hse');
        $this->close($id, 'pemilik');
        $this->note($id, 'Selesai dan diarsipkan (GWP + CSE + WHP + ELP + JSA, dengan satu validasi ulang)');

        // --- rejected
        $this->startAt(3, '08:00');
        $id = $this->request('kontraktor', 'workshop', 'Penggalian jalur kabel', 'Menggali jalur kabel baru sepanjang sisi workshop.', 'Cangkul, linggis, excavator mini');
        $this->review($id, 'reject', [], true, 'Area masih dalam investigasi insiden. Ajukan lagi setelah dinyatakan aman.');
        $this->note($id, 'Ditolak HSSE saat pemeriksaan permintaan');

        $this->startAt(3, '07:00');
        $id = $this->request('kontraktor', 'tankfarm', 'Pengangkatan motor dengan crane', 'Mengangkat motor pompa ke atas truk dengan mobile crane.', 'Mobile crane, sling, shackle');
        $this->review($id, 'require', ['lwp'], true);
        $this->fill($id);
        $this->submitForms($id);
        $this->verify($id, 'reject', 'Sertifikat crane dan SIO operator sudah kedaluwarsa.');
        $this->note($id, 'Ditolak HSSE saat verifikasi form');

        $this->startAt(2, '07:00');
        $id = $this->request('kontraktor', 'refinery', 'Radiografi sambungan las pipa', 'Pengujian radiografi pada sambungan las pipa baru.', 'Kamera radiografi, survey meter, barikade');
        $this->review($id, 'require', ['rwp'], true);
        $this->fill($id);
        $this->submitForms($id);
        $this->verify($id, 'approve');
        $this->ownerDecide($id, 'pemilik', 'reject', 'Tidak bisa dilakukan selama unit beroperasi. Tunggu jadwal shutdown.');
        $this->note($id, 'Ditolak pemilik lokasi');
    }

    /** A permit taken all the way to "izin berlaku". */
    private function approved(string $pemohon, string $location, string $judul, string $pekerjaan, string $peralatan, array $required, ?string $owner = null): int
    {
        $id = $this->request($pemohon, $location, $judul, $pekerjaan, $peralatan);
        $this->review($id, 'require', $required, true);
        $this->fill($id);
        $this->submitForms($id);
        $this->verify($id, 'approve');
        $this->ownerDecide($id, $owner ?: ($location === 'workshop' ? 'supervisor' : 'pemilik'), 'approve');

        return $id;
    }

    private function request(string $pemohon, string $location, string $judul, string $pekerjaan, string $peralatan, bool $submit = true): int
    {
        $user = $this->users[$pemohon];
        $this->tick('+7 minutes');

        $data = $this->permit($pemohon, 'store', [
            'judul' => $judul,
            'location_id' => $this->locations[$location]->id,
            'tanggal' => $this->clock->toDateString(),
            'pukul_mulai' => '08:00',
            'pukul_selesai' => '16:00',
            'departemen' => $user->perusahaan ?: $user->departemen,
            'deskripsi_pekerjaan' => $pekerjaan,
            'peralatan' => $peralatan,
            'submit' => $submit,
        ]);

        return $data['id'];
    }

    private function review(int $id, string $decision, array $required = [], bool $jsa = true, ?string $catatan = null): void
    {
        $this->tick('+40 minutes');
        $this->permit('hse', 'hseReview', [
            'decision' => $decision,
            'required_permits' => $required,
            'jsa_required' => $jsa,
            'catatan' => $catatan,
        ], $id);
    }

    /**
     * The pemohon fills the forms. $children: null = every special permit,
     * or the list of jenis to fill (an empty list leaves them all untouched).
     */
    private function fill(int $id, bool $gwp = true, bool $jsa = true, ?array $children = null): void
    {
        $permit = Permit::with('children', 'user')->findOrFail($id);
        $pemohon = $this->keyOf($permit->user);
        $this->tick('+50 minutes');

        if ($gwp) {
            $this->permit($pemohon, 'update', ['detail_data' => [
                'checklist_pemohon' => [
                    'Peralatan telah dipisahkan/di kosongkan/dibersihkan dari bekas bahan mudah terbakar/gas',
                    'Peralatan telah dipasang label/memutus aliran listrik/mengunci dengan LOTO',
                    'Petugas operasi telah menggunakan/melengkapi APD yang diperlukan',
                ],
                'ppe_checklist' => ['Helmet', 'Safety shoes', 'Seragam kerja', 'Sarung tangan', 'Goggle'],
            ]], $id);
        }

        if ($jsa && $permit->jsa_required) {
            $this->permit($pemohon, 'update', ['detail_data' => ['jsa_tahapan' => $this->jsaRows($permit)]], $id);
        }

        foreach ($permit->children as $child) {
            if ($children === null || in_array($child->jenis, $children, true)) {
                $this->permit($pemohon, 'update', ['detail_data' => $this->specialPermitForm($child->jenis, $permit)], $child->id);
            }
        }
    }

    private function submitForms(int $id): void
    {
        $this->tick('+15 minutes');
        $this->permit($this->pemohonOf($id), 'submitForms', [], $id);
    }

    private function verify(int $id, string $decision, ?string $catatan = null, ?array $required = null): void
    {
        $permit = Permit::with('children')->findOrFail($id);
        $this->tick('+45 minutes');

        $payload = ['decision' => $decision, 'catatan' => $catatan];
        if ($decision === 'approve') {
            // HSE ticks every item of the verification list of each permit in the package.
            $payload['hse_data'] = ['checklist' => collect([$permit])->merge($permit->children)
                ->mapWithKeys(fn (Permit $p) => [$p->jenis => FormList::hseVerificationItems($p->jenis)])->all()];
        }
        if ($required !== null) {
            $payload['required_permits'] = $required;
        }

        $this->permit('hse', 'hseVerify', $payload, $id);
    }

    private function ownerDecide(int $id, string $owner, string $decision, ?string $catatan = null): void
    {
        $this->tick('+35 minutes');
        $this->permit($owner, 'ownerApprove', ['decision' => $decision, 'catatan' => $catatan], $id);
    }

    private function revalidationRequest(int $id, int $shift): void
    {
        $this->permit($this->pemohonOf($id), 'requestRevalidation', [
            'shift' => (string) $shift,
            'tanggal' => $this->clock->toDateString(),
            'pukul' => $this->clock->format('H:i'),
        ], $id);
    }

    private function revalidationApprove(int $id, string $who): void
    {
        $this->tick('+20 minutes');
        $this->permit($who, 'approveRevalidation', [], $id);
    }

    private function reportFinish(int $id): void
    {
        $this->permit($this->pemohonOf($id), 'reportFinish', ['completion_data' => []], $id);
    }

    private function close(int $id, string $who, string $decision = 'approve', ?string $catatan = null): void
    {
        $this->tick('+30 minutes');
        $this->permit($who, 'close', ['decision' => $decision, 'catatan' => $catatan, 'completion_data' => []], $id);
    }

    /** The hazard types are demo rows of the Bahaya master, so the JSA dropdown shows them selected. */
    private function jsaRows(Permit $permit): array
    {
        $pic = $permit->user->name;

        return [
            [
                'id' => 'demo1', 'proses' => 'Persiapan', 'sifat' => 'non_rutin', 'tahapan' => 'Isolasi peralatan dan pemasangan LOTO',
                'deskripsi_bahaya' => 'Energi sisa (tekanan, listrik, panas) masih ada saat peralatan dibuka',
                'identifikasi_bahaya' => self::MASTER_PREFIX . 'Energi tersimpan', 'peluang' => 2, 'akibat' => 4,
                'tindakan_pengendalian' => 'Isolasi, drain, pasang LOTO, uji nol energi sebelum mulai',
                'pic' => $pic, 'supervisi' => 'Pemilik lokasi', 'keterangan' => '',
            ],
            [
                'id' => 'demo2', 'proses' => 'Pelaksanaan', 'sifat' => 'non_rutin', 'tahapan' => $permit->judul,
                'deskripsi_bahaya' => 'Terjepit, tertimpa, atau terkena percikan saat bekerja',
                'identifikasi_bahaya' => self::MASTER_PREFIX . 'Mekanis', 'peluang' => 3, 'akibat' => 3,
                'tindakan_pengendalian' => 'APD lengkap, barikade area, alat angkat sesuai kapasitas, pengawasan terus-menerus',
                'pic' => $pic, 'supervisi' => 'HSSE', 'keterangan' => '',
            ],
            [
                'id' => 'demo3', 'proses' => 'Penyelesaian', 'sifat' => 'rutin', 'tahapan' => 'Housekeeping dan pelepasan LOTO',
                'deskripsi_bahaya' => 'Sisa material dan alat tertinggal di area',
                'identifikasi_bahaya' => self::MASTER_PREFIX . 'Housekeeping', 'peluang' => 2, 'akibat' => 2,
                'tindakan_pengendalian' => 'Periksa area bersama pemilik lokasi sebelum LOTO dilepas',
                'pic' => $pic, 'supervisi' => 'Pemilik lokasi', 'keterangan' => '',
            ],
        ];
    }

    /** A few real fields of each special permit form, enough to read as a filled form. */
    private function specialPermitForm(string $jenis, Permit $gwp): array
    {
        $pemohon = $gwp->user;
        $common = ['lokasi' => $gwp->lokasi, 'tanggal' => $gwp->tanggal, 'jumlah_pekerja' => '4'];

        $forms = [
            'hwp' => [
                'pekerjaan_dilaksanakan' => $gwp->judul, 'nama_perusahaan' => $pemohon->perusahaan ?: 'PT. Industri Nabati Lestari',
                'pemohon_izin_oleh' => $pemohon->name, 'jam_mulai' => '08:00', 'jam_selesai' => '16:00',
                'equipment_tools' => 'Mesin las, gerinda, APAR 9 kg, fire blanket', 'fire_watcher_nama' => 'Petugas fire watch kontraktor',
                'mitigasi_bahaya' => 'Area dibersihkan dari bahan mudah terbakar radius 10 m, fire blanket terpasang',
                'instruksi_tambahan' => 'Fire watcher tetap di lokasi 30 menit setelah pekerjaan panas selesai',
            ],
            'cse' => [
                'fasilitas' => $gwp->judul, 'alasan_memasuki' => 'Inspeksi dan perbaikan di dalam ruang terbatas',
                'pemohon_izin' => $pemohon->name, 'perusahaan' => $pemohon->perusahaan ?: 'PT. Industri Nabati Lestari',
                'jam_masuk' => '08:30', 'jam_keluar' => '15:30', 'kondisi_sebelumnya' => 'Sudah dikosongkan, dicuci, dan diventilasi 24 jam',
                'nama_alat_pernapasan' => 'SCBA', 'instrumen_gas' => 'Multi gas detector',
            ],
            'whp' => [
                'detail_pekerjaan_whp' => $gwp->judul, 'dept_bagian_cv' => $pemohon->perusahaan ?: $pemohon->departemen,
                'tanggal_pekerjaan' => $gwp->tanggal, 'jam_mulai' => '08:00', 'jam_selesai' => '16:00',
                'peralatan_whp' => 'Scaffolding, full body harness, lifeline', 'nama_pengamat_safety' => 'Pengawas kontraktor',
                'pengendali_resiko' => 'Scaffolding bertagging hijau, harness terkait ke anchor, drop zone dibarikade',
            ],
            'elp' => [
                'dept' => $pemohon->departemen, 'sifat_pekerjaan' => 'Perbaikan', 'tipe_isolasi' => 'LOTO pada breaker',
                'cb_isolasi_lokasi' => 'Panel MCC area ' . $gwp->lokasi, 'tag_no' => 'TAG-' . str_pad((string) $gwp->id, 3, '0', STR_PAD_LEFT),
                'alat_isolasi' => 'Gembok dan tag personal', 'pj_elektrik_1' => 'Teknisi listrik', 'diminta_nama' => $pemohon->name,
            ],
        ];

        return $common + ($forms[$jenis] ?? ['deskripsi_pekerjaan' => $gwp->judul, 'catatan' => 'Diisi sesuai form ' . strtoupper($jenis)]);
    }

    // ------------------------------------------------------------------
    // Safety patrol and safety behavior: every review state
    // ------------------------------------------------------------------

    private function seedSafetyReports(): void
    {
        // [reporter, location, what was seen, reviews as [reviewer, action, note]]
        $cases = [
            ['karyawan', 'refinery', 'Menunggu, belum direview', []],
            ['supervisor', 'tankfarm', 'Menunggu, audit sudah setuju', [['audit', 'approve', 'Temuan sesuai kondisi lapangan.']]],
            ['pemilik', 'refinery', 'Menunggu, admin/kasubag sudah setuju', [['kasubag', 'approve', 'Tindak lanjuti minggu ini.']]],
            ['karyawan', 'workshop', 'Menunggu, ditolak audit', [['audit', 'reject', 'Foto dan lokasi temuan belum jelas.']]],
            ['audit', 'tankfarm', 'Selesai, disetujui audit dan admin', [['audit', 'approve', 'Sesuai.'], ['hse', 'approve', 'Ditutup.']]],
        ];

        foreach ($cases as $i => [$reporter, $location, $state, $reviews]) {
            $this->startAt($i, '09:00');
            $lokasi = $this->locations[$location]->name;

            $patrolId = $this->controller(SafetyPatrolController::class, $reporter, 'store', [
                'tanggal' => $this->clock->toDateString(),
                'waktu' => '09:00',
                'lokasi' => $lokasi,
                'kategori' => self::MASTER_PREFIX . 'Housekeeping',
                'observer' => $this->users[$reporter]->name,
                'auditee' => 'Tim operasi ' . $lokasi,
                'leader' => 'Leader shift 1',
                'observation_data' => json_encode([
                    'ppe' => ['items' => [['label' => 'Tidak/Menggunakan Helmet', 'checked' => true]], 'lainnya' => 'Dua pekerja tidak memakai sarung tangan'],
                    'procedure_housekeeping' => ['items' => [['label' => 'Tempat kerja berantakan dan kotor', 'checked' => true]], 'lainnya' => 'Ceceran minyak di lantai dekat pompa'],
                    // The category and the extra field admin HSE added under Kustomisasi Form.
                    self::DEMO_CATEGORY => ['items' => [['label' => 'Forklift melaju melebihi batas kecepatan area', 'checked' => true]]],
                    'extra' => [self::DEMO_FIELD => ['Cerah', 'Berawan', 'Hujan'][$i % 3]],
                    'observasi' => 'Demo: ' . $state . '. Ditemukan ceceran minyak dan APD tidak lengkap.',
                    'perlu_tindakan' => true,
                ]),
                'tindakan_perbaikan' => 'Bersihkan ceceran, pasang drip pan, briefing ulang pemakaian APD',
                'due_date' => $this->clock->copy()->addDays(3)->toDateString(),
            ])['id'];

            // Contractors report behavior observations too (not safety patrol).
            $observer = $i === 0 ? 'kontraktor' : $reporter;
            $behaviorId = $this->controller(SafetyBehaviorController::class, $observer, 'store', [
                'tanggal' => $this->clock->toDateString(),
                'waktu' => '10:00',
                'lokasi' => $lokasi,
                'observer' => $this->users[$observer]->name,
                'auditee' => 'Operator ' . $lokasi,
                'kasubag' => $this->users['kasubag']->name,
                'observation_data' => json_encode([
                    'ppe' => ['items' => [
                        ['label' => 'Tidak/Menggunakan Helmet', 'value' => 'safe'],
                        ['label' => 'Tidak/Menggunakan Sarung tangan', 'value' => 'at_risk'],
                    ]],
                    'position_of_people' => ['items' => [], 'lainnya' => 'Berdiri di bawah beban yang sedang diangkat'],
                    'aktivitas' => 'Pengangkatan drum dengan forklift',
                    'observasi_perilaku' => 'Demo: ' . $state . '. Pekerja melintas di bawah garpu forklift.',
                    'alasan_beresiko' => 'Terburu-buru dan jalur pejalan kaki tidak ditandai',
                    'perlu_tindakan' => true,
                ]),
                'tindakan_perbaikan' => 'Tandai jalur pejalan kaki dan pasang cermin di tikungan',
                'due_date' => $this->clock->copy()->addDays(5)->toDateString(),
            ])['id'];

            foreach ($reviews as [$reviewer, $action, $note]) {
                $this->tick('+3 hours');
                $this->controller(SafetyPatrolController::class, $reviewer, 'review', ['action' => $action, 'catatan' => $note], $patrolId);
                $this->controller(SafetyBehaviorController::class, $reviewer, 'review', ['action' => $action, 'catatan' => $note], $behaviorId);
            }
        }
    }

    // ------------------------------------------------------------------
    // Plumbing
    // ------------------------------------------------------------------

    /** Call a PermitController action as one of the demo accounts. */
    private function permit(string $as, string $action, array $data = [], ?int $id = null): array
    {
        return $this->controller(PermitController::class, $as, $action, $data, $id);
    }

    /** Run a controller action exactly as an API request from that user would. */
    private function controller(string $controller, string $as, string $action, array $data = [], ?int $id = null): array
    {
        $user = $this->users[$as];
        $request = Request::create('/', 'POST', $data);
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(fn () => $user);

        try {
            $response = $id === null
                ? app($controller)->{$action}($request)
                : app($controller)->{$action}($request, $id);
        } catch (ValidationException $e) {
            throw new RuntimeException("{$action} sebagai {$as}: " . json_encode($e->errors()));
        }

        $body = $response->getData(true);
        if (empty($body['success'])) {
            throw new RuntimeException("{$action} sebagai {$as} gagal: " . ($body['message'] ?? $response->getStatusCode()));
        }

        return $body['data'] ?? [];
    }

    /** Start a scenario some days ago at the given time; later steps move the clock forward. */
    private function startAt(int $daysAgo, string $time): void
    {
        $start = $this->realNow->copy()->startOfDay()->subDays($daysAgo)->setTimeFromTimeString($time);

        // A scenario runs for a few hours. Seeding early in the morning must not
        // leave timestamps in the future, so such a scenario moves back a day.
        if ($start->copy()->addHours(4)->gt($this->realNow)) {
            $start->subDay();
        }

        $this->clock = $start;
        Carbon::setTestNow($this->clock);
    }

    private function tick(string $step): void
    {
        $this->clock = $this->clock->copy()->modify($step);
        Carbon::setTestNow($this->clock);
    }

    private function pemohonOf(int $id): string
    {
        return $this->keyOf(Permit::with('user')->findOrFail($id)->user);
    }

    private function keyOf(User $user): string
    {
        return str_replace(self::EMAIL_DOMAIN, '', $user->email);
    }

    private function note(int $id, string $case): void
    {
        $permit = Permit::findOrFail($id);
        $this->summary[] = [$permit->permit_number, Permit::STATUS_MAP[$permit->status] ?? $permit->status, $case];
    }
}
