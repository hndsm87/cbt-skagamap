<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MataPelajaran;
use App\Models\Question;
use App\Models\QuestionBank;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QuestionBankController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', QuestionBank::class);

        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $mapelId = $request->query('mapel_id');
        $tingkatan = $request->query('tingkatan');

        $query = QuestionBank::query()
            ->with(['mapel:skagamap_id,nama_mapel,kode_mapel', 'creator:id,name'])
            ->withCount([
                'questions',
                'questions as pg_count' => fn ($q) => $q->where('type', Question::TYPE_PG),
                'questions as pgk_count' => fn ($q) => $q->where('type', Question::TYPE_PG_KOMPLEKS),
                'questions as isian_count' => fn ($q) => $q->where('type', Question::TYPE_ISIAN),
                'questions as esai_count' => fn ($q) => $q->where('type', Question::TYPE_ESAI),
            ]);

        if (! $user->hasAnyRole(['superadmin', 'admin', 'panitia_ujian', 'operator_ujian'])) {
            $query->where(function ($sub) use ($user): void {
                $sub->where('created_by', $user->id)
                    ->orWhere('is_shared', true);
            });
        }

        $banks = $query
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($mapelId, fn ($q) => $q->where('skagamap_mapel_id', (int) $mapelId))
            ->when($tingkatan, fn ($q) => $q->where('tingkatan', $tingkatan))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $mapels = MataPelajaran::query()->orderBy('nama_mapel')->get(['skagamap_id', 'nama_mapel', 'kode_mapel']);

        return view('admin.question-banks.index', [
            'banks' => $banks,
            'mapels' => $mapels,
            'filters' => [
                'q' => $search,
                'mapel_id' => $mapelId,
                'tingkatan' => $tingkatan,
            ],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', QuestionBank::class);

        $mapels = MataPelajaran::query()->orderBy('nama_mapel')->get(['skagamap_id', 'nama_mapel', 'kode_mapel']);

        return view('admin.question-banks.create', [
            'mapels' => $mapels,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', QuestionBank::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:60', 'alpha_dash', 'unique:question_banks,code'],
            'title' => ['required', 'string', 'max:255'],
            'skagamap_mapel_id' => ['nullable', 'integer'],
            'tingkatan' => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_shared' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $bank = QuestionBank::create([
            'code' => strtoupper($validated['code']),
            'title' => $validated['title'],
            'skagamap_mapel_id' => $validated['skagamap_mapel_id'] ?? null,
            'tingkatan' => $validated['tingkatan'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_shared' => $request->boolean('is_shared'),
            'is_active' => $request->boolean('is_active', true),
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);

        return redirect()
            ->route('admin.question-banks.show', $bank)
            ->with('success', 'Bank soal berhasil dibuat. Silakan tambahkan butir soal secara manual atau import dari Word (.docx).');
    }

    public function show(Request $request, QuestionBank $questionBank): View
    {
        Gate::authorize('view', $questionBank);

        $questionBank->load(['mapel:skagamap_id,nama_mapel,kode_mapel', 'creator:id,name']);

        $typeFilter = $request->query('type');
        $questions = $questionBank->questions()
            ->with('options')
            ->when($typeFilter, fn ($q) => $q->where('type', $typeFilter))
            ->get();

        return view('admin.question-banks.show', [
            'bank' => $questionBank,
            'questions' => $questions,
            'typeFilter' => $typeFilter,
        ]);
    }

    public function edit(QuestionBank $questionBank): View
    {
        Gate::authorize('update', $questionBank);

        $mapels = MataPelajaran::query()->orderBy('nama_mapel')->get(['skagamap_id', 'nama_mapel', 'kode_mapel']);

        return view('admin.question-banks.edit', [
            'bank' => $questionBank,
            'mapels' => $mapels,
        ]);
    }

    public function update(Request $request, QuestionBank $questionBank): RedirectResponse
    {
        Gate::authorize('update', $questionBank);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:60', 'alpha_dash', Rule::unique('question_banks', 'code')->ignore($questionBank->id)],
            'title' => ['required', 'string', 'max:255'],
            'skagamap_mapel_id' => ['nullable', 'integer'],
            'tingkatan' => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_shared' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $questionBank->update([
            'code' => strtoupper($validated['code']),
            'title' => $validated['title'],
            'skagamap_mapel_id' => $validated['skagamap_mapel_id'] ?? null,
            'tingkatan' => $validated['tingkatan'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_shared' => $request->boolean('is_shared'),
            'is_active' => $request->boolean('is_active'),
            'updated_by' => $request->user()?->id,
        ]);

        return redirect()
            ->route('admin.question-banks.show', $questionBank)
            ->with('success', 'Metadata bank soal berhasil diperbarui.');
    }

    public function destroy(QuestionBank $questionBank): RedirectResponse
    {
        Gate::authorize('delete', $questionBank);

        Storage::disk('public')->deleteDirectory("cbt/questions/{$questionBank->id}");
        $questionBank->delete();

        return redirect()
            ->route('admin.question-banks.index')
            ->with('success', 'Bank soal beserta seluruh butir soalnya telah dihapus.');
    }
}
