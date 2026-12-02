<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A contractor's request for an account. Admin HSE accepts it (an account is
 * made from it) or declines it with a reason.
 */
class AccountRequest extends Model
{
    use HasFactory;

    const STATUS_PENDING = 'pending';
    const STATUS_APPROVED = 'approved';
    const STATUS_REJECTED = 'rejected';

    const STATUS_LABELS = [
        self::STATUS_PENDING => 'Menunggu persetujuan',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REJECTED => 'Ditolak',
    ];

    /** Disk for the contract pages: never served straight from the web server. */
    const DISK = 'private';

    protected $fillable = [
        'request_number', 'status', 'nama', 'email', 'username', 'password', 'perusahaan', 'nik',
        'tempat_lahir', 'tanggal_lahir', 'jabatan', 'no_hp', 'no_reg_induction',
        'alasan_tolak', 'reviewed_by', 'reviewed_at', 'user_id',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'tanggal_lahir' => 'date:Y-m-d',
        'reviewed_at' => 'datetime',
    ];

    public function files()
    {
        return $this->hasMany(AccountRequestFile::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * How the induction number the contractor typed compares with the register:
     * valid, expired, nik_mismatch (the number belongs to someone else) or
     * not_found. Worked out when asked, so a record admin HSE enters later counts.
     */
    public function inductionCheck(?SafetyInduction $record = null): array
    {
        $record = $record ?: SafetyInduction::findByNoReg($this->no_reg_induction);

        if (!$record) {
            return ['state' => 'not_found', 'record' => null];
        }
        if (SafetyInduction::normalizeNik($record->nik) !== SafetyInduction::normalizeNik($this->nik)) {
            return ['state' => 'nik_mismatch', 'record' => $record];
        }

        return [
            'state' => $record->status === SafetyInduction::STATUS_KEDALUWARSA ? 'expired' : 'valid',
            'record' => $record,
        ];
    }
}
