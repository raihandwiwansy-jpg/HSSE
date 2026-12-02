<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A file a contractor attached to an account request. */
class AccountRequestFile extends Model
{
    /** Front page and signature page of the contract/SPK/WO. Required. */
    const JENIS_KONTRAK = 'kontrak';
    /** Anything else the contractor adds. Optional. */
    const JENIS_LAINNYA = 'lainnya';

    protected $fillable = ['account_request_id', 'jenis', 'nama_asli', 'path', 'mime', 'ukuran'];

    /** Where the file sits on the disk is nobody's business outside the server. */
    protected $hidden = ['path'];

    public function request()
    {
        return $this->belongsTo(AccountRequest::class, 'account_request_id');
    }
}
