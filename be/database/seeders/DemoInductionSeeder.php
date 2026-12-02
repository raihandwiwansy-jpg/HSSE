<?php

namespace Database\Seeders;

use App\Http\Controllers\AccountRequestController;
use App\Models\AccountRequest;
use App\Models\AccountRequestFile;
use App\Models\SafetyInduction;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Demo data for the safety induction register and for contractor account
 * requests: one record or request for every state they can be in.
 *
 *   php artisan db:seed --class=DemoInductionSeeder
 *
 * DemoDataSeeder runs this as its last step. Run on its own, it replaces only
 * its own demo data and leaves the demo permits alone; it needs the demo
 * admin (hse@demo.test) that DemoDataSeeder creates.
 */
class DemoInductionSeeder extends Seeder
{
    /** Demo induction records are recognised by the start of their No. Reg. */
    const NO_REG_PREFIX = 'DEMO-';

    /** NIK of the demo contractor account (kontraktor@demo.test), which has an induction in force. */
    const CONTRACTOR_NIK = '9999010101900009';

    public function run()
    {
        $password = DemoDataSeeder::demoPassword();
        $reviewer = User::where('email', 'hse' . DemoDataSeeder::EMAIL_DOMAIN)->first();

        if (!$reviewer) {
            throw new RuntimeException('Akun hse@demo.test belum ada. Jalankan DemoDataSeeder dulu.');
        }

        self::purge();
        $summary = $this->seed($password, $reviewer);

        if ($this->command) {
            $this->command->info('Safety induction demo: ' . $summary['inductions'] . ' catatan');
            $this->command->table(['No. Permintaan', 'Email', 'Status', 'Kasus'], $summary['requests']);
        }
    }

    /** Remove the demo induction records and the demo account requests, with the accounts made from them. */
    public static function purge(): void
    {
        $requests = AccountRequest::where('email', 'like', '%' . DemoDataSeeder::EMAIL_DOMAIN)->get();

        DemoDataSeeder::purgeUsers($requests->pluck('user_id')->filter()->values()->all());

        foreach ($requests as $request) {
            Storage::disk(AccountRequest::DISK)->deleteDirectory('account-requests/' . $request->id);
            $request->delete();
        }

        SafetyInduction::where('no_reg', 'like', self::NO_REG_PREFIX . '%')->delete();
    }

