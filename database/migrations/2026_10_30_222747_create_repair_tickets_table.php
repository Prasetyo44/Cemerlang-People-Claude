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
        Schema::create('repair_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('requester_employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete()->comment('Departemen pemohon saat tiket dibuat');
            $table->string('asset_type', 20);
            $table->string('asset_name');
            $table->string('asset_code', 100)->comment('Kode aset, nomor seri, atau nomor polisi');
            $table->string('location');
            $table->date('incident_date');
            $table->string('priority', 20)->index();
            $table->string('asset_condition', 30);
            $table->text('description');
            $table->text('impact');
            $table->string('contact', 100);
            $table->string('status', 30)->index();
            $table->string('method', 30)->nullable();
            $table->text('diagnosis')->nullable();
            $table->text('plan')->nullable();
            $table->foreignId('pic_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->date('target_date')->nullable();
            $table->unsignedBigInteger('estimated_cost')->nullable();
            $table->string('vendor')->nullable();
            $table->string('vendor_contact')->nullable();
            $table->string('vendor_handover')->nullable()->comment('Nomor/rencana serah terima ke pihak ketiga');
            $table->dateTime('assessed_at')->nullable();
            $table->text('work_done')->nullable();
            $table->text('test_result')->nullable();
            $table->unsignedBigInteger('actual_cost')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('repair_ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_ticket_id')->constrained()->cascadeOnDelete();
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
        Schema::dropIfExists('repair_ticket_events');
        Schema::dropIfExists('repair_tickets');
    }
};
