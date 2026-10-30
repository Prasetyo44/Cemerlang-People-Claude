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
        Schema::create('stationery_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('specification')->nullable();
            $table->string('category', 100)->nullable();
            $table->string('unit', 30);
            $table->foreignId('branch_id')->constrained()->restrictOnDelete()->comment('Gudang/lokasi layanan');
            $table->integer('stock')->default(0);
            $table->unsignedInteger('minimum_stock')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stationery_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stationery_item_id')->constrained()->cascadeOnDelete();
            $table->integer('delta');
            $table->integer('balance');
            $table->string('reason');
            $table->unsignedBigInteger('stationery_request_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stationery_movements');
        Schema::dropIfExists('stationery_items');
    }
};
