<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LocationOwner extends Model
{
    protected $fillable = ['location_id', 'employee_id', 'nama', 'jabatan', 'unit', 'email'];

    public function location()
    {
        return $this->belongsTo(Location::class);
    }
}
