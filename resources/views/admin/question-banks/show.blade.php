@extends('layouts.app')

@section('title', $bank->title . ' — ' . config('app.name'))

@section('content')
<div class="space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4 pb-5 border-b border-slate-300">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-academic-700">
                <a href="{{ route('admin.question-banks.index') }}" class="hover:underline">Bank Soal</a>
                <span class="text-slate-400">/</span>
                <span class="font-mono">{{ $bank->code }}</span>
            </div>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">{{ $bank->title }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                Mapel: <strong>{{ $bank->mapel?->nama_mapel ?? 'Umum' }}</strong>
                &middot; Tingkat: <strong>{{ $bank->tingkatan ? 'Kelas ' . $bank->tingkatan : 'Semua' }}</strong>
                &middot; Penyusun: <strong>{{ $bank->creator?->name ?? '-' }}</strong>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('update', $bank)
                <a href="{{ route('admin.question-banks.import.form', $bank) }}"
                   class="border border-emerald-700 bg-emerald-50 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-emerald-900 hover:bg-emerald-100">
                    Import Word (.docx)
                </a>
                <a href="{{ route('admin.question-banks.questions.create', $bank) }}"
                   class="bg-academic-950 text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800">
                    + Tambah Soal
                </a>
                <a href="{{ route('admin.question-banks.edit', $bank) }}"
                   class="border border-slate-300 bg-white px-3 py-2 text-xs font-semibold uppercase tracking-wider text-slate-700 hover:bg-slate-100">
                    Ubah Info
                </a>
            @endcan

            @can('delete', $bank)
                <form method="POST" action="{{ route('admin.question-banks.destroy', $bank) }}"
                      onsubmit="return confirm('Hapus seluruh bank soal ini beserta semua butir soalnya?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="border border-rose-300 bg-white px-3 py-2 text-xs font-semibold uppercase tracking-wider text-rose-700 hover:bg-rose-50 cursor-pointer">
                        Hapus Bank
                    </button>
                </form>
            @endcan
        </div>
    </div>

    {{-- Tab Filter Tipe Soal --}}
    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-300">
        <div class="flex flex-wrap items-center gap-1">
            @php
                $tabs = [
                    '' => 'Semua Butir (' . $bank->questions()->count() . ')',
                    'pg' => 'Pilihan Ganda',
                    'pg_kompleks' => 'PG Kompleks',
                    'isian' => 'Isian Singkat',
                    'esai' => 'Esai / Uraian',
                ];
            @endphp
            @foreach ($tabs as $key => $label)
                <a href="{{ route('admin.question-banks.show', array_filter(['question_bank' => $bank, 'type' => $key ?: null])) }}"
                   class="px-4 py-2.5 text-xs font-semibold uppercase tracking-wider border-b-2 {{ (string) $typeFilter === $key ? 'border-academic-950 text-academic-950 bg-white' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
        <span class="text-xs text-slate-500 pb-2">Total ditampilkan: <strong class="tabular-nums text-slate-800">{{ $questions->count() }}</strong> soal</span>
    </div>

    {{-- Daftar Butir Soal (Flat Table-like Strip per Item) --}}
    <div class="bg-white border border-slate-300 divide-y divide-slate-200">
        @forelse ($questions as $question)
            <article class="p-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-200">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="inline-flex items-center justify-center bg-academic-950 text-white px-2.5 py-1 text-xs font-semibold tabular-nums">
                            No. {{ $question->order_number }}
                        </span>
                        <span class="border border-slate-300 bg-slate-50 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wider text-slate-700">
                            {{ $question->typeLabel() }}
                        </span>
                        <span class="text-xs text-slate-600 tabular-nums">
                            Bobot: <strong class="text-slate-900">{{ number_format((float) $question->weight, 2) }}</strong>
                        </span>
                        <span class="text-[11px] uppercase tracking-wider text-slate-400">
                            Sumber: {{ $question->source }}
                        </span>
                    </div>

                    @can('update', $bank)
                        <div class="flex items-center gap-3 text-xs font-semibold">
                            <a href="{{ route('admin.question-banks.questions.edit', [$bank, $question]) }}" class="text-academic-800 hover:underline">
                                Edit Soal
                            </a>
                            <form method="POST" action="{{ route('admin.question-banks.questions.destroy', [$bank, $question]) }}"
                                  onsubmit="return confirm('Hapus butir soal No. {{ $question->order_number }}?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-rose-700 hover:underline cursor-pointer">Hapus</button>
                            </form>
                        </div>
                    @endcan
                </div>

                @if ($question->image_path)
                    <div>
                        <img src="{{ Storage::disk('public')->url($question->image_path) }}" alt="Gambar soal {{ $question->order_number }}" class="max-h-72 border border-slate-200">
                    </div>
                @endif

                <div class="math-content text-sm text-slate-900 leading-relaxed">
                    {!! $question->content !!}
                </div>

                @if (in_array($question->type, [\App\Models\Question::TYPE_PG, \App\Models\Question::TYPE_PG_KOMPLEKS], true))
                    <table class="w-full border border-slate-200 divide-y divide-slate-200 text-sm">
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($question->options as $option)
                                <tr class="{{ $option->is_correct ? 'bg-emerald-50/70' : 'bg-white' }}">
                                    <td class="w-12 px-3 py-2 font-mono text-xs font-bold {{ $option->is_correct ? 'text-emerald-900' : 'text-slate-600' }} align-top">
                                        {{ $option->label }}.
                                    </td>
                                    <td class="px-3 py-2 text-slate-800 align-top">
                                        @if ($option->image_path)
                                            <img src="{{ Storage::disk('public')->url($option->image_path) }}" alt="Opsi {{ $option->label }}" class="max-h-40 mb-2 border border-slate-200">
                                        @endif
                                        <div class="math-content">{!! $option->content !!}</div>
                                    </td>
                                    <td class="w-24 px-3 py-2 text-right text-xs font-semibold align-top">
                                        @if ($option->is_correct)
                                            <span class="text-emerald-800 uppercase tracking-wider">Kunci</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <div class="border-l-4 border-emerald-600 bg-emerald-50 px-4 py-2.5 text-xs text-emerald-950">
                        <span class="font-semibold uppercase tracking-wider">Kunci / Rubrik:</span>
                        <span class="ml-1 math-content">{{ implode(' ; ', $question->answer_key ?? []) ?: '-' }}</span>
                    </div>
                @endif

                @if ($question->explanation)
                    <div class="border-l-4 border-slate-400 bg-slate-50 px-4 py-2.5 text-xs text-slate-700">
                        <span class="font-semibold uppercase tracking-wider text-slate-800">Pembahasan:</span>
                        <div class="mt-1 math-content">{!! $question->explanation !!}</div>
                    </div>
                @endif
            </article>
        @empty
            <div class="p-10 text-center text-sm text-slate-500">
                Belum ada butir soal pada kategori ini. Gunakan tombol <strong>+ Tambah Soal</strong> atau <strong>Import Word (.docx)</strong> di kanan atas.
            </div>
        @endforelse
    </div>
</div>
@endsection
