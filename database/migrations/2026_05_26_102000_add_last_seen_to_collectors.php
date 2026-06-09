<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collectors', function (Blueprint $table) {
            if (! Schema::hasColumn('collectors', 'last_seen_at')) {
                $table->timestamp('last_seen_at')->nullable()->after('allowed_ips');
            }
            if (! Schema::hasColumn('collectors', 'last_ip')) {
                $table->string('last_ip')->nullable()->after('last_seen_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('collectors', function (Blueprint $table) {
            if (Schema::hasColumn('collectors', 'last_ip')) {
                $table->dropColumn('last_ip');
            }
            if (Schema::hasColumn('collectors', 'last_seen_at')) {
                $table->dropColumn('last_seen_at');
            }
        });
    }
};
