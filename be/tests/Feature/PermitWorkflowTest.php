<?php

namespace Tests\Feature;

use App\Models\FormList;
use App\Models\Location;
use App\Models\Permit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PermitWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $pemohon;
    private User $hse;
    private User $owner;
    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pemohon = User::factory()->create([
            'role' => 'user', 'tipe_akun' => 'kontraktor', 'perusahaan' => 'CV Maju Jaya',
        ]);
        $this->hse = User::factory()->create(['role' => 'admin', 'jabatan' => 'HSE Officer']);
        $this->owner = User::factory()->create([
            'role' => 'user', 'employee_id' => 'emp-owner', 'jabatan' => 'Supervisor Refinery',
        ]);

        $this->location = Location::create(['name' => 'Refinery']);
        $this->location->owners()->create(['employee_id' => 'emp-owner', 'nama' => $this->owner->name]);
    }

    private function requestPayload(array $overrides = []): array
    {
        return $overrides + [
            'judul' => 'Perbaikan pompa P-101',
            'location_id' => $this->location->id,
            'tanggal' => '2026-12-02',
            'pukul_mulai' => '08:00',
            'pukul_selesai' => '16:00',
            'departemen' => 'CV Maju Jaya',
            'deskripsi_pekerjaan' => 'Ganti mechanical seal',
            'peralatan' => 'Kunci pas, gerinda',
            'submit' => true,
        ];
    }

    private function actAs(User $user): self
    {
        Sanctum::actingAs($user);
        return $this;
    }

    /** Every item HSE has to tick for the permits of a package. */
    private function hseChecklist(int $id): array
    {
        $root = Permit::with('children')->findOrFail($id);

        return collect([$root])->merge($root->children)
            ->mapWithKeys(fn (Permit $permit) => [$permit->jenis => FormList::hseVerificationItems($permit->jenis)])
            ->all();
    }

    private function jsaRows(): array
    {
        return [[
            'proses' => 'Persiapan', 'tahapan' => 'Isolasi pompa', 'identifikasi_bahaya' => 'Tekanan sisa',
            'deskripsi_bahaya' => 'Cairan menyembur', 'tindakan_pengendalian' => 'LOTO dan drain',
        ]];
    }

    /** Bring a permit to the point where the forms are with HSE. */
    private function permitWithFormsSubmitted(array $required = ['hwp']): Permit
    {
        $id = $this->actAs($this->pemohon)->postJson('/api/permit', $this->requestPayload())->json('data.id');

        $this->actAs($this->hse)->postJson("/api/permit/{$id}/hse-review", [
            'decision' => 'require', 'required_permits' => $required, 'jsa_required' => true,
        ])->assertOk();

        $permit = Permit::with('children')->findOrFail($id);

        $this->actAs($this->pemohon)->putJson("/api/permit/{$id}", ['detail_data' => [
            'checklist_pemohon' => ['Petugas operasi telah menggunakan/melengkapi APD yang diperlukan'],
            'ppe_checklist' => ['Helmet'],
            'jsa_tahapan' => $this->jsaRows(),
        ]])->assertOk();

        foreach ($permit->children as $child) {
            $this->putJson("/api/permit/{$child->id}", ['detail_data' => ['deskripsi_pekerjaan' => 'Las pipa']])->assertOk();
        }

        $this->postJson("/api/permit/{$id}/submit-forms")->assertOk();

        return $permit->fresh();
    }

    public function test_full_flow_from_request_to_archive()
    {
        // 1. Pemohon sends the request: only the GWP exists.
        $response = $this->actAs($this->pemohon)->postJson('/api/permit', $this->requestPayload());
        $response->assertCreated()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.jenis', 'gwp');
        $id = $response->json('data.id');
        $this->assertSame(1, Permit::count());

        // 2. HSE requires a hot work permit and a JSA.
        $this->actAs($this->hse)->postJson("/api/permit/{$id}/hse-review", [
            'decision' => 'require', 'required_permits' => ['hwp'], 'jsa_required' => true,
        ])->assertOk()->assertJsonPath('data.status', 'need_forms')->assertJsonCount(1, 'data.children');

        $hwp = Permit::where('parent_id', $id)->firstOrFail();
        $this->assertSame('hwp', $hwp->jenis);
        $this->assertSame('need_forms', $hwp->status);

        // 3. Forms are incomplete until the GWP, the JSA and the HWP are filled.
        $this->actAs($this->pemohon)->postJson("/api/permit/{$id}/submit-forms")->assertStatus(422);

        $this->putJson("/api/permit/{$id}", ['detail_data' => [
            'ppe_checklist' => ['Helmet'],
            'jsa_tahapan' => $this->jsaRows(),
            // Not the pemohon's to write: must be ignored.
            'checklist_hse' => ['dipalsukan'],
            'persetujuan_pemberi_izin_nama' => 'Palsu',
            'lokasi' => 'Tempat lain',
        ]])->assertOk();
        $this->putJson("/api/permit/{$hwp->id}", ['detail_data' => ['deskripsi_pekerjaan' => 'Las pipa']])->assertOk();

        $detail = Permit::find($id)->detail->detail_data;
        $this->assertArrayNotHasKey('checklist_hse', $detail);
        $this->assertArrayNotHasKey('persetujuan_pemberi_izin_nama', $detail);
        $this->assertSame('Refinery', $detail['lokasi']);

        $this->postJson("/api/permit/{$id}/submit-forms")->assertOk()->assertJsonPath('data.status', 'forms_submitted');
        $this->assertSame($this->pemohon->name, Permit::find($id)->detail->detail_data['persetujuan_pemohon_nama']);

        // 4. Pemilik lokasi cannot approve before HSE has.
        $this->actAs($this->owner)->postJson("/api/permit/{$id}/owner-approve", ['decision' => 'approve'])->assertStatus(403);

        $this->actAs($this->hse)->postJson("/api/permit/{$id}/hse-verify", [
            'decision' => 'approve',
            'hse_data' => ['checklist' => $this->hseChecklist($id)],
        ])->assertOk()->assertJsonPath('data.status', 'hse_approved');

        $detail = Permit::find($id)->detail->detail_data;
        $this->assertSame($this->hse->name, $detail['persetujuan_pemberi_izin_nama']);
        // Section C of the GWP shows everything HSE ticked.
        $this->assertSame(FormList::hseVerificationItems('gwp'), $detail['checklist_hse']);
        $this->assertSame($this->hse->name, $hwp->fresh()->detail->detail_data['persetujuan_c_admin_nama']);

        // 5. Pemilik lokasi approves: the permit is in force.
        $this->actAs($this->owner)->postJson("/api/permit/{$id}/owner-approve", ['decision' => 'approve'])
            ->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame($this->owner->name, Permit::find($id)->detail->detail_data['persetujuan_pemilik_lokasi_nama']);
        $this->assertSame('active', $hwp->fresh()->status);

        // 6. Revalidation for the next shift needs HSE and the owner.
        $this->actAs($this->pemohon)->postJson("/api/permit/{$id}/revalidation", [
            'shift' => '2', 'tanggal' => '2026-12-02', 'pukul' => '16:00',
        ])->assertOk()->assertJsonPath('data.abilities.request_revalidation', false);
        $this->actAs($this->hse)->postJson("/api/permit/{$id}/revalidation/approve")->assertOk();
        $this->actAs($this->owner)->postJson("/api/permit/{$id}/revalidation/approve")
            ->assertOk()->assertJsonPath('data.pending_revalidation', null);
        $detail = Permit::find($id)->detail->detail_data;
        $this->assertSame($this->hse->name, $detail['validasi_pemberi_izin_1']);
        $this->assertSame($this->owner->name, $detail['validasi_pemilik_lokasi_1']);

        // 7. Closing: pemohon, then HSE, then pemilik lokasi.
        $this->actAs($this->pemohon)->postJson("/api/permit/{$id}/report-finish", ['completion_data' => ['user_nama' => 'Budi']])
            ->assertOk()->assertJsonPath('data.status', 'finish_reported');
        $this->actAs($this->owner)->postJson("/api/permit/{$id}/close")->assertStatus(403);
        $this->actAs($this->hse)->postJson("/api/permit/{$id}/close")->assertOk()->assertJsonPath('data.status', 'hse_closed');
        $this->actAs($this->owner)->postJson("/api/permit/{$id}/close")->assertOk()->assertJsonPath('data.status', 'completed');

        $permit = Permit::find($id);
        $this->assertEquals(['user' => true, 'admin' => true, 'supervisor' => true], $permit->completion_data['role_completion']);
        // Names typed in the form are kept; missing ones default to the signer.
        $this->assertSame('Budi', $permit->completion_data['user_nama']);
        $this->assertSame($this->hse->name, $permit->completion_data['admin_hse_nama']);
        $this->assertSame($this->owner->name, $permit->completion_data['supervisor_nama']);
        $this->assertNotEmpty($permit->completion_data['supervisor_tanggal']);
        $this->assertSame('completed', $hwp->fresh()->status);
    }

    public function test_hse_can_send_the_request_back_or_reject_it()
    {
        $id = $this->actAs($this->pemohon)->postJson('/api/permit', $this->requestPayload())->json('data.id');

        $this->actAs($this->hse)->postJson("/api/permit/{$id}/hse-review", ['decision' => 'return'])->assertStatus(422);
        $this->postJson("/api/permit/{$id}/hse-review", ['decision' => 'return', 'catatan' => 'Lokasi kurang jelas'])
            ->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.catatan_reject', 'Lokasi kurang jelas');

        $this->actAs($this->pemohon)->putJson("/api/permit/{$id}", $this->requestPayload(['judul' => 'Perbaikan pompa P-102']))->assertOk();
        $this->postJson("/api/permit/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'submitted');

        $this->actAs($this->hse)->postJson("/api/permit/{$id}/hse-review", ['decision' => 'reject', 'catatan' => 'Area shutdown'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
    }

    public function test_returning_forms_can_change_the_required_permits()
    {
        $permit = $this->permitWithFormsSubmitted(['hwp']);

        $this->actAs($this->hse)->postJson("/api/permit/{$permit->id}/hse-verify", [
            'decision' => 'return', 'catatan' => 'Perlu izin ketinggian', 'required_permits' => ['whp'],
        ])->assertOk()->assertJsonPath('data.status', 'need_forms');

        $this->assertSame(['whp'], Permit::where('parent_id', $permit->id)->pluck('jenis')->all());
    }

    public function test_owner_returning_the_permit_voids_the_hse_approval()
    {
        $permit = $this->permitWithFormsSubmitted([]);
        $this->actAs($this->hse)->postJson("/api/permit/{$permit->id}/hse-verify", [
            'decision' => 'approve', 'hse_data' => ['checklist' => $this->hseChecklist($permit->id)],
        ])->assertOk();

        $this->actAs($this->owner)->postJson("/api/permit/{$permit->id}/owner-approve", [
            'decision' => 'return', 'catatan' => 'Jadwal bentrok dengan produksi',
        ])->assertOk()->assertJsonPath('data.status', 'need_forms');

        $this->assertSame('', $permit->fresh()->detail->detail_data['persetujuan_pemberi_izin_nama']);
    }

    public function test_only_the_people_involved_can_see_a_permit()
    {
        $id = $this->actAs($this->pemohon)->postJson('/api/permit', $this->requestPayload())->json('data.id');
        $stranger = User::factory()->create(['role' => 'user']);
        $otherOwner = User::factory()->create(['role' => 'user', 'employee_id' => 'emp-other']);

        $this->actAs($stranger)->getJson("/api/permit/{$id}")->assertStatus(403);
        $this->getJson('/api/permit')->assertOk()->assertJsonCount(0, 'data');
        $this->actAs($otherOwner)->getJson("/api/permit/{$id}")->assertStatus(403);

        $this->actAs($this->owner)->getJson("/api/permit/{$id}")->assertOk();
        $this->getJson('/api/permit')->assertOk()->assertJsonCount(1, 'data');
        $this->actAs($this->hse)->getJson('/api/permit')->assertOk()->assertJsonPath('data.0.needs_action', true);

        // A draft stays with the pemohon: the location owner sees it only once it is sent.
        $draftId = $this->actAs($this->pemohon)->postJson('/api/permit', $this->requestPayload(['submit' => false]))->json('data.id');
        $this->actAs($this->owner)->getJson("/api/permit/{$draftId}")->assertStatus(403);
        $this->getJson('/api/permit')->assertOk()->assertJsonCount(1, 'data');
        $this->actAs($this->pemohon)->postJson("/api/permit/{$draftId}/submit")->assertOk();
        $this->actAs($this->owner)->getJson("/api/permit/{$draftId}")->assertOk();
    }

    public function test_location_without_owner_falls_back_to_the_supervisor_role()
    {
        $this->location->owners()->delete();
        $supervisor = User::factory()->create(['role' => 'supervisor']);

        $permit = $this->permitWithFormsSubmitted([]);
        $this->actAs($this->hse)->postJson("/api/permit/{$permit->id}/hse-verify", [
            'decision' => 'approve', 'hse_data' => ['checklist' => $this->hseChecklist($permit->id)],
        ])->assertOk();

        $this->actAs($this->owner)->postJson("/api/permit/{$permit->id}/owner-approve", ['decision' => 'approve'])->assertStatus(403);
        $this->actAs($supervisor)->postJson("/api/permit/{$permit->id}/owner-approve", ['decision' => 'approve'])
            ->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_incomplete_request_stays_a_draft_and_cannot_be_submitted()
    {
        $this->actAs($this->pemohon)
            ->postJson('/api/permit', $this->requestPayload(['peralatan' => null]))
            ->assertStatus(422);
        $this->assertSame(0, Permit::count());

        $id = $this->postJson('/api/permit', $this->requestPayload(['peralatan' => null, 'submit' => false]))
            ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        $this->postJson("/api/permit/{$id}/submit")->assertStatus(422);
        $this->deleteJson("/api/permit/{$id}")->assertOk();
        $this->assertSame(0, Permit::count());
    }
}
