@extends('layouts.app')

@section('title', 'Import Soal Word (.docx) — ' . $bank->title)

@section('content')
<div class="space-y-6">
    <div class="pb-4 border-b border-slate-300 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-academic-700">
                <a href="{{ route('admin.question-banks.show', $bank) }}" class="hover:underline">{{ $bank->code }}</a>
                <span class="text-slate-400">/</span>
                <span>Import Word (.docx)</span>
            </div>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">Import Soal dari Dokumen Word</h1>
            <p class="mt-1 text-sm text-slate-600">
                Ekstrak otomatis teks, format, rumus KaTeX, dan gambar dari <code>.docx</code> dengan pratinjau sebelum disimpan.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('admin.question-banks.template-docx') }}"
               class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-800 hover:bg-slate-100">
                Unduh Template .docx
            </a>
            <a href="{{ route('admin.question-banks.show', $bank) }}"
               class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-700 hover:bg-slate-100">
                &larr; Kembali
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="border-l-4 border-rose-600 bg-rose-50 border-y border-r border-rose-200 px-4 py-3 text-sm text-rose-900">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- Panduan & Upload Form --}}
    <div class="grid lg:grid-cols-12 gap-6">
        <form method="POST" action="{{ route('admin.question-banks.import.preview', $bank) }}" enctype="multipart/form-data"
              class="lg:col-span-5 bg-white border border-slate-300 p-6 space-y-4">
            @csrf
            <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-800 border-b border-slate-200 pb-2">
                1. Unggah Dokumen Word (.docx)
            </h2>

            <div>
                <label for="docx_file" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Pilih File .docx (Maks. 20 MB)</label>
                <input id="docx_file" name="docx_file" type="file" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required
                       class="mt-2 block w-full border border-slate-300 bg-slate-50 px-3 py-2 text-xs text-slate-700">
            </div>

            <button type="submit" class="w-full bg-academic-950 text-white py-2.5 px-4 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                Proses &amp; Tampilkan Preview
            </button>
        </form>

        <div class="lg:col-span-7 bg-white border border-slate-300 p-6">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-800 border-b border-slate-200 pb-2">
                Aturan Penulisan Tag di Template Word
            </h2>
            <table class="mt-3 min-w-full divide-y divide-slate-200 text-xs">
                <tbody class="divide-y divide-slate-200">
                    <tr>
                        <th class="w-40 py-2 text-left font-mono text-academic-900">[SOAL]</th>
                        <td class="py-2 text-slate-700">Penanda awal tiap butir soal. Semua teks sebelum <code>[SOAL]</code> pertama diabaikan.</td>
                    </tr>
                    <tr>
                        <th class="py-2 text-left font-mono text-academic-900">[TIPE: ...]</th>
                        <td class="py-2 text-slate-700">Isi dengan <code>PG</code>, <code>PGK</code> (PG Kompleks), <code>ISIAN</code>, atau <code>ESAI</code>.</td>
                    </tr>
                    <tr>
                        <th class="py-2 text-left font-mono text-academic-900">[BOBOT: 1]</th>
                        <td class="py-2 text-slate-700">Opsional, bobot nilai soal (default <code>1</code>).</td>
                    </tr>
                    <tr>
                        <th class="py-2 text-left font-mono text-academic-900">[A] &ndash; [E]</th>
                        <td class="py-2 text-slate-700">Opsi jawaban untuk PG / PG Kompleks. Gambar boleh disisipkan di dalam opsi.</td>
                    </tr>
                    <tr>
                        <th class="py-2 text-left font-mono text-academic-900">[KUNCI: ...]</th>
                        <td class="py-2 text-slate-700">PG: <code>[KUNCI: C]</code> &middot; PGK: <code>[KUNCI: A, C]</code> &middot; Isian: <code>[KUNCI: jawaban1; jawaban2]</code>.</td>
                    </tr>
                    <tr>
                        <th class="py-2 text-left font-mono text-academic-900">$...$ / $$...$$</th>
                        <td class="py-2 text-slate-700">Delimiter rumus matematika KaTeX; gambar yang ditempel di Word otomatis diekstrak.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Halaman Preview Sebelum Simpan --}}
    @if ($preview)
        <form method="POST" action="{{ route('admin.question-banks.import.commit', $bank) }}" class="space-y-4">
            @csrf
            <input type="hidden" name="batch_id" value="{{ $preview['batch_id'] }}">

            <div class="bg-white border border-slate-300 px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="text-sm text-slate-800 space-x-4">
                    <span>Terbaca: <strong class="tabular-nums">{{ count($preview['questions']) }}</strong> soal</span>
                    <span>Gambar diekstrak: <strong class="tabular-nums">{{ $preview['images_count'] }}</strong></span>
                    <span class="{{ $preview['warnings_count'] > 0 ? 'text-amber-800 font-semibold' : 'text-emerald-800 font-semibold' }}">
                        Peringatan: {{ $preview['warnings_count'] }}
                    </span>
                </div>

                <div class="flex items-center gap-3">
                    <button type="submit" class="bg-emerald-700 text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-emerald-800 cursor-pointer">
                        Simpan Soal Terpilih ke Bank Soal
                    </button>
                </div>
            </div>

            <div class="bg-white border border-slate-300 divide-y divide-slate-200">
                @foreach ($preview['questions'] as $item)
                    @php
                        $num = $item['number'];
                        $hasWarnings = $item['warnings'] !== [];
                    @endphp
                    <div class="p-6 space-y-4 {{ $hasWarnings ? 'bg-amber-50/40' : 'bg-white' }}">
                        <div class="flex flex-wrap items-center justify-between gap-4 pb-3 border-b border-slate-200">
                            <label class="inline-flex items-center gap-2.5 cursor-pointer">
                                <input type="checkbox" name="selected[]" value="{{ $num }}" checked class="h-4 w-4 border-slate-400">
                                <span class="bg-academic-950 text-white px-2.5 py-0.5 text-xs font-semibold tabular-nums">
                                    Draft #{{ $num }}
                                </span>
                                <span class="text-xs font-semibold uppercase tracking-wider {{ $hasWarnings ? 'text-amber-800' : 'text-emerald-800' }}">
                                    {{ $hasWarnings ? 'Perlu Cek' : 'Siap Simpan' }}
                                </span>
                            </label>

                            <div class="flex flex-wrap items-center gap-3 text-xs">
                                <label class="flex items-center gap-1.5">
                                    <span class="text-slate-500 uppercase font-semibold">Tipe:</span>
                                    <select name="overrides[{{ $num }}][type]" class="border border-slate-300 bg-white px-2 py-1 text-xs">
                                        @foreach (\App\Models\Question::typeLabels() as $val => $label)
                                            <option value="{{ $val }}" @selected($item['type'] === $val)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="flex items-center gap-1.5">
                                    <span class="text-slate-500 uppercase font-semibold">Bobot:</span>
                                    <input type="number" step="0.01" min="0.01" name="overrides[{{ $num }}][weight]" value="{{ $item['weight'] }}"
                                           class="w-20 border border-slate-300 bg-white px-2 py-1 text-xs tabular-nums">
                                </label>
                                <label class="flex items-center gap-1.5">
                                    <span class="text-slate-500 uppercase font-semibold">Kunci:</span>
                                    <input type="text" name="overrides[{{ $num }}][answer_key]"
                                           value="{{ $item['type'] === 'isian' ? implode('; ', $item['answer_key']) : implode(', ', $item['answer_key']) }}"
                                           class="w-36 border border-slate-300 bg-white px-2 py-1 text-xs font-mono">
                                </label>
                            </div>
                        </div>

                        @if ($hasWarnings)
                            <div class="border-l-4 border-amber-500 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                                {{ implode(' | ', $item['warnings']) }}
                            </div>
                        @endif

                        <div class="math-content text-sm text-slate-900 leading-relaxed">
                            {!! $item['content'] !!}
                        </div>

                        @if ($item['options'] !== [])
                            <table class="w-full border border-slate-200 divide-y divide-slate-200 text-xs">
                                <tbody class="divide-y divide-slate-200">
                                    @foreach ($item['options'] as $opt)
                                        <tr class="{{ $opt['is_correct'] ? 'bg-emerald-50' : 'bg-white' }}">
                                            <td class="w-10 px-3 py-2 font-mono font-bold text-slate-700 align-top">{{ $opt['label'] }}.</td>
                                            <td class="px-3 py-2 text-slate-800 math-content align-top">{!! $opt['content'] !!}</td>
                                            <td class="w-20 px-3 py-2 text-right font-semibold text-emerald-800 align-top">
                                                {{ $opt['is_correct'] ? 'Kunci' : '' }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                @endforeach
            </div>
        </form>
    @endif
</div>
@endsection
