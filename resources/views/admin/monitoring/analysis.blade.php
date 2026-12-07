@extends('layouts.app')

@section('title', 'Analisis Butir Soal — ' . $package->title)

@section('content')
<div class="space-y-6">
    <div class="pb-4 border-b border-slate-300 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-academic-700">
                <a href="{{ route('admin.exam-packages.show', $package) }}" class="hover:underline">{{ $package->code }}</a>
                <span class="text-slate-400">/</span>
                <span>Analisis Butir Soal</span>
            </div>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $package->title }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                Evaluasi tingkat kesukaran (P), daya beda (D), dan distribusi jawaban peserta.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('admin.monitoring.export-excel', ['exam_package_id' => $package->id]) }}"
               class="bg-emerald-700 text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-emerald-800">
                Export Excel (+ Analisis)
            </a>
            <a href="{{ route('admin.monitoring.index', ['exam_package_id' => $package->id]) }}"
               class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-700 hover:bg-slate-100">
                Monitoring
            </a>
        </div>
    </div>

    {{-- Ringkasan Statistik Paket --}}
    <section class="bg-white border border-slate-300 grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-slate-200">
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Peserta Selesai (N)</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($analysis['attempt_count']) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Rata-rata Nilai</p>
            <p class="mt-1 text-2xl font-semibold text-academic-900 tabular-nums">{{ number_format($analysis['average_score'], 2) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Nilai Tertinggi</p>
            <p class="mt-1 text-2xl font-semibold text-emerald-700 tabular-nums">{{ number_format($analysis['highest_score'], 2) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Nilai Terendah</p>
            <p class="mt-1 text-2xl font-semibold text-rose-700 tabular-nums">{{ number_format($analysis['lowest_score'], 2) }}</p>
        </div>
    </section>

    <div class="bg-white border border-slate-300 overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 font-semibold uppercase tracking-wider text-slate-600">
                <tr>
                    <th class="px-4 py-3 text-left">No &amp; Tipe</th>
                    <th class="px-4 py-3 text-left">Cuplikan Butir Soal</th>
                    <th class="px-4 py-3 text-right">Penjawab</th>
                    <th class="px-4 py-3 text-right">Benar</th>
                    <th class="px-4 py-3 text-left">Tingkat Kesukaran (P)</th>
                    <th class="px-4 py-3 text-left">Daya Beda (D)</th>
                    <th class="px-4 py-3 text-left">Sebaran Opsi (A/B/C/D/E)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 bg-white">
                @forelse ($analysis['items'] as $item)
                    @php
                        $q = $item['question'];
                        $dist = $item['option_distribution'];
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="font-mono font-bold text-slate-900">#{{ $item['number'] }}</span>
                            <span class="ml-1 text-[11px] uppercase text-slate-500">{{ $q->type }}</span>
                        </td>
                        <td class="px-4 py-3 max-w-xs text-slate-800">
                            {{ $item['snippet'] ?: '(Stimulus gambar)' }}
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $item['respondents'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums font-semibold text-emerald-800">{{ $item['correct_count'] }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="font-mono font-semibold text-slate-900">{{ number_format($item['difficulty'], 2) }}</span>
                            <span class="ml-1.5 border border-slate-300 bg-slate-50 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-slate-700">
                                {{ $item['difficulty_label'] }}
                            </span>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="font-mono font-semibold text-slate-900">
                                {{ $item['discrimination'] !== null ? number_format($item['discrimination'], 2) : '-' }}
                            </span>
                            <span class="ml-1.5 border border-slate-300 bg-slate-50 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-slate-700">
                                {{ $item['discrimination_label'] }}
                            </span>
                        </td>
                        <td class="px-4 py-3 font-mono text-[11px] text-slate-600 whitespace-nowrap">
                            @if (in_array($q->type, [\App\Models\Question::TYPE_PG, \App\Models\Question::TYPE_PG_KOMPLEKS], true))
                                A:{{ $dist['A'] }} B:{{ $dist['B'] }} C:{{ $dist['C'] }} D:{{ $dist['D'] }} E:{{ $dist['E'] }} (0:{{ $dist['EMPTY'] }})
                            @else
                                Rata-rata skor: {{ number_format($item['avg_item_score'], 2) }} / {{ number_format((float) $q->weight, 2) }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">
                            Belum ada peserta yang menyelesaikan paket ujian ini untuk dianalisis.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
