<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_packages', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('title');
            $table->unsignedBigInteger('skagamap_exam_session_id')->nullable()->index();
            $table->unsignedBigInteger('skagamap_mapel_id')->nullable()->index();
            $table->string('tingkatan', 20)->nullable()->index();
            $table->unsignedInteger('duration_minutes')->default(90);
            $table->unsignedInteger('max_questions')->nullable();
            $table->boolean('shuffle_questions')->default(true);
            $table->boolean('shuffle_options')->default(true);
            $table->string('exam_mode', 30)->default('strict')->index();
            $table->decimal('passing_score', 5, 2)->default(75.00);
            $table->boolean('show_score_after_submit')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->text('instructions')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('exam_package_question_bank', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_package_id')->constrained('exam_packages')->cascadeOnDelete();
            $table->foreignId('question_bank_id')->constrained('question_banks')->cascadeOnDelete();
            $table->unsignedInteger('question_count')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();

            $table->unique(['exam_package_id', 'question_bank_id'], 'pkg_bank_unique');
        });

        Schema::create('exam_package_kelas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_package_id')->constrained('exam_packages')->cascadeOnDelete();
            $table->unsignedBigInteger('skagamap_kelas_id')->index();
            $table->timestamps();

            $table->unique(['exam_package_id', 'skagamap_kelas_id'], 'pkg_kelas_unique');
        });

        Schema::create('exam_package_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_package_id')->constrained('exam_packages')->cascadeOnDelete();
            $table->unsignedBigInteger('skagamap_schedule_id')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_package_schedules');
        Schema::dropIfExists('exam_package_kelas');
        Schema::dropIfExists('exam_package_question_bank');
        Schema::dropIfExists('exam_packages');
    }
};
