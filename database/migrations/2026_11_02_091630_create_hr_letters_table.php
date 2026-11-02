<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Surat HR yang diterbitkan dari aplikasi: SP 1-3, surat keterangan kerja, dan paklaring.
     */
    public function up(): void
    {
        Schema::create('hr_letters', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique()->comment('001/SP1/HRD/XI/2026');
            $table->string('type', 20);
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('employee_position', 120)->nullable()->comment('Jabatan saat surat terbit');
            $table->string('employee_department', 120)->nullable();
            $table->date('issued_on');
            $table->date('valid_until')->nullable()->comment('Masa berlaku SP (6 bulan)');
            $table->string('subject', 1000)->comment('Pelanggaran (SP) atau keperluan surat');
            $table->text('details')->nullable();
            $table->string('reference', 255)->nullable()->comment('Pasal peraturan perusahaan yang dilanggar');
            $table->foreignId('signer_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_letters');
    }
};
