<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SsoLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.portal.url' => 'https://portal.test', 'services.portal.internal_token' => 'secret']);
    }

    private function portalUser(): array
    {
        return ['success' => true, 'data' => [
            'id' => 'portal-user-1',
            'email' => 'andi@inl.co.id',
            'role' => 'user',
            'isActive' => true,
            'employeeId' => 'emp-1',
            'employee' => [
                'id' => 'emp-1', 'nrk' => '1001', 'namaLengkap' => 'Andi Saputra', 'jabatan' => 'Operator',
                'nomorHp' => '0812', 'unit' => ['nama' => 'Produksi'],
            ],
        ]];
    }

    public function test_first_sso_login_creates_an_employee_account()
    {
        Http::fake(['portal.test/api/sso/verify' => Http::response($this->portalUser())]);

        $response = $this->postJson('/api/sso/login', ['ssoToken' => 'abc', 'appId' => 'app-1']);

        $response->assertOk()
            ->assertJsonPath('data.user.name', 'Andi Saputra')
            ->assertJsonPath('data.user.role', 'user')
            ->assertJsonPath('data.user.employee_id', 'emp-1');
        $this->assertNotEmpty($response->json('data.token'));
        $this->assertDatabaseHas('users', [
            'email' => 'andi@inl.co.id', 'portal_user_id' => 'portal-user-1',
            'tipe_akun' => 'karyawan', 'departemen' => 'Produksi', 'jabatan' => 'Operator',
        ]);
        Http::assertSent(fn ($request) => $request['token'] === 'abc' && $request['app_id'] === 'app-1');
    }

    public function test_sso_login_links_an_existing_account_and_keeps_its_role()
    {
        $existing = User::factory()->create(['email' => 'andi@inl.co.id', 'role' => 'admin']);
        $usersBefore = User::count();
        Http::fake(['portal.test/api/sso/verify' => Http::response($this->portalUser())]);

        $this->postJson('/api/sso/login', ['ssoToken' => 'abc'])->assertOk()->assertJsonPath('data.user.role', 'admin');

        $this->assertSame($usersBefore, User::count());
        $this->assertSame('emp-1', $existing->fresh()->employee_id);
    }

    public function test_admin_can_change_the_role_of_an_account_created_from_intes()
    {
        Http::fake(['portal.test/api/sso/verify' => Http::response($this->portalUser())]);
        $id = $this->postJson('/api/sso/login', ['ssoToken' => 'abc'])->json('data.user.id');
        // An account that came from InTes has no username.
        $this->assertNull(User::find($id)->username);

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->putJson("/api/users/{$id}", [
            'name' => 'Andi Saputra', 'email' => 'andi@inl.co.id', 'role' => 'admin', 'tipe_akun' => 'karyawan',
        ])->assertOk()->assertJsonPath('data.role', 'admin');

        $this->assertSame('admin', User::find($id)->role);
    }

    public function test_everyone_reports_behavior_observations_and_only_employees_report_safety_patrol()
    {
        $report = ['tanggal' => '2026-12-02', 'lokasi' => 'Refinery', 'observation_data' => '{}'];

        foreach (['user', 'supervisor', 'admin', 'audit', 'kasubag'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role, 'tipe_akun' => 'karyawan']));
            $this->postJson('/api/safety-patrol', $report)->assertCreated();
            $this->postJson('/api/safety-behavior', $report)->assertCreated();
        }

        // A contractor reports behavior observations, but not safety patrol.
        $contractor = User::factory()->create(['role' => 'user', 'tipe_akun' => 'kontraktor', 'perusahaan' => 'CV Maju Jaya']);
        Sanctum::actingAs($contractor);
        $this->postJson('/api/safety-patrol', $report)->assertStatus(403);
        $ownId = $this->postJson('/api/safety-behavior', $report)->assertCreated()->json('data.id');

        // ... and sees only their own observations.
        $this->assertSame([$ownId], collect($this->getJson('/api/safety-behavior')->assertOk()->json('data'))->pluck('id')->all());

        // The category picked on the safety patrol form is kept.
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));
        $this->postJson('/api/safety-patrol', $report + ['kategori' => 'Housekeeping'])
            ->assertCreated()->assertJsonPath('data.kategori', 'Housekeeping');

        // Someone else's report cannot be changed.
        $patrolId = \App\Models\SafetyPatrol::first()->id;
        Sanctum::actingAs(User::factory()->create(['role' => 'supervisor']));
        $this->putJson("/api/safety-patrol/{$patrolId}", ['lokasi' => 'Diubah'])->assertStatus(403);
    }

    public function test_safety_reports_need_audit_and_admin_or_kasubag_approval()
    {
        $report = ['tanggal' => '2026-12-02', 'lokasi' => 'Refinery', 'observation_data' => '{}'];
        $approve = ['action' => 'approve', 'catatan' => 'Sesuai'];

        // The second approval comes from admin HSE or from kasubag.
        foreach (['safety-patrol' => 'kasubag', 'safety-behavior' => 'admin'] as $module => $approver) {
            Sanctum::actingAs(User::factory()->create(['role' => 'user']));
            $id = $this->postJson("/api/{$module}", $report)->assertCreated()->json('data.id');
            // The reporter cannot approve their own report.
            $this->postJson("/api/{$module}/{$id}/review", $approve)->assertStatus(403);

            Sanctum::actingAs(User::factory()->create(['role' => $approver]));
            $this->postJson("/api/{$module}/{$id}/review", $approve)
                ->assertOk()->assertJsonPath('data.admin_status', 'approved')->assertJsonPath('data.status', 'menunggu');

            Sanctum::actingAs(User::factory()->create(['role' => 'audit']));
            $this->postJson("/api/{$module}/{$id}/review", $approve)
                ->assertOk()->assertJsonPath('data.audit_status', 'approved')->assertJsonPath('data.status', 'selesai');
        }
    }

    public function test_a_report_that_was_sent_back_is_reviewed_again_after_it_is_changed()
    {
        $report = ['tanggal' => '2026-12-02', 'lokasi' => 'Refinery', 'observation_data' => '{}'];

        foreach (['safety-patrol', 'safety-behavior'] as $module) {
            $reporter = User::factory()->create(['role' => 'user']);
            $audit = User::factory()->create(['role' => 'audit']);
            $admin = User::factory()->create(['role' => 'admin']);

            Sanctum::actingAs($reporter);
            $id = $this->postJson("/api/{$module}", $report)->assertCreated()->json('data.id');

            Sanctum::actingAs($admin);
            $this->postJson("/api/{$module}/{$id}/review", ['action' => 'approve'])->assertOk();
            Sanctum::actingAs($audit);
            $this->postJson("/api/{$module}/{$id}/review", ['action' => 'reject', 'catatan' => 'Lokasi temuan belum jelas'])
                ->assertOk()->assertJsonPath('data.audit_status', 'rejected')->assertJsonPath('data.status', 'menunggu');

            // The reporter changes the report: the review that sent it back opens again, the approval stays.
            Sanctum::actingAs($reporter);
            $this->putJson("/api/{$module}/{$id}", ['lokasi' => 'Refinery, dekat pompa P-101'])
                ->assertOk()->assertJsonPath('data.audit_status', 'pending')->assertJsonPath('data.admin_status', 'approved');

            Sanctum::actingAs($audit);
            $this->postJson("/api/{$module}/{$id}/review", ['action' => 'approve'])
                ->assertOk()->assertJsonPath('data.status', 'selesai');
        }
    }

    public function test_invalid_token_is_refused()
    {
        Http::fake(['portal.test/api/sso/verify' => Http::response(['success' => false, 'error' => 'Token tidak valid'], 400)]);

        $usersBefore = User::count();

        $this->postJson('/api/sso/login', ['ssoToken' => 'bad'])->assertStatus(401);
        $this->assertSame($usersBefore, User::count());
    }

    public function test_inactive_account_is_refused()
    {
        User::factory()->create(['email' => 'andi@inl.co.id', 'is_active' => false]);
        Http::fake(['portal.test/api/sso/verify' => Http::response($this->portalUser())]);

        $this->postJson('/api/sso/login', ['ssoToken' => 'abc'])->assertStatus(403);
    }

    public function test_admin_creates_a_contractor_account_that_can_log_in()
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $account = [
            'username' => 'budi.mj', 'name' => 'Budi', 'email' => 'budi@majujaya.co.id', 'password' => 'rahasia123',
            'role' => 'admin', 'tipe_akun' => 'kontraktor',
        ];

        // A contractor account needs the company name.
        $this->postJson('/api/users', $account)->assertStatus(422);

        // A contractor never gets an approver role, whatever was sent.
        $this->postJson('/api/users', $account + ['perusahaan' => 'CV Maju Jaya'])
            ->assertCreated()->assertJsonPath('data.role', 'user');

        $this->postJson('/api/login', ['email' => 'budi@majujaya.co.id', 'password' => 'rahasia123'])
            ->assertOk()->assertJsonPath('data.user.perusahaan', 'CV Maju Jaya');
    }

    public function test_public_registration_is_closed()
    {
        $this->postJson('/api/register', [
            'name' => 'X', 'email' => 'x@x.com', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertStatus(404);
    }

    public function test_a_forgotten_password_can_only_be_reset_by_admin()
    {
        $user = User::factory()->create(['email' => 'budi@majujaya.co.id', 'username' => 'budi.mj']);
        $oldToken = $user->createToken('auth_token')->plainTextToken;

        // The self-service flow is gone, for anyone.
        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertStatus(404);
        $this->postJson('/api/verify-otp', ['email' => $user->email, 'otp' => '123456'])->assertStatus(404);
        $this->postJson('/api/reset-password', [
            'email' => $user->email, 'reset_token' => 'x', 'password' => 'barubaru1', 'password_confirmation' => 'barubaru1',
        ])->assertStatus(404);

        // Only admin HSE can set a new password, and that ends the old sessions.
        $account = ['username' => 'budi.mj', 'name' => $user->name, 'email' => $user->email, 'role' => 'user', 'password' => 'barubaru1'];
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));
        $this->putJson("/api/users/{$user->id}", $account)->assertStatus(403);

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->putJson("/api/users/{$user->id}", $account)->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotEmpty($oldToken);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'barubaru1'])->assertOk();
    }

    public function test_location_owners_come_from_intes_employees()
    {
        Http::fake(['portal.test/api/sso/employees' => Http::response(['success' => true, 'data' => [
            ['employeeId' => 'emp-1', 'namaLengkap' => 'Andi Saputra', 'jabatan' => 'Supervisor', 'unitNama' => 'Refinery', 'email' => 'andi@inl.co.id', 'nrk' => '1001'],
            ['employeeId' => 'emp-2', 'namaLengkap' => 'Sari', 'jabatan' => 'Leader', 'unitNama' => 'Utility', 'email' => null, 'nrk' => '1002'],
        ]])]);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $location = Location::create(['name' => 'Refinery']);

        $this->getJson('/api/portal/employees?search=sari')->assertOk()->assertJsonCount(1, 'data');

        $this->putJson("/api/locations/{$location->id}/owners", ['employee_ids' => ['emp-1', 'emp-x']])->assertStatus(422);
        $this->putJson("/api/locations/{$location->id}/owners", ['employee_ids' => ['emp-1', 'emp-2']])
            ->assertOk()->assertJsonCount(2, 'data.owners');
        $this->putJson("/api/locations/{$location->id}/owners", ['employee_ids' => ['emp-2']])
            ->assertOk()->assertJsonCount(1, 'data.owners')->assertJsonPath('data.owners.0.nama', 'Sari');
    }
}
