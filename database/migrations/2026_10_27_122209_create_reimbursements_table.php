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
        Schema::create('reimbursements', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique()->comment('Misal RB/202611/0001');
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('purpose')->comment('Kebutuhan, misal Bensin kunjungan customer');
            $table->unsignedBigInteger('total_amount')->comment('Rupiah, tanpa desimal');
            $table->string('status', 20);
            $table->string('payment_status', 20)->nullable()->comment('Diisi setelah disetujui: belum_dibayar / dibayar');
            $table->date('paid_on')->nullable();
            $table->string('payment_method', 20)->nullable();
            $table->string('payment_reference')->nullable();
            $table->foreignId('paid_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'status']);
            $table->index(['status', 'payment_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reimbursements');
    }
};
