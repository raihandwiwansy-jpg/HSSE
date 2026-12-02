<?php

namespace Tests\Feature;

use App\Models\AccountRequest;
use App\Models\SafetyInduction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A contractor asks for an account; admin HSE accepts or declines. */
class AccountRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(AccountRequest::DISK);
    }

    private function pdf(string $name = 'kontrak.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    private function form(array $overrides = []): array
    {
        return $overrides + [
            'nama' => 'Supiyanto',
            'email' => 'Supiyanto@Example.com',
            'username' => 'supiyanto',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'perusahaan' => 'SPSI',
            'nik' => '1208232712800003',
            'tempat_lahir' => 'Medan',
            'tanggal_lahir' => '1980-12-27',
            'jabatan' => 'Foreman',
            'no_hp' => '0812-3456-7890',
            'no_reg_induction' => ' 112/inl/id-si/vii/2025 ',
            'kontrak' => $this->pdf(),
        ];
    }

    private function induction(array $overrides = []): SafetyInduction
    {
        return SafetyInduction::create($overrides + [
            'no_reg' => '112/INL/ID-SI/VII/2025', 'nama' => 'Supiyanto', 'nik' => '1208232712800003', 'kontraktor' => 'SPSI',
            'tanggal_induction' => SafetyInduction::today()->subMonth()->toDateString(),
            'berlaku_sampai' => SafetyInduction::today()->addMonths(5)->toDateString(),
        ]);
    }

    private function submit(array $overrides = []): AccountRequest
    {
        $number = $this->post('/api/account-requests', $this->form($overrides), ['Accept' => 'application/json'])
            ->assertCreated()->json('data.request_number');

        return AccountRequest::where('request_number', $number)->firstOrFail();
    }

    private function asAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_a_contractor_sends_a_request_and_gets_a_number()
    {
        $response = $this->post('/api/account-requests', $this->form([
            'lampiran' => [$this->pdf('sertifikat.pdf'), UploadedFile::fake()->image('ktp.jpg')],
        ]), ['Accept' => 'application/json']);

        $response->assertCreated()->assertJsonPath('data.status', 'pending');
        $number = $response->json('data.request_number');
        $this->assertMatchesRegularExpression('/^REQ-\d{4}-\d{5}$/', $number);
        // Neither the password nor anything of the admin's side goes back.
        $this->assertArrayNotHasKey('password', $response->json('data'));

        $request = AccountRequest::where('request_number', $number)->first();
        $this->assertSame('supiyanto@example.com', $request->email);
        $this->assertSame('112/INL/ID-SI/VII/2025', $request->no_reg_induction);
        $this->assertTrue(Hash::check('rahasia123', $request->password));

        // No account yet: that needs admin HSE.
        $this->assertSame(0, User::where('email', 'supiyanto@example.com')->count());
        $this->postJson('/api/login', ['email' => 'supiyanto@example.com', 'password' => 'rahasia123'])->assertStatus(401);

        // The contract page and the two extra files sit on the private disk under random names.
        $this->assertSame(['kontrak', 'lainnya', 'lainnya'], $request->files->pluck('jenis')->all());
        $this->assertSame('kontrak.pdf', $request->files->first()->nama_asli);
        foreach ($request->files as $file) {
            Storage::disk(AccountRequest::DISK)->assertExists($file->path);
            $this->assertStringNotContainsString('kontrak', basename($file->path));
        }
    }

    public function test_the_form_is_checked()
    {
        $post = fn (array $overrides) => $this->post('/api/account-requests', $this->form($overrides), ['Accept' => 'application/json']);

        // The signed contract page is required, and must be a PDF or a picture.
        $post(['kontrak' => null])->assertStatus(422)->assertJsonValidationErrors('kontrak');
        $post(['kontrak' => UploadedFile::fake()->create('kontrak.exe', 10, 'application/x-msdownload')])
            ->assertStatus(422)->assertJsonValidationErrors('kontrak');
        $post(['kontrak' => UploadedFile::fake()->create('besar.pdf', 6000, 'application/pdf')])
            ->assertStatus(422)->assertJsonValidationErrors('kontrak');

        $post(['no_reg_induction' => ''])->assertStatus(422)->assertJsonValidationErrors('no_reg_induction');
        $post(['nik' => '12345'])->assertStatus(422)->assertJsonValidationErrors('nik');
        $post(['password_confirmation' => 'lain'])->assertStatus(422)->assertJsonValidationErrors('password');
        $post(['password' => 'pendek', 'password_confirmation' => 'pendek'])->assertStatus(422)->assertJsonValidationErrors('password');
        $post(['perusahaan' => ''])->assertStatus(422)->assertJsonValidationErrors('perusahaan');
        $post(['lampiran' => array_fill(0, 6, $this->pdf())])->assertStatus(422)->assertJsonValidationErrors('lampiran');

        // An email that already has an account, or already has a request waiting.
        User::factory()->create(['email' => 'ada@example.com']);
        $post(['email' => 'ada@example.com'])->assertStatus(422)->assertJsonValidationErrors('email');

        $this->assertSame(0, AccountRequest::count());
        $this->submit();
        $post(['username' => null])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertSame(1, AccountRequest::count());
        $this->assertCount(1, Storage::disk(AccountRequest::DISK)->allFiles());
    }

    public function test_the_contractor_checks_the_status_with_number_and_email()
    {
        $request = $this->submit();
        $lookup = fn (string $number, string $email) => $this->postJson('/api/account-requests/status', [
            'request_number' => $number, 'email' => $email,
        ]);

        $lookup(strtolower($request->request_number), 'SUPIYANTO@example.com')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.status_label', 'Menunggu persetujuan')
            ->assertJsonPath('data.alasan_tolak', null);

        // The number alone is not enough, and a wrong pair says nothing about which half was wrong.
        $lookup($request->request_number, 'orang.lain@example.com')->assertStatus(404);
        $lookup('REQ-2026-99999', 'supiyanto@example.com')->assertStatus(404);
        $this->postJson('/api/account-requests/status', ['request_number' => $request->request_number])->assertStatus(422);
    }

    public function test_only_admin_sees_and_decides_requests()
    {
        $request = $this->submit();
        $fileId = $request->files->first()->id;

        // Without logging in.
        $this->getJson('/api/account-requests')->assertStatus(401);
        $this->getJson("/api/account-requests/{$request->id}/files/{$fileId}")->assertStatus(401);

        foreach (['user', 'supervisor', 'audit', 'kasubag'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/account-requests')->assertStatus(403);
            $this->getJson("/api/account-requests/{$request->id}")->assertStatus(403);
            $this->getJson("/api/account-requests/{$request->id}/files/{$fileId}")->assertStatus(403);
            $this->postJson("/api/account-requests/{$request->id}/approve")->assertStatus(403);
            $this->postJson("/api/account-requests/{$request->id}/reject", ['alasan' => 'Tidak lengkap'])->assertStatus(403);
        }

        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_admin_reads_a_request_with_its_files_and_the_induction_check()
    {
        $this->induction();
        // An older induction of the same person.
        $this->induction(['no_reg' => '020/INL/ID-SI/I/2025', 'tanggal_induction' => '2025-01-10', 'berlaku_sampai' => '2025-07-11']);
        $request = $this->submit();
        $this->asAdmin();

        $listed = $this->getJson('/api/account-requests?search=spsi')->assertOk()
            ->assertJsonPath('data.0.request_number', $request->request_number)
            ->assertJsonPath('data.0.induction_state', 'valid')
            ->assertJsonPath('data.0.files_count', 1)
            ->json('data.0');
        $this->assertArrayNotHasKey('password', $listed);

        $detail = $this->getJson("/api/account-requests/{$request->id}")->assertOk()
            ->assertJsonPath('data.induction_state', 'valid')
            ->assertJsonPath('data.induction_record.no_reg', '112/INL/ID-SI/VII/2025')
            ->assertJsonCount(2, 'data.induction_history')
            ->json('data');
        // Neither the password hash nor where the files sit on the server goes out.
        $this->assertArrayNotHasKey('password', $detail);
        $this->assertArrayNotHasKey('path', $detail['files'][0]);

        $file = $this->get("/api/account-requests/{$request->id}/files/{$detail['files'][0]['id']}");
        $file->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', $file->headers->get('Content-Disposition'));

        // A file of another request cannot be reached through this one.
        $other = $this->submit(['email' => 'lain@example.com', 'username' => 'lain', 'nik' => '1208181307840001']);
        $this->getJson("/api/account-requests/{$request->id}/files/{$other->files->first()->id}")->assertStatus(404);
    }

    public function test_the_induction_number_is_checked_against_the_register()
    {
        $this->asAdmin();
        $state = fn (AccountRequest $request) => $this->getJson("/api/account-requests/{$request->id}")->json('data.induction_state');

        $request = $this->submit();
        $this->assertSame('not_found', $state($request));

        // Entered in the register afterwards: the request reads as valid without being resent.
        $record = $this->induction();
        $this->assertSame('valid', $state($request));

        $record->update(['berlaku_sampai' => SafetyInduction::today()->subDay()->toDateString()]);
        $this->assertSame('expired', $state($request));

        // The number exists but belongs to somebody else.
        $record->update(['nik' => '1208181307840001', 'berlaku_sampai' => SafetyInduction::today()->addMonth()->toDateString()]);
        $this->assertSame('nik_mismatch', $state($request));
    }

    public function test_accepting_a_request_creates_a_contractor_account()
    {
        $request = $this->submit();
        $admin = $this->asAdmin();

        $this->postJson("/api/account-requests/{$request->id}/approve")
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.user.email', 'supiyanto@example.com');

        $user = User::where('email', 'supiyanto@example.com')->firstOrFail();
        $this->assertSame('kontraktor', $user->tipe_akun);
        // Never an approver role, whatever happens.
        $this->assertSame('user', $user->role);
        $this->assertSame('SPSI', $user->perusahaan);
        $this->assertSame('1208232712800003', $user->nik);
        $this->assertSame('supiyanto', $user->username);
        $this->assertTrue($user->is_active);
        $this->assertSame($admin->id, $request->fresh()->reviewed_by);
        $this->assertSame($user->id, $request->fresh()->user_id);

        // The contractor logs in with the password chosen when registering.
        $this->postJson('/api/login', ['email' => 'supiyanto@example.com', 'password' => 'rahasia123'])
            ->assertOk()->assertJsonPath('data.user.tipe_akun', 'kontraktor');
        $this->postJson('/api/account-requests/status', ['request_number' => $request->request_number, 'email' => $request->email])
            ->assertOk()->assertJsonPath('data.status', 'approved');

        // Decided once.
        $this->postJson("/api/account-requests/{$request->id}/approve")->assertStatus(422);
        $this->postJson("/api/account-requests/{$request->id}/reject", ['alasan' => 'Berubah pikiran'])->assertStatus(422);
        $this->assertSame(1, User::where('email', 'supiyanto@example.com')->count());
    }

    public function test_an_email_or_username_taken_in_the_meantime_does_not_break_acceptance()
    {
        $request = $this->submit();
        $this->asAdmin();

        // Someone took the username: the account is made without it.
        User::factory()->create(['username' => 'supiyanto']);
        // Someone took the email: the request cannot be accepted any more.
        $taken = User::factory()->create(['email' => 'supiyanto@example.com']);
        $this->postJson("/api/account-requests/{$request->id}/approve")->assertStatus(422);
        $this->assertSame('pending', $request->fresh()->status);

        $taken->delete();
        $this->postJson("/api/account-requests/{$request->id}/approve")->assertOk();
        $this->assertNull(User::where('email', 'supiyanto@example.com')->first()->username);
    }

    public function test_declining_needs_a_reason_the_contractor_can_read()
    {
        $request = $this->submit();
        $this->asAdmin();

        $this->postJson("/api/account-requests/{$request->id}/reject", [])->assertStatus(422);
        $this->postJson("/api/account-requests/{$request->id}/reject", ['alasan' => 'x'])->assertStatus(422);
        $this->postJson("/api/account-requests/{$request->id}/reject", ['alasan' => 'Halaman pengesahan belum ditandatangani.'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertSame(0, User::where('email', 'supiyanto@example.com')->count());
        $this->postJson('/api/account-requests/status', ['request_number' => $request->request_number, 'email' => $request->email])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.alasan_tolak', 'Halaman pengesahan belum ditandatangani.');

        // The contractor can register again with the same email.
        $again = $this->submit();
        $this->assertNotSame($request->request_number, $again->request_number);
        $this->getJson('/api/account-requests/counts')->assertOk()
            ->assertJsonPath('data.pending', 1)->assertJsonPath('data.rejected', 1)->assertJsonPath('data.approved', 0);
    }
}
