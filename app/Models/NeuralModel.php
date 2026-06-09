<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NeuralModel extends Model
{
    use HasFactory;

    protected $table = 'modelos_nn';
    protected $primaryKey = 'id_modelos';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = [
        'precision' => 'float',
        'fecha_entrenamiento' => 'datetime',
    ];

    public function prediction()
    {
        return $this->belongsTo(Prediction::class, 'id_predicciones', 'id_predicciones');
    }
}
