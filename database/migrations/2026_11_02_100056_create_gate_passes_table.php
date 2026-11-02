<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pemeriksaan keluar-masuk di pos security: siapa yang keluar, dengan kendaraan apa, membawa apa, dan kapan kembali.
     */
    public function up(): void
    {
        Schema::create('gate_passes', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('kind', 20);
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('person_name');
            $table->foreignId('employee_request_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('without_permit')->default(false);
            $table->string('vehicle_type', 20);
            $table->boolean('is_company_vehicle')->default(false);
            $table->string('vehicle_plate', 20)->nullable();
            $table->string('driver_name')->nullable();
            $table->string('delivery_note_number')->nullable();
            $table->string('destination');
            $table->text('purpose');
            $table->text('goods')->nullable();
            $table->dateTime('out_at');
            $table->foreignId('out_by_user_id')->constrained('users');
            $table->text('out_note')->nullable();
            $table->dateTime('in_at')->nullable();
            $table->foreignId('in_by_user_id')->nullable()->constrained('users');
            $table->text('in_note')->nullable();
            $table->timestamps();

            $table->index(['in_at', 'out_at']);
            $table->index(['employee_id', 'in_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gate_passes');
    }
};
