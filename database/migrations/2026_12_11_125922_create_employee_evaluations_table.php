<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Evaluasi akhir masa percobaan dan akhir kontrak: atasan mengisi nilai dan rekomendasi, Direksi memutuskan.
     */
    public function up(): void
    {
        Schema::create('employee_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->date('due_date');
            $table->foreignId('evaluator_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('status', 30)->default('menunggu_atasan');
            $table->json('criteria');
            $table->json('scores')->nullable();
            $table->decimal('average', 3, 2)->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->string('recommendation', 30)->nullable();
            $table->unsignedTinyInteger('recommended_months')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->string('decision', 30)->nullable();
            $table->unsignedTinyInteger('decision_months')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'kind', 'due_date']);
            $table->index(['status', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_evaluations');
    }
};
