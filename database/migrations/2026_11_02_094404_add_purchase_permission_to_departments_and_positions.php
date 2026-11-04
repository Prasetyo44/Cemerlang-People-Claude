<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Purchase diajukan Kepala ke atas, ditambah departemen/jabatan yang diizinkan HRD (misalnya IT, Digital Marketing, Admin Produksi).
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->boolean('can_request_purchase')->default(false)->after('is_active')->comment('Semua jabatan di departemen ini boleh mengajukan purchase');
        });

        Schema::table('positions', function (Blueprint $table) {
            $table->boolean('can_request_purchase')->default(false)->after('level')->comment('Jabatan ini boleh mengajukan purchase walau di bawah Kepala');
        });
    }

    public function down(): void
    {
        Schema::table('departments', fn (Blueprint $table) => $table->dropColumn('can_request_purchase'));
        Schema::table('positions', fn (Blueprint $table) => $table->dropColumn('can_request_purchase'));
    }
};
