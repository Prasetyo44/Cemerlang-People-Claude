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
        Schema::create('overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique()->comment('Nomor SPL, misal SPL/202611/0001');
            $table->foreignId('requester_employee_id')->constrained('employees')->restrictOnDelete()->comment('Kepala/atasan yang mengajukan');
            $table->foreignId('department_id')->constrained()->restrictOnDelete()->comment('Departemen tempat lembur');
            $table->date('work_date')->comment('Tanggal kerja (shift malam ikut tanggal mulai shift)');
            $table->string('timing', 20)->comment('sebelum_shift, setelah_shift, hari_libur');
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->text('work_description');
            $table->string('location');
            $table->string('status', 20);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['work_date', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('overtime_requests');
    }
};
