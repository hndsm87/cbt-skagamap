<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name', 'CBT Skaga'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen flex flex-col bg-slate-50 text-slate-900">
    <header class="bg-academic-950 text-white border-b border-academic-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-14 flex items-center justify-between gap-4">
            <div class="flex items-center gap-6">
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3 group">
                    <span class="inline-flex h-7 w-7 items-center justify-center bg-amber-500 text-academic-950 text-xs font-bold tracking-wider">
                        CBT
                    </span>
                    <div class="leading-tight">
                        <span class="block text-sm font-semibold tracking-wide text-white">SKAGA CBT</span>
                        <span class="block text-[10px] uppercase tracking-widest text-slate-400">Computer Based Test</span>
                    </div>
                </a>

                <nav class="hidden md:flex items-center border-l border-academic-800 pl-6 gap-1">
                    <a href="{{ route('admin.dashboard') }}"
                       class="px-3 py-1.5 text-xs font-medium uppercase tracking-wider {{ request()->routeIs('admin.dashboard') ? 'bg-academic-800 text-white border-b-2 border-amber-400' : 'text-slate-300 hover:text-white hover:bg-academic-900' }}">
                        {{ auth()->user()?->hasAnyRole(['superadmin', 'admin', 'panitia_ujian', 'operator_ujian']) ? 'Ikhtisar & Sinkronisasi' : 'Dashboard' }}
                    </a>
                    <a href="{{ route('admin.question-banks.index') }}"
                       class="px-3 py-1.5 text-xs font-medium uppercase tracking-wider {{ request()->routeIs('admin.question-banks.*') ? 'bg-academic-800 text-white border-b-2 border-amber-400' : 'text-slate-300 hover:text-white hover:bg-academic-900' }}">
                        Bank Soal
                    </a>
                    <a href="{{ route('admin.exam-packages.index') }}"
                       class="px-3 py-1.5 text-xs font-medium uppercase tracking-wider {{ request()->routeIs('admin.exam-packages.*') ? 'bg-academic-800 text-white border-b-2 border-amber-400' : 'text-slate-300 hover:text-white hover:bg-academic-900' }}">
                        Paket Ujian
                    </a>
                    <a href="{{ route('admin.monitoring.index') }}"
                       class="px-3 py-1.5 text-xs font-medium uppercase tracking-wider {{ request()->routeIs('admin.monitoring.*') || request()->routeIs('admin.exam-packages.analysis') ? 'bg-academic-800 text-white border-b-2 border-amber-400' : 'text-slate-300 hover:text-white hover:bg-academic-900' }}">
                        Monitoring &amp; Nilai
                    </a>
                </nav>
            </div>

            <div class="flex items-center gap-4">
                @auth
                    <div class="hidden sm:block text-right leading-tight">
                        <p class="text-xs font-medium text-white">{{ auth()->user()->name }}</p>
                        <p class="text-[11px] text-slate-400 uppercase tracking-wider">
                            {{ implode(', ', auth()->user()->roles ?? []) ?: 'Staf' }}
                        </p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"
                                class="border border-slate-600 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-academic-800 hover:text-white transition-colors cursor-pointer">
                            Keluar
                        </button>
                    </form>
                @endauth
            </div>
        </div>
    </header>

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8">
        @if (session('success'))
            <div class="mb-6 border-l-4 border-emerald-600 bg-emerald-50 border-y border-r border-emerald-200 px-4 py-3 text-sm text-emerald-900">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="mb-6 border-l-4 border-rose-600 bg-rose-50 border-y border-r border-rose-200 px-4 py-3 text-sm text-rose-900">
                {{ session('error') }}
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="border-t border-slate-200 bg-white py-4">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-500">
            <span>{{ config('app.name') }} &mdash; Terintegrasi dengan Portal SkagaMap</span>
            <div class="flex flex-wrap items-center gap-3 tabular-nums">
                <span>Supported by <strong class="font-semibold text-slate-700">ABCnet</strong></span>
                <span class="text-slate-300">|</span>
                <span>Zona Waktu: {{ config('app.timezone') }}</span>
            </div>
        </div>
    </footer>
</body>
</html>
