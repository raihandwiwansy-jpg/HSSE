<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A permit package is a General Work Permit (GWP, parent_id = null) plus the
 * special permits HSE requires for it (children). Status, approvals and
 * closure live on the GWP and are mirrored onto the children.
 *
 * Flow (INLHO/HSE-DP/011):
 *   draft            pemohon fills the request (GWP section A and B)
 *   submitted        HSE checks it and decides which permits and JSA are needed
 *   need_forms       pemohon fills the rest of the GWP, the JSA and the special permits
 *   forms_submitted  HSE verifies the forms (pemberi izin)
 *   hse_approved     pemilik lokasi approves
 *   active           work in progress; revalidation per shift (GWP section F)
 *   finish_reported  pemohon reported the work finished; HSE signs off
 *   hse_closed       pemilik lokasi signs off
 *   completed        archived
 *   rejected         refused by HSE or pemilik lokasi
 */
class Permit extends Model
{
    use HasFactory;

    const STATUS_DRAFT = 'draft';
    const STATUS_SUBMITTED = 'submitted';
    const STATUS_NEED_FORMS = 'need_forms';
    const STATUS_FORMS_SUBMITTED = 'forms_submitted';
    const STATUS_HSE_APPROVED = 'hse_approved';
    const STATUS_ACTIVE = 'active';
    const STATUS_FINISH_REPORTED = 'finish_reported';
    const STATUS_HSE_CLOSED = 'hse_closed';
    const STATUS_COMPLETED = 'completed';
    const STATUS_REJECTED = 'rejected';

