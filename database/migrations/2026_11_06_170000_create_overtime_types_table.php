<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jenis lembur (biasa, cuci jerigen, spray, ...) dengan cara hitung masing-masing yang diatur HRD/Tim IT.
     */
    public function up(): void
    {
        Schema::create('overtime_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('pay_method', 20)->comment('tarif_karyawan, tarif_per_jam, per_orang, borongan');
            $table->unsignedBigInteger('rate')->default(0)->comment('Tarif per jam / per orang / per satuan; tidak dipakai untuk tarif_karyawan');
            $table->string('unit_label', 30)->nullable()->comment('Satuan borongan, misal jerigen');
            $table->boolean('uses_multiplier')->default(true)->comment('Dikali pengali Sabtu/Minggu/libur nasional');
            $table->boolean('gets_meal_allowance')->default(true);
            $table->text('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('overtime_types')->insert([
            ['name' => 'Lembur Biasa', 'pay_method' => 'tarif_karyawan', 'rate' => 0, 'unit_label' => null, 'uses_multiplier' => true, 'gets_meal_allowance' => true, 'description' => 'Jam lembur × tarif lembur per jam di Data Gaji, dikali pengali hari.', 'is_default' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Lembur Cuci Jerigen', 'pay_method' => 'tarif_karyawan', 'rate' => 0, 'unit_label' => null, 'uses_multiplier' => true, 'gets_meal_allowance' => true, 'description' => 'Cara hitung diatur HRD.', 'is_default' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Lembur Spray', 'pay_method' => 'tarif_karyawan', 'rate' => 0, 'unit_label' => null, 'uses_multiplier' => true, 'gets_meal_allowance' => true, 'description' => 'Cara hitung diatur HRD.', 'is_default' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->foreignId('overtime_type_id')->nullable()->after('department_id')->constrained()->nullOnDelete()->comment('Kosong = Lembur Biasa');
        });

        Schema::table('overtime_participants', function (Blueprint $table) {
            $table->decimal('quantity', 10, 2)->nullable()->after('meal_allowance')->comment('Jumlah hasil untuk lembur borongan');
        });
    }

    public function down(): void
    {
        Schema::table('overtime_participants', function (Blueprint $table) {
            $table->dropColumn('quantity');
        });

        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('overtime_type_id');
        });

        Schema::dropIfExists('overtime_types');
    }
};
