@extends('layouts.minimal')

@section('title', 'Autentikasi SSO Gagal — ' . config('app.name'))

@section('content')
<div class="flex-1 flex items-center justify-center p-6">
    <div class="w-full max-w-lg bg-white border border-slate-300">
        <div class="bg-academic-950 text-white px-6 py-4 border-b border-academic-800">
            <span class="text-xs font-semibold uppercase tracking-widest text-rose-400">Verifikasi Single Sign-On Gagal</span>
        </div>

        <div class="p-6 space-y-4">
            <h1 class="text-lg font-semibold text-slate-900">Tautan Masuk Tidak Valid atau Kedaluwarsa</h1>
            <p class="text-sm text-slate-700 leading-relaxed border-l-4 border-rose-600 bg-rose-50 px-4 py-3">
                {{ $message }}
            </p>
            <p class="text-xs text-slate-500 leading-relaxed">
                Demi keamanan, setiap tautan SSO hanya berlaku singkat dan hanya dapat digunakan satu kali. Silakan ulangi akses langsung dari portal SkagaMap.
            </p>

            <div class="pt-4 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
                <a href="{{ route('login') }}" class="text-xs font-semibold text-slate-700 hover:underline">
                    Login Staf Manual
                </a>
                <div class="flex items-center gap-2">
                    @auth
                        @if (auth()->user()->isStudentOnly())
                            <a href="{{ route('exam.entry') }}" class="border border-academic-800 bg-academic-50 text-academic-950 px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-100">
                                Ke Gerbang Ujian &rarr;
                            </a>
                        @elseif (auth()->user()->isStaff())
                            <a href="{{ route('admin.dashboard') }}" class="border border-academic-800 bg-academic-50 text-academic-950 px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-100">
                                Ke Dashboard Admin &rarr;
                            </a>
                        @endif
                    @endauth
                    <a href="{{ config('cbt.skagamap_base_url') }}" class="bg-academic-950 text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800">
                        Kembali ke SkagaMap
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
