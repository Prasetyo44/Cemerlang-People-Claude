<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap approval dipakai bersama oleh pengajuan absen, lembur (SPL), dan reimbursement.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('approval_steps', function (Blueprint $table) {
            $table->string('approvable_type')->nullable()->after('id');
            $table->unsignedBigInteger('approvable_id')->nullable()->after('approvable_type');
            $table->foreignId('requester_employee_id')->nullable()->after('approvable_id')->constrained('employees')->nullOnDelete()
                ->comment('Pemohon; tidak boleh menyetujui pengajuannya sendiri');
        });

        DB::table('approval_steps')->update([
            'approvable_type' => 'employee_request',
            'approvable_id' => DB::raw('employee_request_id'),
            'requester_employee_id' => DB::raw('(select employee_id from employee_requests where employee_requests.id = approval_steps.employee_request_id)'),
        ]);

        Schema::table('approval_steps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_request_id');
            $table->index(['approvable_type', 'approvable_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('approval_steps', function (Blueprint $table) {
            $table->foreignId('employee_request_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        DB::table('approval_steps')->where('approvable_type', 'employee_request')->update(['employee_request_id' => DB::raw('approvable_id')]);
        DB::table('approval_steps')->where('approvable_type', '!=', 'employee_request')->delete();

        Schema::table('approval_steps', function (Blueprint $table) {
            $table->dropIndex(['approvable_type', 'approvable_id']);
            $table->dropConstrainedForeignId('requester_employee_id');
            $table->dropColumn(['approvable_type', 'approvable_id']);
        });
    }
};
