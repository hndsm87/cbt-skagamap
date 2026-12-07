<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_packages', function (Blueprint $table): void {
            $table->string('schedule_mode', 20)->default('skagamap')->index()->after('exam_mode');
            $table->boolean('require_exam_browser')->default(true)->after('schedule_mode');
            $table->timestamp('starts_at')->nullable()->index()->after('require_exam_browser');
            $table->timestamp('ends_at')->nullable()->index()->after('starts_at');
            $table->string('access_token', 32)->nullable()->after('ends_at');
        });

        Schema::create('exam_package_students', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_package_id')->constrained('exam_packages')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['exam_package_id', 'student_id'], 'pkg_student_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_package_students');

        Schema::table('exam_packages', function (Blueprint $table): void {
            $table->dropColumn([
                'schedule_mode',
                'require_exam_browser',
                'starts_at',
                'ends_at',
                'access_token',
            ]);
        });
    }
};
