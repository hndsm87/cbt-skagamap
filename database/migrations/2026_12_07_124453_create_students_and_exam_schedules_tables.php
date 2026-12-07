<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('skagamap_student_id')->nullable()->unique();
            $table->unsignedBigInteger('skagamap_user_id')->nullable()->index();
            $table->string('nis', 50)->nullable()->index();
            $table->string('nama');
            $table->unsignedBigInteger('skagamap_kelas_id')->nullable()->index();
            $table->string('kelas_nama', 100)->nullable();
            $table->string('tingkatan', 20)->nullable();
            $table->unsignedBigInteger('skagamap_jurusan_id')->nullable()->index();
            $table->unsignedBigInteger('skagamap_room_id')->nullable()->index();
            $table->string('room_nama', 100)->nullable();
            $table->string('status', 30)->default('aktif')->index();
            $table->timestamps();
        });

        Schema::create('exam_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('skagamap_schedule_id')->unique();
            $table->unsignedBigInteger('skagamap_exam_session_id')->nullable()->index();
            $table->date('exam_date')->nullable()->index();
            $table->string('start_time', 10)->nullable();
            $table->string('end_time', 10)->nullable();
            $table->unsignedBigInteger('skagamap_class_id')->nullable()->index();
            $table->string('class_nama', 100)->nullable();
            $table->string('tingkatan', 20)->nullable();
            $table->unsignedBigInteger('skagamap_mapel_id')->nullable()->index();
            $table->string('mapel_nama')->nullable();
            $table->unsignedBigInteger('skagamap_room_id')->nullable()->index();
            $table->string('room_nama', 100)->nullable();
            $table->string('cbt_exam_code', 100)->nullable()->index();
            $table->string('link_ujian')->nullable();
            $table->timestamps();
        });

        Schema::create('sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 50)->index();
            $table->string('status', 20)->index();
            $table->json('summary')->nullable();
            $table->text('error_message')->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('synced_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_logs');
        Schema::dropIfExists('exam_schedules');
        Schema::dropIfExists('students');
    }
};
