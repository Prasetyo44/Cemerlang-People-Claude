<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kontrak kerja digital: dibuat HRD, ditandatangani Direksi (pihak perusahaan) lalu karyawan dari HP atau web.
     */
    public function up(): void
    {
        Schema::create('employment_contracts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10)->comment('pkwt atau pkwtt');
            $table->string('status', 30)->index();
            $table->string('position_name')->nullable();
            $table->string('department_name')->nullable();
            $table->string('work_location')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->unsignedTinyInteger('probation_months')->default(0);
            $table->text('extra_terms')->nullable()->comment('Ketentuan tambahan khusus kontrak ini');
            $table->unsignedBigInteger('wage_amount')->nullable()->comment('Diisi Direksi; tidak tampil untuk HRD/IT');
            $table->string('wage_period', 10)->nullable()->comment('bulan atau hari');
            $table->longText('body')->nullable()->comment('Isi kontrak yang dikunci saat Direksi tanda tangan; {upah} diisi saat ditampilkan');
            $table->string('body_hash', 64)->nullable();
            $table->foreignId('company_signer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('company_signer_name')->nullable();
            $table->string('company_signer_title')->nullable();
            $table->string('company_signature_path')->nullable();
            $table->dateTime('company_signed_at')->nullable();
            $table->string('company_signed_ip', 45)->nullable();
            $table->string('employee_signature_path')->nullable();
            $table->dateTime('employee_signed_at')->nullable();
            $table->string('employee_signed_ip', 45)->nullable();
            $table->string('employee_signed_device')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_contracts');
    }
};
