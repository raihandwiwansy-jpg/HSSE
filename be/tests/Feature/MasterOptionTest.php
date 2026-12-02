<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\MasterBahaya;
use App\Models\MasterDepartemen;
use App\Models\MasterPeralatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Adding an option straight from a form dropdown. */
class MasterOptionTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsRole(string $role, array $extra = []): User
    {
        $user = User::factory()->create(['role' => $role] + $extra);
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_anyone_filling_a_form_can_add_to_the_open_lists()
    {
        // A contractor is the least privileged account there is.
        $this->actingAsRole('user', ['tipe_akun' => 'kontraktor', 'perusahaan' => 'CV Maju Jaya']);

        foreach (['peralatan', 'bahaya', 'kategori-patrol'] as $type) {
            $this->postJson("/api/master-data/{$type}/options", ['nama' => 'Pilihan baru'])
                ->assertCreated()
                ->assertJsonPath('data.nama', 'Pilihan baru');

            // The dropdown reads the list from here.
            $this->assertContains('Pilihan baru', collect($this->getJson("/api/master-data/{$type}")->json('data'))->pluck('nama')->all());
        }
    }

    public function test_a_name_that_is_already_there_is_reused_instead_of_duplicated()
    {
        $this->actingAsRole('user');
        $existing = MasterBahaya::create(['nama' => 'Jatuh dari ketinggian']);

        // Another case and stray spaces are still the same option.
        $this->postJson('/api/master-data/bahaya/options', ['nama' => '  jatuh   DARI ketinggian '])
            ->assertOk()
            ->assertJsonPath('data.id', $existing->id)
            ->assertJsonPath('data.nama', 'Jatuh dari ketinggian');

        $this->assertSame(1, MasterBahaya::count());
    }

    public function test_the_name_is_tidied_and_required()
    {
        $this->actingAsRole('user');

        $this->postJson('/api/master-data/peralatan/options', ['nama' => "  Mesin   las\tTIG "])
            ->assertCreated()->assertJsonPath('data.nama', 'Mesin las TIG');

        $this->postJson('/api/master-data/peralatan/options', ['nama' => '   '])->assertStatus(422);
        $this->postJson('/api/master-data/peralatan/options', [])->assertStatus(422);
        $this->postJson('/api/master-data/peralatan/options', ['nama' => str_repeat('a', 256)])->assertStatus(422);

        $this->assertSame(1, MasterPeralatan::count());
    }

    public function test_only_admin_adds_a_location_from_a_dropdown()
    {
        // A new location has no owner yet, so a pemohon may not create one.
        foreach (['user', 'supervisor', 'audit', 'kasubag'] as $role) {
            $this->actingAsRole($role);
            $this->postJson('/api/master-data/lokasi/options', ['nama' => 'Gudang Baru'])->assertStatus(403);
        }
        $this->assertSame(0, Location::count());

        $this->actingAsRole('admin');
        $id = $this->postJson('/api/master-data/lokasi/options', ['nama' => 'Gudang Baru'])
            ->assertCreated()->assertJsonPath('data.name', 'Gudang Baru')->json('data.id');

        // It shows up where the permit request form reads its locations.
        $this->assertContains($id, collect($this->getJson('/api/locations')->json('data'))->pluck('id')->all());
        $this->postJson('/api/master-data/lokasi/options', ['nama' => 'gudang baru'])->assertOk()->assertJsonPath('data.id', $id);
    }

    public function test_lists_that_need_more_than_a_name_cannot_be_added_to_from_a_dropdown()
    {
        $this->actingAsRole('admin');

        // Departemen comes from InTes; the others need more than a name or are no longer used.
        foreach (['departemen', 'apd', 'checklist', 'kategori-perilaku', 'personil', 'risiko', 'shift', 'tidak-ada'] as $type) {
            $this->postJson("/api/master-data/{$type}/options", ['nama' => 'X'])->assertStatus(422);
        }
    }

    public function test_the_rest_of_master_data_is_still_admin_only()
    {
        $row = MasterBahaya::create(['nama' => 'Mekanis']);
        $this->actingAsRole('user');

        $this->postJson('/api/master-data/bahaya', ['nama' => 'Listrik'])->assertStatus(403);
        $this->putJson("/api/master-data/bahaya/{$row->id}", ['nama' => 'Diubah'])->assertStatus(403);
        $this->deleteJson("/api/master-data/bahaya/{$row->id}")->assertStatus(403);

        $this->assertSame('Mekanis', $row->fresh()->nama);
    }

    public function test_admin_maintains_only_the_lists_that_are_still_in_the_menu()
    {
        $this->actingAsRole('admin');

        foreach (['peralatan', 'bahaya', 'kategori-patrol'] as $type) {
            $id = $this->postJson("/api/master-data/{$type}", ['nama' => 'Baru'])->assertCreated()->json('data.id');
            $this->putJson("/api/master-data/{$type}/{$id}", ['nama' => 'Diubah'])->assertOk();
            $this->deleteJson("/api/master-data/{$type}/{$id}")->assertOk();
        }

        // Retired lists, and lists kept elsewhere (InTes, the Lokasi and APD screens), cannot be changed here.
        foreach (['departemen', 'personil', 'risiko', 'shift', 'lokasi'] as $type) {
            $this->postJson("/api/master-data/{$type}", ['nama' => 'Baru', 'name' => 'Baru'])->assertStatus(422);
        }
        $this->postJson('/api/master-data/checklist', ['kategori' => 'Umum', 'item' => 'Baru'])->assertStatus(422);
        $this->postJson('/api/master-data/kategori-perilaku', ['nama' => 'Baru', 'tipe' => 'safe'])->assertStatus(422);
        $this->getJson('/api/master-data/seed')->assertStatus(404);

        // They can still be read: older forms and configured fields may point at them.
        $this->getJson('/api/master-data/shift')->assertOk();
    }

    public function test_departments_come_from_intes_with_the_local_list_as_fallback()
    {
        $this->actingAsRole('user');
        MasterDepartemen::create(['nama' => 'Daftar Lama']);

        // InTes not configured: the old local list.
        $this->getJson('/api/master-data/departemen')->assertOk()
            ->assertJsonPath('source', 'lokal')->assertJsonPath('data.0.nama', 'Daftar Lama');

        config(['services.portal.url' => 'https://portal.test', 'services.portal.internal_token' => 'secret']);
        Http::fake(['portal.test/api/sso/organization-units' => Http::response(['success' => true, 'data' => [
            ['id' => 'u-2', 'kode' => 'PRD', 'nama' => 'Produksi', 'tipe' => 'bagian', 'parentId' => null, 'isActive' => true],
            ['id' => 'u-1', 'kode' => 'HSE', 'nama' => 'HSSE', 'tipe' => 'bagian', 'parentId' => null, 'isActive' => true],
            ['id' => 'u-3', 'kode' => 'OLD', 'nama' => 'Unit Lama', 'tipe' => 'seksi', 'parentId' => 'u-2', 'isActive' => false],
        ]])]);

        $response = $this->getJson('/api/master-data/departemen')->assertOk()->assertJsonPath('source', 'intes');
        // Active units only, by name.
        $this->assertSame(['HSSE', 'Produksi'], collect($response->json('data'))->pluck('nama')->all());
        Http::assertSent(fn ($request) => $request->hasHeader('x-internal', 'secret'));
    }

    public function test_headcount_on_the_dashboard_comes_from_intes()
    {
        $this->actingAsRole('admin');

        // InTes not configured: the dashboard still loads.
        $this->getJson('/api/dashboard/stats')->assertOk()->assertJsonPath('data.total_karyawan', 0);

        \Illuminate\Support\Facades\Cache::flush();
        config(['services.portal.url' => 'https://portal.test', 'services.portal.internal_token' => 'secret']);
        Http::fake(['portal.test/api/sso/employees' => Http::response(['success' => true, 'data' => [
            ['employeeId' => 'emp-1', 'namaLengkap' => 'Andi'],
            ['employeeId' => 'emp-2', 'namaLengkap' => 'Sari'],
            ['employeeId' => 'emp-3', 'namaLengkap' => 'Tono'],
        ]])]);

        $this->getJson('/api/dashboard/stats')->assertOk()->assertJsonPath('data.total_karyawan', 3);
    }

    public function test_a_guest_cannot_add_options()
    {
        $this->postJson('/api/master-data/bahaya/options', ['nama' => 'Listrik'])->assertStatus(401);
    }
}
