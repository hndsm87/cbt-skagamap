@extends('layouts.app')

@section('title', 'Koreksi Jawaban & Esai — ' . ($attempt->student?->nama ?? $attempt->user?->name))

@section('content')
<div class="max-w-5xl space-y-6">
    <div class="pb-4 border-b border-slate-300 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-academic-700">Koreksi &amp; Lembar Jawaban Peserta</p>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">
                {{ $attempt->student?->nama ?? $attempt->user?->name }}
                <span class="text-base font-mono text-slate-500">({{ $attempt->student?->nis ?? '-' }})</span>
            </h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ $attempt->package?->title }} &middot; Kelas {{ $attempt->student?->kelas_nama ?? '-' }}
            </p>
        </div>

        <a href="{{ route('admin.monitoring.index', ['exam_package_id' => $attempt->exam_package_id]) }}"
           class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-700 hover:bg-slate-100">
            &larr; Kembali ke Monitoring
        </a>
    </div>

    {{-- Ringkasan Skor --}}
    <section class="bg-white border border-slate-300 grid grid-cols-2 sm:grid-cols-4 divide-x divide-y sm:divide-y-0 divide-slate-200">
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Skor Objektif</p>
            <p class="mt-1 text-xl font-semibold text-slate-900 tabular-nums">{{ number_format((float) $attempt->objective_score, 2) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Skor Esai</p>
            <p class="mt-1 text-xl font-semibold text-slate-900 tabular-nums">{{ number_format((float) $attempt->essay_score, 2) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Bobot Maksimal</p>
            <p class="mt-1 text-xl font-semibold text-slate-900 tabular-nums">{{ number_format((float) $attempt->max_score, 2) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Nilai Akhir (0&ndash;100)</p>
            <p class="mt-1 text-2xl font-bold text-academic-950 tabular-nums">
                {{ $attempt->final_score !== null ? number_format((float) $attempt->final_score, 2) : '-' }}
            </p>
        </div>
    </section>

    <form method="POST" action="{{ route('admin.monitoring.grade.save', $attempt) }}" class="space-y-4">
        @csrf

        <div class="bg-white border border-slate-300 divide-y divide-slate-200">
            @foreach ($items as $item)
                @php
                    $q = $item['question'];
                    $ans = $item['answer'];
                    $payload = is_array($ans?->answer) ? $ans->answer : [];
                @endphp
                <div class="p-6 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-200">
                        <div class="flex items-center gap-3">
                            <span class="bg-academic-950 text-white px-2.5 py-0.5 text-xs font-semibold tabular-nums">
                                No. {{ $item['number'] }}
                            </span>
                            <span class="border border-slate-300 bg-slate-50 px-2 py-0.5 text-[11px] font-semibold uppercase text-slate-700">
                                {{ $q->typeLabel() }}
                            </span>
                            <span class="text-xs text-slate-500 tabular-nums">Bobot Maks: {{ number_format((float) $q->weight, 2) }}</span>
                        </div>

                        @if ($q->type !== \App\Models\Question::TYPE_ESAI)
                            <span class="text-xs font-semibold {{ $ans?->is_correct ? 'text-emerald-800' : 'text-rose-700' }}">
                                {{ $ans?->is_correct ? 'Benar (' . number_format((float) $ans?->score, 2) . ')' : 'Salah (0.00)' }}
                            </span>
                        @endif
                    </div>

                    <div class="math-content text-sm text-slate-900">
                        {!! $q->content !!}
                    </div>

                    @if ($q->type === \App\Models\Question::TYPE_PG || $q->type === \App\Models\Question::TYPE_PG_KOMPLEKS)
                        @php
                            $picked = $q->type === \App\Models\Question::TYPE_PG
                                ? ($payload['selected'] ?? '-')
                                : (implode(', ', (array) ($payload['selected'] ?? [])) ?: '-');
                        @endphp
                        <div class="text-xs bg-slate-50 border border-slate-200 px-4 py-2.5 flex flex-wrap gap-6">
                            <span>Jawaban Siswa: <strong class="font-mono text-slate-900">{{ $picked }}</strong></span>
                            <span>Kunci: <strong class="font-mono text-emerald-800">{{ implode(', ', (array) ($q->answer_key ?? [])) }}</strong></span>
                        </div>
                    @elseif ($q->type === \App\Models\Question::TYPE_ISIAN)
                        <div class="text-xs bg-slate-50 border border-slate-200 px-4 py-2.5 space-y-1">
                            <div>Jawaban Siswa: <strong class="text-slate-900">{{ $payload['text'] ?? '-' }}</strong></div>
                            <div>Kunci Diterima: <strong class="text-emerald-800">{{ implode(' ; ', (array) ($q->answer_key ?? [])) }}</strong></div>
                        </div>
                    @else
                        <div class="space-y-3 bg-slate-50 border border-slate-200 p-4">
                            <div>
                                <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500">Jawaban Uraian Siswa</span>
                                <div class="mt-1 text-sm text-slate-900 whitespace-pre-line bg-white border border-slate-200 p-3">
                                    {{ trim((string) ($payload['text'] ?? '')) !== '' ? $payload['text'] : '(Tidak dijawab)' }}
                                </div>
                            </div>

                            @if (! empty($q->answer_key))
                                <div class="text-xs text-slate-700">
                                    <span class="font-semibold uppercase tracking-wider text-slate-600">Rubrik / Kunci Referensi:</span>
                                    {{ implode(' ; ', (array) $q->answer_key) }}
                                </div>
                            @endif

                            <div class="pt-2 flex items-center gap-3">
                                <label for="essay-{{ $q->id }}" class="text-xs font-semibold uppercase tracking-wider text-slate-800">
                                    Berikan Skor (0 &ndash; {{ number_format((float) $q->weight, 2) }}):
                                </label>
                                <input id="essay-{{ $q->id }}"
                                       type="number"
                                       step="0.01"
                                       min="0"
                                       max="{{ $q->weight }}"
                                       name="essay_scores[{{ $q->id }}]"
                                       value="{{ $ans?->score !== null ? $ans->score : '' }}"
                                       placeholder="0.00"
                                       class="w-28 border border-slate-300 bg-white px-3 py-1.5 text-sm font-mono tabular-nums focus:border-academic-800 focus:outline-none">
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="flex justify-end">
            <button type="submit" class="bg-academic-950 text-white px-6 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                Simpan Koreksi Esai &amp; Hitung Ulang Nilai
            </button>
        </div>
    </form>
</div>
@endsection
