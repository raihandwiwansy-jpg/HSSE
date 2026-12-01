<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\MasterBahaya;
use App\Models\MasterDepartemen;
use App\Models\MasterPeralatan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        foreach (['departemen', 'peralatan', 'bahaya', 'kategori-patrol'] as $type) {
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

        // Departemen has a unique name in the database: no error there either.
        MasterDepartemen::create(['nama' => 'Maintenance']);
        $this->postJson('/api/master-data/departemen/options', ['nama' => 'maintenance'])->assertOk();
        $this->assertSame(1, MasterDepartemen::count());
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
            $this->postJson('/api/master-data/personil/options', ['nama' => 'Budi'])->assertStatus(403);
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

        foreach (['apd', 'checklist', 'kategori-perilaku', 'tidak-ada'] as $type) {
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

    public function test_a_guest_cannot_add_options()
    {
        $this->postJson('/api/master-data/bahaya/options', ['nama' => 'Listrik'])->assertStatus(401);
    }
}
