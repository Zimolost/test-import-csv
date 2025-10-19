<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EntityMapping extends Model
{
    use HasFactory;

    protected $fillable = [
        'entity_type', 'staging_id', 'survivor_staging_id', 'crm_id', 'action', 'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];
}
