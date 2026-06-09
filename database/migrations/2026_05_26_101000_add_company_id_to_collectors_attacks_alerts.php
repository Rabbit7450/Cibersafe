<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collectors', function (Blueprint $table) {
            if (! Schema::hasColumn('collectors', 'company_id')) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained('companies')->nullOnDelete();
            }
        });

        Schema::table('ataques', function (Blueprint $table) {
            if (! Schema::hasColumn('ataques', 'company_id')) {
                $table->unsignedBigInteger('company_id')->nullable()->after('id_fuente');
                $table->foreign('company_id')->references('id')->on('companies')->nullOnDelete();
            }
        });

        Schema::table('alertas', function (Blueprint $table) {
            if (! Schema::hasColumn('alertas', 'company_id')) {
                $table->unsignedBigInteger('company_id')->nullable()->after('id_ataque');
                $table->foreign('company_id')->references('id')->on('companies')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('collectors', function (Blueprint $table) {
            if (Schema::hasColumn('collectors', 'company_id')) {
                $table->dropForeign(['company_id']);
                $table->dropColumn('company_id');
            }
        });

        Schema::table('ataques', function (Blueprint $table) {
            if (Schema::hasColumn('ataques', 'company_id')) {
                $table->dropForeign(['company_id']);
                $table->dropColumn('company_id');
            }
        });

        Schema::table('alertas', function (Blueprint $table) {
            if (Schema::hasColumn('alertas', 'company_id')) {
                $table->dropForeign(['company_id']);
                $table->dropColumn('company_id');
            }
        });
    }
};
