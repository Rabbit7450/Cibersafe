<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = config('companies.services', [
            'Threat Intelligence',
            'Managed Detection',
            'Incident Response',
            'SOC as a Service',
            'Endpoint Protection',
        ]);

        foreach ($defaults as $name) {
            Service::firstOrCreate(['name' => $name], [
                'slug' => str()->slug($name),
                'description' => null,
                'active' => true,
            ]);
        }
    }
}
