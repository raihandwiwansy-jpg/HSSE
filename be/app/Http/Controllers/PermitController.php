<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\LocationOwner;
use App\Models\FormList;
use App\Models\Permit;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Staged permit-to-work flow. See App\Models\Permit for the stages.
 * Every action runs against the GWP (root); special permits follow it.
 */
class PermitController extends Controller
{
    use ApiResponse;

    private const RELATIONS = ['user', 'jsa', 'detail', 'location.owners', 'children.detail'];

    private const TIME_RULE = 'regex:/^\d{2}:\d{2}(:\d{2})?$/';

    /** The app clock is UTC; dates written on the forms are local plant time (WIB). */
    private const ZONE = 'Asia/Jakarta';

    /** GWP section A and B: written by the pemohon in the request, locked afterwards. */
    private const REQUEST_FIELDS = [
        'tanggal', 'pukul_mulai', 'pukul_selesai', 'departemen', 'lokasi',
        'deskripsi_pekerjaan', 'peralatan', 'nomor_gwp',
    ];

    private const JSA_REQUIRED_COLUMNS = [
        'proses', 'tahapan', 'identifikasi_bahaya', 'deskripsi_bahaya', 'tindakan_pengendalian',
    ];

    // ------------------------------------------------------------------
    // Listing
    // ------------------------------------------------------------------

    public function index(Request $request)
    {
        $user = $request->user();
        $query = $this->visibleRoots($user)
            ->with(['user', 'location.owners', 'children:id,parent_id,jenis,permit_number']);

        if ($request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('judul', 'like', "%{$request->search}%")
                  ->orWhere('lokasi', 'like', "%{$request->search}%")
                  ->orWhere('permit_number', 'like', "%{$request->search}%")
                  ->orWhere('deskripsi', 'like', "%{$request->search}%");
            });
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        // "jenis" matches the GWP itself or a special permit inside the package.
        if ($request->jenis) {
            $query->where(function ($q) use ($request) {
                $q->where('jenis', $request->jenis)
                  ->orWhereHas('children', fn ($c) => $c->where('jenis', $request->jenis));
            });
        }

        if ($request->date_from) {
            $query->where('tanggal', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->where('tanggal', '<=', $request->date_to);
        }

        $permits = $query->latest()->paginate($request->per_page ?? 15);

        $permits->getCollection()->transform(function (Permit $permit) use ($user) {
            $abilities = $permit->abilitiesFor($user);
            unset($abilities['delete'], $abilities['edit_hse_fields'], $abilities['request_revalidation'], $abilities['report_finish']);
            $permit->setAttribute('needs_action', in_array(true, $abilities, true));
            return $permit;
        });

        return $this->paginated($permits, 'Data permit berhasil diambil');
    }

    public function statusCounts(Request $request)
    {
        $query = $this->visibleRoots($request->user());

        $counts = ['total' => (clone $query)->count()];
        foreach (array_keys(Permit::STATUS_MAP) as $status) {
            $counts[$status] = (clone $query)->where('status', $status)->count();
        }

        return $this->success($counts, 'Status counts berhasil diambil');
    }

    public function show(Request $request, $id)
    {
        $permit = Permit::with(self::RELATIONS)->find($id);

        if (!$permit) {
            return $this->error('Permit tidak ditemukan', 404);
        }

        if (!$this->rootOf($permit)->canBeSeenBy($request->user())) {
            return $this->error('Anda tidak memiliki akses ke permit ini', 403);
        }

        return $this->success($this->present($permit, $request->user()), 'Detail permit berhasil diambil');
    }

    // ------------------------------------------------------------------
    // Stage 1: pemohon writes the request (GWP section A and B)
    // ------------------------------------------------------------------

    public function store(Request $request)
    {
        $validated = $this->validateRequestForm($request);
        $user = $request->user();

        return DB::transaction(function () use ($validated, $user) {
            $permit = new Permit([
                'user_id' => $user->id,
                'permit_number' => Permit::generatePermitNumber('gwp'),
                'jenis' => 'gwp',
                'status' => Permit::STATUS_DRAFT,
            ]);
            $this->fillRequest($permit, $validated);
            $permit->save();
            $this->saveDetail($permit, $this->requestDetail($permit, $validated));

            if (!empty($validated['submit'])) {
                if ($missing = $this->missingRequestFields($permit)) {
                    abort(response()->json([
                        'success' => false,
                        'message' => 'Data belum lengkap: ' . implode(', ', $missing),
                        'data' => null,
                    ], 422));
                }
                $this->transition($permit, $user, Permit::STATUS_SUBMITTED, 'submit', ['submitted_at' => now()]);
            }

            return $this->success($this->present($permit, $user), 'Permit berhasil dibuat', 201);
        });
    }

