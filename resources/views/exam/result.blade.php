@extends('layouts.minimal')

@section('title', 'Ujian Selesai — ' . $package->title)

@section('content')
<header class="bg-academic-950 text-white border-b border-academic-800">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <span class="inline-flex h-7 w-7 items-center justify-center bg-amber-500 text-academic-950 text-xs font-bold tracking-wider">
                CBT
            </span>
            <span class="text-sm font-semibold tracking-wide">BUKTI PENYELESAIAN UJIAN</span>
        </div>
        <span class="text-xs uppercase tracking-wider text-emerald-400 font-semibold">
            Jawaban Tersimpan
        </span>
    </div>
</header>

<div class="flex-1 max-w-4xl w-full mx-auto px-4 sm:px-6 py-10 space-y-6">
    <div class="bg-white border border-slate-300">
        <div class="px-6 py-5 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-emerald-700">
                    {{ $attempt->status === \App\Models\ExamAttempt::STATUS_TIMED_OUT ? 'Dikumpulkan Otomatis (Waktu Habis)' : 'Dikumpulkan oleh Peserta' }}
                </p>
                <h1 class="mt-1 text-xl font-semibold text-slate-900">{{ $package->title }}</h1>
            </div>
            <span class="border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-emerald-900">
                Selesai
            </span>
        </div>

        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <tbody class="divide-y divide-slate-200">
                <tr>
                    <th class="w-48 bg-slate-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Nama Peserta</th>
                    <td class="px-6 py-3 font-medium text-slate-900">{{ $student?->nama ?? $user?->name }}</td>
                </tr>
                <tr>
                    <th class="bg-slate-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">NIS / Kelas</th>
                    <td class="px-6 py-3 text-slate-800">{{ $student?->nis ?? '-' }} &middot; {{ $student?->kelas_nama ?? '-' }}</td>
                </tr>
                <tr>
                    <th class="bg-slate-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Waktu Mulai &amp; Selesai</th>
                    <td class="px-6 py-3 text-slate-800 tabular-nums">
                        {{ $attempt->started_at?->format('d M Y H:i:s') }} &ndash; {{ $attempt->submitted_at?->format('H:i:s') }} WITA
                    </td>
                </tr>
                <tr>
                    <th class="bg-slate-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Ringkasan Jawaban</th>
                    <td class="px-6 py-3 text-slate-900 tabular-nums">
                        <strong>{{ $answeredCount }}</strong> dari <strong>{{ $totalQuestions }}</strong> soal terjawab
                    </td>
                </tr>
                @if ($package->show_score_after_submit)
                    <tr>
                        <th class="bg-slate-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Nilai Akhir</th>
                        <td class="px-6 py-3">
                            <span class="text-2xl font-bold tabular-nums text-academic-950">
                                {{ number_format((float) $attempt->final_score, 2) }}
                            </span>
                            @if ($hasEssay)
                                <span class="ml-2 text-xs text-amber-800">(Nilai sementara — soal esai menunggu koreksi guru)</span>
                            @endif
                        </td>
                    </tr>
                @else
                    <tr>
                        <th class="bg-slate-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status Nilai</th>
                        <td class="px-6 py-3 text-slate-600 text-xs">
                            Nilai tidak ditampilkan langsung sesuai pengaturan paket ujian. Silakan tunggu rekap resmi dari guru/panitia.
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>

        <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-4">
            @if ($attempt->package?->isMandiri())
                <a href="{{ route('exam.portal') }}" class="text-xs font-semibold text-academic-800 hover:underline">
                    &larr; Kembali ke Portal Ujian Mandiri
                </a>
            @else
                <a href="{{ config('cbt.skagamap_base_url') }}" class="text-xs font-semibold text-academic-800 hover:underline">
                    &larr; Kembali ke SkagaMap
                </a>
            @endif
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="bg-academic-950 text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                    Keluar Sesi
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
