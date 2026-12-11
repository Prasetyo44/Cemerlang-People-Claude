<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * K3: laporan kecelakaan kerja / hampir celaka, dan catatan pembagian APD ke karyawan.
     */
    public function up(): void
    {
        Schema::create('safety_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->dateTime('occurred_at');
            $table->string('location', 150);
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('severity', 30);
            $table->text('description');
            $table->text('immediate_action')->nullable();
            $table->text('root_cause')->nullable();
            $table->text('corrective_action')->nullable();
            $table->unsignedSmallInteger('lost_days')->default(0);
            $table->string('status', 20)->default('dilaporkan');
            $table->foreignId('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('handled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'occurred_at']);
        });

        Schema::create('ppe_issuances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('item', 80);
            $table->string('size', 20)->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->date('issued_on');
            $table->date('replace_on')->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('issued_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('replaced_at')->nullable();
            $table->timestamps();

            $table->index(['replace_on', 'replaced_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppe_issuances');
        Schema::dropIfExists('safety_incidents');
    }
};
