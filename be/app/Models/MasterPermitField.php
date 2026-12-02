<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MasterPermitField extends Model
{
    protected $table = 'master_permit_fields';
    
    protected $fillable = [
        'permit_type', 'field_name', 'field_label', 'field_type',
        'source_master', 'options', 'is_required', 'is_locked', 'urutan', 'is_active'
    ];
    
    protected $casts = [
        // Choices of a dropdown or radio field that does not read a master list.
        'options' => 'array',
        'is_required' => 'boolean',
        'is_locked' => 'boolean',
        'is_active' => 'boolean',
        'urutan' => 'integer',
    ];
}
