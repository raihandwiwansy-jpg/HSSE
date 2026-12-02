<?php

namespace App\Http\Controllers;

use App\Models\MasterDepartemen;
use App\Models\MasterPerusahaan;
use App\Models\MasterPersonil;
use App\Models\MasterPeralatan;
use App\Models\MasterBahaya;
use App\Models\MasterRisiko;
use App\Models\MasterChecklist;
use App\Models\MasterShift;
use App\Models\MasterKategoriPatrol;
use App\Models\MasterKategoriPerilaku;
use App\Models\MasterPermitField;
use App\Models\Location;
use App\Models\Apd;
use App\Models\Jabatan;
use App\Services\PortalService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class MasterDataController extends Controller
{
    /**
     * Lists admin HSE maintains under Master Data > Referensi. The other
     * types are read-only here: departemen comes from InTes, lokasi and apd
     * have their own screens, and the rest is no longer used by any form.
     */
    private const MANAGED_TYPES = ['peralatan', 'bahaya', 'kategori-patrol'];

    private function getModel($type)
    {
        $models = [
            'departemen' => MasterDepartemen::class,
            'perusahaan' => MasterPerusahaan::class,
            'personil' => MasterPersonil::class,
            'peralatan' => MasterPeralatan::class,
            'bahaya' => MasterBahaya::class,
            'risiko' => MasterRisiko::class,
            'checklist' => MasterChecklist::class,
            'shift' => MasterShift::class,
            'kategori-patrol' => MasterKategoriPatrol::class,
            'kategori-perilaku' => MasterKategoriPerilaku::class,
            'lokasi' => Location::class,
            'apd' => Apd::class,
            'jabatan' => Jabatan::class,
        ];
        return $models[$type] ?? null;
    }

    private function getValidationRules($type)
    {
        $rules = [
            'departemen' => ['nama' => 'required|string|max:255|unique:master_departemen,nama'],
            'perusahaan' => ['nama' => 'required|string|max:255'],
            'personil' => ['nama' => 'required|string|max:255'],
            'peralatan' => ['nama' => 'required|string|max:255'],
            'bahaya' => ['nama' => 'required|string|max:255'],
            'risiko' => ['nama' => 'required|string|max:255'],
            'checklist' => ['kategori' => 'required|string|max:255', 'item' => 'required|string|max:255'],
            'shift' => ['nama' => 'required|string|max:255'],
            'kategori-patrol' => ['nama' => 'required|string|max:255'],
            'kategori-perilaku' => ['nama' => 'required|string|max:255', 'tipe' => 'required|in:safe,at_risk'],
            'lokasi' => ['name' => 'required|string|max:255|unique:locations,name'],
            'apd' => ['nama' => 'required|string|max:255'],
            'jabatan' => ['nama' => 'required|string|max:255|unique:jabatans,nama'],
        ];
        return $rules[$type] ?? ['nama' => 'required|string|max:255'];
    }

    private function getUpdateRules($type, $id)
    {
        $rules = $this->getValidationRules($type);
        // Remove unique constraint for update
        foreach ($rules as $key => $rule) {
            if (is_string($rule) && str_contains($rule, 'unique:')) {
                $parts = explode('|', $rule);
                $parts = array_filter($parts, fn($p) => !str_starts_with($p, 'unique:'));
                $rules[$key] = implode('|', $parts);
            }
        }
        return $rules;
    }

    // ===================== CRUD =====================

    public function index($type)
    {
        $model = $this->getModel($type);
        if (!$model) return response()->json(['success' => false, 'message' => 'Tipe master data tidak ditemukan'], 404);

        if ($type === 'departemen') {
            return response()->json(['success' => true] + $this->departemen());
        }

        $query = $model::query();
        if ($type === 'lokasi') {
            $query->with('owners');
        } elseif ($type === 'personil') {
            $query->with(['departemen', 'perusahaan']);
        }

        $data = $query->orderBy('id', 'desc')->get();
        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * Departments are the organisation units of InTes. When InTes cannot be
     * reached, the old local list keeps the forms usable.
     */
    private function departemen(): array
    {
        try {
            $units = collect(app(PortalService::class)->organizationUnits())
                ->map(fn ($unit) => ['id' => $unit['id'], 'nama' => $unit['nama'], 'kode' => $unit['kode'], 'tipe' => $unit['tipe']])
                ->values();
            if ($units->isNotEmpty()) {
                return ['data' => $units, 'source' => 'intes'];
            }
        } catch (HttpExceptionInterface $e) {
            // Fall through to the local list.
        }

        return ['data' => MasterDepartemen::orderBy('nama')->get(['id', 'nama']), 'source' => 'lokal'];
    }

    /** Refuse changes to a list that is not maintained here. */
    private function refuseUnmanaged($type)
    {
        if (in_array($type, self::MANAGED_TYPES, true)) {
            return null;
        }

        return response()->json(['success' => false, 'message' => 'Daftar ini tidak dikelola dari Master Data > Referensi'], 422);
    }

    public function store(Request $request, $type)
    {
        $model = $this->getModel($type);
        if (!$model) return response()->json(['success' => false, 'message' => 'Tipe master data tidak ditemukan'], 404);
        if ($refused = $this->refuseUnmanaged($type)) return $refused;

        $rules = $this->getValidationRules($type);
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validasi gagal', 'errors' => $validator->errors()], 422);
        }

        $data = $model::create($request->all());
        return response()->json(['success' => true, 'message' => 'Data berhasil ditambahkan', 'data' => $data], 201);
    }

    public function show($type, $id)
    {
        $model = $this->getModel($type);
        if (!$model) return response()->json(['success' => false, 'message' => 'Tipe master data tidak ditemukan'], 404);

        $data = $model::findOrFail($id);
        if ($type === 'personil') {
            $data->load(['departemen', 'perusahaan']);
        }
        return response()->json(['success' => true, 'data' => $data]);
    }

    public function update(Request $request, $type, $id)
    {
        $model = $this->getModel($type);
        if (!$model) return response()->json(['success' => false, 'message' => 'Tipe master data tidak ditemukan'], 404);

        if ($refused = $this->refuseUnmanaged($type)) return $refused;

        $record = $model::findOrFail($id);
        $rules = $this->getUpdateRules($type, $id);
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validasi gagal', 'errors' => $validator->errors()], 422);
        }

        $record->update($request->all());
        return response()->json(['success' => true, 'message' => 'Data berhasil diupdate', 'data' => $record]);
    }

    public function destroy($type, $id)
    {
        $model = $this->getModel($type);
        if (!$model) return response()->json(['success' => false, 'message' => 'Tipe master data tidak ditemukan'], 404);

        if ($refused = $this->refuseUnmanaged($type)) return $refused;

        $record = $model::findOrFail($id);
        $record->delete();
        return response()->json(['success' => true, 'message' => 'Data berhasil dihapus']);
    }

    // ===================== ADD AN OPTION FROM A DROPDOWN =====================

    /** Reference lists anyone filling a form may add to, straight from the dropdown. */
    private const OPTION_TYPES_OPEN = ['peralatan', 'bahaya', 'kategori-patrol'];

    /**
     * Lists only admin HSE may add to from a dropdown. A new location has no
     * pemilik lokasi yet, so letting a pemohon create one would route the permit
     * around the real owner.
     */
    private const OPTION_TYPES_ADMIN = ['lokasi'];

    /**
     * Add one option by name. A name that is already in the list (in any case)
     * returns the existing row, so two people adding the same thing do not
     * leave a duplicate.
     */
    public function storeOption(Request $request, $type)
    {
        $open = in_array($type, self::OPTION_TYPES_OPEN, true);
        if (!$open && !in_array($type, self::OPTION_TYPES_ADMIN, true)) {
            return response()->json(['success' => false, 'message' => 'Pilihan ini tidak bisa ditambah dari dropdown'], 422);
        }
        if (!$open && $request->user()->role !== 'admin') {
            return response()->json(['success' => false, 'message' => 'Hanya Admin HSE yang dapat menambah pilihan ini'], 403);
        }

        $nama = trim(preg_replace('/\s+/u', ' ', (string) $request->input('nama')));
        $validator = Validator::make(['nama' => $nama], ['nama' => 'required|string|max:255']);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Nama pilihan wajib diisi', 'errors' => $validator->errors()], 422);
        }

        $model = $this->getModel($type);
        $column = $type === 'lokasi' ? 'name' : 'nama';
        $find = fn () => $model::whereRaw("LOWER({$column}) = ?", [mb_strtolower($nama)])->first();

        if ($existing = $find()) {
            return response()->json(['success' => true, 'message' => 'Pilihan sudah ada', 'data' => $existing]);
        }

        try {
            $row = $model::create([$column => $nama]);
        } catch (QueryException $e) {
            // Someone else added the same name between the check and the insert.
            if ($existing = $find()) {
                return response()->json(['success' => true, 'message' => 'Pilihan sudah ada', 'data' => $existing]);
            }
            throw $e;
        }

        return response()->json(['success' => true, 'message' => 'Pilihan berhasil ditambahkan', 'data' => $row], 201);
    }

    // ===================== MASTER PERMIT FIELDS =====================

    public function indexFields(Request $request)
    {
        $query = MasterPermitField::query()->orderBy('permit_type')->orderBy('urutan');
        if ($request->has('permit_type')) {
            $query->where('permit_type', $request->permit_type);
        }
        $data = $query->get();
        return response()->json(['success' => true, 'data' => $data]);
    }

    public function storeField(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'permit_type' => 'required|string|max:50',
            'field_name' => 'required|string|max:100',
            'field_label' => 'required|string|max:255',
            'field_type' => 'required|in:text,dropdown,checkbox,date,textarea,number,radio',
            'source_master' => 'nullable|string|max:100',
            'options' => 'nullable|array|max:50',
            'options.*' => 'string|max:255',
            'is_required' => 'boolean',
            'is_locked' => 'boolean',
            'urutan' => 'integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validasi gagal', 'errors' => $validator->errors()], 422);
        }

        $field = MasterPermitField::create($request->all());
        return response()->json(['success' => true, 'message' => 'Field berhasil ditambahkan', 'data' => $field], 201);
    }

    public function updateField(Request $request, $id)
    {
        $field = MasterPermitField::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'permit_type' => 'string|max:50',
            'field_name' => 'string|max:100',
            'field_label' => 'string|max:255',
            'field_type' => 'in:text,dropdown,checkbox,date,textarea,number,radio',
            'source_master' => 'nullable|string|max:100',
            'options' => 'nullable|array|max:50',
            'options.*' => 'string|max:255',
            'is_required' => 'boolean',
            'is_locked' => 'boolean',
            'urutan' => 'integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validasi gagal', 'errors' => $validator->errors()], 422);
        }

        $field->update($request->all());
        return response()->json(['success' => true, 'message' => 'Field berhasil diupdate', 'data' => $field]);
    }

    public function destroyField($id)
    {
        $field = MasterPermitField::findOrFail($id);
        $field->delete();
        return response()->json(['success' => true, 'message' => 'Field berhasil dihapus']);
    }
}
