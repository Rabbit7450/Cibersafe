<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IntelligenceSource extends Model
{
    use HasFactory;

    protected $table = 'fuentes_inteligencia';
    protected $primaryKey = 'id_fuente';
    public $timestamps = false;
    protected $guarded = [];

    public function attacks()
    {
        return $this->hasMany(Attack::class, 'id_fuente', 'id_fuente');
    }
}
