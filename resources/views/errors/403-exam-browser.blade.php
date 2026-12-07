@extends('layouts.minimal')

@section('title', 'Akses Ditolak — Gunakan Browser Ujian Resmi')

@section('content')
<div class="flex-1 flex items-center justify-center p-6">
    <div class="w-full max-w-xl bg-white border border-slate-300">
        <div class="bg-academic-950 text-white px-6 py-4 border-b border-academic-800 flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-widest text-amber-400">Proteksi Keamanan Ujian (HTTP 403)</span>
            <span class="font-mono text-xs text-slate-400">EnsureExamBrowser</span>
        </div>

        <div class="p-6 space-y-5">
            <div>
                <h1 class="text-xl font-semibold text-slate-900">
                    @if ($isGeneralPortalApp)
                        Aplikasi Portal Umum Tidak Diizinkan untuk Ujian
                    @else
                        Halaman Ujian Hanya Dapat Dibuka di Aplikasi Ujian Resmi
                    @endif
                </h1>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">
                    @if ($isGeneralPortalApp)
                        Anda terdeteksi membuka halaman ujian melalui aplikasi portal umum SkagaMap. Silakan tutup dan masuk menggunakan aplikasi <strong>SKAGATGT EXAM / ExamBrowser</strong> resmi.
                    @else
                        Untuk menjaga integritas pelaksanaan ujian, halaman peserta CBT tidak dapat diakses melalui peramban umum. Gunakan aplikasi <strong>ExamBrowser Android</strong> atau <strong>Safe Exam Browser (SEB)</strong>.
                    @endif
                </p>
            </div>

            <table class="min-w-full border border-slate-200 divide-y divide-slate-200 text-xs">
                <tbody class="divide-y divide-slate-200">
                    <tr>
                        <th class="w-40 bg-slate-50 px-3 py-2 text-left font-semibold uppercase tracking-wider text-slate-600">Package Terdeteksi</th>
                        <td class="px-3 py-2 font-mono text-slate-800 break-all">{{ $requestedWith !== '' ? $requestedWith : '(tidak ada header package)' }}</td>
                    </tr>
                    <tr>
                        <th class="bg-slate-50 px-3 py-2 text-left font-semibold uppercase tracking-wider text-slate-600">User-Agent</th>
                        <td class="px-3 py-2 font-mono text-slate-700 break-all">{{ $userAgent !== '' ? $userAgent : '-' }}</td>
                    </tr>
                </tbody>
            </table>

            <div class="pt-2 flex items-center justify-between border-t border-slate-200 text-xs text-slate-500">
                <span>Hubungi proktor ruang jika mengalami kendala perangkat.</span>
                <a href="{{ config('cbt.skagamap_base_url') }}" class="font-semibold text-academic-800 hover:underline">
                    Kembali ke SkagaMap
                </a>
            </div>
        </div>
    </div>
</div>
@endsection
