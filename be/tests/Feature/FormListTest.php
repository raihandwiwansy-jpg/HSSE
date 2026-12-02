<?php

namespace Tests\Feature;

use App\Models\FormList;
use App\Models\Location;
use App\Models\MasterPermitField;
use App\Models\Permit;
use App\Models\SafetyPatrol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The checklists of the forms can be changed by admin HSE. */
class FormListTest extends TestCase
{
    use RefreshDatabase;

    private function as(string $role, array $extra = []): User
    {
        $user = User::factory()->create(['role' => $role] + $extra);
        Sanctum::actingAs($user);

        return $user;
    }

    private function listOf(string $form, string $key): FormList
    {
        return FormList::where('form', $form)->where('key', $key)->firstOrFail();
    }

    public function test_the_table_starts_with_the_lists_the_forms_always_had()
    {
        $this->assertSame(39, FormList::count());
        $this->assertSame(275, FormList::all()->sum(fn (FormList $list) => count($list->items)));

        // Everyone filling a form can read them.
        $this->as('user', ['tipe_akun' => 'kontraktor', 'perusahaan' => 'CV Maju Jaya']);
        $patrol = collect($this->getJson('/api/form-lists?form=safety_patrol')->assertOk()->json('data'));
        $this->assertSame(
            ['Reactions of People', 'PPE (Alat Pelindung Diri)', 'Position of People', 'Tools and Equipment', 'Procedure and Housekeeping'],
            $patrol->pluck('title')->all()
        );
        $this->assertFalse($patrol->first()['is_changed']);

        // Seeding again adds nothing and overwrites nothing.
        $this->listOf('gwp', 'ppe')->update(['items' => ['Helmet']]);
        FormList::seedDefaults();
        $this->assertSame(39, FormList::count());
        $this->assertSame(['Helmet'], $this->listOf('gwp', 'ppe')->items);
    }

    public function test_admin_changes_the_items_of_a_list_and_can_go_back_to_the_default()
    {
        $list = $this->listOf('gwp', 'ppe');
        $this->as('admin');

        $response = $this->putJson("/api/form-lists/{$list->id}", [
            'items' => ['  Helmet ', 'Safety   shoes', 'Face shield'],
            // A list tied to a place on the official form keeps its name and stays on.
            'title' => 'Judul lain', 'is_active' => false,
        ])->assertOk();

        $response->assertJsonPath('data.items', ['Helmet', 'Safety shoes', 'Face shield'])
            ->assertJsonPath('data.title', 'Peralatan Keamanan (APD)')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_changed', true);

        // Items are told apart by their label: no blanks, no repeats.
        $this->putJson("/api/form-lists/{$list->id}", ['items' => []])->assertStatus(422);
        $this->putJson("/api/form-lists/{$list->id}", ['items' => ['Helmet', '   ']])->assertStatus(422);
        $this->putJson("/api/form-lists/{$list->id}", ['items' => ['Helmet', 'helmet']])->assertStatus(422);

        $this->postJson("/api/form-lists/{$list->id}/reset")->assertOk()->assertJsonPath('data.is_changed', false);
        $this->assertCount(10, $list->fresh()->items);
        // A shipped list cannot be removed.
        $this->deleteJson("/api/form-lists/{$list->id}")->assertStatus(422);
    }

