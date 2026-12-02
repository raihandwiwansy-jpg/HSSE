<?php

namespace Tests\Feature;

use App\Models\AccountRequest;
use App\Models\Apd;
use App\Models\FormList;
use App\Models\Location;
use App\Models\MasterBahaya;
use App\Models\MasterPermitField;
use App\Models\MasterPersonil;
use App\Models\Permit;
use App\Models\SafetyInduction;
use App\Models\SafetyBehavior;
use App\Models\SafetyPatrol;
use App\Models\User;
use Database\Seeders\DemoDataPurgeSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\DemoInductionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    /** Number of GWP packages the seeder leaves in each stage. */
    private const EXPECTED = [
        'draft' => 2,
        'submitted' => 1,
        'need_forms' => 4,
        'forms_submitted' => 2,
        'hse_approved' => 2,
        'active' => 5,
        'finish_reported' => 1,
        'hse_closed' => 1,
        'completed' => 2,
        'rejected' => 3,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // Demo account requests come with attachments.
        Storage::fake(AccountRequest::DISK);
    }

    private function demoRoots()
    {
        return Permit::whereNull('parent_id')
            ->whereIn('user_id', User::where('email', 'like', '%' . DemoDataSeeder::EMAIL_DOMAIN)->pluck('id'));
    }

    public function test_it_leaves_a_permit_in_every_stage_of_the_flow()
    {
        $this->seed(DemoDataSeeder::class);

        $byStatus = $this->demoRoots()->get()->countBy('status')->all();
        ksort($byStatus);
        $expected = self::EXPECTED;
        ksort($expected);
        $this->assertSame($expected, $byStatus);

        // Every stage of Permit::STATUS_MAP is represented.
        $this->assertSame([], array_diff(array_keys(Permit::STATUS_MAP), array_keys($byStatus)));

        // Special permits follow the stage of their GWP.
        Permit::whereNotNull('parent_id')->with('parent')->get()->each(
            fn (Permit $child) => $this->assertSame($child->parent->status, $child->status)
        );

        // Every special permit type appears somewhere in the demo.
        $this->assertSame(
            ['cse', 'elp', 'hwp', 'lwp', 'rwp', 'whp'],
            Permit::whereNotNull('parent_id')->distinct()->orderBy('jenis')->pluck('jenis')->all()
        );
    }

    public function test_it_covers_the_cases_inside_each_stage()
    {
        $this->seed(DemoDataSeeder::class);
        $roots = $this->demoRoots()->with('children', 'detail', 'location.owners')->get();
        $find = fn (string $judul) => $roots->firstWhere('judul', $judul);

        // Sent back to the pemohon at three different points.
        $this->assertNotEmpty($find('Pembersihan tangki timbun')->catatan_reject);
        $returnedByHse = $find('Penggantian kabel panel MCC');
        $this->assertSame(['elp', 'whp'], $returnedByHse->children->pluck('jenis')->sort()->values()->all());
        $this->assertTrue((bool) $returnedByHse->children->firstWhere('jenis', 'elp')->workflow_data['filled']);
        $this->assertEmpty($returnedByHse->children->firstWhere('jenis', 'whp')->workflow_data['filled'] ?? null);
        $returnedByOwner = $find('Pengecatan struktur pipe rack');
        $this->assertSame('need_forms', $returnedByOwner->status);
        $this->assertNull($returnedByOwner->workflow_data['signatures']['hse']);

        // Forms: nothing filled, partly filled, and a GWP without special permits or JSA.
        $this->assertEmpty($find('Pengelasan support pipa steam')->workflow_data['filled'] ?? null);
        $partial = $find('Inspeksi dalam tangki deodorizer');
        $this->assertTrue($partial->workflow_data['filled']);
        $this->assertCount(2, $partial->children->filter(fn ($c) => empty($c->workflow_data['filled'])));
        $gwpOnly = $find('Pembersihan saluran drainase');
        $this->assertFalse($gwpOnly->jsa_required);
        $this->assertCount(0, $gwpOnly->children);

        // Waiting for approval at a location with an owner, and at one without.
        $this->assertTrue($find('Perbaikan valve steam header')->location->owners->isNotEmpty());
        $this->assertTrue($find('Perbaikan atap workshop')->location->owners->isEmpty());

        // Revalidation: waiting for both, waiting for the owner, and complete.
        $this->assertNull($find('Penggantian bearing motor blower')->pendingRevalidation());
        $waitingBoth = $find('Perbaikan heat exchanger E-201')->pendingRevalidation();
        $this->assertNull($waitingBoth['hse']);
        $this->assertNull($waitingBoth['pemilik']);
        $waitingOwner = $find('Pemasangan scaffolding tangki')->pendingRevalidation();
        $this->assertNotNull($waitingOwner['hse']);
        $this->assertNull($waitingOwner['pemilik']);
        $complete = $find('Overhaul gearbox agitator');
        $this->assertNull($complete->pendingRevalidation());
        $this->assertCount(2, $complete->workflow_data['revalidations']);
        $this->assertSame('3', $complete->detail->detail_data['validasi_shift_2']);

        // Closing: sent back, signed by HSE only, and signed by everyone.
        $this->assertNotEmpty($find('Penggantian pipa drain')->catatan_reject);
        $this->assertEquals(['user' => true, 'admin' => true], $find('Perbaikan lampu penerangan area')->completion_data['role_completion']);
        $done = $find('Perbaikan dalam vessel bleacher');
        $this->assertEquals(['user' => true, 'admin' => true, 'supervisor' => true], $done->completion_data['role_completion']);
        $this->assertCount(3, $done->children);
        $this->assertNotEmpty($done->detail->detail_data['persetujuan_pemilik_lokasi_nama']);

        // Rejected at each of the three points where that can happen.
        $this->assertSame(
            ['hse_reject', 'hse_reject', 'owner_reject'],
            $roots->where('status', 'rejected')->map(fn ($p) => collect($p->workflow_data['history'])->last()['action'])->sort()->values()->all()
        );
    }

    public function test_it_seeds_safety_reports_in_every_review_state()
    {
        $this->seed(DemoDataSeeder::class);

        foreach ([SafetyPatrol::class, SafetyBehavior::class] as $model) {
            $states = $model::all()->map(fn ($r) => "{$r->status}/{$r->audit_status}/{$r->admin_status}")->sort()->values()->all();
            if ($model === SafetyBehavior::class) {
                // One of the observations is a contractor's.
                $this->assertSame(1, $model::whereIn('user_id', User::where('tipe_akun', 'kontraktor')->pluck('id'))->count());
            }
            $this->assertSame([
                'menunggu/approved/pending',
                'menunggu/pending/approved',
                'menunggu/pending/pending',
                'menunggu/rejected/pending',
                'selesai/approved/approved',
            ], $states);
        }
    }

    public function test_it_seeds_apd_and_the_reference_lists()
    {
        $this->seed(DemoDataSeeder::class);

        // Every master table the seeder knows about gets rows, all marked as demo.
        foreach (DemoDataSeeder::MASTER_MODELS as $model => $column) {
            $this->assertGreaterThanOrEqual(5, $model::count(), $model);
            $this->assertSame(0, $model::where($column, 'not like', DemoDataSeeder::MASTER_PREFIX . '%')->count(), $model);
        }

        // APD: in stock, out of stock, expired and marked so, expired but still
        // marked active, and no longer used.
        $this->assertSame(['aktif', 'kadaluarsa', 'nonaktif'], Apd::distinct()->orderBy('status')->pluck('status')->all());
        $this->assertSame(1, Apd::where('stok', '<=', 0)->count());

        Sanctum::actingAs(User::where('email', 'hse@demo.test')->first());
        $expired = collect($this->getJson('/api/apd-kadaluarsa')->assertOk()->json('data'));
        $this->assertSame(['aktif', 'kadaluarsa'], $expired->pluck('status')->sort()->values()->all());
        $this->getJson('/api/apd?per_page=50')->assertOk()->assertJsonCount(Apd::count(), 'data');

        // The reference lists are served to the dropdowns that read them.
        foreach (['peralatan', 'bahaya', 'kategori-patrol', 'apd'] as $type) {
            $this->assertNotEmpty($this->getJson("/api/master-data/{$type}")->assertOk()->json('data'), $type);
        }

        // Lists that left the menu are not filled any more.
        $this->assertSame(0, MasterPersonil::count());

        // Every hazard type the demo JSA picked is an option of the Bahaya dropdown.
        $options = MasterBahaya::pluck('nama')->all();
        $picked = $this->demoRoots()->with('detail')->get()
            ->flatMap(fn (Permit $p) => $p->detail->detail_data['jsa_tahapan'] ?? [])
            ->pluck('identifikasi_bahaya')->unique()->values()->all();
        $this->assertCount(3, $picked);
        $this->assertSame([], array_values(array_diff($picked, $options)));
    }

    public function test_demo_accounts_work_and_see_what_their_role_should()
    {
        $this->seed(DemoDataSeeder::class);

        $this->postJson('/api/login', ['email' => 'hse@demo.test', 'password' => 'demo12345'])
            ->assertOk()->assertJsonPath('data.user.role', 'admin');

        $list = fn (string $key) => $this->getJson('/api/permit?per_page=100')->assertOk()->json('data');

        Sanctum::actingAs(User::where('email', 'hse@demo.test')->first());
        $this->assertCount(23, $list('hse'));
        // HSE has to act on: 1 request to review, 2 forms to verify, 2 revalidations
        // (one already signed by HSE is not counted), 1 closing.
        $this->assertSame(5, collect($list('hse'))->where('needs_action', true)->count());

        Sanctum::actingAs(User::where('email', 'kontraktor@demo.test')->first());
        $mine = $list('kontraktor');
        $this->assertNotEmpty($mine);
        $this->assertSame(['Demo Kontraktor (Pemohon)'], collect($mine)->pluck('user.name')->unique()->values()->all());

        // The owner of Tank Farm only sees permits there.
        Sanctum::actingAs(User::where('email', 'pemilik2@demo.test')->first());
        $this->assertSame(['Demo - Tank Farm'], collect($list('pemilik2'))->pluck('lokasi')->unique()->values()->all());

        // A location without an owner: the supervisor approves.
        $permit = Permit::where('judul', 'Perbaikan atap workshop')->first();
        Sanctum::actingAs(User::where('email', 'supervisor@demo.test')->first());
        $this->getJson("/api/permit/{$permit->id}")->assertOk()->assertJsonPath('data.abilities.owner_approve', true);
    }

    public function test_it_seeds_induction_records_and_account_requests_in_every_state()
    {
        $this->seed(DemoDataSeeder::class);

        // The register: in force, running out soon, and run out.
        $this->assertSame(
            ['berlaku', 'kedaluwarsa', 'segera_habis'],
            SafetyInduction::all()->pluck('status')->unique()->sort()->values()->all()
        );

        Sanctum::actingAs(User::where('email', 'hse@demo.test')->first());

        // The contractor who applies for the demo permits is in the register, with an induction in force.
        $contractor = User::where('email', 'kontraktor@demo.test')->first();
        $this->assertSame(DemoInductionSeeder::CONTRACTOR_NIK, $contractor->nik);
        $this->getJson('/api/safety-inductions/history/' . $contractor->nik)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'berlaku');

        // One person was inducted twice: the register says which number was the 1st and the 2nd.
        $history = $this->getJson('/api/safety-inductions/history/9999010101900001')->assertOk()->json('data');
        $this->assertSame([1, 2], array_column($history, 'urutan'));
        $this->assertSame(['kedaluwarsa', 'berlaku'], array_column($history, 'status'));
        $this->assertNotSame($history[0]['no_reg'], $history[1]['no_reg']);

        // Requests waiting for a decision, one for each thing the induction check can say.
        $waiting = collect($this->getJson('/api/account-requests?status=pending')->assertOk()->json('data'));
        $this->assertSame(
            ['expired', 'nik_mismatch', 'not_found', 'valid'],
            $waiting->pluck('induction_state')->sort()->values()->all()
        );
        $this->getJson('/api/account-requests/counts')->assertOk()
            ->assertJsonPath('data.pending', 4)->assertJsonPath('data.approved', 1)->assertJsonPath('data.rejected', 1);

        // The accepted request became a contractor account that can log in.
        $this->postJson('/api/login', ['email' => 'doni.kontraktor@demo.test', 'password' => 'demo12345'])
            ->assertOk()
            ->assertJsonPath('data.user.tipe_akun', 'kontraktor')
            ->assertJsonPath('data.user.perusahaan', 'CV Karya Mandiri');

        // The declined one tells the contractor why.
        $declined = AccountRequest::where('status', 'rejected')->first();
        $this->postJson('/api/account-requests/status', ['request_number' => $declined->request_number, 'email' => $declined->email])
            ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.alasan_tolak', $declined->alasan_tolak);
        $this->assertNotEmpty($declined->alasan_tolak);
    }

    public function test_it_shows_a_customised_form()
    {
        $this->seed(DemoDataSeeder::class);

        // Safety Patrol has the five shipped categories and the one the demo adds.
        $categories = FormList::ofForm('safety_patrol')->get();
        $this->assertCount(6, $categories);
        $this->assertFalse($categories->last()->is_default);

        // The demo reports were filled against all six, and answer the extra field.
        $report = SafetyPatrol::first()->observation_data;
        $this->assertCount(6, $report['_lists']);
        $this->assertSame(DemoDataSeeder::MASTER_PREFIX . 'Kondisi cuaca', $report['_fields'][0]['label']);
        $this->assertContains($report['extra'][DemoDataSeeder::DEMO_FIELD], ['Cerah', 'Berawan', 'Hujan']);

        // Every label the demo ticks is an item of the list it sits under.
        foreach ([SafetyPatrol::class, SafetyBehavior::class] as $model) {
            foreach ($model::all() as $row) {
                $data = $row->observation_data;
                foreach ($data['_lists'] as $key => $list) {
                    foreach ($data[$key]['items'] ?? [] as $item) {
                        $this->assertContains($item['label'], $list['items'], "{$model} {$key}");
                    }
                }
            }
        }

        // Removing the demo leaves the shipped lists, and nothing of the demo's.
        $this->seed(DemoDataPurgeSeeder::class);
        $this->assertSame(39, FormList::count());
        $this->assertSame(0, MasterPermitField::count());
    }

    public function test_it_can_be_run_again_and_removed()
    {
        $real = User::factory()->create(['email' => 'nyata@inl.co.id']);
        $realLocation = Location::create(['name' => 'Refinery']);
        $realHazard = MasterBahaya::create(['nama' => 'Mekanis']);
        $realApd = Apd::create(['kode' => 'APD-0001', 'nama' => 'Helm Proyek Kuning', 'stok' => 50, 'satuan' => 'Pcs']);
        $realInduction = SafetyInduction::create([
            'no_reg' => '112/INL/ID-SI/VII/2025', 'nama' => 'Supiyanto', 'nik' => '1208232712800003', 'kontraktor' => 'SPSI',
            'tanggal_induction' => '2025-07-17', 'berlaku_sampai' => '2026-01-18',
        ]);
        // A demo row of a list that has since left the menu, from an earlier run.
        MasterPersonil::create(['nama' => DemoDataSeeder::MASTER_PREFIX . 'Rahmat Hidayat']);

        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $this->assertSame(23, $this->demoRoots()->count());
        // Eight role accounts, and the contractor whose account request was accepted.
        $this->assertSame(9, User::where('email', 'like', '%' . DemoDataSeeder::EMAIL_DOMAIN)->count());
        $this->assertSame(6, AccountRequest::count());
        $this->assertSame(8, SafetyInduction::count());
        $this->assertCount(7, Storage::disk(AccountRequest::DISK)->allFiles());

        // The induction demo can be redone on its own without touching the permits.
        $permitIds = $this->demoRoots()->pluck('id')->all();
        $this->seed(DemoInductionSeeder::class);
        $this->assertSame($permitIds, $this->demoRoots()->pluck('id')->all());
        $this->assertSame(9, User::where('email', 'like', '%' . DemoDataSeeder::EMAIL_DOMAIN)->count());
        $this->assertSame(6, AccountRequest::count());
        $this->assertSame(8, SafetyInduction::count());
        $this->assertSame(3, Location::where('name', 'like', DemoDataSeeder::LOCATION_PREFIX . '%')->count());
        $this->assertSame(5, SafetyPatrol::count());
        // Running twice does not double the master data.
        $this->assertSame(7, Apd::where('nama', 'like', DemoDataSeeder::MASTER_PREFIX . '%')->count());
        $this->assertSame(10, MasterBahaya::where('nama', 'like', DemoDataSeeder::MASTER_PREFIX . '%')->count());

        $this->seed(DemoDataPurgeSeeder::class);

        $this->assertSame(0, Permit::count());
        $this->assertSame(0, SafetyPatrol::count());
        $this->assertSame(0, SafetyBehavior::count());
        $this->assertSame(0, User::where('email', 'like', '%' . DemoDataSeeder::EMAIL_DOMAIN)->count());
        // Real data is left alone.
        $this->assertNotNull($real->fresh());
        $this->assertNotNull($realLocation->fresh());
        foreach (DemoDataSeeder::MASTER_MODELS as $model => $column) {
            $this->assertSame(0, $model::where($column, 'like', DemoDataSeeder::MASTER_PREFIX . '%')->count(), $model);
        }
        $this->assertNotNull($realHazard->fresh());
        $this->assertNotNull($realApd->fresh());
        $this->assertSame(0, MasterPersonil::count());
        $this->assertSame(0, AccountRequest::count());
        $this->assertSame([$realInduction->id], SafetyInduction::pluck('id')->all());
        $this->assertSame([], Storage::disk(AccountRequest::DISK)->allFiles());
        $this->assertCount(0, $realLocation->owners);
    }

    public function test_production_needs_an_explicit_demo_password()
    {
        $this->app['env'] = 'production';

        try {
            (new DemoDataSeeder())->run();
            $this->fail('The seeder ran in production without DEMO_PASSWORD.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('DEMO_PASSWORD', $e->getMessage());
        }

        $this->assertSame(0, User::where('email', 'like', '%' . DemoDataSeeder::EMAIL_DOMAIN)->count());
    }
}
