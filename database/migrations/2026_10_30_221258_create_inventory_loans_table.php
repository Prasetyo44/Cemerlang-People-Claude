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
        Schema::create('inventory_loans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->foreignId('borrower_employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('handover_employee_id')->constrained('employees')->restrictOnDelete()->comment('Petugas departemen pemilik yang menyerahkan dan menerima kembali');
            $table->foreignId('approver_employee_id')->constrained('employees')->restrictOnDelete()->comment('Manager/GM/Direksi yang mengetahui');
            $table->date('start_date');
            $table->date('due_date');
            $table->string('purpose');
            $table->string('location');
            $table->string('accessories')->nullable()->comment('Kelengkapan yang ikut dipinjam');
            $table->string('status', 30)->index();
            $table->string('decision_note')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->text('handover_note')->nullable();
            $table->dateTime('handed_over_at')->nullable();
            $table->string('receipt_method', 30)->nullable();
            $table->dateTime('received_at')->nullable();
            $table->string('return_condition', 20)->nullable();
            $table->text('return_note')->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->foreignId('returned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_loans');
    }
};
