<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La columna e índice `users.role` los define solo `2026_03_09_000001_add_role_to_users_table`
        // para evitar índice duplicado `users_role_index` al ejecutar migraciones en orden.

        Schema::create('datasets', function (Blueprint $table) {
            $table->id('id_dataset');
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->string('tipo')->default('csv');
            $table->text('ruta_archivo')->nullable();
            $table->integer('filas')->nullable();
            $table->integer('columnas')->nullable();
            $table->string('label_column', 100)->nullable();
            $table->json('feature_columns')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('feature_sets', function (Blueprint $table) {
            $table->id('id_feature_set');
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->json('columnas');
            $table->timestamps();
        });

        Schema::create('ips', function (Blueprint $table) {
            $table->id('id_ip');
            $table->string('direccion_ip');
            $table->string('pais')->nullable();
            $table->double('latitud')->nullable();
            $table->double('longitud')->nullable();
            $table->boolean('es_maliciosa')->default(false);
            $table->timestampTz('primera_detectada')->nullable();
            $table->json('metadata')->nullable();
        });

        Schema::create('fuentes_inteligencia', function (Blueprint $table) {
            $table->id('id_fuente');
            $table->string('nombre');
            $table->string('tipo')->nullable();
            $table->text('url')->nullable();
            $table->text('descripcion')->nullable();
            $table->string('confiabilidad', 45)->nullable();
            $table->timestampTz('actualizado_en')->nullable();
        });

        Schema::create('ataques', function (Blueprint $table) {
            $table->id('id_ataques');
            $table->string('tipo_ataque');
            $table->text('descripcion')->nullable();
            $table->timestampTz('fecha_detectada')->useCurrent();
            $table->string('nivel_riesgo', 45)->nullable();
            $table->string('clasificacion_predicha', 100)->nullable();
            $table->double('confianza')->nullable();
            $table->foreignId('id_ip')->nullable()->constrained('ips', 'id_ip')->nullOnDelete();
            $table->foreignId('id_fuente')->nullable()->constrained('fuentes_inteligencia', 'id_fuente')->nullOnDelete();
            $table->double('probabilidad_nn')->nullable();
            $table->json('datos_json')->nullable();
            $table->text('feedback')->nullable();
        });

        Schema::create('alertas', function (Blueprint $table) {
            $table->id('id_alertas');
            $table->foreignId('id_ataque')->nullable()->constrained('ataques', 'id_ataques')->cascadeOnDelete();
            $table->text('mensaje')->nullable();
            $table->string('prioridad', 45)->nullable();
            $table->string('estado', 45)->nullable();
            $table->timestampTz('fecha')->useCurrent();
            $table->json('contexto')->nullable();
        });

        Schema::create('predicciones', function (Blueprint $table) {
            $table->id('id_predicciones');
            $table->foreignId('id_ataque')->nullable()->constrained('ataques', 'id_ataques')->cascadeOnDelete();
            $table->double('probabilidad')->nullable();
            $table->string('etiqueta_predicha', 100)->nullable();
            $table->double('confianza')->nullable();
            $table->json('datos_entrada')->nullable();
            $table->string('tipo_prediccion', 100)->nullable();
            $table->timestampTz('fecha')->useCurrent();
        });

        Schema::create('modelos_nn', function (Blueprint $table) {
            $table->id('id_modelos');
            $table->string('nombre')->nullable();
            $table->string('tipo')->nullable();
            $table->text('descripcion')->nullable();
            $table->foreignId('id_dataset')->nullable()->constrained('datasets', 'id_dataset')->nullOnDelete();
            $table->foreignId('id_feature_set')->nullable()->constrained('feature_sets', 'id_feature_set')->nullOnDelete();
            $table->json('feature_columns')->nullable();
            $table->string('label_column', 100)->nullable();
            $table->json('hidden_sizes')->nullable();
            $table->double('dropout')->nullable();
            $table->double('learning_rate')->nullable();
            $table->integer('batch_size')->nullable();
            $table->double('val_fraction')->nullable();
            $table->integer('random_seed')->nullable();
            $table->string('device', 45)->nullable();
            $table->string('estado', 45)->default('trained');
            $table->double('precision')->nullable();
            $table->double('recall')->nullable();
            $table->double('f1')->nullable();
            $table->double('accuracy')->nullable();
            $table->json('metrics_json')->nullable();
            $table->text('weights_path')->nullable();
            $table->text('metrics_path')->nullable();
            $table->json('scaler_mean')->nullable();
            $table->json('scaler_scale')->nullable();
            $table->timestampTz('fecha_entrenamiento')->nullable();
            $table->foreignId('id_predicciones')->nullable()->constrained('predicciones', 'id_predicciones')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('training_experiments', function (Blueprint $table) {
            $table->id('id_experimentos');
            $table->string('nombre')->nullable();
            $table->text('descripcion')->nullable();
            $table->foreignId('id_modelo')->nullable()->constrained('modelos_nn', 'id_modelos')->nullOnDelete();
            $table->foreignId('id_dataset')->nullable()->constrained('datasets', 'id_dataset')->nullOnDelete();
            $table->foreignId('id_usuario')->nullable()->constrained('users', 'id')->nullOnDelete();
            $table->json('config_json')->nullable();
            $table->json('results_json')->nullable();
            $table->text('weights_path')->nullable();
            $table->text('metrics_path')->nullable();
            $table->string('estado', 45)->default('completed');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('model_metrics', function (Blueprint $table) {
            $table->id('id_metricas');
            $table->foreignId('id_modelo')->constrained('modelos_nn', 'id_modelos')->cascadeOnDelete();
            $table->integer('epoca')->nullable();
            $table->double('train_loss')->nullable();
            $table->double('val_loss')->nullable();
            $table->double('accuracy')->nullable();
            $table->double('precision_macro')->nullable();
            $table->double('recall_macro')->nullable();
            $table->double('f1_macro')->nullable();
            $table->timestampTz('registrado_at')->useCurrent();
        });

        Schema::create('logs', function (Blueprint $table) {
            $table->id('id_logs');
            $table->foreignId('id_usuario')->constrained('users', 'id')->cascadeOnDelete();
            $table->text('accion')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestampTz('fecha')->useCurrent();
            $table->json('contexto')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('logs');
        Schema::dropIfExists('model_metrics');
        Schema::dropIfExists('training_experiments');
        Schema::dropIfExists('modelos_nn');
        Schema::dropIfExists('predicciones');
        Schema::dropIfExists('alertas');
        Schema::dropIfExists('ataques');
        Schema::dropIfExists('fuentes_inteligencia');
        Schema::dropIfExists('ips');
        Schema::dropIfExists('feature_sets');
        Schema::dropIfExists('datasets');
    }
};
