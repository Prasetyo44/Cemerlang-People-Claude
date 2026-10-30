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
        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_payroll_line_id')->nullable()->constrained('payroll_lines')->nullOnDelete()->comment('Slip final yang dikoreksi');
            $table->string('kind', 20)->comment('kurang_bayar = gaji susulan, lebih_bayar = dipotong');
            $table->unsignedBigInteger('amount');
            $table->string('reason', 1000);
            $table->foreignId('payroll_line_id')->nullable()->constrained()->nullOnDelete()->comment('Slip berikutnya yang memuat penyesuaian ini');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'payroll_line_id']);
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('adjustment_addition')->default(0)->after('meal_allowance')->comment('Gaji susulan dari periode lalu');
            $table->unsignedBigInteger('adjustment_deduction')->default(0)->after('cooperative_deduction')->comment('Kelebihan bayar periode lalu');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->dropColumn(['adjustment_addition', 'adjustment_deduction']);
        });

        Schema::dropIfExists('payroll_adjustments');
    }
};
