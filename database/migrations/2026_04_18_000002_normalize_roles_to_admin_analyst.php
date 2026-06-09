<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Mapea roles históricos al esquema simplificado de 2 roles.
        DB::table('users')
            ->whereIn('role', ['super_admin', 'admin'])
            ->update(['role' => 'admin']);

        DB::table('users')
            ->whereNotIn('role', ['admin', 'analyst'])
            ->update(['role' => 'analyst']);

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'analyst'");
        } elseif ($driver === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role VARCHAR(255) DEFAULT 'analyst'");
        } elseif ($driver === 'sqlite') {
            // SQLite doesn't support altering column defaults without full table replacement
            // The default is already set at table creation, no action needed
        }
    }

    public function down(): void
    {
        // No se revierte automáticamente porque la información del rol original se pierde.
    }
};
