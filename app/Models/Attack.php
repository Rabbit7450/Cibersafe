<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Attack extends Model
{
    use HasFactory;

    protected $table = 'ataques';
    protected $primaryKey = 'id_ataques';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = [
        'fecha_detectada' => 'datetime',
        'probabilidad_nn' => 'float',
        'risk_score' => 'integer',
        'datos_json' => 'array',
    ];

    public function ip()
    {
        return $this->belongsTo(IpAddress::class, 'id_ip', 'id_ip');
    }

    public function source()
    {
        return $this->belongsTo(IntelligenceSource::class, 'id_fuente', 'id_fuente');
    }

    public function alerts()
    {
        return $this->hasMany(Alert::class, 'id_ataque', 'id_ataques');
    }

    public function prediction()
    {
        return $this->hasOne(Prediction::class, 'id_ataque', 'id_ataques');
    }

    public static function recent(int $limit = 5)
    {
        return self::orderByDesc('fecha_detectada')->limit($limit)->get();
    }

    /**
     * Excluye puntos de demostración del seeder (TEST-NET 198.51.100.0/24).
     */
    public function scopeExcludingDemo(Builder $query): Builder
    {
        return $query
            ->where(function (Builder $inner) {
                $inner->whereNull('descripcion')
                    ->orWhere('descripcion', 'not like', '%demostración%');
            })
            ->whereDoesntHave('ip', function (Builder $ipQuery) {
                $ipQuery->where('direccion_ip', 'like', '198.51.100.%');
            });
    }

    /**
     * Ataques con coordenadas utilizables en el mapa SOC.
     */
    public function scopeGeolocated(Builder $query): Builder
    {
        return $query->whereHas('ip', function (Builder $ipQuery) {
            $ipQuery->whereNotNull('latitud')->whereNotNull('longitud');
        });
    }

    /**
     * Cuando bolivia_only está activo, limita visualización a amenazas relacionadas con Bolivia.
     */
    public function scopeBoliviaFocused(Builder $query): Builder
    {
        if (! (bool) config('services.threatintel.bolivia_only', true)) {
            return $query;
        }

        return $query->where(function (Builder $inner) {
            $inner->whereHas('ip', function (Builder $ipQuery) {
                $ipQuery->where(function (Builder $geo) {
                    $geo->where('pais', 'like', '%Bolivia%')
                        ->orWhere('pais', 'BO')
                        ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.country_code')) = 'BO'");
                });
            })->orWhere(function (Builder $meta) {
                $meta->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(datos_json, '$.geo.country_code')) = 'BO'")
                    ->orWhere('descripcion', 'like', '%bolivia%')
                    ->orWhere('descripcion', 'like', '%.bo%')
                    ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(datos_json, '$.url')) LIKE '%.bo%'");
            });
        });
    }
}
