<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keputusan HRD apakah hari cuti/izin karyawan Harian Lepas tetap dibayar (misalnya duka atau menikah).
     */
    public function up(): void
    {
        Schema::table('employee_requests', function (Blueprint $table) {
            $table->boolean('daily_worker_paid')->nullable()->after('decided_at')->comment('Harian Lepas: hari ini tetap dibayar? null = belum diputuskan HRD');
            $table->string('daily_worker_pay_note', 255)->nullable()->after('daily_worker_paid');
            $table->foreignId('daily_worker_pay_decided_by_user_id')->nullable()->after('daily_worker_pay_note')->constrained('users')->nullOnDelete();
            $table->timestamp('daily_worker_pay_decided_at')->nullable()->after('daily_worker_pay_decided_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('employee_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('daily_worker_pay_decided_by_user_id');
            $table->dropColumn(['daily_worker_paid', 'daily_worker_pay_note', 'daily_worker_pay_decided_at']);
        });
    }
};
