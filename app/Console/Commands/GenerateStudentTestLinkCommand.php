<?php

namespace App\Console\Commands;

use App\Models\ExamPackage;
use App\Models\ExamSession;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Question;
use App\Models\QuestionBank;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GenerateStudentTestLinkCommand extends Command
{
    protected $signature = 'cbt:student-test-link {--package= : Kode paket ujian tertentu} {--ttl=3600 : Masa berlaku token dalam detik}';

    protected $description = 'Membuat sesi uji coba dan menghasilkan URL SSO siswa untuk mengetes UI ujian di browser lokal';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Perintah ini hanya boleh dijalankan pada environment local atau testing.');

            return self::FAILURE;
        }

        $secret = (string) config('cbt.sso_secret');
        if ($secret === '') {
            $this->error('CBT_SSO_SECRET belum diisi di .env.');

            return self::FAILURE;
        }

        $package = $this->resolveOrCreateTestPackage();
        $session = ExamSession::query()->where('is_aktif', true)->first()
            ?? ExamSession::updateOrCreate(
                ['skagamap_id' => 999],
                ['nama_ujian' => 'Sesi Uji Coba Lokal CBT', 'is_aktif' => true]
            );

        $kelas = Kelas::query()->first()
            ?? Kelas::updateOrCreate(
                ['skagamap_id' => 999],
                ['tingkatan' => 'X', 'nama' => 'X UJI COBA']
            );

        $mapel = $package->mapel
            ?? MataPelajaran::query()->first()
            ?? MataPelajaran::updateOrCreate(
                ['skagamap_id' => 999],
                ['nama_mapel' => 'Simulasi CBT', 'kode_mapel' => 'SIM']
            );

        $ttl = max(60, (int) $this->option('ttl'));
        $now = time();

        $payload = [
            'iss' => 'skagamap',
            'iat' => $now,
            'exp' => $now + $ttl,
            'jti' => (string) Str::uuid(),
            'context' => 'student',
            'user_id' => 990001,
            'name' => 'Siswa Uji Coba',
            'roles' => ['siswa'],
            'student' => [
                'id' => 990001,
                'nis' => '2024999',
                'nama' => 'Siswa Uji Coba',
                'kelas_id' => (int) $kelas->skagamap_id,
                'kelas_nama' => $kelas->nama,
                'tingkatan' => $kelas->tingkatan ?: 'X',
                'jurusan_id' => $kelas->skagamap_jurusan_id,
                'room_id' => 99,
                'room_nama' => 'Ruang Lab 01',
            ],
            'exam' => [
                'exam_session_id' => (int) $session->skagamap_id,
                'exam_session_nama' => $session->nama_ujian,
                'schedule_id' => 990001,
                'mapel_id' => (int) $mapel->skagamap_id,
                'mapel_nama' => $mapel->nama_mapel,
                'exam_date' => now()->format('Y-m-d'),
                'start_time' => now()->subMinutes(15)->format('H:i'),
                'end_time' => now()->addHours(3)->format('H:i'),
                'cbt_exam_code' => $package->code,
            ],
        ];

        $encodedPayload = rtrim(strtr(base64_encode((string) json_encode($payload)), '+/', '-_'), '=');
        $rawSig = hash_hmac('sha256', $encodedPayload, $secret, true);
        $encodedSig = rtrim(strtr(base64_encode($rawSig), '+/', '-_'), '=');

        $baseUrl = rtrim((string) config('app.url', 'http://cbt.test'), '/');
        $ssoUrl = "{$baseUrl}/sso/callback?token={$encodedPayload}.{$encodedSig}";

        $this->info('Sesi uji coba siap.');
        $this->line("Paket   : [{$package->code}] {$package->title} ({$package->totalAvailableQuestions()} soal, {$package->duration_minutes} menit)");
        $this->line('Peserta : Siswa Uji Coba (NIS 2024999)');
        $this->line('Berlaku : '.intdiv($ttl, 60).' menit (sekali klik)');
        $this->newLine();
        $this->line('URL_SSO='.$ssoUrl);

        return self::SUCCESS;
    }

    protected function resolveOrCreateTestPackage(): ExamPackage
    {
        $requestedCode = $this->option('package');
        if ($requestedCode) {
            $found = ExamPackage::query()
                ->where('code', strtoupper((string) $requestedCode))
                ->first();
            if ($found) {
                return $found;
            }
        }

        $existingPackage = ExamPackage::query()
            ->where('is_active', true)
            ->latest('id')
            ->get()
            ->first(fn (ExamPackage $pkg): bool => $pkg->totalAvailableQuestions() > 0);

        if ($existingPackage) {
            return $existingPackage;
        }

        $bank = QuestionBank::query()
            ->where('is_active', true)
            ->withCount('questions')
            ->latest('id')
            ->get()
            ->first(fn (QuestionBank $b): bool => (int) $b->questions_count > 0);

        if (! $bank) {
            $bank = $this->createSampleQuestionBank();
        }

        $package = ExamPackage::updateOrCreate(
            ['code' => 'UJI-COBA-01'],
            [
                'title' => 'Paket Uji Coba UI Siswa — '.$bank->title,
                'skagamap_mapel_id' => $bank->skagamap_mapel_id,
                'tingkatan' => $bank->tingkatan,
                'duration_minutes' => 60,
                'shuffle_questions' => false,
                'shuffle_options' => true,
                'exam_mode' => ExamPackage::MODE_LATIHAN,
                'passing_score' => 75,
                'show_score_after_submit' => true,
                'is_active' => true,
                'instructions' => "Ini adalah sesi uji coba antarmuka siswa.\nSilakan uji navigasi soal, tanda ragu-ragu, rumus matematika KaTeX, serta autosave jawaban.",
            ]
        );

        $package->questionBanks()->syncWithoutDetaching([
            $bank->id => ['sort_order' => 1],
        ]);

        return $package;
    }

    protected function createSampleQuestionBank(): QuestionBank
    {
        $bank = QuestionBank::updateOrCreate(
            ['code' => 'DEMO-UJI-01'],
            [
                'title' => 'Bank Soal Demo Uji Coba',
                'tingkatan' => 'X',
                'is_shared' => true,
                'is_active' => true,
            ]
        );

        if ($bank->questions()->count() > 0) {
            return $bank;
        }

        $q1 = $bank->questions()->create([
            'order_number' => 1,
            'type' => Question::TYPE_PG,
            'content' => '<p>Diketahui persamaan kuadrat $x^2 - 5x + 6 = 0$. Akar-akar persamaan tersebut adalah ...</p>',
            'answer_key' => ['B'],
            'weight' => 1,
        ]);
        foreach (['A' => '1 dan 6', 'B' => '2 dan 3', 'C' => '-2 dan -3', 'D' => '1 dan 5', 'E' => '3 dan 4'] as $lbl => $text) {
            $q1->options()->create([
                'label' => $lbl,
                'content' => $text,
                'is_correct' => $lbl === 'B',
                'order_number' => ord($lbl) - 64,
            ]);
        }

        $q2 = $bank->questions()->create([
            'order_number' => 2,
            'type' => Question::TYPE_PG_KOMPLEKS,
            'content' => '<p>Pilih <strong>semua</strong> pernyataan yang benar mengenai bilangan prima berikut:</p>',
            'answer_key' => ['A', 'C'],
            'weight' => 2,
        ]);
        foreach (['A' => '2 adalah satu-satunya bilangan prima genap', 'B' => '9 adalah bilangan prima', 'C' => '11 hanya habis dibagi 1 dan dirinya sendiri', 'D' => '1 termasuk bilangan prima'] as $lbl => $text) {
            $q2->options()->create([
                'label' => $lbl,
                'content' => $text,
                'is_correct' => in_array($lbl, ['A', 'C'], true),
                'order_number' => ord($lbl) - 64,
            ]);
        }

        $bank->questions()->create([
            'order_number' => 3,
            'type' => Question::TYPE_ISIAN,
            'content' => '<p>Jika $f(x) = 3x + 4$, maka nilai $f(5)$ adalah ...</p>',
            'answer_key' => ['19'],
            'weight' => 2,
        ]);

        $bank->questions()->create([
            'order_number' => 4,
            'type' => Question::TYPE_ESAI,
            'content' => '<p>Jelaskan secara singkat manfaat penerapan sistem CBT di sekolah!</p>',
            'answer_key' => ['Efisiensi kertas, koreksi cepat, dan analisis butir soal akurat.'],
            'weight' => 5,
        ]);

        return $bank;
    }
}
