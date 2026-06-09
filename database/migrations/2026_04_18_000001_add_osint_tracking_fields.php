<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ataques', function (Blueprint $table) {
            $table->string('external_event_id', 150)->nullable()->after('id_ataques');
            $table->string('event_hash', 64)->nullable()->after('external_event_id');
            $table->unsignedTinyInteger('risk_score')->nullable()->after('nivel_riesgo');
            $table->index(['id_fuente', 'event_hash'], 'ataques_fuente_hash_idx');
            $table->unique('event_hash', 'ataques_event_hash_unique');
        });

        Schema::table('predicciones', function (Blueprint $table) {
            $table->unsignedTinyInteger('risk_score')->nullable()->after('confianza');
            $table->string('source_pipeline', 50)->nullable()->after('tipo_prediccion');
        });
    }

    public function down(): void
    {
        Schema::table('predicciones', function (Blueprint $table) {
            $table->dropColumn(['risk_score', 'source_pipeline']);
        });

        Schema::table('ataques', function (Blueprint $table) {
            $table->dropUnique('ataques_event_hash_unique');
            $table->dropIndex('ataques_fuente_hash_idx');
            $table->dropColumn(['external_event_id', 'event_hash', 'risk_score']);
        });
    }
};
