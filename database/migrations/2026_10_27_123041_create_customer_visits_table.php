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
        Schema::create('customer_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('category', 30)->comment('sales_retail / teknisi_cat / teknisi_tinta / umum');
            $table->json('activities')->nullable()->comment('Kegiatan Sales Retail, boleh lebih dari satu');
            $table->string('customer_name', 150)->comment('Nama toko / customer');
            $table->string('address', 500);
            $table->string('contact_person', 150)->nullable();
            $table->string('store_code', 100)->nullable();
            $table->string('reference_no', 150)->nullable()->comment('Nomor invoice / order');
            $table->string('outcome', 30);
            $table->text('notes');
            $table->text('next_action')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedSmallInteger('accuracy_m');
            $table->timestamp('captured_at')->comment('Waktu foto diambil di HP');
            $table->string('device_id', 100)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'created_at']);
            $table->index(['category', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_visits');
    }
};