    const STATUS_MAP = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_SUBMITTED => 'Menunggu Pemeriksaan HSSE',
        self::STATUS_NEED_FORMS => 'Pemohon Melengkapi Form',
        self::STATUS_FORMS_SUBMITTED => 'Menunggu Verifikasi HSSE',
        self::STATUS_HSE_APPROVED => 'Menunggu Pemilik Lokasi',
        self::STATUS_ACTIVE => 'Izin Berlaku',
        self::STATUS_FINISH_REPORTED => 'Menunggu Pengesahan HSSE',
        self::STATUS_HSE_CLOSED => 'Menunggu Pengesahan Pemilik Lokasi',
        self::STATUS_COMPLETED => 'Selesai',
        self::STATUS_REJECTED => 'Ditolak',
    ];

    const JENIS_MAP = [
        'gwp' => 'General Work Permit',
        'hwp' => 'Hot Work Permit',
        'cse' => 'Confined Space Entry',
        'elp' => 'Electrical Work Permit',
        'ewp' => 'Excavation Work Permit',
        'lwp' => 'Lifting Work Permit',
        'rwp' => 'Radiography Work Permit',
        'whp' => 'Work at Height Permit',
    ];

    /** Special permits HSE can require on top of a GWP. */
    const SPECIAL_JENIS = ['hwp', 'cse', 'elp', 'ewp', 'lwp', 'rwp', 'whp'];

    const JENIS_ICONS = [
        'gwp' => '📄',
        'hwp' => '🔥',
        'cse' => '🚪',
        'elp' => '⚡',
        'ewp' => '🏗️',
        'lwp' => '🏗️',
        'rwp' => '☢️',
        'whp' => '📏',
    ];

    const JENIS_DOKUMEN = [
        'gwp' => 'FM-BSHS-19/01',
        'hwp' => 'FM-BSHS-19/03',
        'cse' => 'FM-BSHS-19/02',
        'elp' => 'FM-BSHS-19/05',
        'ewp' => 'FM-BSHS-19/06',
        'lwp' => 'FM-BSHS-19/07',
        'rwp' => 'FM-BSHS-19/08',
        'whp' => 'FM-BSHS-19/04',
    ];

    /**
     * Approval rows of each form that the system fills when someone signs:
     * [tanggal field, nama field, jabatan field] inside detail_data.
     * Rows that are not listed stay free text for the pemohon.
     */
    const SIGNATURE_FIELDS = [
        'gwp' => [
            'pemohon' => ['persetujuan_pemohon_tanggal', 'persetujuan_pemohon_nama', 'persetujuan_pemohon_jabatan'],
            'pemilik' => ['persetujuan_pemilik_lokasi_tanggal', 'persetujuan_pemilik_lokasi_nama', 'persetujuan_pemilik_lokasi_jabatan'],
            'hse' => ['persetujuan_pemberi_izin_tanggal', 'persetujuan_pemberi_izin_nama', 'persetujuan_pemberi_izin_jabatan'],
        ],
        'hwp' => [
            'pemohon' => ['persetujuan_a_tanggal', 'persetujuan_a_nama', 'persetujuan_a_jabatan'],
            'pemilik' => ['persetujuan_b_tanggal', 'persetujuan_b_nama', 'persetujuan_b_jabatan'],
            'hse' => ['persetujuan_c_admin_tanggal', 'persetujuan_c_admin_nama', 'persetujuan_c_admin_jabatan'],
        ],
        'cse' => [
            'pemohon' => ['pengesahan_tgl_pemohon', 'pengesahan_nama_pemohon', 'pengesahan_jabatan_pemohon'],
            'pemilik' => ['pengesahan_tgl_pemilik', 'pengesahan_nama_pemilik', 'pengesahan_jabatan_pemilik'],
            'hse' => ['pengesahan_tgl_pemberi', 'pengesahan_nama_pemberi', 'pengesahan_jabatan_pemberi'],
        ],
        'elp' => [
            'pemilik' => ['elp_pemilik_tgl', 'elp_pemilik_nama', 'elp_pemilik_jabatan'],
            'hse' => ['elp_pemberi_tgl', 'elp_pemberi_nama', 'elp_pemberi_jabatan'],
        ],
        'ewp' => [
            'pemohon' => ['pemohon_tanggal', 'pemohon_nama', 'pemohon_jabatan'],
            'pemilik' => ['pemilik_tanggal', 'pemilik_nama', 'pemilik_jabatan'],
            'hse' => ['otoritas_tanggal', 'otoritas_nama', 'otoritas_jabatan'],
        ],
        'rwp' => [
            'pemohon' => ['rwp_pemohon_tgl', 'pemohon_nama', 'pemohon_jabatan'],
            'pemilik' => ['rwp_pemilik_tgl', 'rwp_pemilik_nama', 'rwp_pemilik_jabatan'],
            'hse' => ['rwp_pemberi_tgl', 'dari_pembuat_izin', 'rwp_pemberi_jabatan'],
        ],
        'whp' => [
            'pemohon' => ['verif_pemohon_tgl', 'verif_pemohon_nama', 'verif_pemohon_jabatan'],
            'pemilik' => ['verif_pemilik_tgl', 'verif_pemilik_nama', 'verif_pemilik_jabatan'],
            'hse' => ['verif_pemberi_tgl', 'verif_pemberi_nama', 'verif_pemberi_jabatan'],
        ],
        'lwp' => [
            'pemilik' => ['tt_pemberi_supt_tgl', 'tt_pemberi_supt', 'tt_pemberi_supt_jabatan'],
            'hse' => ['tt_pemberi_hsse_tgl', 'tt_pemberi_hsse', 'tt_pemberi_hsse_jabatan'],
        ],
    ];

    /** GWP section F has three revalidation rows. */
    const MAX_REVALIDATIONS = 3;

    protected $fillable = [
        'user_id',
        'parent_id',
        'permit_number',
        'jenis',
        'judul',
        'lokasi',
        'location_id',
        'deskripsi',
        'tanggal',
        'pukul_mulai',
        'pukul_selesai',
        'departemen',
        'status',
        'required_permits',
        'jsa_required',
        'jsa_id',
        'catatan',
        'catatan_reject',
        'submitted_at',
        'hse_reviewed_at',
        'forms_submitted_at',
        'hse_approved_at',
        'owner_approved_at',
        'rejected_at',
        'finish_reported_at',
        'hse_closed_at',
        'completed_at',
        'completion_data',
        'workflow_data',
    ];

    protected $casts = [
        'required_permits' => 'array',
        'jsa_required' => 'boolean',
        'submitted_at' => 'datetime',
        'hse_reviewed_at' => 'datetime',
        'forms_submitted_at' => 'datetime',
        'hse_approved_at' => 'datetime',
        'owner_approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'finish_reported_at' => 'datetime',
        'hse_closed_at' => 'datetime',
        'completed_at' => 'datetime',
        'completion_data' => 'array',
        'workflow_data' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function jsa()
    {
        return $this->belongsTo(Jsa::class);
    }

    public function detail()
    {
        return $this->hasOne(PermitDetail::class);
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    public static function generatePermitNumber(string $jenis): string
    {
        $prefix = 'PT/INL/' . strtoupper($jenis);
        $lastPermit = self::where('jenis', $jenis)
            ->orderBy('id', 'desc')
            ->first();

        if ($lastPermit) {
            $parts = explode('/', $lastPermit->permit_number);
            $lastNumber = (int) end($parts);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        $digits = max(3, strlen((string) $newNumber));
        return $prefix . '/' . str_pad($newNumber, $digits, '0', STR_PAD_LEFT);
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    /**
     * Pemilik lokasi is whoever is listed as owner of the permit's location.
     * A location without owners (or an old permit without a master location)
     * falls back to the supervisor role so the permit cannot get stuck.
     */
    public function isLocationOwner(User $user): bool
    {
        $owners = $this->location ? $this->location->owners : collect();

        if ($owners->isNotEmpty()) {
            return $user->employee_id !== null
                && $owners->contains('employee_id', $user->employee_id);
        }

        return $user->role === 'supervisor';
    }

    public function canBeSeenBy(User $user): bool
    {
        if ($user->role !== 'user') {
            return true;
        }

        // A draft is the pemohon's own until it is sent.
        return $this->user_id === $user->id
            || ($this->status !== self::STATUS_DRAFT && $this->isLocationOwner($user));
    }

    /** The revalidation still waiting for a signature, if any. */
    public function pendingRevalidation(): ?array
    {
        foreach ($this->workflow_data['revalidations'] ?? [] as $row) {
            if (empty($row['hse']) || empty($row['pemilik'])) {
                return $row;
            }
        }

        return null;
    }

    /** What the given user may do with this permit package right now. */
    public function abilitiesFor(User $user): array
    {
        $isPemohon = $this->user_id === $user->id;
        $isHse = $user->role === 'admin';
        $isOwner = $this->isLocationOwner($user);
        $status = $this->status;
        $pending = $this->pendingRevalidation();
        $revalidationCount = count($this->workflow_data['revalidations'] ?? []);

        return [
            'edit_request' => $isPemohon && $status === self::STATUS_DRAFT,
            'submit' => $isPemohon && $status === self::STATUS_DRAFT,
            'delete' => $isHse || ($isPemohon && $status === self::STATUS_DRAFT),
            'hse_review' => $isHse && $status === self::STATUS_SUBMITTED,
            'fill_forms' => $isPemohon && $status === self::STATUS_NEED_FORMS,
            'submit_forms' => $isPemohon && $status === self::STATUS_NEED_FORMS,
            'hse_verify' => $isHse && $status === self::STATUS_FORMS_SUBMITTED,
            'edit_hse_fields' => $isHse && $status === self::STATUS_FORMS_SUBMITTED,
            'owner_approve' => $isOwner && $status === self::STATUS_HSE_APPROVED,
            'request_revalidation' => $isPemohon && $status === self::STATUS_ACTIVE
                && $pending === null && $revalidationCount < self::MAX_REVALIDATIONS,
            'hse_revalidate' => $isHse && $status === self::STATUS_ACTIVE
                && $pending !== null && empty($pending['hse']),
            'owner_revalidate' => $isOwner && $status === self::STATUS_ACTIVE
                && $pending !== null && empty($pending['pemilik']),
            'report_finish' => $isPemohon && $status === self::STATUS_ACTIVE,
            'hse_close' => $isHse && $status === self::STATUS_FINISH_REPORTED,
            'owner_close' => $isOwner && $status === self::STATUS_HSE_CLOSED,
        ];
    }

    /** detail_data keys the pemohon may not write: they are filled by the workflow or by HSE. */
    public function protectedFields(): array
    {
        $fields = [];
        foreach (self::SIGNATURE_FIELDS[$this->jenis] ?? [] as $role => $roleFields) {
            // The pemohon may type their own name and jabatan; the system only fills blanks.
            if ($role !== 'pemohon') {
                $fields = array_merge($fields, $roleFields);
            }
        }

        if ($this->jenis === 'gwp') {
            $fields[] = 'checklist_hse';
            foreach (range(1, self::MAX_REVALIDATIONS) as $n) {
                foreach (['shift', 'pemohon', 'pemilik_lokasi', 'pemberi_izin', 'tanggal', 'pukul'] as $key) {
                    $fields[] = "validasi_{$key}_{$n}";
                }
            }
        }

        return $fields;
    }

    public function getJenisLabelAttribute(): string
    {
        return self::JENIS_MAP[$this->jenis] ?? $this->jenis;
    }

    public function getJenisIconAttribute(): string
    {
        return self::JENIS_ICONS[$this->jenis] ?? '📋';
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_MAP[$this->status] ?? $this->status;
    }

    public function getDetailDataAttribute()
    {
        return $this->detail?->detail_data ?? [];
    }
}
