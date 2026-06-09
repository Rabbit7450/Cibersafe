<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Alert extends Model
{
    use HasFactory;

    protected $table = 'alertas';
    protected $primaryKey = 'id_alertas';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = [
        'fecha' => 'datetime',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    public function attack()
    {
        return $this->belongsTo(Attack::class, 'id_ataque', 'id_ataques');
    }

    public static function recent(int $limit = 5)
    {
        return self::orderByDesc('fecha')->limit($limit)->get();
    }
}
