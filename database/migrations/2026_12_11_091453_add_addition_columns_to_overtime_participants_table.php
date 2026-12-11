<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peserta yang ditambahkan ke SPL setelah SPL diajukan/disetujui (misalnya mendadak butuh orang menjelang jam pulang).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('overtime_participants', function (Blueprint $table) {
            $table->string('addition_status', 20)->nullable()->after('employee_id');
            $table->text('addition_reason')->nullable()->after('addition_status');
            $table->foreignId('added_by_user_id')->nullable()->after('addition_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('added_at')->nullable()->after('added_by_user_id');
            $table->foreignId('addition_decided_by_user_id')->nullable()->after('added_at')->constrained('users')->nullOnDelete();
            $table->timestamp('addition_decided_at')->nullable()->after('addition_decided_by_user_id');
            $table->text('addition_note')->nullable()->after('addition_decided_at');
        });
    }

    public function down(): void
    {
        Schema::table('overtime_participants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('added_by_user_id');
            $table->dropConstrainedForeignId('addition_decided_by_user_id');
            $table->dropColumn(['addition_status', 'addition_reason', 'added_at', 'addition_decided_at', 'addition_note']);
        });
    }
};
