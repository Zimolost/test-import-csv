<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ImportContact extends Model
{
    use HasFactory;

    protected $fillable = [
        'external_id', 'name', 'phone', 'email', 'company_name',
        'normalized_phone', 'normalized_email',
        'crm_id', 'status', 'merged_into', 'raw',
    ];

    protected $casts = [
        'raw' => 'array',
    ];
}
