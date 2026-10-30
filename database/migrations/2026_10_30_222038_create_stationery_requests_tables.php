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
        Schema::create('stationery_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('purpose');
            $table->date('service_date')->comment('Jadwal layanan ATK (hari Rabu berikutnya)');
            $table->string('status', 20)->index();
            $table->string('note')->nullable();
            $table->string('receiver_name')->nullable();
            $table->dateTime('prepared_at')->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->foreignId('processed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stationery_request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stationery_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stationery_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('issued_quantity')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stationery_request_lines');
        Schema::dropIfExists('stationery_requests');
    }
};
