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
        Schema::create('overtime_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('overtime_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->dateTime('regular_start_at')->comment('Jam masuk shift normal pada tanggal kerja');
            $table->dateTime('regular_end_at')->comment('Jam pulang shift normal pada tanggal kerja');
            $table->unsignedInteger('actual_minutes')->default(0)->comment('Menit lembur sah dari absensi aktual');
            $table->unsignedSmallInteger('paid_hours')->default(0)->comment('Jam dibayar setelah pembulatan');
            $table->decimal('multiplier', 3, 1)->default(1);
            $table->unsignedInteger('meal_allowance')->default(0);
            $table->string('calculation_note')->nullable()->comment('Alasan bila menit lembur 0');
            $table->string('result', 20)->nullable()->comment('selesai, belum_selesai, tidak_terlaksana');
            $table->text('result_note')->nullable();
            $table->text('follow_up')->nullable();
            $table->foreignId('result_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('result_at')->nullable();
            $table->timestamps();

            $table->unique(['overtime_request_id', 'employee_id']);
            $table->index(['employee_id', 'regular_start_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('overtime_participants');
    }
};
