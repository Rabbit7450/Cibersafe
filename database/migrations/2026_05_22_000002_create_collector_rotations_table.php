<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::create('collector_rotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collector_id')->constrained('collectors')->onDelete('cascade');
            $table->foreignId('rotated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('collector_rotations');
    }
};