    /**
     * @return array{inductions: int, requests: array<int, array{string, string, string, string}>}
     */
    public function seed(string $password, User $reviewer): array
    {
        $today = SafetyInduction::today();
        $roman = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

        // key => [nama, NIK, kontraktor, inducted days ago, valid until days from today]
        // NIKs start with 9999, which is no real region code.
        $people = [
            // Inducted twice: the first has run out, the second is the one in force.
            'budi_1' => ['Budi Santoso', '9999010101900001', 'CV Maju Jaya Teknik', 400, -217],
            'budi_2' => ['Budi Santoso', '9999010101900001', 'CV Maju Jaya Teknik', 35, 148],
            // Runs out within 30 days.
            'siti' => ['Siti Aminah', '9999010101900002', 'PT Sinar Baja Konstruksi', 170, 12],
            // Run out, never renewed.
            'agus' => ['Agus Wijaya', '9999010101900003', 'PT Sinar Baja Konstruksi', 300, -117],
            'rina' => ['Rina Marlina', '9999010101900004', 'CV Maju Jaya Teknik', 20, 345],
            'doni' => ['Doni Pratama', '9999010101900005', 'CV Karya Mandiri', 10, 172],
            // The demo contractor account that applies for the demo permits.
            'kontraktor' => ['Demo Kontraktor (Pemohon)', self::CONTRACTOR_NIK, 'CV Maju Jaya Teknik', 60, 123],
        ];

        $inductions = [];
        $number = 0;
        foreach ($people as $key => [$nama, $nik, $kontraktor, $daysAgo, $validFor]) {
            $date = $today->copy()->subDays($daysAgo);
            $inductions[$key] = SafetyInduction::create([
                'no_reg' => sprintf('%s%03d/INL/ID-SI/%s/%s', self::NO_REG_PREFIX, ++$number, $roman[$date->month - 1], $date->year),
                'nama' => $nama,
                'nik' => $nik,
                'kontraktor' => $kontraktor,
                'tanggal_induction' => $date->toDateString(),
                'berlaku_sampai' => $today->copy()->addDays($validFor)->toDateString(),
                'keterangan' => 'Data demo',
                'created_by' => $reviewer->id,
            ]);
        }

        // [email name, nama, NIK, perusahaan, jabatan, No. Reg typed, days ago, decision, case]
        $requests = [
            ['rina', 'Rina Marlina', '9999010101900004', 'CV Maju Jaya Teknik', 'Safety Officer', $inductions['rina']->no_reg, 0, null,
                'Menunggu: induction cocok dan masih berlaku'],
            ['eko', 'Eko Saputra', '9999010101900006', 'CV Karya Mandiri', 'Welder', '999/INL/ID-SI/I/2026', 1, null,
                'Menunggu: No. Reg tidak ada di register'],
            ['agus', 'Agus Wijaya', '9999010101900003', 'PT Sinar Baja Konstruksi', 'Foreman', $inductions['agus']->no_reg, 1, null,
                'Menunggu: induction sudah kedaluwarsa'],
            ['fajar', 'Fajar Nugroho', '9999010101900007', 'PT Sinar Baja Konstruksi', 'Rigger', $inductions['siti']->no_reg, 2, null,
                'Menunggu: No. Reg milik orang lain'],
            ['doni', 'Doni Pratama', '9999010101900005', 'CV Karya Mandiri', 'Teknisi Listrik', $inductions['doni']->no_reg, 5, 'approve',
                'Disetujui: akun sudah bisa login'],
            ['hadi', 'Hadi Gunawan', '9999010101900008', 'CV Karya Mandiri', 'Helper', '998/INL/ID-SI/I/2026', 4,
                'Halaman pengesahan kontrak belum ditandatangani kedua pihak, dan nomor registrasi safety induction tidak ada di register. Ikuti safety induction dulu, lalu daftar lagi dengan halaman pengesahan yang sudah ditandatangani.',
                'Ditolak dengan alasan'],
        ];

        $contract = Pdf::loadHTML(
            '<h2>Contoh lampiran (data demo)</h2><p>Halaman depan dan halaman pengesahan kontrak/SPK/WO.</p>'
        )->output();

        $summary = [];
        foreach ($requests as $i => [$name, $nama, $nik, $perusahaan, $jabatan, $noReg, $daysAgo, $decision, $case]) {
            $request = AccountRequest::create([
                'status' => AccountRequest::STATUS_PENDING,
                'nama' => $nama,
                'email' => $name . '.kontraktor' . DemoDataSeeder::EMAIL_DOMAIN,
                'password' => Hash::make($password),
                'perusahaan' => $perusahaan,
                'nik' => $nik,
                'tempat_lahir' => 'Medan',
                'tanggal_lahir' => '1990-01-0' . ($i + 1),
                'jabatan' => $jabatan,
                'no_hp' => '0812-0000-020' . ($i + 1),
                'no_reg_induction' => SafetyInduction::normalizeNoReg($noReg),
            ]);
            $request->request_number = sprintf('REQ-%s-%05d', $today->format('Y'), $request->id);
            $request->created_at = now()->subDays($daysAgo)->subHours(2);
            $request->save();

            $files = [[AccountRequestFile::JENIS_KONTRAK, 'Kontrak - halaman depan dan pengesahan.pdf']];
            if ($i === 0) {
                $files[] = [AccountRequestFile::JENIS_LAINNYA, 'Sertifikat kompetensi.pdf'];
            }
            foreach ($files as $n => [$jenis, $filename]) {
                $path = "account-requests/{$request->id}/demo-{$n}.pdf";
                Storage::disk(AccountRequest::DISK)->put($path, $contract);
                $request->files()->create([
                    'jenis' => $jenis, 'nama_asli' => $filename, 'path' => $path,
                    'mime' => 'application/pdf', 'ukuran' => strlen($contract),
                ]);
            }

            if ($decision === 'approve') {
                $this->decide($reviewer, 'approve', $request->id);
            } elseif ($decision !== null) {
                $this->decide($reviewer, 'reject', $request->id, ['alasan' => $decision]);
            }

            $request->refresh();
            $summary[] = [$request->request_number, $request->email, AccountRequest::STATUS_LABELS[$request->status], $case];
        }

        return ['inductions' => count($inductions), 'requests' => $summary];
    }

    /** Accept or decline through the real controller, as the demo admin. */
    private function decide(User $reviewer, string $action, int $id, array $data = []): void
    {
        $http = Request::create('/', 'POST', $data);
        $http->headers->set('Accept', 'application/json');
        $http->setUserResolver(fn () => $reviewer);

        $body = app(AccountRequestController::class)->{$action}($http, $id)->getData(true);
        if (empty($body['success'])) {
            throw new RuntimeException("{$action} permintaan akun demo gagal: " . ($body['message'] ?? ''));
        }
    }
}
