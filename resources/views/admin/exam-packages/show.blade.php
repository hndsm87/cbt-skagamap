@extends('layouts.app')

@section('title', $package->title . ' — ' . config('app.name'))

@section('content')
<div class="space-y-8">
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4 pb-5 border-b border-slate-300">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-academic-700">
                <a href="{{ route('admin.exam-packages.index') }}" class="hover:underline">Paket Ujian</a>
                <span class="text-slate-400">/</span>
                <span class="font-mono">{{ $package->code }}</span>
            </div>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">{{ $package->title }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ $package->mapel?->nama_mapel ?? 'Mapel Umum' }}
                &middot;
                @if ($package->isMandiri())
                    <span class="font-semibold text-amber-800">Jadwal Mandiri Guru</span>
                @else
                    {{ $package->examSession?->nama_ujian ?? 'Semua Sesi' }}
                @endif
                &middot; {{ $package->modeLabel() }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if (auth()->user()->hasAnyRole(['superadmin', 'admin', 'panitia_ujian']) || (auth()->user()->isTeacher() && (int) $package->created_by === (int) auth()->id()))
                <a href="{{ route('admin.exam-packages.preview', $package) }}"
                   class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-800 hover:bg-slate-100">
                    Pratinjau Soal
                </a>
            @endif
            <a href="{{ route('admin.monitoring.index', ['exam_package_id' => $package->id]) }}"
               class="border border-academic-800 bg-academic-50 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-academic-950 hover:bg-academic-100">
                Monitoring Peserta
            </a>
            <a href="{{ route('admin.exam-packages.analysis', $package) }}"
               class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-800 hover:bg-slate-100">
                Analisis Butir
            </a>
            <a href="{{ route('admin.monitoring.export-excel', ['exam_package_id' => $package->id]) }}"
               class="border border-emerald-700 bg-emerald-50 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-emerald-900 hover:bg-emerald-100">
                Export Excel (.xlsx)
            </a>
            @can('update', $package)
                <a href="{{ route('admin.exam-packages.edit', $package) }}"
                   class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-800 hover:bg-slate-100">
                    Ubah Paket
                </a>
            @endcan
            @can('delete', $package)
                <form method="POST" action="{{ route('admin.exam-packages.destroy', $package) }}"
                      onsubmit="return confirm('Hapus paket ujian ini?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="border border-rose-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-rose-700 hover:bg-rose-50 cursor-pointer">
                        Hapus
                    </button>
                </form>
            @endcan
        </div>
    </div>

    {{-- Ringkasan Konfigurasi Flat --}}
    <section class="bg-white border border-slate-300 grid grid-cols-2 lg:grid-cols-5 divide-x divide-y lg:divide-y-0 divide-slate-200">
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Durasi Ujian</p>
            <p class="mt-1 text-xl font-semibold text-slate-900 tabular-nums">{{ $package->duration_minutes }} Menit</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Jumlah Soal Aktif</p>
            <p class="mt-1 text-xl font-semibold text-slate-900 tabular-nums">{{ $package->totalAvailableQuestions() }} Butir</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Pengacakan</p>
            <p class="mt-1 text-sm font-semibold text-slate-900">
                {{ $package->shuffle_questions ? 'Soal Acak' : 'Soal Urut' }} &middot;
                {{ $package->shuffle_options ? 'Opsi Acak' : 'Opsi Tetap' }}
            </p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">KKM / Nilai Usai Submit</p>
            <p class="mt-1 text-sm font-semibold text-slate-900 tabular-nums">
                {{ number_format((float) $package->passing_score, 2) }} &middot;
                {{ $package->show_score_after_submit ? 'Tampil' : 'Disembunyikan' }}
            </p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Target Peserta</p>
            <p class="mt-1 text-sm font-semibold text-slate-900">
                @if ($package->isMandiri())
                    @if ($targetKelas->isNotEmpty())
                        {{ $targetKelas->pluck('nama')->implode(', ') }}
                    @endif
                    @if ($targetStudents->isNotEmpty())
                        {{ $targetKelas->isNotEmpty() ? ' + ' : '' }}{{ $targetStudents->count() }} siswa spesifik
                    @endif
                @elseif ($targetKelas->isNotEmpty())
                    {{ $targetKelas->pluck('nama')->implode(', ') }}
                @else
                    {{ $package->tingkatan ? 'Semua Kelas ' . $package->tingkatan : 'Semua Kelas' }}
                @endif
            </p>
        </div>
    </section>

    <div class="grid lg:grid-cols-12 gap-8">
        {{-- Komposisi Bank Soal --}}
        <section class="lg:col-span-5 bg-white border border-slate-300">
            <div class="px-5 py-3.5 border-b border-slate-200">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-800">Komposisi Bank Soal</h2>
            </div>
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 font-semibold uppercase tracking-wider text-slate-600">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Bank Soal</th>
                        <th class="px-4 py-2.5 text-right">Tersedia</th>
                        <th class="px-4 py-2.5 text-right">Diambil</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @foreach ($package->questionBanks as $bank)
                        <tr>
                            <td class="px-4 py-2.5">
                                <a href="{{ route('admin.question-banks.show', $bank) }}" class="font-semibold text-academic-900 hover:underline">
                                    {{ $bank->title }}
                                </a>
                                <div class="font-mono text-[11px] text-slate-500">{{ $bank->code }}</div>
                            </td>
                            <td class="px-4 py-2.5 text-right tabular-nums text-slate-600">{{ $bank->questions_count }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums font-semibold text-slate-900">
                                {{ $bank->pivot->question_count ?? 'Semua' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        @if ($package->isMandiri())
            {{-- Ringkasan Jadwal Mandiri Guru --}}
            <section class="lg:col-span-7 bg-white border border-slate-300">
                @php
                    $windowStatus = $package->scheduleWindowStatus();
                @endphp
                <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-800">Jadwal Mandiri Guru &amp; Akses Siswa</h2>
                        <p class="text-[11px] text-slate-500">Siswa dapat masuk lewat Portal Siswa SkagaMap atau login langsung di CBT, lalu memasukkan token/password di bawah.</p>
                    </div>
                    @if ($windowStatus === 'open')
                        <span class="border border-emerald-300 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800">Sedang Dibuka</span>
                    @elseif ($windowStatus === 'upcoming')
                        <span class="border border-amber-300 bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800">Akan Datang</span>
                    @else
                        <span class="border border-slate-300 bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">Sudah Ditutup</span>
                    @endif
                </div>

                <div class="p-5 space-y-5 text-xs">
                    <div class="grid sm:grid-cols-2 gap-4">
                        <div class="border border-slate-200 bg-slate-50 p-3.5">
                            <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500">Rentang Waktu Ujian</span>
                            <div class="mt-1 font-semibold text-slate-900 tabular-nums">
                                {{ $package->starts_at?->format('d M Y, H:i') ?? '-' }}
                                &ndash;
                                {{ $package->ends_at?->format('d M Y, H:i') ?? '-' }} WITA
                            </div>
                        </div>

                        <div class="border border-slate-200 bg-slate-50 p-3.5">
                            <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500">Keamanan Browser</span>
                            <div class="mt-1 font-semibold {{ $package->require_exam_browser ? 'text-academic-900' : 'text-emerald-800' }}">
                                {{ $package->require_exam_browser ? 'Wajib ExamBrowser / SEB' : 'Bebas Browser Biasa (HP / Laptop)' }}
                            </div>
                        </div>
                    </div>

                    <div class="grid sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Token / Password Mandiri</label>
                            <div class="mt-1 flex">
                                <input type="text" readonly value="{{ $package->access_token ?? '-' }}"
                                       class="block w-full border border-slate-300 bg-slate-50 px-3 py-2 font-mono text-sm font-bold text-academic-950">
                                <button type="button" onclick="navigator.clipboard?.writeText('{{ $package->access_token }}')"
                                        class="shrink-0 border border-l-0 border-slate-300 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                                    Salin
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Link Langsung Ujian Siswa</label>
                            <div class="mt-1 flex">
                                <input type="text" readonly value="{{ $package->mandiriDirectLink() }}"
                                       class="block w-full border border-slate-300 bg-slate-50 px-3 py-2 font-mono text-xs text-slate-700">
                                <button type="button" onclick="navigator.clipboard?.writeText('{{ $package->mandiriDirectLink() }}')"
                                        class="shrink-0 border border-l-0 border-slate-300 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                                    Salin
                                </button>
                            </div>
                        </div>
                    </div>

                    @if ($targetStudents->isNotEmpty())
                        <div>
                            <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-600 mb-2">
                                Siswa Spesifik / Remedial ({{ $targetStudents->count() }} siswa)
                            </h3>
                            <div class="border border-slate-200 max-h-56 overflow-y-auto">
                                <table class="min-w-full divide-y divide-slate-200 text-xs">
                                    <thead class="bg-slate-50 font-semibold uppercase tracking-wider text-slate-600">
                                        <tr>
                                            <th class="px-3 py-2 text-left">NIS</th>
                                            <th class="px-3 py-2 text-left">Nama</th>
                                            <th class="px-3 py-2 text-left">Kelas</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 bg-white">
                                        @foreach ($targetStudents as $st)
                                            <tr>
                                                <td class="px-3 py-1.5 font-mono text-slate-600">{{ $st->nis ?? '-' }}</td>
                                                <td class="px-3 py-1.5 font-medium text-slate-900">{{ $st->nama }}</td>
                                                <td class="px-3 py-1.5 text-slate-600">{{ $st->kelas_nama ?? '-' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </section>
        @else
            {{-- Mapping Langsung ke Jadwal SkagaMap (Mode Resmi) --}}
            <section class="lg:col-span-7 bg-white border border-slate-300">
                <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-800">Pemetaan Jadwal SkagaMap</h2>
                        <p class="text-[11px] text-slate-500">Jadwal yang dicentang otomatis mengirim sinyal link CBT ke SkagaMap.</p>
                    </div>
                    <span class="text-xs text-slate-500 tabular-nums">{{ count($linkedScheduleIds) }} jadwal terhubung</span>
                </div>

                <form method="POST" action="{{ route('admin.exam-packages.schedules.sync', $package) }}">
                    @csrf
                    <div class="max-h-80 overflow-y-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-xs">
                            <thead class="bg-slate-50 font-semibold uppercase tracking-wider text-slate-600">
                                <tr>
                                    <th class="w-10 px-3 py-2.5 text-center">Pilih</th>
                                    <th class="px-3 py-2.5 text-left">Tanggal &amp; Jam</th>
                                    <th class="px-3 py-2.5 text-left">Kelas</th>
                                    <th class="px-3 py-2.5 text-left">Mapel</th>
                                    <th class="px-3 py-2.5 text-left">Ruang</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                @forelse ($candidateSchedules as $sched)
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-3 py-2 text-center">
                                            <input type="checkbox" name="schedule_ids[]" value="{{ $sched->skagamap_schedule_id }}"
                                                   @checked(in_array((int) $sched->skagamap_schedule_id, $linkedScheduleIds, true))>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap tabular-nums">
                                            <div class="font-medium text-slate-900">{{ $sched->exam_date?->format('d M Y') ?? '-' }}</div>
                                            <div class="text-slate-500">{{ $sched->start_time }} &ndash; {{ $sched->end_time }}</div>
                                        </td>
                                        <td class="px-3 py-2 font-medium text-slate-800">{{ $sched->class_nama ?? '-' }}</td>
                                        <td class="px-3 py-2 text-slate-700">{{ $sched->mapel_nama ?? '-' }}</td>
                                        <td class="px-3 py-2 text-slate-600">{{ $sched->room_nama ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-4 py-8 text-center text-slate-500">
                                            Tidak ada jadwal SkagaMap yang cocok dengan mapel/sesi paket ini. Pastikan Anda sudah menjalankan sinkronisasi jadwal.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @can('update', $package)
                        <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end">
                            <button type="submit" class="bg-academic-950 text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                                Simpan Pemetaan Jadwal
                            </button>
                        </div>
                    @endcan
                </form>
            </section>
        @endif
    </div>

    <div class="pt-5 border-t border-slate-300 flex items-center justify-between gap-4">
        <a href="{{ route('admin.exam-packages.index') }}"
           class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-800 hover:bg-slate-100">
            &larr; Kembali ke Daftar Paket Ujian
        </a>
    </div>
</div>
@endsection