    public function test_safety_forms_take_new_categories_that_can_be_renamed_reordered_and_switched_off()
    {
        $this->as('admin');

        $created = $this->postJson('/api/form-lists', [
            'form' => 'safety_patrol', 'title' => 'Kendaraan & Alat Berat', 'items' => ['Forklift tanpa sabuk pengaman', 'Melebihi batas kecepatan'],
        ])->assertCreated()->assertJsonPath('data.is_default', false)->json('data');
        // The key never lands on a field a report already has (observasi, extra, ...).
        $this->assertSame('kat_kendaraan_alat_berat', $created['key']);
        $this->assertSame('kat_extra', $this->postJson('/api/form-lists', ['form' => 'safety_patrol', 'title' => 'Extra', 'items' => ['x']])->json('data.key'));
        FormList::where('key', 'kat_extra')->delete();

        // Permit forms have a fixed set of lists.
        $this->postJson('/api/form-lists', ['form' => 'gwp', 'title' => 'Baru', 'items' => ['x']])->assertStatus(422);

        $this->putJson("/api/form-lists/{$created['id']}", ['title' => 'Kendaraan'])->assertOk()->assertJsonPath('data.title', 'Kendaraan');

        // Put the new category first.
        $ids = FormList::ofForm('safety_patrol')->pluck('id')->all();
        $order = array_merge([$created['id']], array_values(array_diff($ids, [$created['id']])));
        $this->putJson('/api/form-lists/order', ['form' => 'safety_patrol', 'ids' => $order])
            ->assertOk()->assertJsonPath('data.0.title', 'Kendaraan');
        $this->putJson('/api/form-lists/order', ['form' => 'safety_patrol', 'ids' => array_slice($order, 1)])->assertStatus(422);

        // A shipped category is switched off rather than removed, and comes back with a reset.
        $ppe = $this->listOf('safety_patrol', 'ppe');
        $this->putJson("/api/form-lists/{$ppe->id}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

        $this->as('user');
        $titles = collect($this->getJson('/api/form-lists?form=safety_patrol')->json('data'))->pluck('title')->all();
        $this->assertSame('Kendaraan', $titles[0]);
        $this->assertNotContains('PPE (Alat Pelindung Diri)', $titles);
        // ?all=1 is the admin's view.
        $this->assertCount(count($titles), $this->getJson('/api/form-lists?form=safety_patrol&all=1')->json('data'));

        $this->as('admin');
        $this->assertCount(6, $this->getJson('/api/form-lists?form=safety_patrol&all=1')->json('data'));
        $this->deleteJson("/api/form-lists/{$created['id']}")->assertOk();
        $this->postJson("/api/form-lists/{$ppe->id}/reset")->assertOk()->assertJsonPath('data.is_active', true);
    }

    public function test_only_admin_changes_the_lists()
    {
        $list = $this->listOf('gwp', 'ppe');

        foreach (['user', 'supervisor', 'audit', 'kasubag'] as $role) {
            $this->as($role);
            $this->getJson('/api/form-lists/forms')->assertStatus(403);
            $this->putJson("/api/form-lists/{$list->id}", ['items' => ['x']])->assertStatus(403);
            $this->postJson('/api/form-lists', ['form' => 'safety_patrol', 'title' => 'Baru', 'items' => ['x']])->assertStatus(403);
            $this->postJson("/api/form-lists/{$list->id}/reset")->assertStatus(403);
            $this->deleteJson("/api/form-lists/{$list->id}")->assertStatus(403);
        }

        $this->assertCount(10, $list->fresh()->items);
    }

    public function test_a_safety_report_keeps_the_categories_it_was_filled_against()
    {
        MasterPermitField::create(['permit_type' => 'safety_patrol', 'field_name' => 'cuaca', 'field_label' => 'Cuaca', 'field_type' => 'dropdown', 'options' => ['Cerah', 'Hujan']]);
        $reporter = $this->as('user');

        $id = $this->postJson('/api/safety-patrol', [
            'tanggal' => '2026-12-02', 'lokasi' => 'Refinery',
            'observation_data' => json_encode([
                'ppe' => ['items' => [['label' => 'Tidak/Menggunakan Helmet', 'checked' => true]]],
                'extra' => ['cuaca' => 'Hujan'],
                // Whatever the client sends under these keys is replaced.
                '_lists' => ['ppe' => ['title' => 'Palsu', 'items' => []]],
            ]),
        ])->assertCreated()->json('data.id');

        $stored = SafetyPatrol::find($id)->observation_data;
        $this->assertSame('PPE (Alat Pelindung Diri)', $stored['_lists']['ppe']['title']);
        $this->assertCount(7, $stored['_lists']['ppe']['items']);
        $this->assertSame([['name' => 'cuaca', 'label' => 'Cuaca', 'type' => 'dropdown']], $stored['_fields']);
        $this->assertSame('Hujan', $stored['extra']['cuaca']);

        // Admin changes the category afterwards: the report still carries what it was filled against.
        $this->as('admin');
        $this->putJson('/api/form-lists/' . $this->listOf('safety_patrol', 'ppe')->id, ['items' => ['Helm tidak dipakai']])->assertOk();
        $this->assertCount(7, SafetyPatrol::find($id)->observation_data['_lists']['ppe']['items']);

        // Edited later, it is filled against the lists of that moment.
        Sanctum::actingAs($reporter);
        $this->putJson("/api/safety-patrol/{$id}", ['observation_data' => json_encode(['ppe' => ['items' => [['label' => 'Helm tidak dipakai', 'checked' => true]]]])])->assertOk();
        $this->assertSame(['Helm tidak dipakai'], SafetyPatrol::find($id)->observation_data['_lists']['ppe']['items']);
    }

    public function test_a_permit_form_keeps_its_lists_and_hse_must_tick_every_item()
    {
        $pemohon = User::factory()->create(['role' => 'user']);
        $hse = User::factory()->create(['role' => 'admin']);
        $location = Location::create(['name' => 'Refinery']);

        Sanctum::actingAs($pemohon);
        $id = $this->postJson('/api/permit', [
            'judul' => 'Perbaikan pompa P-101', 'location_id' => $location->id, 'tanggal' => now()->addDay()->toDateString(),
            'pukul_mulai' => '08:00', 'pukul_selesai' => '16:00', 'departemen' => 'Maintenance',
            'deskripsi_pekerjaan' => 'Ganti mechanical seal', 'peralatan' => 'Kunci pas', 'submit' => true,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($hse);
        $this->postJson("/api/permit/{$id}/hse-review", ['decision' => 'require', 'required_permits' => ['hwp'], 'jsa_required' => false])->assertOk();
        $hwp = Permit::where('parent_id', $id)->firstOrFail();

        // The pemohon fills the forms; a list sent by the client is not trusted.
        Sanctum::actingAs($pemohon);
        $this->putJson("/api/permit/{$id}", ['detail_data' => ['ppe_checklist' => ['Helmet'], '_lists' => ['ppe' => ['items' => []]]]])->assertOk();
        $this->putJson("/api/permit/{$hwp->id}", ['detail_data' => ['bahaya_checklist' => ['Kebakaran']]])->assertOk();
        $this->assertCount(10, Permit::find($id)->detail->detail_data['_lists']['ppe']['items']);
        $this->assertArrayHasKey('bahaya_1', $hwp->fresh()->detail->detail_data['_lists']);
        $this->postJson("/api/permit/{$id}/submit-forms")->assertOk();

        // Admin shortens the GWP list of APD afterwards: the permit keeps the ten it was filled against.
        Sanctum::actingAs($hse);
        $this->putJson('/api/form-lists/' . $this->listOf('gwp', 'ppe')->id, ['items' => ['Helmet']])->assertOk();
        // HSE completing its part of the form does not move the copy either.
        $this->putJson("/api/permit/{$id}", ['detail_data' => ['catatan_hse' => 'Diperiksa']])->assertOk();
        $this->assertCount(10, Permit::find($id)->detail->detail_data['_lists']['ppe']['items']);

        // Approval needs every verification item of every permit in the package.
        $gwpItems = FormList::hseVerificationItems('gwp');
        $hwpItems = FormList::hseVerificationItems('hwp');
        $this->postJson("/api/permit/{$id}/hse-verify", ['decision' => 'approve', 'hse_data' => ['checklist' => ['gwp' => $gwpItems]]])
            ->assertStatus(422);
        $this->postJson("/api/permit/{$id}/hse-verify", ['decision' => 'approve', 'hse_data' => ['checklist' => ['gwp' => $gwpItems, 'hwp' => array_slice($hwpItems, 1)]]])
            ->assertStatus(422);
        $this->postJson("/api/permit/{$id}/hse-verify", ['decision' => 'approve', 'hse_data' => ['checklist' => ['gwp' => $gwpItems, 'hwp' => $hwpItems]]])
            ->assertOk()->assertJsonPath('data.status', 'hse_approved');

        $permit = Permit::find($id);
        // What HSE ticked is kept together with the lists as they were.
        $this->assertSame($hwpItems, $permit->workflow_data['hse_verification']['lists']['hwp']);
        $this->assertSame($gwpItems, $permit->detail->detail_data['checklist_hse']);
    }
}
