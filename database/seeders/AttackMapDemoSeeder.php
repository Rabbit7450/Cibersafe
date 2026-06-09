<?php

namespace Database\Seeders;

use App\Models\Attack;
use App\Models\IpAddress;
use Illuminate\Database\Seeder;

class AttackMapDemoSeeder extends Seeder
{
    /**
     * Puntos de demostración para el mapa SOC (Bolivia y vecindad).
     * En producción las coordenadas las aporta geolocalización / pipeline NN.
     */
    public function run(): void
    {
        if (! filter_var(env('SEED_MAP_DEMO', false), FILTER_VALIDATE_BOOL)) {
            $this->command?->info('AttackMapDemoSeeder omitido (SEED_MAP_DEMO=false).');

            return;
        }

        $demos = [
            ['ip' => '198.51.100.10', 'lat' => -16.4897, 'lng' => -68.1193, 'pais' => 'BO', 'tipo' => 'Phishing', 'riesgo' => 'alto', 'nn' => 0.91],
            ['ip' => '198.51.100.11', 'lat' => -17.3895, 'lng' => -66.1568, 'pais' => 'BO', 'tipo' => 'Brute force', 'riesgo' => 'medio', 'nn' => 0.72],
            ['ip' => '198.51.100.12', 'lat' => -19.0421, 'lng' => -65.2559, 'pais' => 'BO', 'tipo' => 'Malware', 'riesgo' => 'alto', 'nn' => 0.88],
            ['ip' => '198.51.100.13', 'lat' => -12.0464, 'lng' => -77.0428, 'pais' => 'PE', 'tipo' => 'DDoS', 'riesgo' => 'medio', 'nn' => 0.65],
        ];

        foreach ($demos as $row) {
            $ip = IpAddress::query()->create([
                'direccion_ip' => $row['ip'],
                'pais' => $row['pais'],
                'latitud' => $row['lat'],
                'longitud' => $row['lng'],
                'es_maliciosa' => true,
                'primera_detectada' => now(),
            ]);

            Attack::query()->create([
                'tipo_ataque' => $row['tipo'],
                'descripcion' => 'Evento de demostración para mapa SOC (reemplazar con ingesta NN).',
                'fecha_detectada' => now(),
                'nivel_riesgo' => $row['riesgo'],
                'id_ip' => $ip->id_ip,
                'probabilidad_nn' => $row['nn'],
            ]);
        }
    }
}