    public function update(Request $request, $id)
    {
        $permit = Permit::with(self::RELATIONS)->find($id);
        if (!$permit) {
            return $this->error('Permit tidak ditemukan', 404);
        }

        $user = $request->user();
        $root = $this->rootOf($permit);
        $can = $root->abilitiesFor($user);

        // Stage 1: the pemohon edits the request while it is still a draft.
        if ($can['edit_request'] && $permit->isRoot()) {
            $validated = $this->validateRequestForm($request);

            return DB::transaction(function () use ($permit, $validated, $user) {
                $this->fillRequest($permit, $validated);
                $permit->save();
                $this->saveDetail($permit, array_merge($this->detailOf($permit), $this->requestDetail($permit, $validated)));

                return $this->success($this->present($permit, $user), 'Permit berhasil diupdate');
            });
        }

        // Stage 3: the pemohon fills the forms. Stage 4: HSE completes its part.
        if ($can['fill_forms'] || $can['edit_hse_fields']) {
            $validated = $request->validate(['detail_data' => 'required|array']);
            $incoming = $validated['detail_data'];

            $locked = $can['edit_hse_fields']
                ? $this->signatureFields($permit)
                : array_merge($permit->protectedFields(), $permit->isRoot() ? self::REQUEST_FIELDS : []);
            $incoming = array_diff_key($incoming, array_flip($locked));
            // The copy of the checklists the form was filled against is the server's to write.
            unset($incoming[FormList::SNAPSHOT_LISTS], $incoming[FormList::SNAPSHOT_FIELDS]);

            return DB::transaction(function () use ($permit, $incoming, $can, $user) {
                $detail = array_merge($this->detailOf($permit), $incoming);
                // Taken when the pemohon fills the form, so the document keeps reading as it
                // was filled after admin HSE changes a list. HSE completing its part later
                // does not move it, unless the form never had one.
                if ($can['fill_forms'] || !isset($detail[FormList::SNAPSHOT_LISTS])) {
                    $detail = FormList::stamp($detail, $permit->jenis);
                }
                $this->saveDetail($permit, $detail);

                if ($can['fill_forms']) {
                    $workflow = $permit->workflow_data ?? [];
                    $workflow['filled'] = true;
                    $permit->workflow_data = $workflow;
                    $permit->save();
                }

                return $this->success($this->present($permit, $user), 'Form berhasil disimpan');
            });
        }

        return $this->error('Permit tidak bisa diubah pada tahap ini', 422);
    }

    public function destroy(Request $request, $id)
    {
        $permit = Permit::with('location.owners')->find($id);
        if (!$permit) {
            return $this->error('Permit tidak ditemukan', 404);
        }

        if (!$permit->isRoot()) {
            return $this->error('Izin khusus mengikuti GWP induknya dan tidak bisa dihapus terpisah', 422);
        }

        if (!$permit->abilitiesFor($request->user())['delete']) {
            return $this->error('Hanya permit berstatus draft yang bisa dihapus', 422);
        }

        // Children and details go with it (foreign keys cascade).
        $permit->delete();

        return $this->success(null, 'Permit berhasil dihapus');
    }

    public function submit(Request $request, $id)
    {
        return $this->act($request, $id, 'submit', function (Permit $root, User $user) {
            if ($missing = $this->missingRequestFields($root)) {
                return $this->error('Data belum lengkap: ' . implode(', ', $missing), 422);
            }

            $this->transition($root, $user, Permit::STATUS_SUBMITTED, 'submit', [
                'submitted_at' => now(),
                'catatan_reject' => null,
            ]);

            return 'Permit dikirim ke HSE untuk diperiksa';
        });
    }

    // ------------------------------------------------------------------
    // Stage 2: HSE checks the request and decides what is required
    // ------------------------------------------------------------------

