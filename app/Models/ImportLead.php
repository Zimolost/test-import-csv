<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ImportLead extends Model
{
    use HasFactory;

    protected $fillable = [
        'external_id', 'name', 'budget', 'company_name', 'contact_names',
        'pipeline_name', 'status_name', 'crm_id', 'status', 'raw',
    ];

    protected $casts = [
        'raw' => 'array',
    ];
}
