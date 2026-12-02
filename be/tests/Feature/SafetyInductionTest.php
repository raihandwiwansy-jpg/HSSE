<?php

namespace Tests\Feature;

use App\Models\SafetyInduction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** The safety induction register. */
class SafetyInductionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function record(array $overrides = []): array
    {
        return $overrides + [
            'no_reg' => '112/INL/ID-SI/VII/2025',
            'nama' => 'Supiyanto',
            'nik' => '1208232712800003',
            'kontraktor' => 'SPSI',
            'tanggal_induction' => '2025-07-17',
            'berlaku_sampai' => '2026-01-18',
        ];
    }

    private function upload(array $rows, string $name = 'induction.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'ind') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_admin_keeps_the_register()
    {
        $id = $this->postJson('/api/safety-inductions', $this->record(['no_reg' => ' 112/inl/id-si/vii/2025 ', 'nik' => "`1208 2327 1280 0003"]))
            ->assertCreated()
            ->assertJsonPath('data.no_reg', '112/INL/ID-SI/VII/2025')
            ->assertJsonPath('data.nik', '1208232712800003')
            ->assertJsonPath('data.urutan', 1)
            ->json('data.id');

        // A registration number is used once.
        $this->postJson('/api/safety-inductions', $this->record(['nama' => 'Orang Lain', 'nik' => '1208181307840001']))
            ->assertStatus(422)->assertJsonValidationErrors('no_reg');
        // Validity cannot end before the induction.
        $this->postJson('/api/safety-inductions', $this->record(['no_reg' => '113/INL/ID-SI/VII/2025', 'berlaku_sampai' => '2025-07-01']))
            ->assertStatus(422)->assertJsonValidationErrors('berlaku_sampai');

        $this->putJson("/api/safety-inductions/{$id}", $this->record(['kontraktor' => 'SPSI Belawan']))
            ->assertOk()->assertJsonPath('data.kontraktor', 'SPSI Belawan');
        $this->getJson('/api/safety-inductions?search=belawan')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/safety-inductions?search=tidak-ada')->assertOk()->assertJsonCount(0, 'data');

        $this->deleteJson("/api/safety-inductions/{$id}")->assertOk();
        $this->assertSame(0, SafetyInduction::count());
    }

    public function test_the_register_knows_which_induction_of_a_person_each_record_is()
    {
        // The same person inducted twice, entered newest first, and somebody else once.
        $this->postJson('/api/safety-inductions', $this->record(['no_reg' => '045/INL/ID-SI/II/2026', 'tanggal_induction' => '2026-02-03', 'berlaku_sampai' => '2026-08-04']))->assertCreated();
        $this->postJson('/api/safety-inductions', $this->record())->assertCreated();
        $this->postJson('/api/safety-inductions', $this->record(['no_reg' => '113/INL/ID-SI/VII/2025', 'nama' => 'Waktu Raja Gukguk', 'nik' => '1208181307840001']))->assertCreated();

        $history = $this->getJson('/api/safety-inductions/history/1208232712800003')->assertOk()->json('data');
        $this->assertSame(
            [['112/INL/ID-SI/VII/2025', 1, 2], ['045/INL/ID-SI/II/2026', 2, 2]],
            array_map(fn ($row) => [$row['no_reg'], $row['urutan'], $row['jumlah']], $history)
        );

        // The list carries the same numbering.
        $list = collect($this->getJson('/api/safety-inductions')->assertOk()->json('data'))->keyBy('no_reg');
        $this->assertSame(2, $list['045/INL/ID-SI/II/2026']['urutan']);
        $this->assertSame(1, $list['112/INL/ID-SI/VII/2025']['urutan']);
        $this->assertSame(1, $list['113/INL/ID-SI/VII/2025']['jumlah']);

        $this->getJson('/api/safety-inductions/summary')->assertOk()
            ->assertJsonPath('data.total', 3)->assertJsonPath('data.orang', 2);
    }

    public function test_validity_is_worked_out_from_the_end_date()
    {
        $today = SafetyInduction::today();
        $make = fn (string $noReg, int $endsInDays) => SafetyInduction::create($this->record([
            'no_reg' => $noReg, 'nik' => '99990000000000' . substr($noReg, 0, 2),
            'tanggal_induction' => $today->copy()->subMonths(3)->toDateString(),
            'berlaku_sampai' => $today->copy()->addDays($endsInDays)->toDateString(),
        ]));

        $make('01/A', 200);
        $make('02/A', 30);
        // Valid through its last day.
        $make('03/A', 0);
        $make('04/A', -1);

        $status = fn (string $filter) => collect($this->getJson("/api/safety-inductions?status={$filter}")->assertOk()->json('data'))
            ->pluck('status', 'no_reg')->sortKeys()->all();

        $this->assertSame(['01/A' => 'berlaku', '02/A' => 'segera_habis', '03/A' => 'segera_habis'], $status('aktif'));
        $this->assertSame(['02/A' => 'segera_habis', '03/A' => 'segera_habis'], $status('segera_habis'));
        $this->assertSame(['04/A' => 'kedaluwarsa'], $status('kedaluwarsa'));

        $this->getJson('/api/safety-inductions/summary')->assertOk()
            ->assertJsonPath('data.aktif', 3)->assertJsonPath('data.segera_habis', 2)->assertJsonPath('data.kedaluwarsa', 1);
    }

    public function test_the_next_number_follows_the_register()
    {
        // An empty register starts at 001.
        $this->getJson('/api/safety-inductions/next-number?tanggal=2026-12-02')->assertOk()
            ->assertJsonPath('data.no_reg', '001/INL/ID-SI/XII/2026');

        SafetyInduction::create($this->record(['no_reg' => '132/INL/ID-SI/VII/2025']));
        SafetyInduction::create($this->record(['no_reg' => '133/INL/ID-SI/VII/2025', 'nik' => '1208230808920004']));

        // The running number goes on within the year; the month is that of the induction.
        $this->getJson('/api/safety-inductions/next-number?tanggal=2025-08-04')->assertOk()
            ->assertJsonPath('data.no_reg', '134/INL/ID-SI/VIII/2025');
        // A new year starts again.
        $this->getJson('/api/safety-inductions/next-number?tanggal=2026-01-05')->assertOk()
            ->assertJsonPath('data.no_reg', '001/INL/ID-SI/I/2026');
    }

    public function test_the_register_is_imported_from_the_spreadsheet()
    {
        SafetyInduction::create($this->record(['nama' => 'Nama Lama']));

        $response = $this->post('/api/safety-inductions/import', ['file' => $this->upload([
            ['DAFTAR SAFETY INDUCTION KONTRAKTOR'],
            ['No. Reg', 'Nama', 'NIK', 'Kontraktor', 'Tanggal Induction', 'Berlaku sampai'],
            [],
            // Date cells, the NIK typed as text with the quote Excel shows.
            ['112/INL/ID-SI/VII/2025', 'Supiyanto', '`1208232712800003', 'SPSI', ExcelDate::stringToExcel('2025-07-17'), ExcelDate::stringToExcel('2026-01-18')],
            // Dates typed as text, month first, and the NIK as a number.
            ['132/INL/ID-SI/VII/2025', 'Ramlan Damanik', 1208181604700001, 'SPSI', '7/21/2025', '7/22/2026'],
            ['133/INL/ID-SI/VII/2025', 'Fredy Ariyanto', "'1208230808920004", 'SPSI', '17-Jul-25', '18-Jan-26'],
            // Not usable.
            ['', 'Tanpa Nomor', '1208000000000001', 'SPSI', '7/21/2025', '7/22/2026'],
            ['134/INL/ID-SI/VII/2025', 'Tanggal Rusak', '1208000000000002', 'SPSI', 'kemarin', '7/22/2026'],
        ])], ['Accept' => 'application/json']);

        $response->assertOk()->assertJsonPath('data.created', 2)->assertJsonPath('data.updated', 1);
        $this->assertCount(2, $response->json('errors'));

        $rows = SafetyInduction::orderBy('no_reg')->get()->keyBy('no_reg');
        $this->assertSame('Supiyanto', $rows['112/INL/ID-SI/VII/2025']->nama);
        $this->assertSame('1208181604700001', $rows['132/INL/ID-SI/VII/2025']->nik);
        $this->assertSame('2025-07-21', $rows['132/INL/ID-SI/VII/2025']->tanggal_induction->toDateString());
        $this->assertSame('2026-07-22', $rows['132/INL/ID-SI/VII/2025']->berlaku_sampai->toDateString());
        $this->assertSame('1208230808920004', $rows['133/INL/ID-SI/VII/2025']->nik);
        $this->assertSame('2026-01-18', $rows['133/INL/ID-SI/VII/2025']->berlaku_sampai->toDateString());

        // A file without the columns is refused as a whole.
        $this->post('/api/safety-inductions/import', ['file' => $this->upload([['Kolom A', 'Kolom B'], ['x', 'y']])], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->assertSame(3, SafetyInduction::count());
    }

    public function test_day_first_dates_are_read_as_such_when_the_file_shows_it()
    {
        $this->post('/api/safety-inductions/import', ['file' => $this->upload([
            ['No Reg', 'Nama', 'NIK', 'Perusahaan', 'Tanggal Induksi', 'Masa Berlaku'],
            // 21/7 can only be day first, so 5/8 in the same file is 5 August.
            ['201/INL/ID-SI/VII/2025', 'Satu', '1208000000000011', 'CV A', '21/7/2025', '22/1/2026'],
            ['202/INL/ID-SI/VIII/2025', 'Dua', '1208000000000012', 'CV A', '5/8/2025', '6/2/2026'],
        ])], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.created', 2);

        $second = SafetyInduction::findByNoReg('202/INL/ID-SI/VIII/2025');
        $this->assertSame('2025-08-05', $second->tanggal_induction->toDateString());
        $this->assertSame('2026-02-06', $second->berlaku_sampai->toDateString());
    }

    public function test_the_register_is_for_admin_only()
    {
        $row = SafetyInduction::create($this->record());

        foreach (['user', 'supervisor', 'audit', 'kasubag'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/safety-inductions')->assertStatus(403);
            $this->getJson('/api/safety-inductions/history/1208232712800003')->assertStatus(403);
            $this->postJson('/api/safety-inductions', $this->record(['no_reg' => '999/X']))->assertStatus(403);
            $this->deleteJson("/api/safety-inductions/{$row->id}")->assertStatus(403);
        }

        $this->assertSame(1, SafetyInduction::count());
    }
}