    public function hseReview(Request $request, $id)
    {
        $validated = $request->validate([
            'decision' => 'required|in:require,return,reject',
            'required_permits' => 'nullable|array',
            'required_permits.*' => ['distinct', Rule::in(Permit::SPECIAL_JENIS)],
            'jsa_required' => 'nullable|boolean',
            'catatan' => 'nullable|required_unless:decision,require|string',
        ]);

        return $this->act($request, $id, 'hse_review', function (Permit $root, User $user) use ($validated) {
            $catatan = $validated['catatan'] ?? null;

            if ($validated['decision'] === 'return') {
                $this->transition($root, $user, Permit::STATUS_DRAFT, 'hse_return_request', ['catatan_reject' => $catatan], $catatan);
                return 'Permit dikembalikan ke pemohon';
            }

            if ($validated['decision'] === 'reject') {
                $this->transition($root, $user, Permit::STATUS_REJECTED, 'hse_reject', [
                    'rejected_at' => now(),
                    'catatan_reject' => $catatan,
                ], $catatan);
                return 'Permit ditolak';
            }

            $required = array_values($validated['required_permits'] ?? []);
            $this->syncChildren($root, $required);

            $workflow = $root->workflow_data ?? [];
            $workflow['hse_review'] = $this->signature($user) + ['catatan' => $catatan];
            $root->workflow_data = $workflow;

            $this->transition($root, $user, Permit::STATUS_NEED_FORMS, 'hse_require', [
                'required_permits' => $required,
                'jsa_required' => $validated['jsa_required'] ?? true,
                'hse_reviewed_at' => now(),
                'catatan' => $catatan,
                'catatan_reject' => null,
            ], $catatan);

            return 'Persyaratan izin ditetapkan. Pemohon dapat melengkapi form.';
        });
    }

    // ------------------------------------------------------------------
    // Stage 3: pemohon fills the forms and sends them to HSE
    // ------------------------------------------------------------------

    public function submitForms(Request $request, $id)
    {
        return $this->act($request, $id, 'submit_forms', function (Permit $root, User $user) {
            if ($missing = $this->missingForms($root)) {
                return $this->error('Form belum lengkap: ' . implode('; ', $missing), 422);
            }

            $this->applySignature($root, 'pemohon', $this->signature($user));
            $this->transition($root, $user, Permit::STATUS_FORMS_SUBMITTED, 'submit_forms', [
                'forms_submitted_at' => now(),
                'catatan_reject' => null,
            ]);

            return 'Form dikirim ke HSE untuk diverifikasi';
        });
    }

    // ------------------------------------------------------------------
    // Stage 4: HSE verifies the forms (pemberi izin)
    // ------------------------------------------------------------------

    public function hseVerify(Request $request, $id)
    {
        $validated = $request->validate([
            'decision' => 'required|in:approve,return,reject',
            'catatan' => 'nullable|required_unless:decision,approve|string',
            'hse_data' => 'nullable|array',
            'required_permits' => 'nullable|array',
            'required_permits.*' => ['distinct', Rule::in(Permit::SPECIAL_JENIS)],
        ]);

        return $this->act($request, $id, 'hse_verify', function (Permit $root, User $user) use ($validated) {
            $catatan = $validated['catatan'] ?? null;

            if ($validated['decision'] === 'reject') {
                $this->transition($root, $user, Permit::STATUS_REJECTED, 'hse_reject', [
                    'rejected_at' => now(),
                    'catatan_reject' => $catatan,
                ], $catatan);
                return 'Permit ditolak';
            }

            if ($validated['decision'] === 'return') {
                // HSE may find out here that another special permit is needed.
                if (array_key_exists('required_permits', $validated) && $validated['required_permits'] !== null) {
                    $required = array_values($validated['required_permits']);
                    $this->syncChildren($root, $required);
                    $root->required_permits = $required;
                }
                $this->transition($root, $user, Permit::STATUS_NEED_FORMS, 'hse_return_forms', ['catatan_reject' => $catatan], $catatan);
                return 'Form dikembalikan ke pemohon untuk diperbaiki';
            }

            $hseData = $validated['hse_data'] ?? [];

            // Every item of the verification list of every permit in the package has to be
            // ticked. The lists themselves are kept with the answers, as they are today.
            $ticked = is_array($hseData['checklist'] ?? null) ? $hseData['checklist'] : [];
            $lists = [];
            foreach (collect([$root])->merge($root->children) as $permit) {
                $items = FormList::hseVerificationItems($permit->jenis);
                $missing = array_diff($items, is_array($ticked[$permit->jenis] ?? null) ? $ticked[$permit->jenis] : []);
                if ($missing) {
                    abort(response()->json([
                        'success' => false,
                        'message' => 'Butir verifikasi HSSE untuk ' . strtoupper($permit->jenis) . ' belum lengkap: ' . implode('; ', $missing),
                    ], 422));
                }
                $lists[$permit->jenis] = $items;
                $ticked[$permit->jenis] = $items;
            }
            $hseData['checklist'] = $ticked;
            $hseData['lists'] = $lists;

            $workflow = $root->workflow_data ?? [];
            $workflow['hse_verification'] = $hseData;
            $root->workflow_data = $workflow;

            // The GWP prints HSE's own checklist in section C. Its copy of that list
            // becomes the list HSE verified against, which may be newer than the one
            // the pemohon filled the form against.
            if (is_array($hseData['checklist']['gwp'] ?? null) && $root->jenis === 'gwp') {
                $detail = $this->detailOf($root);
                $detail['checklist_hse'] = array_values($hseData['checklist']['gwp']);
                if (isset($detail[FormList::SNAPSHOT_LISTS]['checklist_hse'])) {
                    $detail[FormList::SNAPSHOT_LISTS]['checklist_hse']['items'] = $lists['gwp'];
                }
                $this->saveDetail($root, $detail);
            }

            $this->applySignature($root, 'hse', $this->signature($user));
            $this->transition($root, $user, Permit::STATUS_HSE_APPROVED, 'hse_approve', [
                'hse_approved_at' => now(),
                'catatan' => $catatan ?? $root->catatan,
                'catatan_reject' => null,
            ], $catatan);

            return 'Permit disetujui HSE. Menunggu persetujuan pemilik lokasi.';
        });
    }

