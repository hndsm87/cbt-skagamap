<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'code',
    'title',
    'skagamap_exam_session_id',
    'skagamap_mapel_id',
    'tingkatan',
    'duration_minutes',
    'max_questions',
    'shuffle_questions',
    'shuffle_options',
    'exam_mode',
    'schedule_mode',
    'require_exam_browser',
    'starts_at',
    'ends_at',
    'access_token',
    'passing_score',
    'show_score_after_submit',
    'is_active',
    'instructions',
    'created_by',
    'updated_by',
])]
class ExamPackage extends Model
{
    public const MODE_STRICT = 'strict';

    public const MODE_TERJADWAL = 'terjadwal';

    public const MODE_LATIHAN = 'latihan';

    public const SCHEDULE_SKAGAMAP = 'skagamap';

    public const SCHEDULE_MANDIRI = 'mandiri';

    /**
     * @return array<string, string>
     */
    public static function scheduleModeLabels(): array
    {
        return [
            self::SCHEDULE_SKAGAMAP => 'Jadwal Resmi SkagaMap',
            self::SCHEDULE_MANDIRI => 'Jadwal Mandiri Guru',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function modeLabels(): array
    {
        return [
            self::MODE_STRICT => 'Ujian Resmi (Strict ExamBrowser)',
            self::MODE_TERJADWAL => 'Terjadwal Reguler',
            self::MODE_LATIHAN => 'Latihan / Tryout',
        ];
    }

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'max_questions' => 'integer',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'require_exam_browser' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'passing_score' => 'decimal:2',
            'show_score_after_submit' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function examSession(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class, 'skagamap_exam_session_id', 'skagamap_id');
    }

    public function mapel(): BelongsTo
    {
        return $this->belongsTo(MataPelajaran::class, 'skagamap_mapel_id', 'skagamap_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function questionBanks(): BelongsToMany
    {
        return $this->belongsToMany(QuestionBank::class, 'exam_package_question_bank')
            ->withPivot(['question_count', 'sort_order'])
            ->withTimestamps()
            ->orderByPivot('sort_order');
    }

    public function targetStudents(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'exam_package_students')->withTimestamps();
    }

    /**
     * @return array<int, int>
     */
    public function targetKelasIds(): array
    {
        return DB::table('exam_package_kelas')
            ->where('exam_package_id', $this->id)
            ->pluck('skagamap_kelas_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @return array<int, int>
     */
    public function targetStudentIds(): array
    {
        return DB::table('exam_package_students')
            ->where('exam_package_id', $this->id)
            ->pluck('student_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @return array<int, int>
     */
    public function linkedScheduleIds(): array
    {
        return DB::table('exam_package_schedules')
            ->where('exam_package_id', $this->id)
            ->pluck('skagamap_schedule_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function totalAvailableQuestions(): int
    {
        $total = 0;

        foreach ($this->questionBanks()->withCount('questions')->get() as $bank) {
            $take = $bank->pivot->question_count;
            $available = (int) $bank->questions_count;
            $total += $take !== null ? min((int) $take, $available) : $available;
        }

        if ($this->max_questions !== null) {
            return min((int) $this->max_questions, $total);
        }

        return $total;
    }

    /**
     * @return Collection<int, Question>
     */
    public function previewQuestions(): Collection
    {
        $banks = $this->questionBanks()
            ->with(['questions' => fn ($q) => $q->with('options')->orderBy('order_number')->orderBy('id')])
            ->get();

        $collected = collect();
        foreach ($banks as $bank) {
            $items = $bank->questions;
            $take = $bank->pivot->question_count;
            if ($take !== null && (int) $take > 0) {
                $items = $items->take((int) $take);
            }
            $collected = $collected->concat($items);
        }

        if ($this->max_questions !== null && (int) $this->max_questions > 0) {
            $collected = $collected->take((int) $this->max_questions);
        }

        return $collected->values();
    }

    public function modeLabel(): string
    {
        return self::modeLabels()[$this->exam_mode] ?? strtoupper($this->exam_mode);
    }

    public function skagamapLinkParameter(): string
    {
        return '?code='.$this->code;
    }

    public function isMandiri(): bool
    {
        return ($this->schedule_mode ?? self::SCHEDULE_SKAGAMAP) === self::SCHEDULE_MANDIRI;
    }

    public function requiresAccessToken(): bool
    {
        return $this->isMandiri() && trim((string) $this->access_token) !== '';
    }

    public function verifyAccessToken(?string $token): bool
    {
        $expected = mb_strtolower(trim((string) $this->access_token));
        if ($expected === '') {
            return true;
        }

        $given = mb_strtolower(trim((string) $token));
        if ($given === '') {
            return false;
        }

        return hash_equals(hash('sha256', $expected), hash('sha256', $given));
    }

    public function scheduleWindowStatus(?CarbonInterface $at = null): string
    {
        if (! $this->isMandiri()) {
            return 'open';
        }

        $now = $at ?? now();

        if ($this->starts_at && $now->lt($this->starts_at)) {
            return 'upcoming';
        }

        if ($this->ends_at && $now->gt($this->ends_at)) {
            return 'closed';
        }

        return 'open';
    }

    public function isWithinScheduleWindow(?CarbonInterface $at = null): bool
    {
        return $this->scheduleWindowStatus($at) === 'open';
    }

    public function allowsStudent(?Student $student): bool
    {
        if (! $this->isMandiri()) {
            return true;
        }

        if (! $student) {
            return false;
        }

        $kelasIds = $this->targetKelasIds();
        if ($student->skagamap_kelas_id && in_array((int) $student->skagamap_kelas_id, $kelasIds, true)) {
            return true;
        }

        $studentIds = $this->targetStudentIds();

        return in_array((int) $student->id, $studentIds, true);
    }

    public function skagamapDirectLink(int|string|null $scheduleId = null): string
    {
        $base = rtrim((string) config('cbt.skagamap_base_url'), '/');
        $sched = $scheduleId ?? '{schedule_id}';

        return "{$base}/student/exam/cbt/{$sched}?code={$this->code}";
    }

    public function mandiriDirectLink(): string
    {
        return route('exam.join', ['code' => $this->code]);
    }
}
