<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'service',
        'services',
        'contact_email',
        'phone',
        'address',
        'contract_start',
        'contract_end',
        'tier',
        'notes',
        'created_by',
        'active',
    ];

    protected $casts = [
        'services' => 'array',
        'contract_start' => 'date',
        'contract_end' => 'date',
        'active' => 'boolean',
    ];

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function apiKeys()
    {
        return $this->hasMany(CompanyApiKey::class);
    }
}
