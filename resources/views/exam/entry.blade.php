@extends('layouts.minimal')

@section('title', 'Gerbang Ujian Siswa — ' . config('app.name'))

@section('content')
<header class="bg-academic-950 text-white border-b border-academic-800">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <span class="inline-flex h-7 w-7 items-center justify-center bg-amber-500 text-academic-950 text-xs font-bold tracking-wider">
                CBT
            </span>
            <span class="text-sm font-semibold tracking-wide">GERBANG UJIAN PESERTA</span>
        </div>
        <span class="text-xs uppercase tracking-wider {{ ($package?->isMandiri() && ! $package?->require_exam_browser) ? 'text-amber-300' : 'text-emerald-400' }} font-semibold">
            {{ ($package?->isMandiri() && ! $package?->require_exam_browser) ? 'Mode Ujian Mandiri Guru' : 'Browser Ujian Terverifikasi' }}
        </span>
    </div>
</header>

<div class="flex-1 max-w-4xl w-full mx-auto px-4 sm:px-6 py-10 space-y-6">
    @if (session('error'))
        <div class="border-l-4 border-rose-600 bg-rose-50 border-y border-r border-rose-200 px-4 py-3 text-sm text-rose-900">
            {{ session('error') }}
        </div>
    @endif

    <div class="bg-white border border-slate-300">
        <div class="px-6 py-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-academic-700">Konfirmasi Identitas &amp; Paket Ujian</p>
                <h1 class="mt-1 text-xl font-semibold text-slate-900">
                    {{ $package?->title ?? ($examContext['mapel_nama'] ?? $schedule?->mapel_nama ?? 'Sesi Ujian CBT') }}
                </h1>
            </div>
            @if ($package || ! empty($examContext['cbt_exam_code'] ?? $schedule?->cbt_exam_code))
                <div class="text-left sm:text-right">
                    <span class="block text-[11px] uppercase tracking-wider text-slate-500">Kode Paket</span>
                    <span class="font-mono text-sm font-semibold text-academic-900">
                        {{ $package?->code ?? ($examContext['cbt_exam_code'] ?? $schedule?->cbt_exam_code) }}
                    </span>
                </div>
            @endif
        </div>

        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <tbody class="divide-y divide-slate-200">
                <tr>
                    <th class="w-48 bg-slate-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Nama Peserta</th>
                    <td class="px-6 py-3 font-medium text-slate-900">{{ $student?->nama ?? $user?->name }}</td>
                </tr>
                <tr>
                    <th class="bg-slate-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">NIS</th>
                    <td class="px-6 py-3 font-mono text-slate-800">{{ $student?->nis ?? '-' }}</td>
                </tr>
                <tr>
                    <th class="bg-slate-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Kelas &amp; Ruang</th>
                    <td class="px-6 py-3 text-slate-800">
                        {{ $student?->kelas_nama ?? '-' }}
                        @if ($student?->room_nama)
                            &mdash; {{ $student->room_nama }}
                        @endif
                    </td>
                </tr>
                <tr>
                    <th class="bg-slate-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Sesi &amp; Jadwal</th>
                    <td class="px-6 py-3 text-slate-800 tabular-nums">
                        @if ($package && $package->isMandiri())
                            Jadwal Mandiri Guru
                            &middot; {{ $package->starts_at?->format('d M Y H:i') }} &ndash; {{ $package->ends_at?->format('d M Y H:i') }} WITA
                        @else
                            {{ $examContext['exam_session_nama'] ?? '-' }}
                            @if (! empty($examContext['exam_date'] ?? $schedule?->exam_date))
                                &middot; {{ $examContext['exam_date'] ?? $schedule?->exam_date?->format('Y-m-d') }}
                                ({{ $examContext['start_time'] ?? $schedule?->start_time ?? '-' }} &ndash; {{ $examContext['end_time'] ?? $schedule?->end_time ?? '-' }} WITA)
                            @endif
                        @endif
                    </td>
                </tr>
                @if ($package)
                    <tr>
                        <th class="bg-slate-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Durasi &amp; Jumlah Soal</th>
                        <td class="px-6 py-3 text-slate-900 tabular-nums">
                            <strong>{{ $package->duration_minutes }} menit</strong>
                            &middot; <strong>{{ $package->totalAvailableQuestions() }}</strong> butir soal
                            <span class="text-slate-500 text-xs ml-2">({{ $package->modeLabel() }})</span>
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>

        @if ($package && $package->instructions)
            <div class="px-6 py-4 border-t border-slate-200 bg-white">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-700">Petunjuk Pengerjaan</p>
                <div class="mt-2 text-sm text-slate-700 whitespace-pre-line leading-relaxed">{{ $package->instructions }}</div>
            </div>
        @endif

        @if (! $package)
            <div class="px-6 py-4 border-t border-amber-200 bg-amber-50 text-xs text-amber-900">
                Paket ujian untuk jadwal ini belum ditautkan oleh proktor/guru. Silakan hubungi pengawas ruang.
            </div>
        @endif

        <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                @if ($package?->isMandiri() || ! empty($isMandiriEntry))
                    <a href="{{ route('exam.portal') }}"
                       class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-700 hover:bg-slate-100">
                        &larr; Daftar Ujian Mandiri
                    </a>
                @else
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-700 hover:bg-slate-100 cursor-pointer">
                            Keluar Sesi
                        </button>
                    </form>
                @endif
            </div>

            @if ($package)
                @if ($attempt && $attempt->isFinished())
                    <a href="{{ route('exam.attempts.result', $attempt) }}"
                       class="bg-emerald-700 text-white px-6 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-emerald-800">
                        Lihat Bukti / Hasil Ujian &rarr;
                    </a>
                @else
                    <form method="POST" action="{{ route('exam.start') }}">
                        @csrf
                        <input type="hidden" name="exam_package_id" value="{{ $package->id }}">
                        <button type="submit"
                                class="bg-academic-950 text-white px-6 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                            {{ $attempt ? 'Lanjutkan Ujian' : 'Mulai Kerjakan Ujian' }} &rarr;
                        </button>
                    </form>
                @endif
            @endif
        </div>
    </div>
</div>
@if ($package && $package->require_exam_browser)
<script>
    if (window.AndroidExamBridge && typeof window.AndroidExamBridge.enterExamMode === 'function') {
        window.AndroidExamBridge.enterExamMode();
    }
</script>
@endif
@endsection
