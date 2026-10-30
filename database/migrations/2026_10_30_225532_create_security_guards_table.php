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
        Schema::create('security_guards', function (Blueprint $table) {
            $table->id();
            $table->string('guard_code', 40)->unique()->comment('ID petugas dari vendor');
            $table->string('name');
            $table->string('vendor_name', 120);
            $table->string('phone', 30)->nullable();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete()->comment('Lokasi jaga');
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->string('machine_pin', 30)->nullable()->unique()->comment('ID di mesin absensi');
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete()->comment('Akun login absen GPS');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('security_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('security_guard_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->dateTime('check_in_at');
            $table->dateTime('check_out_at')->nullable();
            $table->string('check_in_source', 20);
            $table->string('check_out_source', 20)->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 10, 7)->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 10, 7)->nullable();
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete()->comment('Diisi bila dicatat manual oleh HRD');
            $table->timestamps();

            $table->index(['security_guard_id', 'check_out_at']);
            $table->index('work_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('security_attendances');
        Schema::dropIfExists('security_guards');
    }
};
