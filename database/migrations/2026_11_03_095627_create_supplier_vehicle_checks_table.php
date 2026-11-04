<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengecekan kendaraan supplier yang datang mengirim barang: jam masuk sampai jam keluar.
     */
    public function up(): void
    {
        Schema::create('supplier_vehicle_checks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('vehicle_plate', 20);
            $table->string('vehicle_type', 20);
            $table->string('driver_name', 120);
            $table->string('supplier_name', 150);
            $table->text('goods');
            $table->string('delivery_note_number', 60)->nullable();
            $table->dateTime('arrived_at');
            $table->foreignId('arrived_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('arrival_note', 1000)->nullable();
            $table->dateTime('left_at')->nullable();
            $table->foreignId('left_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('departure_note', 1000)->nullable();
            $table->timestamps();

            $table->index('arrived_at');
            $table->index(['left_at', 'vehicle_plate']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_vehicle_checks');
    }
};
