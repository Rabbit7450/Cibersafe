<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Collector extends Model
{
    protected $fillable = ['name', 'token', 'active', 'allowed_ips', 'company_id'];
    protected $casts = ['active' => 'boolean', 'last_seen_at' => 'datetime'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
