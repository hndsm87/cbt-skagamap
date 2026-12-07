@extends('layouts.minimal')

@section('title', 'Portal Ujian Mandiri Siswa — ' . config('app.name'))

@section('content')
<header class="bg-academic-950 text-white border-b border-academic-800">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center bg-amber-500 text-academic-950 text-xs font-bold tracking-wider">
                CBT
            </span>
            <span class="text-sm font-semibold tracking-wide truncate">PORTAL UJIAN MANDIRI SISWA</span>
        </div>

        <div class="flex items-center gap-4 shrink-0 text-xs">
            <a href="{{ config('cbt.skagamap_base_url') }}/student/dashboard"
               class="text-slate-300 hover:text-white">
                Dashboard SkagaMap
            </a>
            <form method="POST" action="{{ route('logout') }}" class="inline">
                @csrf
                <button type="submit" class="border border-academic-700 bg-academic-900 px-3 py-1.5 font-semibold uppercase tracking-wider text-slate-200 hover:bg-academic-800 cursor-pointer">
                    Keluar
                </button>
            </form>
        </div>
    </div>
</header>

<div class="flex-1 max-w-5xl w-full mx-auto px-4 sm:px-6 py-8 space-y-6">
    @if (session('error'))
        <div class="border-l-4 border-rose-600 bg-rose-50 border-y border-r border-rose-200 px-4 py-3 text-sm text-rose-900">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="border-l-4 border-rose-600 bg-rose-50 border-y border-r border-rose-200 px-4 py-3 text-sm text-rose-900">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- Identitas Peserta --}}
    <section class="bg-white border border-slate-300 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <p class="text-[11px] font-semibold uppercase tracking-widest text-academic-700">Peserta Didik Aktif</p>
            <h1 class="mt-1 text-xl font-semibold text-slate-900">{{ $student?->nama ?? $user?->name }}</h1>
            <p class="mt-0.5 text-xs text-slate-600">
                NIS: <span class="font-mono font-semibold text-slate-800">{{ $student?->nis ?? '-' }}</span>
                &middot;
                Kelas: <span class="font-semibold text-slate-800">{{ $student?->kelas_nama ?? '-' }}</span>
            </p>
        </div>

        <div class="text-left sm:text-right text-xs">
            <span class="block text-[11px] uppercase tracking-wider text-slate-500">Status Perangkat</span>
            @if ($browserAllowed)
                <span class="inline-block mt-1 border border-emerald-300 bg-emerald-50 px-2.5 py-0.5 font-semibold text-emerald-800">
                    Siap Mengakses Ujian Mandiri
                </span>
            @else
                <span class="inline-block mt-1 border border-amber-300 bg-amber-50 px-2.5 py-0.5 font-semibold text-amber-800">
                    Browser Reguler (Paket Tertentu Wajib ExamBrowser)
                </span>
            @endif
        </div>
    </section>

    {{-- Daftar Ujian Mandiri Guru --}}
    <section class="bg-white border border-slate-300">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-900">Daftar Ujian / Kuis Mandiri Guru</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Masukkan token / password dari guru mata pelajaran untuk membuka paket ujian yang sedang dijadwalkan untuk kelas atau akun Anda.
                </p>
            </div>
            <span class="text-xs font-semibold text-slate-600 tabular-nums">{{ $items->count() }} paket</span>
        </div>

        <div class="divide-y divide-slate-200">
            @forelse ($items as $item)
                @php
                    /** @var \App\Models\ExamPackage $pkg */
                    $pkg = $item['package'];
                    $attempt = $item['attempt'];
                    $windowStatus = $item['window_status'];
                    $isUnlocked = $item['is_unlocked'];
                    $browserBlocked = $item['browser_blocked'];
                    $isHighlighted = $highlightCode !== '' && strtoupper($pkg->code) === $highlightCode;
                @endphp
                <div class="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 {{ $isHighlighted ? 'bg-amber-50/70' : 'hover:bg-slate-50' }}">
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2 text-[11px]">
                            <span class="font-mono font-semibold border border-slate-300 bg-slate-50 px-2 py-0.5 text-slate-800">{{ $pkg->code }}</span>
                            @if ($attempt && $attempt->isFinished())
                                <span class="border border-emerald-300 bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-800">Selesai Dikerjakan</span>
                            @elseif ($attempt && $attempt->status === \App\Models\ExamAttempt::STATUS_IN_PROGRESS)
                                <span class="border border-amber-300 bg-amber-50 px-2 py-0.5 font-semibold text-amber-800">Sedang Berlangsung</span>
                            @elseif ($windowStatus === 'open')
                                <span class="border border-academic-300 bg-academic-50 px-2 py-0.5 font-semibold text-academic-900">Jadwal Dibuka</span>
                            @elseif ($windowStatus === 'upcoming')
                                <span class="border border-slate-300 bg-slate-100 px-2 py-0.5 font-semibold text-slate-600">Akan Datang</span>
                            @else
                                <span class="border border-slate-300 bg-slate-100 px-2 py-0.5 font-semibold text-slate-500">Jadwal Ditutup</span>
                            @endif

                            @if ($pkg->require_exam_browser)
                                <span class="border border-rose-200 bg-rose-50 px-2 py-0.5 font-semibold text-rose-800">Wajib ExamBrowser</span>
                            @endif
                        </div>

                        <h3 class="text-base font-semibold text-slate-900">{{ $pkg->title }}</h3>

                        <div class="text-xs text-slate-600 flex flex-wrap gap-x-4 gap-y-1 tabular-nums">
                            <span>Mapel: <strong class="text-slate-800">{{ $pkg->mapel?->nama_mapel ?? '-' }}</strong></span>
                            <span>Guru: <strong class="text-slate-800">{{ $pkg->creator?->name ?? '-' }}</strong></span>
                            <span>Durasi: <strong class="text-slate-800">{{ $pkg->duration_minutes }} menit</strong> ({{ $pkg->totalAvailableQuestions() }} soal)</span>
                            <span>Jadwal: <strong class="text-slate-800">{{ $pkg->starts_at?->format('d M H:i') }} &ndash; {{ $pkg->ends_at?->format('d M H:i') }} WITA</strong></span>
                        </div>
                    </div>

                    <div class="shrink-0">
                        @if ($attempt && $attempt->isFinished())
                            <a href="{{ route('exam.attempts.result', $attempt) }}"
                               class="inline-block border border-emerald-700 bg-emerald-700 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-white hover:bg-emerald-800">
                                Lihat Hasil &rarr;
                            </a>
                        @elseif ($browserBlocked)
                            <span class="inline-block border border-rose-300 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-800">
                                Buka dari Aplikasi ExamBrowser / SEB
                            </span>
                        @elseif ($windowStatus !== 'open' && ! $attempt)
                            <span class="inline-block border border-slate-300 bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-500">
                                {{ $windowStatus === 'upcoming' ? 'Belum Dibuka' : 'Waktu Berakhir' }}
                            </span>
                        @elseif ($isUnlocked)
                            <a href="{{ route('exam.entry', ['exam_package_id' => $pkg->id]) }}"
                               class="inline-block bg-academic-950 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-white hover:bg-academic-800">
                                {{ $attempt ? 'Lanjutkan Ujian' : 'Masuk Ujian' }} &rarr;
                            </a>
                        @else
                            <form method="POST" action="{{ route('exam.portal.unlock', $pkg) }}" class="flex items-center gap-2">
                                @csrf
                                <input type="text" name="token" required maxlength="32"
                                       placeholder="Token / Password Guru"
                                       class="w-44 border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 focus:border-academic-800 focus:outline-none">
                                <button type="submit"
                                        class="bg-academic-950 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-white hover:bg-academic-800 cursor-pointer">
                                    Buka &rarr;
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="px-6 py-12 text-center text-sm text-slate-500">
                    Belum ada ujian atau kuis mandiri aktif untuk kelas atau akun Anda saat ini.
                </div>
            @endforelse
        </div>
    </section>
</div>
@endsection
