<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('approval_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('request_kind', 30);
            $table->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete()->comment('Kosong = semua departemen');
            $table->unsignedTinyInteger('min_position_level')->nullable();
            $table->unsignedTinyInteger('max_position_level')->nullable();
            $table->unsignedSmallInteger('priority')->default(0)->comment('Angka lebih besar dicek lebih dulu');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['request_kind', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approval_rules');
    }
};
