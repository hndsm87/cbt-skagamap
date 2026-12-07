@extends('layouts.app')

@section('title', 'Monitoring Proktor & Nilai — ' . config('app.name'))

@section('content')
<div class="space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4 pb-5 border-b border-slate-300">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-academic-700">Pengawasan Ruang &amp; Penilaian</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Monitoring Proktor &amp; Rekap Nilai</h1>
            <p class="mt-1 text-sm text-slate-600">
                Pantau kehadiran siswa di ruang ujian, kendali teknis perangkat, koreksi esai, dan ekspor rekap nilai.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <label class="inline-flex items-center gap-2 border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 cursor-pointer">
                <input id="auto-refresh-toggle" type="checkbox" class="h-3.5 w-3.5">
                <span>Auto-Refresh 15d</span>
            </label>

            @if ($mode === 'packages' && $filters['exam_package_id'])
                <a href="{{ route('admin.exam-packages.analysis', (int) $filters['exam_package_id']) }}"
                   class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-800 hover:bg-slate-100">
                    Analisis Butir Soal
                </a>
            @endif

            <a href="{{ route('admin.monitoring.export-excel', array_filter(['exam_package_id' => $filters['exam_package_id'] ?? null, 'kelas_id' => $filters['kelas_id'] ?? null])) }}"
               class="bg-emerald-700 text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-emerald-800">
                Export Excel (.xlsx)
            </a>
        </div>
    </div>

    {{-- Tab Mode: Pengawasan Ruang vs Rekap Paket --}}
    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-300">
        <div class="flex items-center gap-1">
            <a href="{{ route('admin.monitoring.index', ['mode' => 'room']) }}"
               class="px-4 py-2.5 text-xs font-semibold uppercase tracking-wider border-b-2 {{ $mode === 'room' ? 'border-academic-950 text-academic-950 bg-white' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                Pengawasan Ruang &amp; Jadwal
            </a>
            <a href="{{ route('admin.monitoring.index', ['mode' => 'packages']) }}"
               class="px-4 py-2.5 text-xs font-semibold uppercase tracking-wider border-b-2 {{ $mode === 'packages' ? 'border-academic-950 text-academic-950 bg-white' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                Rekap &amp; Koreksi Paket
            </a>
        </div>
        <span class="text-xs text-slate-500 pb-2">
            {{ $isGlobalProctor ? 'Akses Global (Panitia / Proktor Utama)' : 'Mode Pengawas &amp; Guru' }}
        </span>
    </div>

    @if ($mode === 'room')
        {{-- Filter Jadwal & Ruang Pengawas --}}
        <form method="GET" action="{{ route('admin.monitoring.index') }}" class="bg-white border border-slate-300 p-4 grid sm:grid-cols-12 gap-3 items-end">
            <input type="hidden" name="mode" value="room">

            <div class="sm:col-span-2">
                <label for="date" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Tanggal Jadwal</label>
                <select id="date" name="date" onchange="this.form.submit()"
                        class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
                    <option value="today" @selected($dateFilter === 'today')>Hari Ini ({{ now()->format('d M') }})</option>
                    <option value="all" @selected($dateFilter === 'all')>Semua Jadwal Tersinkron</option>
                </select>
            </div>

            <div class="sm:col-span-6">
                <label for="schedule_id" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">
                    Jadwal / Kelas / Ruang yang Diawasi ({{ $schedules->count() }} jadwal)
                </label>
                <select id="schedule_id" name="schedule_id" onchange="this.form.submit()"
                        class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
                    @forelse ($schedules as $sched)
                        <option value="{{ $sched->skagamap_schedule_id }}" @selected($selectedSchedule?->id === $sched->id)>
                            {{ $sched->exam_date?->format('d/m') }} ({{ $sched->start_time }}-{{ $sched->end_time }})
                            &mdash; {{ $sched->class_nama ?? '-' }}
                            @if ($sched->room_nama) [{{ $sched->room_nama }}] @endif
                            &middot; {{ $sched->mapel_nama ?? '-' }}
                        </option>
                    @empty
                        <option value="">Tidak ada jadwal mengawas ditemukan</option>
                    @endforelse
                </select>
            </div>

            <div class="sm:col-span-3">
                <label for="q" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Cari Siswa</label>
                <input id="q" name="q" type="text" value="{{ $filters['q'] }}" placeholder="Nama atau NIS"
                       class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
            </div>

            <div class="sm:col-span-1">
                <button type="submit" class="w-full bg-academic-900 text-white px-3 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                    Cari
                </button>
            </div>
        </form>

        @if ($selectedSchedule)
            {{-- Info Bar Jadwal Terpilih + Bulk Reset Device --}}
            <div class="bg-white border border-slate-300 px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="text-sm">
                    <span class="font-semibold text-slate-900">{{ $selectedSchedule->class_nama }}</span>
                    @if ($selectedSchedule->room_nama)
                        <span class="mx-1.5 text-slate-400">|</span>
                        <span class="font-medium text-academic-800">{{ $selectedSchedule->room_nama }}</span>
                    @endif
                    <span class="mx-1.5 text-slate-400">|</span>
                    <span class="text-slate-700">{{ $selectedSchedule->mapel_nama }}</span>
                    @if ($resolvedPackage)
                        <span class="ml-2 border border-slate-300 bg-slate-50 px-2 py-0.5 font-mono text-xs text-slate-700">
                            Paket: {{ $resolvedPackage->code }}
                        </span>
                    @endif
                    @if (! empty($selectedObservers))
                        <div class="mt-1 text-xs text-slate-600">
                            Pengawas Ruang: <strong class="text-slate-900">{{ implode(', ', $selectedObservers) }}</strong>
                        </div>
                    @endif
                </div>

                <form method="POST" action="{{ route('admin.monitoring.schedules.reset-devices', $selectedSchedule) }}"
                      onsubmit="return confirm('Lepaskan kunci perangkat seluruh siswa yang sedang mengerjakan di kelas {{ $selectedSchedule->class_nama }}?');">
                    @csrf
                    <button type="submit" class="border border-amber-400 bg-amber-50 px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-amber-900 hover:bg-amber-100 cursor-pointer">
                        Reset Device Sekelas
                    </button>
                </form>
            </div>

            {{-- Strip KPI Kehadiran Ruang --}}
            <section class="bg-white border border-slate-300 grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-slate-200">
                <div class="p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Total Siswa Kelas</p>
                    <p class="mt-1.5 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($roomStats['total_students']) }}</p>
                </div>
                <div class="p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Belum Masuk Ujian</p>
                    <p class="mt-1.5 text-2xl font-semibold text-rose-700 tabular-nums">{{ number_format($roomStats['not_started']) }}</p>
                </div>
                <div class="p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Sedang Mengerjakan</p>
                    <p class="mt-1.5 text-2xl font-semibold text-amber-700 tabular-nums">{{ number_format($roomStats['in_progress']) }}</p>
                </div>
                <div class="p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Selesai / Dikumpulkan</p>
                    <p class="mt-1.5 text-2xl font-semibold text-emerald-700 tabular-nums">{{ number_format($roomStats['finished']) }}</p>
                </div>
            </section>

            {{-- Daftar Utuh Siswa di Ruang/Kelas --}}
            <div class="bg-white border border-slate-300 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 font-semibold uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="w-10 px-4 py-3 text-left">No</th>
                            <th class="px-4 py-3 text-left">Siswa</th>
                            <th class="px-4 py-3 text-left">Status Ujian</th>
                            <th class="px-4 py-3 text-center">Progres</th>
                            <th class="px-4 py-3 text-left">Perangkat &amp; Waktu</th>
                            <th class="px-4 py-3 text-right">Kontrol Pengawas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($rosterRows as $idx => $row)
                            @php
                                $student = $row['student'];
                                $attempt = $row['attempt'];
                                $status = $row['display_status'];
                            @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 tabular-nums text-slate-500">{{ $idx + 1 }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-sm text-slate-900">{{ $student->nama }}</div>
                                    <div class="text-slate-500">
                                        <span class="font-mono">{{ $student->nis ?? '-' }}</span>
                                        &middot; {{ $student->room_nama ?? $selectedSchedule->room_nama ?? '-' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    @if ($status === 'not_started')
                                        <span class="inline-block border border-rose-300 bg-rose-50 px-2 py-0.5 font-semibold text-rose-800">
                                            Belum Masuk
                                        </span>
                                    @elseif ($status === \App\Models\ExamAttempt::STATUS_IN_PROGRESS)
                                        <span class="inline-block border border-amber-300 bg-amber-50 px-2 py-0.5 font-semibold text-amber-900">
                                            Mengerjakan
                                        </span>
                                    @elseif ($status === \App\Models\ExamAttempt::STATUS_SUBMITTED)
                                        <span class="inline-block border border-emerald-300 bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-800">
                                            Selesai
                                        </span>
                                    @elseif ($status === \App\Models\ExamAttempt::STATUS_TIMED_OUT)
                                        <span class="inline-block border border-slate-300 bg-slate-100 px-2 py-0.5 font-semibold text-slate-700">
                                            Waktu Habis
                                        </span>
                                    @else
                                        <span class="inline-block border border-rose-300 bg-rose-50 px-2 py-0.5 font-semibold text-rose-800">
                                            Direset
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center tabular-nums font-semibold text-slate-800">
                                    {{ $attempt ? $row['answered_questions'] . ' / ' . $row['total_questions'] : '-' }}
                                </td>
                                <td class="px-4 py-3 text-[11px] text-slate-600 tabular-nums">
                                    @if ($attempt && $status === \App\Models\ExamAttempt::STATUS_IN_PROGRESS)
                                        <div>Sisa: <strong class="text-slate-900">{{ gmdate('H:i:s', $attempt->remainingSeconds()) }}</strong></div>
                                        <div>{{ $attempt->device_token ? 'Device Terkunci' : 'Device Bebas' }} {{ $attempt->ip_address ? '(' . $attempt->ip_address . ')' : '' }}</div>
                                    @elseif ($attempt && $attempt->submitted_at)
                                        <div>Selesai: {{ $attempt->submitted_at->format('H:i:s') }}</div>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if ($attempt)
                                        <div class="inline-flex flex-wrap justify-end gap-1.5">
                                            @if ($status === \App\Models\ExamAttempt::STATUS_IN_PROGRESS)
                                                <form method="POST" action="{{ route('admin.monitoring.attempts.reset-device', $attempt) }}">
                                                    @csrf
                                                    <button type="submit" class="border border-slate-300 bg-white px-2.5 py-1 font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                                                        Reset Device
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.monitoring.attempts.extend-time', $attempt) }}">
                                                    @csrf
                                                    <input type="hidden" name="minutes" value="15">
                                                    <button type="submit" class="border border-slate-300 bg-white px-2.5 py-1 font-semibold text-academic-800 hover:bg-slate-100 cursor-pointer">
                                                        +15m
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.monitoring.attempts.force-submit', $attempt) }}"
                                                      onsubmit="return confirm('Kumpulkan paksa sesi ujian {{ $student->nama }}?');">
                                                    @csrf
                                                    <button type="submit" class="border border-amber-400 bg-amber-50 px-2.5 py-1 font-semibold text-amber-900 hover:bg-amber-100 cursor-pointer">
                                                        Force Submit
                                                    </button>
                                                </form>
                                            @endif

                                            @if ($status !== \App\Models\ExamAttempt::STATUS_RESET)
                                                <form method="POST" action="{{ route('admin.monitoring.attempts.reset-attempt', $attempt) }}"
                                                      onsubmit="return confirm('Reset penuh attempt {{ $student->nama }} agar mengulang dari awal?');">
                                                    @csrf
                                                    <button type="submit" class="border border-rose-300 bg-white px-2.5 py-1 font-semibold text-rose-700 hover:bg-rose-50 cursor-pointer">
                                                        Reset Attempt
                                                    </button>
                                                </form>
                                            @endif

                                            @if (auth()->user()->hasAnyRole(['superadmin', 'admin', 'panitia_ujian']) || (auth()->user()->isTeacher() && (int) $attempt->package?->created_by === (int) auth()->id()))
                                                <a href="{{ route('admin.monitoring.grade', $attempt) }}"
                                                   class="bg-academic-950 text-white px-2.5 py-1 font-semibold hover:bg-academic-800">
                                                    Koreksi
                                                </a>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-slate-400">Menunggu siswa masuk</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">
                                    Belum ada data siswa aktif pada kelas {{ $selectedSchedule->class_nama }}. Pastikan data siswa sudah disinkronkan dari SkagaMap.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @else
            <div class="bg-white border border-slate-300 p-10 text-center space-y-2">
                <p class="text-sm font-semibold text-slate-800">Tidak ada jadwal mengawas yang cocok.</p>
                <p class="text-xs text-slate-500">
                    Jika Anda pengawas ruang, pastikan penugasan pengawas dan jadwal sudah disinkronkan dari SkagaMap (`php artisan cbt:sync-skagamap`).
                    Untuk melihat paket ujian milik Anda sendiri, buka tab <strong>Rekap &amp; Koreksi Paket</strong>.
                </p>
            </div>
        @endif
    @else
        {{-- MODE 2: REKAP & KOREKSI PAKET UJIAN --}}
        <section class="bg-white border border-slate-300 grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-slate-200">
            <div class="p-4">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Sedang Mengerjakan</p>
                <p class="mt-1.5 text-2xl font-semibold text-amber-700 tabular-nums">{{ number_format($counts['in_progress']) }}</p>
            </div>
            <div class="p-4">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Selesai / Dikumpulkan</p>
                <p class="mt-1.5 text-2xl font-semibold text-emerald-700 tabular-nums">{{ number_format($counts['finished']) }}</p>
            </div>
            <div class="p-4">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Riwayat Reset</p>
                <p class="mt-1.5 text-2xl font-semibold text-slate-600 tabular-nums">{{ number_format($counts['reset']) }}</p>
            </div>
            <div class="p-4">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Total Sesi Tercatat</p>
                <p class="mt-1.5 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($counts['total']) }}</p>
            </div>
        </section>

        <form method="GET" action="{{ route('admin.monitoring.index') }}" class="bg-white border border-slate-300 p-4 grid sm:grid-cols-12 gap-3 items-end">
            <input type="hidden" name="mode" value="packages">

            <div class="sm:col-span-3">
                <label for="q_pkg" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Cari Nama / NIS</label>
                <input id="q_pkg" name="q" type="text" value="{{ $filters['q'] }}" placeholder="Nama siswa atau NIS"
                       class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
            </div>

            <div class="sm:col-span-3">
                <label for="exam_package_id" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Paket Ujian</label>
                <select id="exam_package_id" name="exam_package_id" class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
                    <option value="">Semua Paket Ujian</option>
                    @foreach ($packages as $pkg)
                        <option value="{{ $pkg->id }}" @selected((string) $filters['exam_package_id'] === (string) $pkg->id)>
                            {{ $pkg->code }} &mdash; {{ $pkg->title }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="sm:col-span-2">
                <label for="kelas_id" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Kelas</label>
                <select id="kelas_id" name="kelas_id" class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
                    <option value="">Semua Kelas</option>
                    @foreach ($kelasList as $kelas)
                        <option value="{{ $kelas->skagamap_id }}" @selected((string) $filters['kelas_id'] === (string) $kelas->skagamap_id)>
                            {{ $kelas->nama }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="sm:col-span-2">
                <label for="room_id" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Ruang</label>
                <select id="room_id" name="room_id" class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
                    <option value="">Semua Ruang</option>
                    @foreach ($rooms as $room)
                        <option value="{{ $room->skagamap_id }}" @selected((string) $filters['room_id'] === (string) $room->skagamap_id)>
                            {{ $room->nama_ruang }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="sm:col-span-1">
                <label for="status" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Status</label>
                <select id="status" name="status" class="mt-1 block w-full border border-slate-300 bg-white px-2 py-2 text-sm focus:border-academic-800 focus:outline-none">
                    <option value="">Semua</option>
                    <option value="in_progress" @selected($filters['status'] === 'in_progress')>Mengerjakan</option>
                    <option value="submitted" @selected($filters['status'] === 'submitted')>Selesai</option>
                    <option value="timed_out" @selected($filters['status'] === 'timed_out')>Waktu Habis</option>
                    <option value="reset" @selected($filters['status'] === 'reset')>Direset</option>
                </select>
            </div>

            <div class="sm:col-span-1">
                <button type="submit" class="w-full bg-academic-900 text-white px-3 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                    Filter
                </button>
            </div>
        </form>

        <div class="bg-white border border-slate-300 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 font-semibold uppercase tracking-wider text-slate-600">
                    <tr>
                        <th class="px-4 py-3 text-left">Peserta</th>
                        <th class="px-4 py-3 text-left">Paket Ujian</th>
                        <th class="px-4 py-3 text-left">Status &amp; Aktivitas</th>
                        <th class="px-4 py-3 text-center">Progres</th>
                        <th class="px-4 py-3 text-right">Nilai</th>
                        <th class="px-4 py-3 text-right">Kontrol &amp; Koreksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse ($attempts as $attempt)
                        @php
                            $totalQ = count((array) ($attempt->question_order ?? []));
                            $answeredQ = $attempt->answers->filter(function ($ans): bool {
                                $p = (array) ($ans->answer ?? []);
                                return ! empty($p['selected']) || trim((string) ($p['text'] ?? '')) !== '';
                            })->count();
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-sm text-slate-900">{{ $attempt->student?->nama ?? $attempt->user?->name ?? '-' }}</div>
                                <div class="text-slate-500">
                                    <span class="font-mono">{{ $attempt->student?->nis ?? '-' }}</span>
                                    &middot; {{ $attempt->student?->kelas_nama ?? '-' }}
                                    @if ($attempt->student?->room_nama)
                                        &middot; {{ $attempt->student->room_nama }}
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ $attempt->package?->title ?? '-' }}</div>
                                <div class="font-mono text-[11px] text-slate-500">{{ $attempt->package?->code }}</div>
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap">
                                @if ($attempt->status === \App\Models\ExamAttempt::STATUS_IN_PROGRESS)
                                    <span class="inline-block border border-amber-300 bg-amber-50 px-2 py-0.5 font-semibold text-amber-900">
                                        Mengerjakan
                                    </span>
                                    <div class="mt-1 text-[11px] text-slate-500 tabular-nums">
                                        Sisa: {{ gmdate('H:i:s', $attempt->remainingSeconds()) }}
                                        &middot; {{ $attempt->device_token ? 'Device Terkunci' : 'Device Bebas' }}
                                    </div>
                                @elseif ($attempt->status === \App\Models\ExamAttempt::STATUS_SUBMITTED)
                                    <span class="inline-block border border-emerald-300 bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-800">
                                        Selesai
                                    </span>
                                    <div class="mt-1 text-[11px] text-slate-500 tabular-nums">
                                        {{ $attempt->submitted_at?->format('d M H:i') }}
                                    </div>
                                @elseif ($attempt->status === \App\Models\ExamAttempt::STATUS_TIMED_OUT)
                                    <span class="inline-block border border-slate-300 bg-slate-100 px-2 py-0.5 font-semibold text-slate-700">
                                        Waktu Habis
                                    </span>
                                    <div class="mt-1 text-[11px] text-slate-500 tabular-nums">
                                        {{ $attempt->submitted_at?->format('d M H:i') }}
                                    </div>
                                @else
                                    <span class="inline-block border border-rose-300 bg-rose-50 px-2 py-0.5 font-semibold text-rose-800">
                                        Direset
                                    </span>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-center tabular-nums font-semibold text-slate-800">
                                {{ $answeredQ }} / {{ $totalQ }}
                            </td>

                            <td class="px-4 py-3 text-right tabular-nums">
                                @if ($attempt->final_score !== null)
                                    <span class="text-sm font-bold text-slate-900">{{ number_format((float) $attempt->final_score, 2) }}</span>
                                    <div class="text-[11px] text-slate-500">
                                        Obj: {{ number_format((float) $attempt->objective_score, 1) }} | Esai: {{ number_format((float) $attempt->essay_score, 1) }}
                                    </div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex flex-wrap justify-end gap-1.5">
                                    @if ($attempt->status === \App\Models\ExamAttempt::STATUS_IN_PROGRESS)
                                        <form method="POST" action="{{ route('admin.monitoring.attempts.reset-device', $attempt) }}">
                                            @csrf
                                            <button type="submit" class="border border-slate-300 bg-white px-2.5 py-1 font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                                                Reset Device
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.monitoring.attempts.extend-time', $attempt) }}">
                                            @csrf
                                            <input type="hidden" name="minutes" value="15">
                                            <button type="submit" class="border border-slate-300 bg-white px-2.5 py-1 font-semibold text-academic-800 hover:bg-slate-100 cursor-pointer">
                                                +15m
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.monitoring.attempts.force-submit', $attempt) }}"
                                              onsubmit="return confirm('Kumpulkan paksa sesi ujian siswa ini?');">
                                            @csrf
                                            <button type="submit" class="border border-amber-400 bg-amber-50 px-2.5 py-1 font-semibold text-amber-900 hover:bg-amber-100 cursor-pointer">
                                                Force Submit
                                            </button>
                                        </form>
                                    @endif

                                    @if ($attempt->status !== \App\Models\ExamAttempt::STATUS_RESET)
                                        <form method="POST" action="{{ route('admin.monitoring.attempts.reset-attempt', $attempt) }}"
                                              onsubmit="return confirm('Reset penuh attempt ini agar siswa mengulang dari awal?');">
                                            @csrf
                                            <button type="submit" class="border border-rose-300 bg-white px-2.5 py-1 font-semibold text-rose-700 hover:bg-rose-50 cursor-pointer">
                                                Reset Attempt
                                            </button>
                                        </form>
                                    @endif

                                    @if (auth()->user()->hasAnyRole(['superadmin', 'admin', 'panitia_ujian']) || (auth()->user()->isTeacher() && (int) $attempt->package?->created_by === (int) auth()->id()))
                                        <a href="{{ route('admin.monitoring.grade', $attempt) }}"
                                           class="bg-academic-950 text-white px-2.5 py-1 font-semibold hover:bg-academic-800">
                                            Koreksi / Detail
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">
                                Belum ada peserta yang memulai ujian untuk filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div>
            {{ $attempts->links() }}
        </div>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.getElementById('auto-refresh-toggle');
    if (!toggle) return;

    const saved = localStorage.getItem('cbt_monitoring_autorefresh') === '1';
    toggle.checked = saved;

    let timer = null;
    const syncTimer = () => {
        if (timer) {
            clearInterval(timer);
            timer = null;
        }
        if (toggle.checked) {
            timer = setInterval(() => window.location.reload(), 15000);
        }
    };

    toggle.addEventListener('change', () => {
        localStorage.setItem('cbt_monitoring_autorefresh', toggle.checked ? '1' : '0');
        syncTimer();
    });

    syncTimer();
});
</script>
@endsection
