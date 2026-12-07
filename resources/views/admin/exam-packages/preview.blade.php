@extends('layouts.app')

@section('title', 'Pratinjau Audit Soal — ' . $package->title)

@section('content')
@php
    $missingKeysCount = $questions->filter(function ($q): bool {
        if ($q->type === \App\Models\Question::TYPE_ESAI) {
            return false;
        }

        return empty($q->answer_key);
    })->count();
@endphp

<div class="space-y-6">
    <div class="pb-4 border-b border-slate-300 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-academic-700">
                <a href="{{ route('admin.exam-packages.show', $package) }}" class="hover:underline">{{ $package->code }}</a>
                <span class="text-slate-400">/</span>
                <span>Pratinjau Audit Panitia</span>
            </div>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $package->title }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ $package->mapel?->nama_mapel ?? 'Mapel Umum' }}
                &middot; Penyusun: <strong>{{ $package->creator?->name ?? '-' }}</strong>
                &middot; Durasi: <strong>{{ $package->duration_minutes }} menit</strong>
                &middot; Total Soal: <strong class="tabular-nums {{ $questions->isEmpty() ? 'text-rose-700' : 'text-emerald-800' }}">{{ $questions->count() }} butir</strong>
            </p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ config('cbt.skagamap_base_url') }}/exam/schedules"
               class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-800 hover:bg-slate-100">
                &larr; Jadwal SkagaMap
            </a>
            <a href="{{ route('admin.exam-packages.show', $package) }}"
               class="bg-academic-950 text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800">
                Detail Paket
            </a>
        </div>
    </div>

    @if (! $showAnswerKeys)
        <div class="border-l-4 border-academic-800 bg-academic-50 border-y border-r border-slate-300 px-4 py-3 text-xs text-slate-700 flex flex-wrap items-center justify-between gap-2">
            <span>
                <strong>Mode Audit Panitia:</strong> Isi kunci jawaban disembunyikan demi kerahasiaan soal; halaman ini menampilkan keterbacaan soal serta status kelengkapan kunci.
            </span>
            @if ($missingKeysCount > 0)
                <span class="border border-rose-300 bg-rose-50 px-2.5 py-0.5 font-semibold text-rose-800">
                    {{ $missingKeysCount }} soal belum memiliki kunci!
                </span>
            @endif
        </div>
    @endif

    @if ($questions->isEmpty())
        <div class="border-l-4 border-rose-600 bg-rose-50 border-y border-r border-rose-200 p-6 text-sm text-rose-900">
            <strong>Paket Ujian Kosong!</strong> Belum ada butir soal pada bank soal yang ditautkan ke paket ini. Guru penyusun wajib mengisi atau mengimpor soal terlebih dahulu sebelum ujian dimulai.
        </div>
    @else
        <div class="bg-white border border-slate-300 divide-y divide-slate-200">
            @foreach ($questions as $index => $question)
                @php
                    $hasKey = ! empty($question->answer_key);
                    $isEssay = $question->type === \App\Models\Question::TYPE_ESAI;
                @endphp
                <article class="p-6 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-200">
                        <div class="flex items-center gap-3">
                            <span class="bg-academic-950 text-white px-2.5 py-0.5 text-xs font-semibold tabular-nums">
                                No. {{ $index + 1 }}
                            </span>
                            <span class="border border-slate-300 bg-slate-50 px-2 py-0.5 text-[11px] font-semibold uppercase text-slate-700">
                                {{ $question->typeLabel() }}
                            </span>
                            <span class="text-xs text-slate-500 tabular-nums">Bobot: {{ number_format((float) $question->weight, 2) }}</span>
                        </div>

                        <div>
                            @if ($isEssay)
                                <span class="border border-slate-300 bg-slate-50 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                                    Koreksi Manual
                                </span>
                            @elseif ($hasKey)
                                <span class="border border-emerald-300 bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                                    Kunci Terpasang
                                </span>
                            @else
                                <span class="border border-rose-300 bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-800">
                                    Kunci Belum Diisi
                                </span>
                            @endif
                        </div>
                    </div>

                    @if ($question->image_path)
                        <div>
                            <img src="{{ Storage::disk('public')->url($question->image_path) }}" alt="Gambar soal" class="max-h-64 border border-slate-200">
                        </div>
                    @endif

                    <div class="math-content text-sm text-slate-900 leading-relaxed">
                        {!! $question->content !!}
                    </div>

                    @if (in_array($question->type, [\App\Models\Question::TYPE_PG, \App\Models\Question::TYPE_PG_KOMPLEKS], true))
                        <table class="w-full border border-slate-200 divide-y divide-slate-200 text-xs">
                            <tbody class="divide-y divide-slate-200">
                                @foreach ($question->options as $option)
                                    @php
                                        $highlightCorrect = $showAnswerKeys && $option->is_correct;
                                    @endphp
                                    <tr class="{{ $highlightCorrect ? 'bg-emerald-50/80' : 'bg-white' }}">
                                        <td class="w-10 px-3 py-2 font-mono font-bold text-slate-700 align-top">{{ $option->label }}.</td>
                                        <td class="px-3 py-2 math-content text-slate-800 align-top">{!! $option->content !!}</td>
                                        @if ($showAnswerKeys)
                                            <td class="w-20 px-3 py-2 text-right font-semibold text-emerald-800 align-top">
                                                {{ $option->is_correct ? 'Kunci' : '' }}
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @elseif ($showAnswerKeys)
                        <div class="border-l-4 border-emerald-600 bg-emerald-50 px-4 py-2 text-xs text-emerald-950">
                            <span class="font-semibold uppercase tracking-wider">Kunci / Rubrik:</span>
                            <span class="ml-1 math-content">{{ implode(' ; ', $question->answer_key ?? []) ?: '-' }}</span>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</div>
@endsection
