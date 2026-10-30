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
        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('requester_employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete()->comment('Departemen pemohon saat diajukan');
            $table->foreignId('repair_ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->date('needed_date');
            $table->boolean('is_urgent')->default(false);
            $table->string('purpose');
            $table->string('delivery_location');
            $table->string('vendor_suggestion')->nullable();
            $table->string('vendor_url')->nullable();
            $table->unsignedBigInteger('extra_cost')->default(0)->comment('Ongkir, pemasangan, dan biaya lain');
            $table->unsignedBigInteger('total');
            $table->string('status', 30)->index();
            $table->foreignId('supervisor_employee_id')->constrained('employees')->restrictOnDelete();
            $table->dateTime('supervisor_decided_at')->nullable();
            $table->foreignId('final_approver_employee_id')->nullable()->constrained('employees')->restrictOnDelete()->comment('GM/Direksi yang menyetujui biaya');
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_note')->nullable();
            $table->string('supplier')->nullable();
            $table->string('order_number', 100)->nullable();
            $table->json('quotations')->nullable();
            $table->string('selection_reason')->nullable();
            $table->unsignedBigInteger('actual_cost')->nullable();
            $table->string('received_by_name')->nullable();
            $table->date('received_on')->nullable();
            $table->string('invoice_number', 100)->nullable();
            $table->unsignedBigInteger('invoice_amount')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('specification')->nullable();
            $table->string('category', 30);
            $table->decimal('quantity', 12, 2);
            $table->string('unit', 30);
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('total');
            $table->timestamps();
        });

        Schema::create('purchase_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_name');
            $table->string('action');
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_request_events');
        Schema::dropIfExists('purchase_request_lines');
        Schema::dropIfExists('purchase_requests');
    }
};