    // ------------------------------------------------------------------
    // Stage 5: pemilik lokasi approves
    // ------------------------------------------------------------------

    public function ownerApprove(Request $request, $id)
    {
        $validated = $request->validate([
            'decision' => 'required|in:approve,return,reject',
            'catatan' => 'nullable|required_unless:decision,approve|string',
        ]);

        return $this->act($request, $id, 'owner_approve', function (Permit $root, User $user) use ($validated) {
            $catatan = $validated['catatan'] ?? null;

            if ($validated['decision'] === 'reject') {
                $this->transition($root, $user, Permit::STATUS_REJECTED, 'owner_reject', [
                    'rejected_at' => now(),
                    'catatan_reject' => $catatan,
                ], $catatan);
                return 'Permit ditolak';
            }

            if ($validated['decision'] === 'return') {
                // The forms will change, so HSE has to verify them again.
                $this->applySignature($root, 'hse', null);
                $this->transition($root, $user, Permit::STATUS_NEED_FORMS, 'owner_return', [
                    'hse_approved_at' => null,
                    'catatan_reject' => $catatan,
                ], $catatan);
                return 'Permit dikembalikan ke pemohon untuk diperbaiki';
            }

            $this->applySignature($root, 'pemilik', $this->signature($user));
            $this->transition($root, $user, Permit::STATUS_ACTIVE, 'owner_approve', [
                'owner_approved_at' => now(),
                'catatan' => $catatan ?? $root->catatan,
            ], $catatan);

            return 'Izin kerja berlaku. Pekerjaan dapat dimulai.';
        });
    }

    // ------------------------------------------------------------------
    // Stage 6: work in progress, revalidation per shift (GWP section F)
    // ------------------------------------------------------------------

    public function requestRevalidation(Request $request, $id)
    {
        $validated = $request->validate([
            'shift' => 'required|in:1,2,3',
            'tanggal' => 'required|date',
            'pukul' => ['required', self::TIME_RULE],
        ]);

        return $this->act($request, $id, 'request_revalidation', function (Permit $root, User $user) use ($validated) {
            $workflow = $root->workflow_data ?? [];
            $no = count($workflow['revalidations'] ?? []) + 1;
            $signature = $this->signature($user);

            $workflow['revalidations'][] = [
                'no' => $no,
                'shift' => (string) $validated['shift'],
                'tanggal' => $validated['tanggal'],
                'pukul' => substr($validated['pukul'], 0, 5),
                'pemohon' => $signature,
                'hse' => null,
                'pemilik' => null,
            ];
            $root->workflow_data = $workflow;

            $this->saveDetail($root, array_merge($this->detailOf($root), [
                "validasi_shift_{$no}" => (string) $validated['shift'],
                "validasi_pemohon_{$no}" => $signature['nama'],
                "validasi_tanggal_{$no}" => $validated['tanggal'],
                "validasi_pukul_{$no}" => substr($validated['pukul'], 0, 5),
            ]));

            $this->transition($root, $user, Permit::STATUS_ACTIVE, 'revalidation_request');

            return 'Permintaan validasi ulang dikirim ke HSE dan pemilik lokasi';
        });
    }

