<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pelatihan karyawan (internal/eksternal) dan pesertanya, termasuk hasil dan sertifikat.
     */
    public function up(): void
    {
        Schema::create('trainings', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('type', 20);
            $table->string('provider', 150)->nullable();
            $table->string('location', 150)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('start_time', 5)->nullable();
            $table->decimal('hours', 6, 1)->default(0);
            $table->unsignedSmallInteger('certificate_valid_months')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('rencana');
            $table->text('cancel_reason')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'starts_on']);
        });

        Schema::create('training_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('attendance', 20)->default('terdaftar');
            $table->boolean('passed')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('employee_document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['training_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_participants');
        Schema::dropIfExists('trainings');
    }
};
