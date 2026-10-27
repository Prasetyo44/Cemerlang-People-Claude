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
        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('attendance_machine_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20);
            $table->string('machine_pin', 30)->nullable();
            $table->timestamp('scanned_at');
            $table->string('punch_code', 10)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->string('device_id')->nullable();
            $table->timestamps();

            $table->unique(['attendance_machine_id', 'machine_pin', 'scanned_at'], 'attendance_logs_machine_unique');
            $table->index(['employee_id', 'scanned_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_logs');
    }
};
