<?php

namespace App\Services;

use App\Models\ExamPackage;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

class ExamPackageResolver
{
    /**
     * Cocokkan paket ujian CBT aktif secara ketat berdasarkan kode atau pemetaan jadwal eksplisit.
     * Tidak melakukan fallback otomatis per mapel/tingkatan agar soal tidak tertukar antar guru pengajar.
     *
     * @param  array<string, mixed>  $examContext
     */
    public function resolveForStudentContext(array $examContext, ?Student $student = null): ?ExamPackage
    {
        $code = isset($examContext['cbt_exam_code']) ? strtoupper(trim((string) $examContext['cbt_exam_code'])) : '';
        if ($code !== '') {
            $byCode = ExamPackage::query()
                ->where('is_active', true)
                ->where('code', $code)
                ->first();

            if ($byCode) {
                return $byCode;
            }
        }

        $scheduleId = isset($examContext['schedule_id']) ? (int) $examContext['schedule_id'] : 0;
        if ($scheduleId > 0) {
            $packageId = DB::table('exam_package_schedules')
                ->where('skagamap_schedule_id', $scheduleId)
                ->value('exam_package_id');

            if ($packageId) {
                return ExamPackage::query()
                    ->where('is_active', true)
                    ->where('id', (int) $packageId)
                    ->first();
            }
        }

        return null;
    }
}
