<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\Question;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CbtWebhookController extends Controller
{
    /**
     * Menerima perintah reset kunci perangkat dari SkagaMap saat pengawas mereset sesi siswa.
     */
    public function resetDevice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer'],
            'all' => ['nullable', 'boolean'],
        ]);

        $resetAll = (bool) ($validated['all'] ?? false);
        $skagamapUserIds = array_values(array_unique(array_map('intval', $validated['user_ids'] ?? [])));

        if (! $resetAll && $skagamapUserIds === []) {
            return response()->json([
                'ok' => true,
                'affected' => 0,
            ]);
        }

        $query = ExamAttempt::query()->where('status', ExamAttempt::STATUS_IN_PROGRESS);

        if (! $resetAll) {
            $query->whereHas('user', fn ($q) => $q->whereIn('skagamap_user_id', $skagamapUserIds));
        }

        $affected = $query->update([
            'device_token' => null,
            'ip_address' => null,
        ]);

        return response()->json([
            'ok' => true,
            'affected' => $affected,
        ]);
    }

    /**
     * Mengembalikan informasi paket CBT dan jumlah soal aktual untuk daftar jadwal di SkagaMap.
     */
    public function schedulePackages(Request $request): JsonResponse
    {
        $rawIds = $request->query('schedule_ids', '');
        $scheduleIds = is_array($rawIds)
            ? array_map('intval', $rawIds)
            : array_map('intval', array_filter(explode(',', (string) $rawIds)));

        $scheduleIds = array_values(array_unique(array_filter($scheduleIds, fn (int $id): bool => $id > 0)));

        if ($scheduleIds === []) {
            return response()->json([
                'ok' => true,
                'data' => [],
            ]);
        }

        $mappings = DB::table('exam_package_schedules')
            ->whereIn('skagamap_schedule_id', $scheduleIds)
            ->pluck('exam_package_id', 'skagamap_schedule_id');

        $packageIds = $mappings->values()->unique()->all();
        $packages = ExamPackage::query()
            ->with(['questionBanks.questions:id,question_bank_id,type'])
            ->whereIn('id', $packageIds)
            ->get()
            ->keyBy('id');

        $data = [];
        foreach ($mappings as $scheduleId => $packageId) {
            /** @var ExamPackage|null $pkg */
            $pkg = $packages->get($packageId);
            if (! $pkg) {
                continue;
            }

            $selectedQuestions = $pkg->previewQuestions();
            $countsByType = [
                'pg' => $selectedQuestions->where('type', Question::TYPE_PG)->count(),
                'pg_kompleks' => $selectedQuestions->where('type', Question::TYPE_PG_KOMPLEKS)->count(),
                'isian' => $selectedQuestions->where('type', Question::TYPE_ISIAN)->count(),
                'esai' => $selectedQuestions->where('type', Question::TYPE_ESAI)->count(),
            ];
            $totalQuestions = $selectedQuestions->count();

            $data[(int) $scheduleId] = [
                'package_id' => $pkg->id,
                'code' => $pkg->code,
                'title' => $pkg->title,
                'is_active' => (bool) $pkg->is_active,
                'duration_minutes' => $pkg->duration_minutes,
                'questions_count' => $totalQuestions,
                'breakdown' => $countsByType,
                'ready' => (bool) $pkg->is_active && $totalQuestions > 0,
            ];
        }

        return response()->json([
            'ok' => true,
            'data' => $data,
        ]);
    }

    /**
     * Menerima pembaruan switch CBT / proteksi ExamBrowser dari /system/settings SkagaMap.
     */
    public function syncSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enforce_exam_browser_check' => ['required', 'boolean'],
            'cbt_enabled' => ['nullable', 'boolean'],
        ]);

        $enforceBrowser = (bool) $validated['enforce_exam_browser_check'];
        Cache::forever('cbt:override:enforce_exam_browser_check', $enforceBrowser);
        config(['exam.enforce_browser_check' => $enforceBrowser]);

        return response()->json([
            'ok' => true,
            'enforce_exam_browser_check' => $enforceBrowser,
        ]);
    }
}
