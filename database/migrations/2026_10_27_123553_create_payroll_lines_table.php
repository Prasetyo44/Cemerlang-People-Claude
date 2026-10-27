<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satu slip gaji. Data karyawan dan rekening disalin (snapshot) agar slip lama tidak berubah bila data karyawan diubah.
     */
    public function up(): void
    {
        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('employee_nik', 30);
            $table->string('employee_name');
            $table->string('department_name')->nullable();
            $table->string('position_name')->nullable();
            $table->string('bank_account_number', 20)->nullable();
            $table->string('bank_account_name', 100)->nullable();
            $table->string('ptkp_status', 4);
            $table->string('tax_method', 10);

            $table->unsignedSmallInteger('days_worked')->default(0);
            $table->unsignedBigInteger('base_pay')->default(0);
            $table->unsignedBigInteger('fixed_allowance')->default(0);
            $table->decimal('overtime_hours', 8, 2)->default(0)->comment('Jam lembur dibayar setelah pengali');
            $table->unsignedBigInteger('overtime_pay')->default(0);
            $table->unsignedBigInteger('meal_allowance')->default(0);

            $table->unsignedBigInteger('extra_allowance')->default(0)->comment('Diisi Direksi');
            $table->string('extra_allowance_note')->nullable();
            $table->unsignedBigInteger('deduction')->default(0)->comment('Diisi Direksi');
            $table->string('deduction_note')->nullable();
            $table->unsignedBigInteger('cooperative_deduction')->default(0)->comment('Potongan koperasi, diisi Direksi');
            $table->unsignedBigInteger('pph21_override')->nullable()->comment('PPh 21 manual dari Direksi; kosong = dihitung sistem');

            $table->unsignedBigInteger('bpjs_health_employee')->default(0);
            $table->unsignedBigInteger('bpjs_jht_employee')->default(0);
            $table->unsignedBigInteger('bpjs_jp_employee')->default(0);
            $table->unsignedBigInteger('bpjs_health_company')->default(0);
            $table->unsignedBigInteger('bpjs_jht_company')->default(0);
            $table->unsignedBigInteger('bpjs_jp_company')->default(0);
            $table->unsignedBigInteger('bpjs_jkk_company')->default(0);
            $table->unsignedBigInteger('bpjs_jkm_company')->default(0);

            $table->unsignedBigInteger('taxable_gross')->default(0)->comment('Bruto untuk PPh 21, termasuk premi BPJS Kes/JKK/JKM perusahaan');
            $table->decimal('ter_rate', 5, 2)->nullable();
            $table->unsignedBigInteger('pph21')->default(0);
            $table->unsignedBigInteger('gross_pay')->default(0)->comment('Total pendapatan');
            $table->bigInteger('net_pay')->default(0)->comment('Gaji diterima (transfer)');
            $table->text('calculation_note')->nullable();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id']);
            $table->index('employee_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_lines');
    }
};