    public function approveRevalidation(Request $request, $id)
    {
        $permit = Permit::with(self::RELATIONS)->find($id);
        if (!$permit) {
            return $this->error('Permit tidak ditemukan', 404);
        }

        $user = $request->user();
        $root = $this->rootOf($permit);
        $can = $root->abilitiesFor($user);

        if (!$can['hse_revalidate'] && !$can['owner_revalidate']) {
            return $this->error('Tidak ada validasi ulang yang menunggu tanda tangan Anda', 403);
        }

        return DB::transaction(function () use ($root, $user, $can) {
            $workflow = $root->workflow_data ?? [];
            $detail = $this->detailOf($root);
            $signature = $this->signature($user);

            foreach ($workflow['revalidations'] as &$row) {
                if (!empty($row['hse']) && !empty($row['pemilik'])) {
                    continue;
                }
                if ($can['hse_revalidate'] && empty($row['hse'])) {
                    $row['hse'] = $signature;
                    $detail["validasi_pemberi_izin_{$row['no']}"] = $signature['nama'];
                }
                if ($can['owner_revalidate'] && empty($row['pemilik'])) {
                    $row['pemilik'] = $signature;
                    $detail["validasi_pemilik_lokasi_{$row['no']}"] = $signature['nama'];
                }
                break;
            }
            unset($row);

            $root->workflow_data = $workflow;
            $this->saveDetail($root, $detail);
            $this->transition($root, $user, Permit::STATUS_ACTIVE, 'revalidation_approve');

            return $this->success($this->present($root, $user), 'Validasi ulang disahkan');
        });
    }

    // ------------------------------------------------------------------
    // Stage 7: closing the permit (pemohon -> HSE -> pemilik lokasi)
    // ------------------------------------------------------------------

    public function reportFinish(Request $request, $id)
    {
        $validated = $request->validate(['completion_data' => 'nullable|array']);

        return $this->act($request, $id, 'report_finish', function (Permit $root, User $user) use ($validated) {
            $this->signCompletion($root, 'user', $validated['completion_data'] ?? [], $user);
            $this->transition($root, $user, Permit::STATUS_FINISH_REPORTED, 'report_finish', [
                'finish_reported_at' => now(),
                'catatan_reject' => null,
            ]);

            return 'Pekerjaan dilaporkan selesai. Menunggu pengesahan HSE.';
        });
    }

    public function close(Request $request, $id)
    {
        $validated = $request->validate([
            'decision' => 'nullable|in:approve,return',
            'catatan' => 'nullable|required_if:decision,return|string',
            'completion_data' => 'nullable|array',
        ]);

        $permit = Permit::with(self::RELATIONS)->find($id);
        if (!$permit) {
            return $this->error('Permit tidak ditemukan', 404);
        }

        $user = $request->user();
        $root = $this->rootOf($permit);
        $can = $root->abilitiesFor($user);

        if (!$can['hse_close'] && !$can['owner_close']) {
            return $this->error('Anda tidak berwenang mengesahkan penyelesaian permit ini pada tahap sekarang', 403);
        }

        return DB::transaction(function () use ($root, $user, $can, $validated) {
            $catatan = $validated['catatan'] ?? null;

            // The area is not safe or not clean yet: the work goes on.
            if (($validated['decision'] ?? 'approve') === 'return') {
                $completion = $root->completion_data ?? [];
                $completion['role_completion'] = [];
                $root->completion_data = $completion;
                $this->transition($root, $user, Permit::STATUS_ACTIVE, 'close_return', [
                    'finish_reported_at' => null,
                    'hse_closed_at' => null,
                    'catatan_reject' => $catatan,
                ], $catatan);

                return $this->success($this->present($root, $user), 'Permit dikembalikan ke status berlaku');
            }

            if ($can['hse_close']) {
                $this->signCompletion($root, 'admin', $validated['completion_data'] ?? [], $user);
                $this->transition($root, $user, Permit::STATUS_HSE_CLOSED, 'hse_close', ['hse_closed_at' => now()]);
                $message = 'Penyelesaian disahkan HSE. Menunggu pengesahan pemilik lokasi.';
            } else {
                $this->signCompletion($root, 'supervisor', $validated['completion_data'] ?? [], $user);
                $this->transition($root, $user, Permit::STATUS_COMPLETED, 'owner_close', ['completed_at' => now()]);
                $message = 'Permit selesai dan diarsipkan';
            }

            return $this->success($this->present($root, $user), $message);
        });
    }

