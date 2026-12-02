<?php

namespace App\Http\Controllers;

use App\Models\SafetyInduction;
use App\Traits\ApiResponse;
use DateTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * The safety induction register, kept by admin HSE.
 */
class SafetyInductionController extends Controller
{
    use ApiResponse;

    public function index(Request $request)
    {
        $query = SafetyInduction::query();

        if ($search = trim((string) $request->search)) {
            $like = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($like) {
                foreach (['nama', 'nik', 'no_reg', 'kontraktor'] as $column) {
                    $q->orWhereRaw("LOWER({$column}) LIKE ?", [$like]);
                }
            });
        }

        $today = SafetyInduction::today();
        $soon = $today->copy()->addDays(SafetyInduction::SOON_DAYS)->toDateString();
        switch ($request->status) {
            case 'aktif':
                $query->where('berlaku_sampai', '>=', $today->toDateString());
                break;
            case SafetyInduction::STATUS_SEGERA_HABIS:
                $query->whereBetween('berlaku_sampai', [$today->toDateString(), $soon]);
                break;
            case SafetyInduction::STATUS_KEDALUWARSA:
                $query->where('berlaku_sampai', '<', $today->toDateString());
                break;
        }

        $page = $query->orderByDesc('tanggal_induction')->orderByDesc('id')
            ->paginate(min((int) ($request->per_page ?: 15), 100));

        $sequence = SafetyInduction::sequenceFor($page->items());
        $page->getCollection()->transform(fn (SafetyInduction $row) => $this->present($row, $sequence));

