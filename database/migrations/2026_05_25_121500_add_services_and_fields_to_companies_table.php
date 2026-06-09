<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->json('services')->nullable()->after('service');
            $table->string('phone')->nullable()->after('contact_email');
            $table->string('address')->nullable()->after('phone');
            $table->date('contract_start')->nullable()->after('address');
            $table->date('contract_end')->nullable()->after('contract_start');
            $table->string('tier')->nullable()->after('active');
            $table->text('notes')->nullable()->after('tier');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['services','phone','address','contract_start','contract_end','tier','notes']);
        });
    }
};
