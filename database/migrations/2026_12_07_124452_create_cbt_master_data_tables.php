<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tahun_ajarans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('skagamap_id')->unique();
            $table->string('tahun_akademik', 50);
            $table->string('semester', 30)->nullable();
            $table->boolean('is_aktif')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('exam_sessions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('skagamap_id')->unique();
            $table->string('nama_ujian');
            $table->unsignedBigInteger('skagamap_tahun_ajaran_id')->nullable()->index();
            $table->boolean('is_aktif')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('jurusans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('skagamap_id')->unique();
            $table->string('nama_jurusan');
            $table->string('singkatan', 30)->nullable();
            $table->timestamps();
        });

        Schema::create('kelas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('skagamap_id')->unique();
            $table->string('tingkatan', 20)->index();
            $table->string('nama', 100);
            $table->unsignedBigInteger('skagamap_jurusan_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('mata_pelajarans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('skagamap_id')->unique();
            $table->string('nama_mapel');
            $table->string('kode_mapel', 50)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('exam_rooms', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('skagamap_id')->unique();
            $table->string('nama_ruang', 100);
            $table->unsignedInteger('kapasitas')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_rooms');
        Schema::dropIfExists('mata_pelajarans');
        Schema::dropIfExists('kelas');
        Schema::dropIfExists('jurusans');
        Schema::dropIfExists('exam_sessions');
        Schema::dropIfExists('tahun_ajarans');
    }
};
