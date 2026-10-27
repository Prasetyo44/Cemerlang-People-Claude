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
        Schema::create('employee_payroll_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_included')->default(true)->comment('Ikut dibuatkan slip saat generate payroll');
            $table->unsignedBigInteger('base_salary')->default(0)->comment('Gaji pokok sebulan (karyawan bulanan)');
            $table->unsignedBigInteger('daily_wage')->default(0)->comment('Upah per hari hadir (Harian Lepas)');
            $table->unsignedBigInteger('fixed_allowance')->default(0)->comment('Tunjangan tetap per periode');
            $table->unsignedBigInteger('overtime_hourly_rate')->default(0)->comment('Tarif lembur per jam sebelum pengali');
            $table->string('ptkp_status', 4)->default('TK/0');
            $table->string('tax_method', 10)->default('ter');
            $table->string('npwp', 30)->nullable();
            $table->boolean('bpjs_health')->default(false)->comment('BPJS Kesehatan');
            $table->boolean('bpjs_employment')->default(false)->comment('BPJS Ketenagakerjaan: JHT, JKK, JKM');
            $table->boolean('bpjs_pension')->default(false)->comment('BPJS Jaminan Pensiun');
            $table->string('bank_account_number', 20)->nullable()->comment('Rekening BCA');
            $table->string('bank_account_name', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employee_payroll_profiles');
    }
};
