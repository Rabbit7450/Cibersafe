<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->unsignedSmallInteger('sla_hours')->default(24)->after('status');
            $table->timestamp('due_at')->nullable()->after('resolved_at');
            $table->timestamp('first_response_at')->nullable()->after('due_at');
            $table->timestamp('closed_at')->nullable()->after('first_response_at');

            $table->index('due_at');
            $table->index('closed_at');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['due_at']);
            $table->dropIndex(['closed_at']);
            $table->dropColumn(['sla_hours', 'due_at', 'first_response_at', 'closed_at']);
        });
    }
};
