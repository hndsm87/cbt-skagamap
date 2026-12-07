@extends('layouts.app')

@section('title', ($isEdit ? 'Edit Soal' : 'Tambah Soal') . ' — ' . $bank->title)

@section('content')
@php
    $currentType = old('type', $question->type ?: 'pg');
    $existingOptions = $isEdit ? $question->options->keyBy('label') : collect();
    $existingKey = (array) ($question->answer_key ?? []);
@endphp

<div class="max-w-4xl space-y-6">
    <div class="pb-4 border-b border-slate-300 flex items-center justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-academic-700">{{ $bank->code }} &mdash; {{ $bank->title }}</p>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">
                {{ $isEdit ? 'Edit Butir Soal No. ' . $question->order_number : 'Tambah Butir Soal Manual' }}
            </h1>
        </div>
        <a href="{{ route('admin.question-banks.show', $bank) }}" class="text-xs font-semibold uppercase tracking-wider text-slate-600 hover:text-slate-900">
            &larr; Kembali ke Bank Soal
        </a>
    </div>

    @if ($errors->any())
        <div class="border-l-4 border-rose-600 bg-rose-50 border-y border-r border-rose-200 px-4 py-3 text-sm text-rose-900">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST"
          action="{{ $isEdit ? route('admin.question-banks.questions.update', [$bank, $question]) : route('admin.question-banks.questions.store', $bank) }}"
          enctype="multipart/form-data"
          class="bg-white border border-slate-300 p-6 space-y-6">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <div class="grid sm:grid-cols-3 gap-4">
            <div>
                <label for="order_number" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Nomor Urut</label>
                <input id="order_number" name="order_number" type="number" min="1" required
                       value="{{ old('order_number', $question->order_number ?? 1) }}"
                       class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums focus:border-academic-800 focus:outline-none">
            </div>

            <div>
                <label for="question-type" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Tipe Soal</label>
                <select id="question-type" name="type" class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
                    @foreach (\App\Models\Question::typeLabels() as $val => $label)
                        <option value="{{ $val }}" @selected($currentType === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="weight" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Bobot Nilai</label>
                <input id="weight" name="weight" type="number" step="0.01" min="0.01" max="100" required
                       value="{{ old('weight', $question->weight ?? '1.00') }}"
                       class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums focus:border-academic-800 focus:outline-none">
            </div>
        </div>

        {{-- Pertanyaan & Live Preview KaTeX --}}
        <div>
            <div class="flex items-center justify-between">
                <label for="question-content" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">
                    Pertanyaan / Stimulus
                </label>
                <button type="button" id="preview-math-btn" class="text-xs font-semibold text-academic-800 hover:underline cursor-pointer">
                    Refresh Preview Rumus KaTeX
                </button>
            </div>
            <textarea id="question-content" name="content" rows="5" required
                      placeholder="Tulis soal di sini. Gunakan $...$ untuk rumus matematika inline atau $$...$$ untuk display."
                      class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm font-mono text-slate-900 focus:border-academic-800 focus:outline-none">{{ old('content', $question->content) }}</textarea>
            <div class="mt-2 border border-slate-200 bg-slate-50 px-4 py-3">
                <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Preview Tampilan &amp; KaTeX</span>
                <div id="question-preview" class="mt-1 math-content text-sm text-slate-900 min-h-6"></div>
            </div>
        </div>

        {{-- Gambar Utama Soal --}}
        <div class="border-t border-slate-200 pt-4">
            <label for="image" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Gambar Lampiran Soal (Opsional, maks. 4 MB)</label>
            <input id="image" name="image" type="file" accept="image/*" class="mt-1.5 block text-xs text-slate-600 file:mr-3 file:border file:border-slate-300 file:bg-slate-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-slate-700">
            @if ($isEdit && $question->image_path)
                <div class="mt-3 flex items-center gap-4">
                    <img src="{{ Storage::disk('public')->url($question->image_path) }}" alt="Gambar saat ini" class="max-h-32 border border-slate-200">
                    <label class="inline-flex items-center gap-2 text-xs text-rose-700 cursor-pointer">
                        <input type="checkbox" name="remove_image" value="1">
                        <span>Hapus gambar ini</span>
                    </label>
                </div>
            @endif
        </div>

        {{-- Opsi A-E (untuk PG & PG Kompleks) --}}
        <div id="options-section" class="border-t border-slate-200 pt-5 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-800">Pilihan Jawaban (A &ndash; E) &amp; Kunci</h2>
                <span class="text-xs text-slate-500">Kosongkan opsi jika hanya memakai A&ndash;D</span>
            </div>

            <div class="border border-slate-200 divide-y divide-slate-200">
                @foreach (['A', 'B', 'C', 'D', 'E'] as $label)
                    @php
                        $opt = $existingOptions->get($label);
                        $optContent = old("options.{$label}.content", $opt?->content);
                        $isPgChecked = old('answer_pg', $existingKey[0] ?? '') === $label;
                        $isPgkChecked = in_array($label, (array) old('answer_pgk', $existingKey), true);
                    @endphp
                    <div class="p-3 grid sm:grid-cols-12 gap-3 items-start">
                        <div class="sm:col-span-2 flex items-center gap-3 pt-1.5">
                            <span class="font-mono text-sm font-bold text-slate-800 w-5">{{ $label }}.</span>
                            <label class="pg-key-wrap inline-flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer">
                                <input type="radio" name="answer_pg" value="{{ $label }}" @checked($isPgChecked)>
                                <span>Benar</span>
                            </label>
                            <label class="pgk-key-wrap inline-flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer">
                                <input type="checkbox" name="answer_pgk[]" value="{{ $label }}" @checked($isPgkChecked)>
                                <span>Benar</span>
                            </label>
                        </div>

                        <div class="sm:col-span-7">
                            <textarea name="options[{{ $label }}][content]" rows="2"
                                      placeholder="Teks opsi {{ $label }} (mendukung $...$)"
                                      class="block w-full border border-slate-300 bg-white px-2.5 py-1.5 text-sm focus:border-academic-800 focus:outline-none">{{ $optContent }}</textarea>
                        </div>

                        <div class="sm:col-span-3 space-y-1">
                            <input type="file" name="options[{{ $label }}][image]" accept="image/*" class="block w-full text-[11px] text-slate-600">
                            @if ($opt?->image_path)
                                <div class="flex items-center gap-2">
                                    <img src="{{ Storage::disk('public')->url($opt->image_path) }}" alt="Opsi {{ $label }}" class="h-10 border border-slate-200">
                                    <label class="text-[11px] text-rose-700 cursor-pointer">
                                        <input type="checkbox" name="options[{{ $label }}][remove_image]" value="1"> Hapus
                                    </label>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Kunci Isian / Rubrik Esai --}}
        <div id="text-key-section" class="border-t border-slate-200 pt-5">
            <label for="answer_text" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">
                Kunci Jawaban Isian / Rubrik Esai
            </label>
            <p class="mt-0.5 text-xs text-slate-500">
                Untuk <strong>Isian Singkat</strong>, pisahkan beberapa variasi jawaban benar dengan titik koma (<code>;</code>), mis. <code>Samarinda; Kota Samarinda</code>.
            </p>
            <textarea id="answer_text" name="answer_text" rows="3"
                      class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">{{ old('answer_text', implode('; ', $existingKey)) }}</textarea>
        </div>

        <div class="border-t border-slate-200 pt-5">
            <label for="explanation" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Pembahasan (Opsional)</label>
            <textarea id="explanation" name="explanation" rows="2"
                      class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">{{ old('explanation', $question->explanation) }}</textarea>
        </div>

        <div class="pt-4 border-t border-slate-200 flex items-center justify-end gap-3">
            <a href="{{ route('admin.question-banks.show', $bank) }}" class="border border-slate-300 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-700 hover:bg-slate-50">
                Batal
            </a>
            <button type="submit" class="bg-academic-950 text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Butir Soal' }}
            </button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const typeSelect = document.getElementById('question-type');
    const optionsSection = document.getElementById('options-section');
    const textKeySection = document.getElementById('text-key-section');
    const pgKeyWraps = document.querySelectorAll('.pg-key-wrap');
    const pgkKeyWraps = document.querySelectorAll('.pgk-key-wrap');

    const syncVisibility = () => {
        const type = typeSelect.value;
        const isChoice = type === 'pg' || type === 'pg_kompleks';
        optionsSection.style.display = isChoice ? 'block' : 'none';
        textKeySection.style.display = isChoice ? 'none' : 'block';
        pgKeyWraps.forEach((el) => { el.style.display = type === 'pg' ? 'inline-flex' : 'none'; });
        pgkKeyWraps.forEach((el) => { el.style.display = type === 'pg_kompleks' ? 'inline-flex' : 'none'; });
    };

    typeSelect.addEventListener('change', syncVisibility);
    syncVisibility();

    const contentInput = document.getElementById('question-content');
    const previewBox = document.getElementById('question-preview');
    const previewBtn = document.getElementById('preview-math-btn');

    const updatePreview = () => {
        previewBox.innerHTML = contentInput.value
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/\n/g, '<br>');
        if (typeof window.renderCbtMath === 'function') {
            window.renderCbtMath(previewBox);
        }
    };

    previewBtn.addEventListener('click', updatePreview);
    contentInput.addEventListener('input', updatePreview);
    updatePreview();
});
</script>
@endsection
