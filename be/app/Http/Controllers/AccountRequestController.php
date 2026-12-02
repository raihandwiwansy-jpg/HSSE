<?php

namespace App\Http\Controllers;

use App\Models\AccountRequest;
use App\Models\AccountRequestFile;
use App\Models\SafetyInduction;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Contractors ask for an account here; admin HSE accepts or declines.
 *
 * store() and status() are public: the contractor has no account yet. The
 * rest is for admin HSE.
 */
class AccountRequestController extends Controller
{
    use ApiResponse;

    /** PDF or a photo/scan, 5 MB at most. */
    private const FILE_RULE = 'file|mimes:pdf,jpg,jpeg,png|max:5120';

    // ------------------------------------------------------------------
    // Public: the contractor
    // ------------------------------------------------------------------

    public function store(Request $request)
    {
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->email)),
            'nik' => preg_replace('/\s+/', '', (string) $request->nik),
            'no_reg_induction' => SafetyInduction::normalizeNoReg($request->no_reg_induction),
            'username' => trim((string) $request->username) ?: null,
        ]);

        $data = $request->validate([
            'nama' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'username' => ['nullable', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')],
            'password' => 'required|string|min:8|confirmed',
            'perusahaan' => 'required|string|max:255',
            'nik' => 'required|digits:16',
            'tempat_lahir' => 'nullable|string|max:100',
            'tanggal_lahir' => 'nullable|date|before:today',
            'jabatan' => 'nullable|string|max:100',
            'no_hp' => ['required', 'string', 'regex:/^[0-9+\-\s]{8,30}$/'],
            'no_reg_induction' => 'required|string|max:60',
            'kontrak' => 'required|' . self::FILE_RULE,
            'lampiran' => 'nullable|array|max:5',
            'lampiran.*' => self::FILE_RULE,
        ], [
            'email.unique' => 'Email ini sudah punya akun. Silakan login, atau hubungi Admin HSE bila lupa password.',
            'username.unique' => 'Username ini sudah dipakai.',
            'nik.digits' => 'NIK harus 16 angka sesuai KTP.',
            'no_hp.regex' => 'No. HP hanya boleh berisi angka, spasi, tanda + dan -.',
            'kontrak.required' => 'Lampirkan halaman depan dan halaman pengesahan kontrak/SPK/WO yang sudah ditandatangani.',
            'kontrak.mimes' => 'Lampiran kontrak harus berupa PDF, JPG, atau PNG.',
            'kontrak.max' => 'Lampiran kontrak paling besar 5 MB.',
            'lampiran.max' => 'Lampiran tambahan paling banyak 5 file.',
            'lampiran.*.mimes' => 'Lampiran tambahan harus berupa PDF, JPG, atau PNG.',
            'lampiran.*.max' => 'Tiap lampiran tambahan paling besar 5 MB.',
        ], [
            'nama' => 'nama lengkap', 'perusahaan' => 'nama perusahaan', 'nik' => 'NIK', 'no_hp' => 'No. HP',
            'no_reg_induction' => 'nomor registrasi safety induction', 'kontrak' => 'lampiran kontrak',
            'tanggal_lahir' => 'tanggal lahir', 'tempat_lahir' => 'tempat lahir',
        ]);

        if (AccountRequest::where('email', $data['email'])->where('status', AccountRequest::STATUS_PENDING)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => ['email' => ['Sudah ada permintaan akun dengan email ini yang masih menunggu persetujuan. Cek statusnya dengan nomor permintaan Anda.']],
            ], 422);
        }

        $stored = [];
        try {
            $accountRequest = DB::transaction(function () use ($request, $data, &$stored) {
                $accountRequest = AccountRequest::create([
                    'status' => AccountRequest::STATUS_PENDING,
                    'nama' => $data['nama'],
                    'email' => $data['email'],
                    'username' => $data['username'] ?? null,
                    'password' => Hash::make($data['password']),
                    'perusahaan' => $data['perusahaan'],
                    'nik' => $data['nik'],
                    'tempat_lahir' => $data['tempat_lahir'] ?? null,
                    'tanggal_lahir' => $data['tanggal_lahir'] ?? null,
                    'jabatan' => $data['jabatan'] ?? null,
                    'no_hp' => $data['no_hp'],
                    'no_reg_induction' => $data['no_reg_induction'],
                ]);
                // The id makes the number unique without a counter to race on.
                $accountRequest->update([
                    'request_number' => sprintf('REQ-%s-%05d', now(SafetyInduction::ZONE)->format('Y'), $accountRequest->id),
                ]);

                $files = [[AccountRequestFile::JENIS_KONTRAK, $request->file('kontrak')]];
                foreach ($request->file('lampiran', []) as $file) {
                    $files[] = [AccountRequestFile::JENIS_LAINNYA, $file];
                }
                foreach ($files as [$jenis, $file]) {
                    // A random name on the disk; the contractor's file name is only shown, never used as a path.
                    $path = $file->store('account-requests/' . $accountRequest->id, AccountRequest::DISK);
                    $stored[] = $path;
                    $accountRequest->files()->create([
                        'jenis' => $jenis,
                        'nama_asli' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 180, ''),
                        'path' => $path,
                        'mime' => $file->getMimeType(),
                        'ukuran' => $file->getSize(),
                    ]);
                }

                return $accountRequest;
            });
        } catch (\Throwable $e) {
            Storage::disk(AccountRequest::DISK)->delete($stored);
            throw $e;
        }

        return $this->success($this->publicStatus($accountRequest), 'Permintaan akun terkirim. Simpan nomor permintaan Anda.', 201);
    }

    /**
     * The contractor looks a request up. Both the number and the email are
     * needed, so a number alone (they run in order) tells nothing.
     */
    public function status(Request $request)
    {
        $data = $request->validate([
            'request_number' => 'required|string|max:30',
            'email' => 'required|email|max:255',
        ]);

        $accountRequest = AccountRequest::where('request_number', strtoupper(trim($data['request_number'])))->first();

        if (!$accountRequest || $accountRequest->email !== mb_strtolower(trim($data['email']))) {
            return $this->error('Permintaan tidak ditemukan. Periksa nomor permintaan dan email Anda.', 404);
        }

        return $this->success($this->publicStatus($accountRequest));
    }

    // ------------------------------------------------------------------
    // Admin HSE
    // ------------------------------------------------------------------

    public function index(Request $request)
    {
        $query = AccountRequest::query()->withCount('files');

        if (in_array($request->status, array_keys(AccountRequest::STATUS_LABELS), true)) {
            $query->where('status', $request->status);
        }
        if ($search = trim((string) $request->search)) {
            $like = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($like) {
                foreach (['nama', 'email', 'perusahaan', 'nik', 'request_number', 'no_reg_induction'] as $column) {
                    $q->orWhereRaw("LOWER({$column}) LIKE ?", [$like]);
                }
            });
        }

        // Waiting requests first, oldest first: that is the order to work through them.
        $page = $query
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN status = 'pending' THEN id ELSE -id END")
            ->paginate(min((int) ($request->per_page ?: 15), 100));

        $inductions = SafetyInduction::whereIn(
            DB::raw('UPPER(no_reg)'),
            $page->getCollection()->pluck('no_reg_induction')->map(fn ($n) => SafetyInduction::normalizeNoReg($n))->unique()->values()
        )->get()->keyBy(fn (SafetyInduction $row) => strtoupper($row->no_reg));

        $page->getCollection()->transform(function (AccountRequest $row) use ($inductions) {
            $check = $row->inductionCheck($inductions->get(SafetyInduction::normalizeNoReg($row->no_reg_induction)));

            return $row->toArray() + ['induction_state' => $check['state']];
        });

        return $this->paginated($page, 'Permintaan akun berhasil diambil');
    }

    public function counts()
    {
        $counts = AccountRequest::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return $this->success(collect(AccountRequest::STATUS_LABELS)->map(fn ($label, $status) => (int) ($counts[$status] ?? 0)));
    }

    public function show($id)
    {
        $accountRequest = AccountRequest::with(['files', 'reviewer:id,name', 'user:id,name,email,is_active'])->findOrFail($id);
        $check = $accountRequest->inductionCheck();

        $history = SafetyInduction::where('nik', SafetyInduction::normalizeNik($accountRequest->nik))
            ->orderBy('tanggal_induction')->orderBy('id')->get();

        return $this->success($accountRequest->toArray() + [
            'induction_state' => $check['state'],
            'induction_record' => $check['record'],
            // Everything the register knows about this NIK, whatever number was typed.
            'induction_history' => $history,
        ]);
    }

    /** One attachment, for the admin's eyes only. */
    public function file($id, $fileId)
    {
        $file = AccountRequestFile::where('account_request_id', $id)->findOrFail($fileId);
        $disk = Storage::disk(AccountRequest::DISK);

        if (!$disk->exists($file->path)) {
            return $this->error('File lampiran tidak ada lagi di server.', 404);
        }

        return response()->file($disk->path($file->path), [
            'Content-Type' => $file->mime ?: 'application/octet-stream',
            // Header values are ASCII; the real name stays in the database.
            'Content-Disposition' => 'inline; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', Str::ascii($file->nama_asli)) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function approve(Request $request, $id)
    {
        $accountRequest = AccountRequest::findOrFail($id);

        if (!$accountRequest->isPending()) {
            return $this->error('Permintaan ini sudah diproses.', 422);
        }
        if (User::where('email', $accountRequest->email)->exists()) {
            return $this->error('Email ini sekarang sudah dipakai akun lain. Tolak permintaan ini dan minta pemohon mendaftar dengan email lain.', 422);
        }

        $user = DB::transaction(function () use ($accountRequest, $request) {
            // A username someone else took in the meantime is dropped: login is by email.
            $username = $accountRequest->username && !User::where('username', $accountRequest->username)->exists()
                ? $accountRequest->username
                : null;

            $user = new User([
                'username' => $username,
                'name' => $accountRequest->nama,
                'email' => $accountRequest->email,
                'role' => 'user',
                'tipe_akun' => 'kontraktor',
                'is_active' => true,
                'perusahaan' => $accountRequest->perusahaan,
                'departemen' => $accountRequest->perusahaan,
                'jabatan' => $accountRequest->jabatan,
                'nik' => $accountRequest->nik,
                'tempat_lahir' => $accountRequest->tempat_lahir,
                'tanggal_lahir' => $accountRequest->tanggal_lahir,
                'no_hp' => $accountRequest->no_hp,
            ]);
            // Already hashed when the request came in.
            $user->password = $accountRequest->password;
            $user->save();

            $accountRequest->update([
                'status' => AccountRequest::STATUS_APPROVED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'alasan_tolak' => null,
                'user_id' => $user->id,
            ]);

            return $user;
        });

        return $this->success(
            $accountRequest->fresh(['files', 'reviewer:id,name', 'user:id,name,email,is_active']),
            "Akun {$user->email} dibuat. Pemohon sudah bisa login."
        );
    }

    public function reject(Request $request, $id)
    {
        $data = $request->validate(
            ['alasan' => 'required|string|min:5|max:1000'],
            ['alasan.required' => 'Tulis alasan penolakan; pemohon akan membacanya.', 'alasan.min' => 'Alasan penolakan terlalu singkat.']
        );

        $accountRequest = AccountRequest::findOrFail($id);
        if (!$accountRequest->isPending()) {
            return $this->error('Permintaan ini sudah diproses.', 422);
        }

        $accountRequest->update([
            'status' => AccountRequest::STATUS_REJECTED,
            'alasan_tolak' => trim($data['alasan']),
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return $this->success($accountRequest->fresh(['files', 'reviewer:id,name']), 'Permintaan ditolak.');
    }

    // ------------------------------------------------------------------

    /** What the contractor may see of a request: its state, never the admin's side. */
    private function publicStatus(AccountRequest $accountRequest): array
    {
        return [
            'request_number' => $accountRequest->request_number,
            'status' => $accountRequest->status,
            'status_label' => AccountRequest::STATUS_LABELS[$accountRequest->status] ?? $accountRequest->status,
            'nama' => $accountRequest->nama,
            'perusahaan' => $accountRequest->perusahaan,
            'email' => $accountRequest->email,
            'diajukan_pada' => optional($accountRequest->created_at)->toIso8601String(),
            'diproses_pada' => optional($accountRequest->reviewed_at)->toIso8601String(),
            'alasan_tolak' => $accountRequest->status === AccountRequest::STATUS_REJECTED ? $accountRequest->alasan_tolak : null,
        ];
    }
}
