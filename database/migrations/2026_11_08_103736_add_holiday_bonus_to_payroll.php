<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * THR keagamaan: periode penggajian menyimpan hari raya yang dibayarkan THR-nya, slip menyimpan nominal THR.
     */
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->string('holiday_name', 60)->nullable()->after('notes');
            $table->date('holiday_date')->nullable()->after('holiday_name');
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('holiday_bonus')->default(0)->after('meal_allowance');
            $table->unsignedBigInteger('holiday_bonus_override')->nullable()->after('holiday_bonus');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->dropColumn(['holiday_bonus', 'holiday_bonus_override']);
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn(['holiday_name', 'holiday_date']);
        });
    }
};
