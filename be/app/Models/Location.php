<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    use HasFactory;

    protected $fillable = ['name'];

    /** Pemilik lokasi: InTes employees who approve permits for this location. */
    public function owners()
    {
        return $this->hasMany(LocationOwner::class);
    }
}
