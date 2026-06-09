<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Prediction extends Model
{
    use HasFactory;

    protected $table = 'predicciones';
    protected $primaryKey = 'id_predicciones';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = [
        'probabilidad' => 'float',
        'fecha' => 'datetime',
        'risk_score' => 'integer',
        'datos_entrada' => 'array',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    public function attack()
    {
        return $this->belongsTo(Attack::class, 'id_ataque', 'id_ataques');
    }

    public function model()
    {
        return $this->hasOne(NeuralModel::class, 'id_predicciones', 'id_predicciones');
    }

    public static function recent(int $limit = 5)
    {
        return self::orderByDesc('fecha')->limit($limit)->get();
    }
}
