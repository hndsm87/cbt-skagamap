@extends('layouts.app')

@section('title', 'Dashboard CBT — ' . config('app.name'))

@section('content')
@if ($isSystemAdmin)
<div class="space-y-8">
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4 pb-6 border-b border-slate-300">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-academic-700">Fondasi Sistem &amp; Integrasi</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Ikhtisar Master Data CBT</h1>
            <p class="mt-1 text-sm text-slate-600">
                Status koneksi API SkagaMap, sesi ujian aktif, serta data referensi lokal.
            </p>
        </div>

        <form method="POST" action="{{ route('admin.sync') }}" class="flex flex-wrap items-center gap-2">
            @csrf
            <select name="scope"
                    aria-label="Pilih cakupan sinkronisasi"
                    class="border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-800 focus:border-academic-800 focus:outline-none">
                <option value="all">Semua Data (Lengkap)</option>
                <option value="master">Master Data (TA, Sesi, Kelas, Mapel, Ruang)</option>
                <option value="users">Pengguna Staf &amp; Guru</option>
                <option value="students">Data Siswa &amp; Mapping Ruang</option>
                <option value="schedules">Jadwal Ujian</option>
            </select>
            <button type="submit"
                    class="bg-academic-950 text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 transition-colors cursor-pointer">
                Sinkronkan Sekarang
            </button>
        </form>
    </div>

    {{-- Strip Status Koneksi SkagaMap --}}
    <section class="bg-white border border-slate-300 grid md:grid-cols-4 divide-y md:divide-y-0 md:divide-x divide-slate-200">
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Koneksi API SkagaMap</p>
            <div class="mt-2 flex items-center gap-2">
                <span class="inline-block h-2.5 w-2.5 {{ $pingStatus['connected'] ? 'bg-emerald-600' : 'bg-rose-600' }}"></span>
                <span class="text-sm font-semibold {{ $pingStatus['connected'] ? 'text-emerald-800' : 'text-rose-800' }}">
                    {{ $pingStatus['connected'] ? 'Terhubung' : 'Tidak Terjangkau' }}
                </span>
            </div>
            @if ($pingStatus['error'])
                <p class="mt-1 text-xs text-rose-700 break-words">{{ $pingStatus['error'] }}</p>
            @else
                <p class="mt-1 text-xs text-slate-500 truncate">{{ config('cbt.skagamap_base_url') }}</p>
            @endif
        </div>

        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Sesi Ujian Aktif (Lokal)</p>
            <p class="mt-2 text-sm font-semibold text-slate-900">
                {{ $activeSession?->nama_ujian ?? 'Belum Tersinkron' }}
            </p>
            <p class="mt-1 text-xs text-slate-500 tabular-nums">
                ID SkagaMap: {{ $activeSession?->skagamap_id ?? '-' }}
            </p>
        </div>

        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Flag CBT di SkagaMap</p>
            <p class="mt-2 text-sm font-semibold text-slate-900">
                @if ($pingStatus['cbt_enabled'] === true)
                    Aktif (CBT_ENABLED=true)
                @elseif ($pingStatus['cbt_enabled'] === false)
                    Mode Persiapan (CBT_ENABLED=false)
                @else
                    Tidak Diketahui
                @endif
            </p>
            <p class="mt-1 text-xs text-slate-500 tabular-nums">
                Waktu Server: {{ $pingStatus['server_time'] ?? '-' }}
            </p>
        </div>

        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Proteksi ExamBrowser</p>
            <p class="mt-2 text-sm font-semibold text-slate-900">
                {{ config('exam.enforce_browser_check') ? 'Wajib (Aktif)' : 'Dinonaktifkan' }}
            </p>
            <p class="mt-1 text-xs text-slate-500">
                {{ count(config('exam.allowed_packages', [])) }} paket Android + SEB/Kiosk &middot; Pengaturan SkagaMap
            </p>
        </div>
    </section>

    {{-- Grid Statistik Master Data (Flat, Single Layer) --}}
    <section class="bg-white border border-slate-300 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 divide-x divide-y lg:divide-y-0 divide-slate-200">
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Mata Pelajaran</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($stats['mata_pelajarans']) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Kelas</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($stats['kelas']) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Ruang Ujian</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($stats['exam_rooms']) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Guru &amp; Staf</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($stats['staff_users']) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Siswa Aktif</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($stats['students']) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Jadwal Ujian</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($stats['exam_schedules']) }}</p>
        </div>
    </section>

    <div class="grid lg:grid-cols-12 gap-8">
        {{-- Tabel Jadwal Ujian Tersinkron --}}
        <section class="lg:col-span-7 bg-white border border-slate-300">
            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-800">Jadwal Ujian Tersinkron</h2>
                <span class="text-xs text-slate-500 tabular-nums">Menampilkan maks. 10 jadwal terdekat</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Tanggal &amp; Jam</th>
                            <th class="px-4 py-2.5 text-left">Kelas</th>
                            <th class="px-4 py-2.5 text-left">Mata Pelajaran</th>
                            <th class="px-4 py-2.5 text-left">Ruang</th>
                            <th class="px-4 py-2.5 text-left">Pengawas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($recentSchedules as $schedule)
                            @php
                                $obsNames = collect($schedule->observer_user_ids ?? [])
                                    ->map(fn ($id) => $observerNamesById[(int) $id] ?? null)
                                    ->filter()
                                    ->values()
                                    ->all();
                            @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-2.5 whitespace-nowrap tabular-nums text-slate-700">
                                    <div class="font-medium text-slate-900">{{ $schedule->exam_date?->format('d M Y') ?? '-' }}</div>
                                    <div class="text-xs text-slate-500">{{ $schedule->start_time }} &ndash; {{ $schedule->end_time }}</div>
                                </td>
                                <td class="px-4 py-2.5 text-slate-800 font-medium">
                                    {{ $schedule->class_nama ?? '-' }}
                                </td>
                                <td class="px-4 py-2.5 text-slate-800">
                                    {{ $schedule->mapel_nama ?? '-' }}
                                </td>
                                <td class="px-4 py-2.5 text-slate-600">
                                    {{ $schedule->room_nama ?? '-' }}
                                </td>
                                <td class="px-4 py-2.5 text-xs text-slate-600">
                                    {{ $obsNames !== [] ? implode(', ', $obsNames) : '-' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500">
                                    Belum ada jadwal ujian tersinkron. Klik &ldquo;Sinkronkan Sekarang&rdquo; atau jalankan <code class="text-xs bg-slate-100 px-1.5 py-0.5 border border-slate-200">php artisan cbt:sync-skagamap</code>.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Tabel Log Sinkronisasi --}}
        <section class="lg:col-span-5 bg-white border border-slate-300">
            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-800">Riwayat Sinkronisasi</h2>
                <span class="text-xs text-slate-500">Audit Log</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Waktu</th>
                            <th class="px-4 py-2.5 text-left">Cakupan</th>
                            <th class="px-4 py-2.5 text-left">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($recentSyncLogs as $log)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-2.5 whitespace-nowrap text-xs text-slate-600 tabular-nums">
                                    <div class="font-medium text-slate-900">{{ $log->synced_at?->format('d M Y H:i') }}</div>
                                    <div>{{ $log->triggeredBy?->name ?? 'CLI / Sistem' }}</div>
                                </td>
                                <td class="px-4 py-2.5 text-xs font-medium uppercase tracking-wider text-slate-700">
                                    {{ $log->scope }}
                                </td>
                                <td class="px-4 py-2.5 text-xs">
                                    @if ($log->status === 'success')
                                        <span class="inline-block border border-emerald-300 bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-800">
                                            Berhasil
                                        </span>
                                    @else
                                        <span class="inline-block border border-rose-300 bg-rose-50 px-2 py-0.5 font-semibold text-rose-800" title="{{ $log->error_message }}">
                                            Gagal
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-4 py-8 text-center text-sm text-slate-500">
                                    Belum ada riwayat sinkronisasi.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
