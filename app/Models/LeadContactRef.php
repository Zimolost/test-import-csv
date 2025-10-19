<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LeadContactRef extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id', 'contact_name_raw', 'matched_contact_id', 'status',
    ];
}
