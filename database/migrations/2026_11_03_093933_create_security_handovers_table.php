<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jadwal jaga dan buku serah terima tugas petugas security pihak ketiga.
     */
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->boolean('is_security')->default(false)->after('is_active')->comment('Shift untuk jadwal jaga security');
        });

        Schema::table('security_guards', function (Blueprint $table) {
            $table->boolean('is_squad_leader')->default(false)->after('is_active')->comment('Danru: boleh mengatur jadwal jaga');
        });

        Schema::create('security_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('security_guard_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->foreignId('shift_id')->constrained()->restrictOnDelete();
            $table->foreignId('set_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['security_guard_id', 'work_date']);
            $table->index('work_date');
        });

        Schema::create('security_post_items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('quantity', 30)->comment('Teks bebas, misalnya "2 - 2" untuk HT dan charger');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('security_handovers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->string('shift_name', 120);
            $table->date('work_date');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 20);
            $table->json('items');
            $table->text('summary')->nullable()->comment('Situasi saat diserahkan');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('handed_over_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('handed_over_at')->nullable();
            $table->foreignId('received_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('received_at')->nullable();
            $table->string('receive_note', 1000)->nullable();
            $table->foreignId('acknowledged_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('acknowledged_at')->nullable();
            $table->foreignId('previous_id')->nullable()->constrained('security_handovers')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
            $table->index('work_date');
        });

        Schema::create('security_handover_guard', function (Blueprint $table) {
            $table->foreignId('security_handover_id')->constrained()->cascadeOnDelete();
            $table->foreignId('security_guard_id')->constrained()->cascadeOnDelete();

            $table->primary(['security_handover_id', 'security_guard_id']);
        });

        Schema::create('security_handover_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('security_handover_id')->constrained()->cascadeOnDelete();
            $table->dateTime('occurred_at');
            $table->string('description', 1000);
            $table->string('note', 255)->nullable();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['security_handover_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_handover_entries');
        Schema::dropIfExists('security_handover_guard');
        Schema::dropIfExists('security_handovers');
        Schema::dropIfExists('security_post_items');
        Schema::dropIfExists('security_schedules');

        Schema::table('security_guards', function (Blueprint $table) {
            $table->dropColumn('is_squad_leader');
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('is_security');
        });
    }
};
