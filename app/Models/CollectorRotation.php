<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CollectorRotation extends Model
{
    protected $fillable = ['collector_id', 'rotated_by', 'note'];

    public function collector()
    {
        return $this->belongsTo(Collector::class);
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'rotated_by');
    }
}
