<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penilaian 360 derajat: satu putaran (periode) berisi karyawan yang dinilai, dan setiap karyawan punya beberapa penilai
     * dari kelompok atasan, rekan satu tim, bawahan, dan departemen terkait.
     */
    public function up(): void
    {
        Schema::create('review360_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->date('deadline');
            $table->string('status', 12)->default('draf')->index();
            // Salinan aturan saat putaran dibuat, supaya perubahan aturan tidak mengubah putaran yang sedang berjalan.
            $table->json('weights');
            $table->unsignedTinyInteger('min_raters');
            $table->json('questions');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('review360_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review360_cycle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('score', 4, 2)->nullable();
            $table->timestamps();
            $table->unique(['review360_cycle_id', 'employee_id']);
        });

        Schema::create('review360_raters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review360_participant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rater_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('relation', 10);
            $table->json('answers')->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['review360_participant_id', 'rater_employee_id'], 'review360_raters_unique');
            $table->index(['rater_employee_id', 'submitted_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('review360_raters');
        Schema::dropIfExists('review360_participants');
        Schema::dropIfExists('review360_cycles');
    }
};
