<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IpAddress extends Model
{
    use HasFactory;

    protected $table = 'ips';
    protected $primaryKey = 'id_ip';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = [
        'latitud' => 'float',
        'longitud' => 'float',
        'es_maliciosa' => 'boolean',
        'metadata' => 'array',
    ];

    public function attacks()
    {
        return $this->hasMany(Attack::class, 'id_ip', 'id_ip');
    }
}