        return $this->paginated($page, 'Data safety induction berhasil diambil');
    }

    /** Numbers for the cards above the list. */
    public function summary()
    {
        $today = SafetyInduction::today();
        $soon = $today->copy()->addDays(SafetyInduction::SOON_DAYS)->toDateString();

        return $this->success([
            'total' => SafetyInduction::count(),
            'orang' => SafetyInduction::distinct()->count('nik'),
            'aktif' => SafetyInduction::where('berlaku_sampai', '>=', $today->toDateString())->count(),
            'segera_habis' => SafetyInduction::whereBetween('berlaku_sampai', [$today->toDateString(), $soon])->count(),
            'kedaluwarsa' => SafetyInduction::where('berlaku_sampai', '<', $today->toDateString())->count(),
        ]);
    }

    /** Every induction of one person, oldest first: which was the 1st, the 2nd, and so on. */
    public function history($nik)
    {
        $rows = SafetyInduction::where('nik', SafetyInduction::normalizeNik($nik))
            ->orderBy('tanggal_induction')->orderBy('id')->get();
        $sequence = SafetyInduction::sequenceFor($rows);

        return $this->success($rows->map(fn (SafetyInduction $row) => $this->present($row, $sequence))->values());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_by'] = $request->user()->id;

        $row = SafetyInduction::create($data);

        return $this->success($this->present($row, SafetyInduction::sequenceFor([$row])), 'Safety induction berhasil dicatat', 201);
    }

    public function show($id)
    {
        $row = SafetyInduction::findOrFail($id);

        return $this->success($this->present($row, SafetyInduction::sequenceFor([$row])));
    }

    public function update(Request $request, $id)
    {
        $row = SafetyInduction::findOrFail($id);
        $row->update($this->validated($request, $row));

        return $this->success($this->present($row, SafetyInduction::sequenceFor([$row])), 'Safety induction berhasil diperbarui');
    }

    public function destroy($id)
    {
        SafetyInduction::findOrFail($id)->delete();

        return $this->success(null, 'Safety induction berhasil dihapus');
    }

    /**
     * The next registration number, following the register's own pattern
     * (112/INL/ID-SI/VII/2025): the running number goes on within the year,
     * the month is the month of the induction. A suggestion; it can be typed over.
     */
    public function nextNumber(Request $request)
    {
        $date = $request->tanggal ? date_create((string) $request->tanggal) : false;
        $date = $date ?: SafetyInduction::today();
        $year = $date->format('Y');
        $roman = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][(int) $date->format('n') - 1];

        $last = 0;
        $middle = 'INL/ID-SI';
        foreach (SafetyInduction::where('no_reg', 'like', '%/' . $year)->orderBy('id')->pluck('no_reg') as $noReg) {
            if (preg_match('#^(\d+)/(.+)/[IVXLC]+/\d{4}$#', $noReg, $m)) {
                $last = max($last, (int) $m[1]);
                $middle = $m[2];
            }
        }

        return $this->success(['no_reg' => sprintf('%03d/%s/%s/%s', $last + 1, $middle, $roman, $year)]);
    }

    /**
     * Import the register from Excel/CSV. Columns, in any order: No. Reg, Nama,
     * NIK, Kontraktor, Tanggal Induction, Berlaku sampai. A No. Reg that is
     * already there is updated.
     */
    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv,txt|max:5120']);

        try {
            // Raw values: date cells come as serial numbers, which cannot be misread.
            $rows = IOFactory::load($request->file('file')->getRealPath())->getActiveSheet()->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            return $this->error('File tidak bisa dibaca. Gunakan .xlsx, .xls, atau .csv.', 422);
        }

        [$headerIndex, $columns] = $this->findHeader($rows);
        if ($headerIndex === null) {
            return $this->error('Baris judul tidak ditemukan. Kolom yang dibutuhkan: No. Reg, Nama, NIK, Tanggal Induction, Berlaku sampai.', 422);
        }

        $body = array_slice($rows, $headerIndex + 1, null, true);
        $dayFirst = $this->slashDatesAreDayFirst($body, $columns);

        $created = 0;
        $updated = 0;
        $errors = [];

        DB::transaction(function () use ($body, $columns, $dayFirst, $request, &$created, &$updated, &$errors) {
            foreach ($body as $index => $row) {
                $cell = fn (string $key) => isset($columns[$key]) ? ($row[$columns[$key]] ?? null) : null;
                if (collect($row)->filter(fn ($v) => $v !== null && trim((string) $v) !== '')->isEmpty()) {
                    continue;
                }

                $line = $index + 1;
                $noReg = SafetyInduction::normalizeNoReg($cell('no_reg'));
                $nama = trim((string) $cell('nama'));
                $nik = SafetyInduction::normalizeNik($cell('nik'));
                $mulai = $this->parseDate($cell('tanggal_induction'), $dayFirst);
                $sampai = $this->parseDate($cell('berlaku_sampai'), $dayFirst);

                if ($noReg === '' || $nama === '' || $nik === '') {
                    $errors[] = "Baris {$line}: No. Reg, Nama, dan NIK wajib diisi.";
                    continue;
                }
                if (!$mulai || !$sampai) {
                    $errors[] = "Baris {$line} ({$noReg}): tanggal tidak terbaca. Gunakan sel bertipe tanggal atau format YYYY-MM-DD.";
                    continue;
                }
                if ($sampai < $mulai) {
                    $errors[] = "Baris {$line} ({$noReg}): berlaku sampai lebih awal dari tanggal induction.";
                    continue;
                }

                $data = [
                    'nama' => $nama,
                    'nik' => $nik,
                    'kontraktor' => trim((string) $cell('kontraktor')) ?: null,
                    'tanggal_induction' => $mulai,
                    'berlaku_sampai' => $sampai,
                ];

                if ($existing = SafetyInduction::findByNoReg($noReg)) {
                    $existing->update($data);
                    $updated++;
                } else {
                    SafetyInduction::create($data + ['no_reg' => $noReg, 'created_by' => $request->user()->id]);
                    $created++;
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => "Impor selesai: {$created} data baru, {$updated} diperbarui" . ($errors ? ', ' . count($errors) . ' baris dilewati.' : '.'),
            'data' => ['created' => $created, 'updated' => $updated],
            'errors' => $errors,
        ]);
    }

    // ------------------------------------------------------------------

    private function validated(Request $request, ?SafetyInduction $row = null): array
    {
        $request->merge([
            'no_reg' => SafetyInduction::normalizeNoReg($request->no_reg),
            'nik' => SafetyInduction::normalizeNik($request->nik),
        ]);

        $data = $request->validate([
            'no_reg' => ['required', 'string', 'max:60'],
            'nama' => 'required|string|max:255',
            'nik' => 'required|string|min:6|max:32',
            'kontraktor' => 'nullable|string|max:255',
            'tanggal_induction' => 'required|date',
            'berlaku_sampai' => 'required|date|after_or_equal:tanggal_induction',
            'keterangan' => 'nullable|string|max:1000',
        ], [], [
            'no_reg' => 'No. Reg', 'nik' => 'NIK', 'tanggal_induction' => 'tanggal induction', 'berlaku_sampai' => 'berlaku sampai',
        ]);

        $taken = SafetyInduction::findByNoReg($data['no_reg']);
        if ($taken && (!$row || $taken->id !== $row->id)) {
            abort(response()->json([
                'success' => false,
                'message' => 'No. Reg sudah dipakai',
                'errors' => ['no_reg' => ["No. Reg ini sudah tercatat atas nama {$taken->nama}."]],
            ], 422));
        }

        return $data;
    }

    private function present(SafetyInduction $row, array $sequence): array
    {
        return $row->toArray() + ($sequence[$row->id] ?? ['urutan' => 1, 'jumlah' => 1]);
    }

    /** The header row can sit below a title; look for it in the first rows. */
    private function findHeader(array $rows): array
    {
        $names = [
            'no_reg' => ['noreg', 'noregistrasi', 'nomorregistrasi', 'nomorreg', 'noreginduction'],
            'nama' => ['nama', 'namalengkap', 'name'],
            'nik' => ['nik', 'noktp', 'nomorktp'],
            'kontraktor' => ['kontraktor', 'perusahaan', 'namaperusahaan', 'company'],
            'tanggal_induction' => ['tanggalinduction', 'tanggalinduksi', 'tglinduction', 'tglinduksi', 'tanggal'],
            'berlaku_sampai' => ['berlakusampai', 'berlakuhingga', 'masaberlaku', 'berlaku', 'expired'],
        ];

        foreach (array_slice($rows, 0, 15, true) as $index => $row) {
            $columns = [];
            foreach ($row as $position => $title) {
                $title = preg_replace('/[^a-z]/', '', mb_strtolower((string) $title));
                foreach ($names as $key => $accepted) {
                    if (!isset($columns[$key]) && in_array($title, $accepted, true)) {
                        $columns[$key] = $position;
                    }
                }
            }
            if (isset($columns['no_reg'], $columns['nama'], $columns['nik'], $columns['tanggal_induction'], $columns['berlaku_sampai'])) {
                return [$index, $columns];
            }
        }

        return [null, []];
    }

    /**
     * A date typed as text with slashes can be 21/7/2025 or 7/21/2025. The file
     * itself tells which: a first part above 12 means day first, a second part
     * above 12 means month first. Day first when the file gives no clue.
     */
    private function slashDatesAreDayFirst(array $rows, array $columns): bool
    {
        $dayFirst = 0;
        $monthFirst = 0;
        foreach ($rows as $row) {
            foreach (['tanggal_induction', 'berlaku_sampai'] as $key) {
                $value = $row[$columns[$key]] ?? null;
                if (is_string($value) && preg_match('#^\s*(\d{1,2})/(\d{1,2})/\d{2,4}\s*$#', $value, $m)) {
                    $dayFirst += (int) $m[1] > 12 ? 1 : 0;
                    $monthFirst += (int) $m[2] > 12 ? 1 : 0;
                }
            }
        }

        return $monthFirst <= $dayFirst;
    }

    private function parseDate($value, bool $dayFirst): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (is_numeric($value)) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        $text = trim((string) $value);
        $formats = array_merge(
            ['Y-m-d', 'd-M-y', 'd-M-Y', 'd M Y', 'j F Y', 'd-m-Y'],
            $dayFirst ? ['j/n/Y', 'j/n/y', 'n/j/Y', 'n/j/y'] : ['n/j/Y', 'n/j/y', 'j/n/Y', 'j/n/y']
        );

        foreach ($formats as $format) {
            $date = DateTime::createFromFormat('!' . $format, $text);
            $problems = DateTime::getLastErrors();
            if ($date && (!$problems || ($problems['warning_count'] === 0 && $problems['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }
}
