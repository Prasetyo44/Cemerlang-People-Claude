<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Biodata yang diisi sendiri oleh karyawan lalu diverifikasi HRD.
     */
    public function up(): void
    {
        Schema::create('employee_biodata', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 30)->default('belum_diisi');
            $table->string('ktp_number', 16)->nullable()->comment('NIK sesuai KTP');
            $table->string('birth_place', 100)->nullable();
            $table->string('religion', 20)->nullable();
            $table->string('marital_status', 20)->nullable();
            $table->unsignedTinyInteger('children_count')->default(0);
            $table->string('blood_type', 3)->nullable();
            $table->string('last_education', 20)->nullable();
            $table->text('ktp_address')->nullable();
            $table->text('domicile_address')->nullable();
            $table->string('emergency_name', 120)->nullable();
            $table->string('emergency_relation', 50)->nullable();
            $table->string('emergency_phone', 30)->nullable();
            $table->string('bank_account_number', 20)->nullable()->comment('Rekening BCA');
            $table->string('bank_account_name', 100)->nullable();
            $table->string('npwp', 30)->nullable();
            $table->string('bpjs_health_number', 30)->nullable();
            $table->string('bpjs_employment_number', 30)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_biodata');
    }
};
