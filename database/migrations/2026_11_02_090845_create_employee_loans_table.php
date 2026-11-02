<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kasbon/pinjaman karyawan yang dicicil lewat potongan slip gaji.
     */
    public function up(): void
    {
        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique()->comment('KSB/YYYYMM/0001');
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount')->comment('Total pinjaman (rupiah)');
            $table->unsignedSmallInteger('installments')->comment('Jumlah kali cicilan');
            $table->unsignedBigInteger('installment_amount')->comment('Potongan per slip gaji');
            $table->string('reason', 1000);
            $table->string('status', 20)->default('menunggu');
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->dateTime('settled_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
        });

        Schema::create('employee_loan_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_line_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->timestamps();

            $table->unique(['employee_loan_id', 'payroll_line_id']);
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('loan_deduction')->default(0)->after('adjustment_deduction')->comment('Cicilan kasbon');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->dropColumn('loan_deduction');
        });

        Schema::dropIfExists('employee_loan_installments');
        Schema::dropIfExists('employee_loans');
    }
};
