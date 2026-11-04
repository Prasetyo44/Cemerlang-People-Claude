<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kunjungan customer/tamu ke perusahaan, diisi sendiri lewat form website atau dicatat HRD/IT.
     */
    public function up(): void
    {
        Schema::create('guest_visits', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('status', 20);
            $table->string('source', 20);
            $table->string('visitor_name', 120);
            $table->string('company_name', 150);
            $table->string('phone', 30);
            $table->string('email', 150)->nullable();
            $table->unsignedSmallInteger('visitor_count')->default(1);
            $table->string('host_name', 150)->comment('Ingin bertemu dengan siapa / bagian apa');
            $table->foreignId('host_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->dateTime('planned_at');
            $table->text('purpose');
            $table->string('vehicle_plate', 20)->nullable();
            $table->text('internal_note')->nullable();
            $table->dateTime('arrived_at')->nullable();
            $table->dateTime('left_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('submitted_ip', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'planned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_visits');
    }
};
