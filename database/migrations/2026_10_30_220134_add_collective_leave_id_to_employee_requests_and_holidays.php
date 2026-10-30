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
        Schema::table('employee_requests', function (Blueprint $table) {
            $table->foreignId('collective_leave_id')->nullable()->after('leave_type_id')->constrained()->nullOnDelete();
        });

        Schema::table('holidays', function (Blueprint $table) {
            $table->foreignId('collective_leave_id')->nullable()->after('is_collective_leave')->constrained()->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->dropConstrainedForeignId('collective_leave_id');
        });

        Schema::table('employee_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('collective_leave_id');
        });
    }
};
