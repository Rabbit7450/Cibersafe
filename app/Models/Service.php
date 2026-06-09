<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'created_by',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    public static function activeList(): array
    {
        return static::where('active', true)->orderBy('name')->pluck('name')->toArray();
    }
}
