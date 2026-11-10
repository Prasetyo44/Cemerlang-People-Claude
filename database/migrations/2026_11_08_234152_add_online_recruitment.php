<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lowongan yang tampil di halaman karir, data lamaran online, dan hasil tes/wawancara kandidat.
     */
    public function up(): void
    {
        Schema::create('job_vacancies', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('employment_type', 20)->nullable();
            $table->string('location')->nullable();
            $table->text('description')->nullable();
            $table->text('requirements')->nullable();
            $table->unsignedSmallInteger('quota')->default(1);
            $table->date('closes_on')->nullable();
            $table->boolean('is_open')->default(true);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('candidates', function (Blueprint $table) {
            $table->foreignId('job_vacancy_id')->nullable()->after('department_id')->constrained()->nullOnDelete();
            $table->date('birth_date')->nullable()->after('phone');
            $table->string('last_education', 20)->nullable()->after('birth_date');
            $table->string('school_major')->nullable()->after('last_education');
            $table->text('address')->nullable()->after('school_major');
            $table->text('experience')->nullable()->after('address');
            $table->string('submitted_ip', 45)->nullable()->after('created_by_user_id');
        });

        Schema::create('candidate_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->comment('tes atau wawancara');
            $table->string('title');
            $table->dateTime('scheduled_at');
            $table->string('assessor')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('result', 20)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recorded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_assessments');

        Schema::table('candidates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('job_vacancy_id');
            $table->dropColumn(['birth_date', 'last_education', 'school_major', 'address', 'experience', 'submitted_ip']);
        });

        Schema::dropIfExists('job_vacancies');
    }
};
