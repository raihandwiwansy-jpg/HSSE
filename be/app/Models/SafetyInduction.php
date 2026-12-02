<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One safety induction a person attended. A person inducted again gets a new
 * row, so all rows of one NIK are that person's induction history.
 */
class SafetyInduction extends Model
{
    use HasFactory;

    /** Dates in the register are plant dates. */
    const ZONE = 'Asia/Jakarta';

    /** From this many days before the end, an induction counts as ending soon. */
    const SOON_DAYS = 30;

    const STATUS_BERLAKU = 'berlaku';
    const STATUS_SEGERA_HABIS = 'segera_habis';
    const STATUS_KEDALUWARSA = 'kedaluwarsa';

    protected $fillable = [
        'no_reg', 'nama', 'nik', 'kontraktor', 'tanggal_induction', 'berlaku_sampai', 'keterangan', 'created_by',
    ];

    protected $casts = [
        'tanggal_induction' => 'date:Y-m-d',
        'berlaku_sampai' => 'date:Y-m-d',
    ];

    protected $appends = ['status'];

    public static function today(): Carbon
    {
        return Carbon::now(self::ZONE)->startOfDay();
    }

    /** Valid through the last day of "berlaku sampai". */
    public function getStatusAttribute(): string
    {
        if (!$this->berlaku_sampai) {
            return self::STATUS_BERLAKU;
        }

        $end = $this->berlaku_sampai->toDateString();
        $today = self::today();

        if ($end < $today->toDateString()) {
            return self::STATUS_KEDALUWARSA;
        }

        return $end <= $today->copy()->addDays(self::SOON_DAYS)->toDateString()
            ? self::STATUS_SEGERA_HABIS
            : self::STATUS_BERLAKU;
    }

    /** A NIK as stored: spreadsheets add quotes, spaces and dots around it. */
    public static function normalizeNik($nik): string
    {
        // Excel hands a 16-digit number over as a float.
        if (is_float($nik) || is_int($nik)) {
            $nik = sprintf('%.0f', $nik);
        }

        return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $nik));
    }

    /** A registration number as stored: no stray spaces, slashes kept. */
    public static function normalizeNoReg($noReg): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim((string) $noReg, " \t\n\r\0\x0B'`\"")));
    }

    public static function findByNoReg($noReg): ?self
    {
        $noReg = self::normalizeNoReg($noReg);

        return $noReg === '' ? null : self::whereRaw('UPPER(no_reg) = ?', [$noReg])->first();
    }

    /**
     * Which induction of the person each row is (1 = first), and how many the
     * person has, for the given rows: [id => ['urutan' => n, 'jumlah' => m]].
     */
    public static function sequenceFor(iterable $rows): array
    {
        $niks = collect($rows)->pluck('nik')->filter()->unique()->values();
        if ($niks->isEmpty()) {
            return [];
        }

        $sequence = [];
        self::whereIn('nik', $niks)->orderBy('tanggal_induction')->orderBy('id')->get(['id', 'nik'])
            ->groupBy('nik')
            ->each(function ($history) use (&$sequence) {
                foreach ($history->values() as $index => $row) {
                    $sequence[$row->id] = ['urutan' => $index + 1, 'jumlah' => $history->count()];
                }
            });

        return $sequence;
    }
}
