<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jabatan di bawah Kepala (misalnya Admin Produksi) yang boleh membuat SPL lembur, diatur HRD/Tim IT.
     */
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->boolean('can_submit_overtime')->default(false)->after('can_request_purchase')->comment('Jabatan ini boleh membuat SPL lembur walau di bawah Kepala');
        });
    }

    public function down(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->dropColumn('can_submit_overtime');
        });
    }
};
