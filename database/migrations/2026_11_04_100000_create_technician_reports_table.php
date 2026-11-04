<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Laporan kunjungan teknisi cat (FR-CAT-TS-01) dan teknisi tinta (FR-INK-TS-03), diisi dari HP atau website.
     */
    public function up(): void
    {
        Schema::create('technician_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('form', 20);
            $table->date('visit_date');
            $table->string('customer_name', 150);
            $table->string('contact_person', 150)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('sales_name', 150)->nullable()->comment('Sales/TA (cat) atau Technical/Sales (tinta)');
            $table->string('topic', 500)->nullable();
            $table->json('purposes');
            $table->json('details')->nullable()->comment('Isian khusus formulir: ukuran cat, atau data trial tinta');
            $table->text('report');
            $table->text('conclusion')->nullable();
            $table->string('customer_signer_name', 150)->nullable();
            $table->string('customer_signature_path')->nullable();
            $table->dateTime('customer_signed_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['form', 'visit_date']);
            $table->index(['employee_id', 'visit_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technician_reports');
    }
};
