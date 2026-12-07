@extends('layouts.minimal')

@section('title', 'Masuk Sistem — ' . config('app.name'))

@section('content')
<div class="flex-1 grid lg:grid-cols-12 min-h-[calc(100vh-4px)]">
    <section class="lg:col-span-5 bg-academic-950 text-white p-8 sm:p-12 flex flex-col justify-between border-b lg:border-b-0 lg:border-r border-academic-800">
        <div>
            <div class="flex items-center gap-3 pb-8 border-b border-academic-800">
                <span class="inline-flex h-8 w-8 items-center justify-center bg-amber-500 text-academic-950 text-xs font-bold tracking-wider">
                    CBT
                </span>
                <div>
                    <p class="text-sm font-semibold tracking-wide">SKAGA COMPUTER BASED TEST</p>
                    <p class="text-[11px] uppercase tracking-widest text-slate-400">Sistem Evaluasi Akademik Terpadu</p>
                </div>
            </div>

            <div class="mt-10 max-w-md">
                <p class="text-xs uppercase tracking-widest text-amber-400 font-semibold">Akses Guru, Proktor &amp; Panitia</p>
                <h1 class="mt-3 text-2xl sm:text-3xl font-semibold tracking-tight text-white leading-snug">
                    Portal Manajemen Ujian Berbasis Komputer
                </h1>
                <p class="mt-4 text-sm text-slate-300 leading-relaxed">
                    Autentikasi staf menggunakan kredensial resmi SkagaMap. Data mata pelajaran, kelas, jadwal, dan peserta disinkronkan secara langsung melalui antarmuka terpusat.
                </p>
            </div>
        </div>

        <div class="mt-10 pt-6 border-t border-academic-800 text-xs text-slate-300 space-y-2">
            <p class="font-semibold uppercase tracking-wider text-slate-200">Ketentuan Akses Peserta Didik</p>
            <p class="text-slate-400 leading-relaxed">
                Untuk <strong>Ujian Resmi (ASAS/PAS)</strong>, siswa masuk melalui gerbang ujian SkagaMap menggunakan ExamBrowser / SEB. Untuk <strong>Ulangan Harian / Kuis Mandiri Guru</strong>, siswa dapat login langsung di sini menggunakan NIS atau masuk lewat Dashboard Siswa SkagaMap.
            </p>
        </div>
    </section>

    <section class="lg:col-span-7 bg-white flex items-center justify-center p-6 sm:p-12">
        <div class="w-full max-w-md">
            <div class="pb-6 border-b border-slate-200">
                <h2 class="text-xl font-semibold text-slate-900">Masuk ke Portal CBT</h2>
                <p class="mt-1 text-sm text-slate-500">Gunakan Email sekolah, NIP (Guru/Panitia), atau NIS (Siswa untuk Ujian Mandiri).</p>
            </div>

            @if ($errors->any())
                <div class="mt-6 border-l-4 border-rose-600 bg-rose-50 border-y border-r border-rose-200 px-4 py-3 text-sm text-rose-900">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login.attempt') }}" class="mt-6 space-y-5">
                @csrf

                <div>
                    <label for="login" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">
                        Email Sekolah / NIP / NIS
                    </label>
                    <input id="login"
                           name="login"
                           type="text"
                           value="{{ old('login') }}"
                           required
                           autofocus
                           autocomplete="username"
                           placeholder="nama@smkn3tgt.sch.id, NIP, atau NIS"
                           class="mt-2 block w-full border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-academic-800 focus:outline-none">
                </div>

                <div>
                    <label for="password" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">
                        Kata Sandi
                    </label>
                    <input id="password"
                           name="password"
                           type="password"
                           required
                           autocomplete="current-password"
                           class="mt-2 block w-full border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">
                </div>

                <div class="flex items-center justify-between pt-1">
                    <label class="inline-flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
                        <input type="checkbox" name="remember" value="1" class="h-4 w-4 border-slate-300 text-academic-900 focus:ring-0">
                        <span>Pertahankan sesi masuk</span>
                    </label>
                </div>

                <button type="submit"
                        class="w-full bg-academic-950 text-white py-2.5 px-4 text-sm font-semibold tracking-wide hover:bg-academic-800 transition-colors cursor-pointer">
                    Verifikasi &amp; Masuk
                </button>
            </form>

            <div class="mt-8 pt-6 border-t border-slate-200 space-y-3">
                <div class="flex items-center justify-between gap-4">
                    <span class="text-xs text-slate-500">Sudah login atau ingin masuk lewat portal SkagaMap?</span>
                    <a href="{{ config('cbt.skagamap_base_url') . config('cbt.skagamap_staff_sso_path') }}?next=/admin"
                       class="shrink-0 border border-academic-800 px-3 py-1.5 text-xs font-semibold text-academic-900 hover:bg-academic-50 transition-colors">
                        Masuk via SSO SkagaMap &rarr;
                    </a>
                </div>
                <p class="text-[11px] text-slate-400">
                    Catatan: SSO otomatis aktif jika <code class="bg-slate-100 px-1 py-0.5 text-slate-600">CBT_ENABLED=true</code> di SkagaMap (atau gunakan parameter <code class="bg-slate-100 px-1 py-0.5 text-slate-600">&amp;test=1</code> khusus superadmin).
                </p>
            </div>
        </div>
    </section>
</div>
@endsection