    public function nextSequence(Request $request)
    {
        $validated = $request->validate([
            'field' => 'required|string|in:no_izin_kerja_umum,form_no,permit_number',
        ]);

        if ($validated['field'] === 'permit_number') {
            $jenis = $request->input('jenis', '');
            if (!array_key_exists($jenis, Permit::JENIS_MAP)) {
                return $this->error('Jenis permit tidak valid', 400);
            }
            return $this->success([
                'next' => Permit::generatePermitNumber($jenis),
            ]);
        }

        $jenis = $validated['field'] === 'no_izin_kerja_umum' ? 'whp' : 'lwp';

        $last = Permit::where('jenis', $jenis)
            ->whereHas('detail', function ($q) use ($validated) {
                $q->whereNotNull('detail_data->' . $validated['field']);
            })
            ->with('detail')
            ->latest()
            ->first();

        if ($last && $last->detail && $last->detail->detail_data) {
            $lastNo = (int) ($last->detail->detail_data[$validated['field']] ?? 0);
            $nextNo = $lastNo + 1;
        } else {
            $nextNo = 1;
        }

        return $this->success([
            'next' => str_pad($nextNo, 2, '0', STR_PAD_LEFT),
        ]);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** GWP packages the user may see: applicants see their own and the ones at locations they own. */
    private function visibleRoots(User $user)
    {
        $query = Permit::query()->whereNull('parent_id');

        if ($user->role !== 'user') {
            return $query;
        }

        $ownedLocationIds = $user->employee_id
            ? LocationOwner::where('employee_id', $user->employee_id)->pluck('location_id')
            : collect();

        // A draft is the pemohon's own until it is sent; the owner sees it from then on.
        return $query->where(function ($q) use ($user, $ownedLocationIds) {
            $q->where('user_id', $user->id)->orWhere(function ($q) use ($ownedLocationIds) {
                $q->whereIn('location_id', $ownedLocationIds)->where('status', '!=', Permit::STATUS_DRAFT);
            });
        });
    }

    private function rootOf(Permit $permit): Permit
    {
        if ($permit->isRoot()) {
            return $permit;
        }

        return Permit::with(self::RELATIONS)->findOrFail($permit->parent_id);
    }

    /**
     * Run one workflow action: load the package, check the ability, then
     * apply $handler in a transaction. The handler returns the success
     * message, or an error response to stop.
     */
    private function act(Request $request, $id, string $ability, callable $handler)
    {
        $permit = Permit::with(self::RELATIONS)->find($id);
        if (!$permit) {
            return $this->error('Permit tidak ditemukan', 404);
        }

        $user = $request->user();
        $root = $this->rootOf($permit);

        if (!$root->abilitiesFor($user)[$ability]) {
            return $this->error('Tindakan ini tidak tersedia untuk Anda pada tahap permit sekarang', 403);
        }

        return DB::transaction(function () use ($root, $user, $handler) {
            $result = $handler($root, $user);

            return is_string($result)
                ? $this->success($this->present($root, $user), $result)
                : $result;
        });
    }

    /** Save the new status on the GWP and its special permits, and log who did it. */
    private function transition(Permit $root, User $actor, string $status, string $action, array $attributes = [], ?string $catatan = null): void
    {
        $workflow = $root->workflow_data ?? [];
        $workflow['history'][] = [
            'at' => now()->toIso8601String(),
            'user_id' => $actor->id,
            'by' => $actor->name,
            'action' => $action,
            'catatan' => $catatan,
        ];

        $root->fill($attributes);
        $root->status = $status;
        $root->workflow_data = $workflow;
        $root->save();

        $root->children()->update(['status' => $status]);
    }

    private function validateRequestForm(Request $request): array
    {
        return $request->validate([
            'judul' => 'required|string|max:255',
            'location_id' => 'required|exists:locations,id',
            'tanggal' => 'required|date',
            'pukul_mulai' => ['nullable', self::TIME_RULE],
            'pukul_selesai' => ['nullable', self::TIME_RULE],
            'departemen' => 'nullable|string|max:100',
            'deskripsi_pekerjaan' => 'nullable|string',
            'peralatan' => 'nullable|string',
            'submit' => 'nullable|boolean',
        ]);
    }

    private function fillRequest(Permit $permit, array $validated): void
    {
        $location = Location::findOrFail($validated['location_id']);

        $permit->fill([
            'judul' => $validated['judul'],
            'location_id' => $location->id,
            'lokasi' => $location->name,
            'deskripsi' => $validated['deskripsi_pekerjaan'] ?? null,
            'tanggal' => $validated['tanggal'],
            'pukul_mulai' => $validated['pukul_mulai'] ?? null,
            'pukul_selesai' => $validated['pukul_selesai'] ?? null,
            'departemen' => $validated['departemen'] ?? null,
        ]);
    }

    /** The request as the GWP form keeps it (section A and B). */
    private function requestDetail(Permit $permit, array $validated): array
    {
        return [
            'tanggal' => $validated['tanggal'],
            'pukul_mulai' => isset($validated['pukul_mulai']) ? substr($validated['pukul_mulai'], 0, 5) : null,
            'pukul_selesai' => isset($validated['pukul_selesai']) ? substr($validated['pukul_selesai'], 0, 5) : null,
            'departemen' => $validated['departemen'] ?? null,
            'lokasi' => $permit->lokasi,
            'deskripsi_pekerjaan' => $validated['deskripsi_pekerjaan'] ?? null,
            'peralatan' => $validated['peralatan'] ?? null,
            'nomor_gwp' => $permit->permit_number,
        ];
    }

    private function missingRequestFields(Permit $permit): array
    {
        $detail = $this->detailOf($permit);
        $missing = [];

        if (!$permit->location_id) $missing[] = 'lokasi';
        if (!$permit->pukul_mulai) $missing[] = 'pukul mulai';
        if (!$permit->pukul_selesai) $missing[] = 'pukul selesai';
        if (empty($detail['deskripsi_pekerjaan'])) $missing[] = 'deskripsi pekerjaan';
        if (empty($detail['peralatan'])) $missing[] = 'peralatan';

        return $missing;
    }

    private function missingForms(Permit $root): array
    {
        $missing = [];

        if (empty($root->workflow_data['filled'])) {
            $missing[] = 'GWP (daftar keselamatan dan APD) belum diisi';
        }

        if ($root->jsa_required) {
            $rows = $this->detailOf($root)['jsa_tahapan'] ?? [];
            if (!is_array($rows) || count($rows) === 0) {
                $missing[] = 'JSA belum diisi';
            } else {
                foreach (array_values($rows) as $i => $row) {
                    foreach (self::JSA_REQUIRED_COLUMNS as $column) {
                        if (trim((string) ($row[$column] ?? '')) === '') {
                            $missing[] = 'JSA tahapan ke-' . ($i + 1) . ' belum lengkap';
                            break;
                        }
                    }
                }
            }
        }

        foreach ($root->children as $child) {
            if (empty($child->workflow_data['filled'])) {
                $missing[] = strtoupper($child->jenis) . ' belum diisi';
            }
        }

        return $missing;
    }

    /** Create the special permits HSE requires and drop the ones no longer required. */
    private function syncChildren(Permit $root, array $required): void
    {
        $root->children()->whereNotIn('jenis', $required)->get()->each->delete();

        $existing = $root->children()->pluck('jenis')->all();
        $rootDetail = $this->detailOf($root);

        foreach (array_diff($required, $existing) as $jenis) {
            $child = Permit::create([
                'user_id' => $root->user_id,
                'parent_id' => $root->id,
                'permit_number' => Permit::generatePermitNumber($jenis),
                'jenis' => $jenis,
                'judul' => $root->judul,
                'lokasi' => $root->lokasi,
                'location_id' => $root->location_id,
                'deskripsi' => $root->deskripsi,
                'tanggal' => $root->tanggal,
                'pukul_mulai' => $root->pukul_mulai,
                'pukul_selesai' => $root->pukul_selesai,
                'departemen' => $root->departemen,
                'status' => $root->status,
            ]);

            // Start the form with what the pemohon already wrote in the request.
            $this->saveDetail($child, [
                'judul' => $root->judul,
                'tanggal' => $root->tanggal,
                'lokasi' => $root->lokasi,
                'departemen' => $root->departemen,
                'deskripsi' => $root->deskripsi,
                'pukul_mulai' => $rootDetail['pukul_mulai'] ?? null,
                'pukul_selesai' => $rootDetail['pukul_selesai'] ?? null,
                'nomor_gwp' => $root->permit_number,
            ]);
        }

        $root->load('children.detail');
    }

    private function signature(User $user): array
    {
        return [
            'user_id' => $user->id,
            'nama' => $user->name,
            'jabatan' => $user->jabatan ?: $user->perusahaan,
            'at' => now()->toIso8601String(),
            'tanggal' => now(self::ZONE)->toDateString(),
        ];
    }

    /**
     * Write (or clear, when $signature is null) one role's signature on the
     * approval table of the GWP and of every special permit.
     */
    private function applySignature(Permit $root, string $role, ?array $signature): void
    {
        foreach ($root->children->concat([$root]) as $permit) {
            $fields = Permit::SIGNATURE_FIELDS[$permit->jenis][$role] ?? null;
            if (!$fields) {
                continue;
            }

            [$tanggalField, $namaField, $jabatanField] = $fields;
            $detail = $this->detailOf($permit);

            if ($signature === null) {
                $detail[$tanggalField] = $detail[$namaField] = $detail[$jabatanField] = '';
            } else {
                $detail[$tanggalField] = $signature['tanggal'];
                // The pemohon may have typed the name of the person in charge; keep it.
                if ($role !== 'pemohon' || empty($detail[$namaField])) {
                    $detail[$namaField] = $signature['nama'];
                }
                if ($role !== 'pemohon' || empty($detail[$jabatanField])) {
                    $detail[$jabatanField] = $signature['jabatan'] ?? '';
                }
            }

            $this->saveDetail($permit, $detail);
        }

        $workflow = $root->workflow_data ?? [];
        $workflow['signatures'][$role] = $signature;
        $root->workflow_data = $workflow;
    }

    /** Closure sign-off in the shape the completion form and the print view read. */
    private function signCompletion(Permit $root, string $role, array $data, User $signer): void
    {
        $completion = array_merge($root->completion_data ?? [], $data);

        // The form shows today's date and the signer's name as defaults without
        // sending them; record them so the printed permit is never blank.
        $nameField = $role === 'admin' ? 'admin_hse_nama' : "{$role}_nama";
        if (empty($completion[$nameField])) {
            $completion[$nameField] = $signer->name;
        }
        if (empty($completion["{$role}_tanggal"])) {
            $completion["{$role}_tanggal"] = now(self::ZONE)->toDateString();
        }

        $completion['role_completion'] = array_merge($root->completion_data['role_completion'] ?? [], [$role => true]);
        $completion["{$role}_completed_at"] = now(self::ZONE)->format('Y-m-d H:i') . ' WIB';
        $root->completion_data = $completion;
    }

    private function signatureFields(Permit $permit): array
    {
        return array_merge(...array_values(Permit::SIGNATURE_FIELDS[$permit->jenis] ?? [[]]));
    }

    private function detailOf(Permit $permit): array
    {
        return $permit->detail ? ($permit->detail->detail_data ?? []) : [];
    }

    private function saveDetail(Permit $permit, array $data): void
    {
        $detail = $permit->detail()->updateOrCreate(['permit_id' => $permit->id], ['detail_data' => $data]);
        $permit->setRelation('detail', $detail);
    }

    /** The permit as the frontend needs it: data plus what the current user may do. */
    private function present(Permit $permit, User $user): array
    {
        $permit = Permit::with(self::RELATIONS)->findOrFail($permit->id);
        $root = $this->rootOf($permit);

        $data = $permit->toArray();
        $data['abilities'] = $root->abilitiesFor($user);
        $data['protected_fields'] = $permit->protectedFields();
        $data['signature_fields'] = $this->signatureFields($permit);
        $data['pending_revalidation'] = $root->pendingRevalidation();

        foreach ($permit->children as $i => $child) {
            $data['children'][$i]['protected_fields'] = $child->protectedFields();
            $data['children'][$i]['signature_fields'] = $this->signatureFields($child);
        }

        return $data;
    }
}
