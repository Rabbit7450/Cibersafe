<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_api_keys', function (Blueprint $table) {
            $table->text('allowed_ips')->nullable()->after('scopes');
        });
    }

    public function down(): void
    {
        Schema::table('company_api_keys', function (Blueprint $table) {
            $table->dropColumn('allowed_ips');
        });
    }
};
