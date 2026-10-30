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
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('category', 30);
            $table->string('brand', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('serial_number', 100)->nullable()->unique();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('unit', 30)->default('unit');
            $table->string('location');
            $table->string('custodian')->comment('Penanggung jawab barang');
            $table->string('condition', 20)->default('baik');
            $table->string('status', 20)->default('digunakan')->index();
            $table->date('acquired_on')->nullable();
            $table->unsignedBigInteger('unit_cost')->nullable();
            $table->string('vendor')->nullable();
            $table->date('warranty_until')->nullable();
            $table->date('verified_on')->nullable()->comment('Tanggal cek fisik terakhir');
            $table->unsignedInteger('verified_quantity')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['department_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
    }
};