@else
{{-- Dashboard Khusus Guru --}}
<div class="space-y-8">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pb-6 border-b border-slate-300">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-academic-700">
                {{ $activeSession?->nama_ujian ?? 'Portal Guru CBT' }}
            </p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">
                Selamat Datang, {{ auth()->user()->name }}
            </h1>
            <p class="mt-1 text-sm text-slate-600">
                Kelola bank soal, rakit paket ujian, pantau jadwal mengawas, dan koreksi nilai peserta.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.question-banks.create') }}"
               class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-800 hover:bg-slate-100">
                + Buat Bank Soal
            </a>
            <a href="{{ route('admin.exam-packages.create') }}"
               class="bg-academic-950 text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800">
                + Buat Paket Ujian
            </a>
        </div>
    </div>

    <section class="bg-white border border-slate-300 grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-slate-200">
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Bank Soal Saya</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($teacherStats['banks']) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Total Butir Soal Saya</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($teacherStats['questions']) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Paket Ujian Saya</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($teacherStats['packages']) }}</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Jadwal Mengawas Saya</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($teacherStats['observer_schedules']) }}</p>
        </div>
    </section>

    <div class="grid lg:grid-cols-12 gap-8">
        <section class="lg:col-span-6 bg-white border border-slate-300">
            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-800">Paket Ujian Saya</h2>
                <a href="{{ route('admin.exam-packages.index') }}" class="text-xs font-semibold text-academic-800 hover:underline">Lihat Semua</a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Paket &amp; Mapel</th>
                            <th class="px-4 py-2.5 text-right">Soal</th>
                            <th class="px-4 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse ($myPackages as $pkg)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-2.5">
                                    <a href="{{ route('admin.exam-packages.show', $pkg) }}" class="font-semibold text-academic-900 hover:underline">
                                        {{ $pkg->title }}
                                    </a>
                                    <div class="text-xs text-slate-500">{{ $pkg->mapel?->nama_mapel ?? '-' }} &middot; {{ $pkg->code }}</div>
                                </td>
                                <td class="px-4 py-2.5 text-right text-xs tabular-nums text-slate-700">
                                    {{ $pkg->totalAvailableQuestions() }} butir
                                </td>
                                <td class="px-4 py-2.5 text-right whitespace-nowrap text-xs font-semibold space-x-2">
                                    <a href="{{ route('admin.monitoring.index', ['exam_package_id' => $pkg->id]) }}" class="text-academic-800 hover:underline">Nilai</a>
                                    <a href="{{ route('admin.exam-packages.preview', $pkg) }}" class="text-slate-600 hover:underline">Pratinjau</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-4 py-8 text-center text-sm text-slate-500">
                                    Anda belum membuat paket ujian.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="lg:col-span-6 bg-white border border-slate-300">
            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-800">Jadwal Mengawas Saya</h2>
                <a href="{{ route('admin.monitoring.index', ['mode' => 'room']) }}" class="text-xs font-semibold text-academic-800 hover:underline">Buka Monitoring</a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Tanggal &amp; Jam</th>
                            <th class="px-4 py-2.5 text-left">Kelas &amp; Ruang</th>
                            <th class="px-4 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse ($myObserverSchedules as $sched)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-2.5 whitespace-nowrap text-xs tabular-nums">
                                    <div class="font-semibold text-slate-900">{{ $sched->exam_date?->format('d M Y') ?? '-' }}</div>
                                    <div class="text-slate-500">{{ $sched->start_time }} &ndash; {{ $sched->end_time }}</div>
                                </td>
                                <td class="px-4 py-2.5 text-xs">
                                    <div class="font-semibold text-slate-900">{{ $sched->class_nama ?? '-' }} &middot; {{ $sched->room_nama ?? '-' }}</div>
                                    <div class="text-slate-500">{{ $sched->mapel_nama ?? '-' }}</div>
                                </td>
                                <td class="px-4 py-2.5 text-right text-xs font-semibold">
                                    <a href="{{ route('admin.monitoring.index', ['mode' => 'room', 'schedule_id' => $sched->skagamap_schedule_id]) }}"
                                       class="text-academic-800 hover:underline">
                                        Pantau Ruang
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-4 py-8 text-center text-sm text-slate-500">
                                    Belum ada jadwal mengawas yang ditugaskan kepada Anda.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
@endif
@endsection
