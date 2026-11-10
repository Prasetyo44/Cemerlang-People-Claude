<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('department_kpis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('unit', 30);
            $table->string('direction', 10)->default('higher');
            $table->string('source', 30)->default('manual');
            $table->unsignedTinyInteger('weight')->default(1);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['department_id', 'is_active', 'sort']);
        });

        Schema::create('department_kpi_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_kpi_id')->constrained()->cascadeOnDelete();
            $table->date('period');
            $table->decimal('target', 18, 2)->nullable();
            $table->decimal('actual', 18, 2)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('target_set_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actual_filled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('actual_filled_at')->nullable();
            $table->timestamps();

            $table->unique(['department_kpi_id', 'period']);
            $table->index('period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('department_kpi_values');
        Schema::dropIfExists('department_kpis');
    }
};
