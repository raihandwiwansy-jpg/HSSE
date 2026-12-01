<?php

namespace Tests\Feature;

use App\Models\Apd;
use App\Models\Location;
use App\Models\MasterBahaya;
use App\Models\MasterDepartemen;
use App\Models\MasterPersonil;
use App\Models\Permit;
use App\Models\SafetyBehavior;
use App\Models\SafetyPatrol;
use App\Models\User;
use Database\Seeders\DemoDataPurgeSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $maintenance = MasterDepartemen::create(['nama' => 'Maintenance']);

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
        foreach (['personil', 'peralatan', 'bahaya', 'risiko', 'checklist', 'kategori-patrol', 'apd'] as $type) {
            $this->assertNotEmpty($this->getJson("/api/master-data/{$type}")->assertOk()->json('data'), $type);
        }

        // Personil is linked to a department that already exists, and only then.
        $this->assertSame(2, MasterPersonil::where('departemen_id', $maintenance->id)->count());
        $this->assertSame(4, MasterPersonil::whereNull('departemen_id')->count());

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

    public function test_it_can_be_run_again_and_removed()
    {
        $real = User::factory()->create(['email' => 'nyata@inl.co.id']);
        $realLocation = Location::create(['name' => 'Refinery']);
        $realHazard = MasterBahaya::create(['nama' => 'Mekanis']);
        $realApd = Apd::create(['kode' => 'APD-0001', 'nama' => 'Helm Proyek Kuning', 'stok' => 50, 'satuan' => 'Pcs']);

        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $this->assertSame(23, $this->demoRoots()->count());
        $this->assertSame(8, User::where('email', 'like', '%' . DemoDataSeeder::EMAIL_DOMAIN)->count());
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
