<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Departemen yang ditandai sebagai tim sales tampil di halaman Pantauan Sales (misal Sales Industri, Sales Retail).
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->boolean('is_sales_team')->default(false)->after('can_request_purchase');
        });

        DB::table('departments')->whereRaw('LOWER(name) LIKE ?', ['%sales%'])->update(['is_sales_team' => true]);
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn('is_sales_team');
        });
    }
};
