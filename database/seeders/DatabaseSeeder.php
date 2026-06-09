<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Attack;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $seedAdminPassword = env('SEED_ADMIN_PASSWORD');

        if (! $seedAdminPassword) {
            throw new \Exception(
                'SEED_ADMIN_PASSWORD environment variable is required. Set it before running migrations/seeder.'
            );
        }

        User::factory()->count(5)->create([
            'role' => UserRole::Analyst,
        ]);

        User::updateOrCreate([
            'email' => 'admin@agetic.gob.bo',
        ], [
            'name' => 'Agetic Admin',
            'password' => $seedAdminPassword,
            'role' => UserRole::Admin,
        ]);

        User::updateOrCreate([
            'email' => 'admin2@agetic.gob.bo',
        ], [
            'name' => 'Agetic Admin 2',
            'password' => 'AdminCiber2026!',
            'role' => UserRole::Admin,
        ]);

        User::create([
            'name' => 'Mi Admin',
            'email' => 'miadmin@test.com',
            'password' => bcrypt('MiPassword123!'),
            'role' => UserRole::Admin,
            'email_verified_at' => now(),
        ]);

        if (! Attack::query()->exists()) {
            $this->call(AttackMapDemoSeeder::class);
        }
    }
}
