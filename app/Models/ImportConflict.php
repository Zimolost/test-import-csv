<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ImportConflict extends Model
{
    use HasFactory;

    protected $fillable = [
        'entity_type', 'staging_id', 'related_data', 'reason', 'resolved',
    ];

    protected $casts = [
        'related_data' => 'array',
        'resolved' => 'boolean',
    ];
}
