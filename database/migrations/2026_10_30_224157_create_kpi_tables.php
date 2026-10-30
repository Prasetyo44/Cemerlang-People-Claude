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
        Schema::create('kpi_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete()->comment('Kosong = semua departemen');
            $table->string('period_type', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('kpi_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_template_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->decimal('weight', 5, 2);
            $table->decimal('target', 15, 2);
            $table->string('unit', 50);
            $table->string('direction', 10);
            $table->string('evidence_source', 500);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('performance_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('kpi_template_id')->constrained()->restrictOnDelete();
            $table->string('period_type', 20);
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_number');
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->index();
            $table->decimal('score', 6, 2)->nullable();
            $table->char('grade', 1)->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'kpi_template_id', 'period_year', 'period_number'], 'performance_reviews_unique_period');
        });

        Schema::create('performance_review_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_review_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->decimal('weight', 5, 2);
            $table->decimal('target', 15, 2);
            $table->string('unit', 50);
            $table->string('direction', 10);
            $table->string('evidence_source', 500);
            $table->decimal('actual', 15, 2)->nullable();
            $table->decimal('score', 6, 2)->nullable();
            $table->string('evidence_note', 500)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('performance_review_lines');
        Schema::dropIfExists('performance_reviews');
        Schema::dropIfExists('kpi_metrics');
        Schema::dropIfExists('kpi_templates');
    }
};
