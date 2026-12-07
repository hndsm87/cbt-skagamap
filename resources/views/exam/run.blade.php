@extends('layouts.minimal')

@section('title', $package->title . ' — Ujian CBT')

@section('content')
<div class="min-h-screen flex flex-col bg-slate-100">
    {{-- Top Exam Bar --}}
    <header class="sticky top-0 z-30 bg-academic-950 text-white border-b border-academic-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-4">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-wider text-amber-400 truncate">
                    {{ $package->title }}
                </p>
                <p class="text-xs text-slate-300 truncate">
                    {{ $student?->nama ?? $user?->name }}
                    @if ($student?->nis)
                        &middot; NIS {{ $student->nis }}
                    @endif
                    @if ($student?->kelas_nama)
                        &middot; {{ $student->kelas_nama }}
                    @endif
                </p>
            </div>

            <div class="flex items-center gap-3 sm:gap-4 shrink-0">
                <div id="sync-status" class="hidden md:flex items-center gap-1.5 border border-academic-700 bg-academic-900 px-2.5 py-1 text-[11px] font-medium text-slate-200">
                    <span id="sync-dot" class="inline-block h-2 w-2 bg-emerald-400"></span>
                    <span id="sync-text">Tersinkron</span>
                </div>

                <div id="timer-box" class="border border-academic-700 bg-academic-900 px-3 py-1 text-center">
                    <span class="block text-[9px] uppercase tracking-widest text-slate-400">Sisa Waktu</span>
                    <span id="timer-display" class="font-mono text-sm sm:text-base font-bold tabular-nums text-white">--:--:--</span>
                </div>

                <button type="button" id="open-submit-modal-btn"
                        class="bg-amber-500 text-academic-950 px-3 sm:px-4 py-2 text-xs font-bold uppercase tracking-wider hover:bg-amber-400 cursor-pointer">
                    Selesai
                </button>
            </div>
        </div>
    </header>

    {{-- Mobile Sync Status Strip --}}
    <div id="mobile-sync-strip" class="md:hidden bg-white border-b border-slate-300 px-4 py-1.5 text-[11px] flex items-center justify-between text-slate-600">
        <span id="mobile-sync-text">Tersinkron dengan server</span>
        <span id="mobile-progress-text" class="tabular-nums font-semibold">0 / 0</span>
    </div>

    {{-- Main Workspace --}}
    <div class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 py-6 grid lg:grid-cols-12 gap-6 items-start">
        {{-- Question Panel --}}
        <section class="lg:col-span-8 bg-white border border-slate-300 flex flex-col">
            <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 bg-slate-50">
                <div class="flex items-center gap-3">
                    <span id="q-number-badge" class="bg-academic-950 text-white px-3 py-1 text-xs font-bold uppercase tracking-wider tabular-nums">
                        Soal No. 1
                    </span>
                    <span id="q-type-badge" class="border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wider text-slate-700">
                        Pilihan Ganda
                    </span>
                </div>

                <div class="flex items-center gap-4">
                    <div class="flex items-center border border-slate-300 bg-white text-xs">
                        <button type="button" data-font-size="sm" class="font-size-btn px-2 py-1 hover:bg-slate-100 cursor-pointer" title="Ukuran teks kecil">A-</button>
                        <button type="button" data-font-size="base" class="font-size-btn px-2 py-1 border-x border-slate-300 bg-slate-100 font-semibold cursor-pointer" title="Ukuran teks normal">A</button>
                        <button type="button" data-font-size="lg" class="font-size-btn px-2 py-1 hover:bg-slate-100 cursor-pointer" title="Ukuran teks besar">A+</button>
                    </div>

                    <label class="inline-flex items-center gap-2 border border-amber-400 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-900 cursor-pointer select-none">
                        <input id="doubtful-checkbox" type="checkbox" class="h-4 w-4 border-amber-500">
                        <span>Ragu-ragu</span>
                    </label>
                </div>
            </div>

            <div id="question-body" class="p-6 space-y-6 text-sm leading-relaxed text-slate-900">
                <div id="q-image-wrap" class="hidden">
                    <img id="q-image" src="" alt="Lampiran soal" class="max-h-80 border border-slate-200">
                </div>

                <div id="q-content" class="math-content"></div>

                <div id="q-answer-area" class="pt-2 space-y-2.5"></div>
            </div>

            <div class="px-5 py-4 border-t border-slate-200 bg-slate-50 flex items-center justify-between gap-3">
                <button type="button" id="prev-btn"
                        class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-800 hover:bg-slate-100 disabled:opacity-40 cursor-pointer disabled:cursor-not-allowed">
                    &larr; Sebelumnya
                </button>

                <span id="q-position-label" class="text-xs text-slate-500 tabular-nums font-medium"></span>

                <button type="button" id="next-btn"
                        class="bg-academic-950 text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                    Berikutnya &rarr;
                </button>
            </div>
        </section>

        {{-- Question Number Navigator --}}
        <aside class="lg:col-span-4 bg-white border border-slate-300">
            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-800">Navigasi Nomor Soal</h2>
                <span id="nav-summary-counts" class="text-xs text-slate-500 tabular-nums"></span>
            </div>

            <div class="p-4">
                <div id="question-nav-grid" class="grid grid-cols-5 sm:grid-cols-8 lg:grid-cols-5 gap-2"></div>

                <div class="mt-5 pt-4 border-t border-slate-200 grid grid-cols-3 gap-2 text-[11px] text-slate-600">
                    <div class="flex items-center gap-1.5">
                        <span class="inline-block h-3 w-3 bg-emerald-600"></span>
                        <span>Dijawab</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="inline-block h-3 w-3 bg-amber-400 border border-amber-600"></span>
                        <span>Ragu</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="inline-block h-3 w-3 bg-white border border-slate-400"></span>
                        <span>Kosong</span>
                    </div>
                </div>
            </div>
        </aside>
    </div>
</div>

{{-- Flat Submit Confirmation Modal --}}
<div id="submit-modal" class="fixed inset-0 z-50 hidden bg-slate-950/60 flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-white border border-slate-300">
        <div class="bg-academic-950 text-white px-5 py-3.5 border-b border-academic-800">
            <h3 class="text-sm font-semibold uppercase tracking-wider">Konfirmasi Pengumpulan Ujian</h3>
        </div>

        <div class="p-5 space-y-4">
            <p class="text-sm text-slate-700 leading-relaxed">
                Pastikan seluruh jawaban telah diperiksa. Setelah dikumpulkan, Anda tidak dapat mengubah jawaban lagi.
            </p>

            <table class="min-w-full border border-slate-200 divide-y divide-slate-200 text-xs">
                <tbody class="divide-y divide-slate-200">
                    <tr>
                        <th class="bg-slate-50 px-3 py-2 text-left font-semibold text-slate-600">Soal Dijawab</th>
                        <td id="modal-answered" class="px-3 py-2 text-right font-mono font-bold text-emerald-700">0</td>
                    </tr>
                    <tr>
                        <th class="bg-slate-50 px-3 py-2 text-left font-semibold text-slate-600">Ditandai Ragu-ragu</th>
                        <td id="modal-doubtful" class="px-3 py-2 text-right font-mono font-bold text-amber-700">0</td>
                    </tr>
                    <tr>
                        <th class="bg-slate-50 px-3 py-2 text-left font-semibold text-slate-600">Belum Dijawab</th>
                        <td id="modal-unanswered" class="px-3 py-2 text-right font-mono font-bold text-rose-700">0</td>
                    </tr>
                </tbody>
            </table>

            <div class="pt-2 flex items-center justify-end gap-3 border-t border-slate-200">
                <button type="button" id="cancel-submit-btn"
                        class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-700 hover:bg-slate-100 cursor-pointer">
                    Kembali Mengerjakan
                </button>
                <button type="button" id="confirm-submit-btn"
                        class="bg-emerald-700 text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-emerald-800 cursor-pointer">
                    Ya, Kumpulkan Sekarang
                </button>
            </div>
        </div>
    </div>
</div>

<script>
window.__CBT_EXAM_DATA__ = @json($examPayload);
window.__CBT_ROUTES__ = {
    answer: @json(route('exam.attempts.answer', $attempt)),
    syncBatch: @json(route('exam.attempts.sync-batch', $attempt)),
    submit: @json(route('exam.attempts.submit', $attempt))
};
window.__CBT_CSRF__ = @json(csrf_token());

document.addEventListener('DOMContentLoaded', () => {
    const data = window.__CBT_EXAM_DATA__;
    const routes = window.__CBT_ROUTES__;
    const csrf = window.__CBT_CSRF__;
    const questions = Array.isArray(data.questions) ? data.questions : [];
    const storageKey = `cbt_attempt_${data.attempt_id}`;

    const TYPE_LABELS = {
        pg: 'Pilihan Ganda',
        pg_kompleks: 'PG Kompleks',
        isian: 'Isian Singkat',
        esai: 'Esai / Uraian'
    };

    const state = {
        currentIndex: 0,
        answers: {}, // { [questionId]: { answer, is_doubtful, synced, updated_at } }
        remainingSeconds: Number(data.remaining_seconds || 0),
        submitting: false,
        textDebounceTimer: null
    };

    // Hydrate from server + merge any unsynced localStorage backup
    let localCache = {};
    try {
        localCache = JSON.parse(localStorage.getItem(storageKey) || '{}') || {};
    } catch (e) {
        localCache = {};
    }

    questions.forEach((q) => {
        const localEntry = localCache[q.id];
        if (localEntry && localEntry.synced === false) {
            state.answers[q.id] = localEntry;
        } else {
            state.answers[q.id] = {
                answer: q.saved_answer || null,
                is_doubtful: Boolean(q.is_doubtful),
                synced: true,
                updated_at: Date.now()
            };
        }
    });

    const persistLocal = () => {
        try {
            localStorage.setItem(storageKey, JSON.stringify(state.answers));
        } catch (e) {
            // Ignore quota errors
        }
    };

    const isQuestionAnswered = (q) => {
        const entry = state.answers[q.id];
        if (!entry || !entry.answer) return false;
        if (q.type === 'pg') return Boolean(entry.answer.selected);
        if (q.type === 'pg_kompleks') return Array.isArray(entry.answer.selected) && entry.answer.selected.length > 0;
        return typeof entry.answer.text === 'string' && entry.answer.text.trim() !== '';
    };

    const setSyncIndicator = (status, label) => {
        const dot = document.getElementById('sync-dot');
        const text = document.getElementById('sync-text');
        const mobileText = document.getElementById('mobile-sync-text');

        if (dot) {
            dot.className = 'inline-block h-2 w-2 ' + (
                status === 'ok' ? 'bg-emerald-400' :
                status === 'saving' ? 'bg-amber-400' : 'bg-rose-400'
            );
        }
        if (text) text.textContent = label;
        if (mobileText) mobileText.textContent = label;
    };

    const sendSingleAnswer = async (questionId) => {
        const entry = state.answers[questionId];
        if (!entry || state.submitting) return;

        setSyncIndicator('saving', 'Menyimpan...');
        try {
            const res = await fetch(routes.answer, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf
                },
                body: JSON.stringify({
                    question_id: questionId,
                    answer: entry.answer,
                    is_doubtful: entry.is_doubtful
                })
            });

            const json = await res.json();
            if (json.finished && json.redirect_url) {
                localStorage.removeItem(storageKey);
                window.location.href = json.redirect_url;
                return;
            }

            if (res.ok && json.ok) {
                entry.synced = true;
                persistLocal();
                if (typeof json.remaining_seconds === 'number') {
                    state.remainingSeconds = json.remaining_seconds;
                }
                setSyncIndicator('ok', `Tersimpan ${json.saved_at || ''}`);
            } else {
                setSyncIndicator('offline', 'Gagal sinkron (tersimpan lokal)');
            }
        } catch (err) {
            setSyncIndicator('offline', 'Offline — tersimpan lokal');
        }
    };

    const getUnsyncedItems = () => {
        const items = [];
        questions.forEach((q) => {
            const entry = state.answers[q.id];
            if (entry && entry.synced === false) {
                items.push({
                    question_id: q.id,
                    answer: entry.answer,
                    is_doubtful: entry.is_doubtful
                });
            }
        });
        return items;
    };

    const flushPendingBatch = async () => {
        const items = getUnsyncedItems();
        if (items.length === 0 || state.submitting) return;

        setSyncIndicator('saving', `Sinkron ${items.length} jawaban...`);
        try {
            const res = await fetch(routes.syncBatch, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf
                },
                body: JSON.stringify({ items })
            });
            const json = await res.json();
            if (json.finished && json.redirect_url) {
                localStorage.removeItem(storageKey);
                window.location.href = json.redirect_url;
                return;
            }
            if (res.ok && json.ok) {
                items.forEach((it) => {
                    if (state.answers[it.question_id]) {
                        state.answers[it.question_id].synced = true;
                    }
                });
                persistLocal();
                if (typeof json.remaining_seconds === 'number') {
                    state.remainingSeconds = json.remaining_seconds;
                }
                setSyncIndicator('ok', `Tersinkron ${json.saved_at || ''}`);
            }
        } catch (err) {
            setSyncIndicator('offline', 'Offline — tersimpan lokal');
        }
    };

    const updateAnswer = (questionId, newAnswer, newDoubtful, immediate = true) => {
        const current = state.answers[questionId] || { answer: null, is_doubtful: false };
        state.answers[questionId] = {
            answer: newAnswer !== undefined ? newAnswer : current.answer,
            is_doubtful: newDoubtful !== undefined ? newDoubtful : current.is_doubtful,
            synced: false,
            updated_at: Date.now()
        };
        persistLocal();
        renderNavigator();

        if (state.textDebounceTimer) {
            clearTimeout(state.textDebounceTimer);
            state.textDebounceTimer = null;
        }

        if (immediate) {
            sendSingleAnswer(questionId);
        } else {
            setSyncIndicator('saving', 'Mengetik...');
            state.textDebounceTimer = setTimeout(() => {
                sendSingleAnswer(questionId);
            }, 600);
        }
    };

    const renderNavigator = () => {
        const grid = document.getElementById('question-nav-grid');
        grid.innerHTML = '';

        let answeredCount = 0;
        let doubtfulCount = 0;

        questions.forEach((q, idx) => {
            const entry = state.answers[q.id] || {};
            const answered = isQuestionAnswered(q);
            const doubtful = Boolean(entry.is_doubtful);

            if (answered) answeredCount++;
            if (doubtful) doubtfulCount++;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = String(q.number);

            let classes = 'h-9 text-xs font-mono font-semibold border cursor-pointer transition-colors ';
            if (idx === state.currentIndex) {
                classes += 'ring-2 ring-academic-950 ring-offset-1 ';
            }
            if (doubtful) {
                classes += 'bg-amber-400 border-amber-600 text-slate-950';
            } else if (answered) {
                classes += 'bg-emerald-600 border-emerald-700 text-white';
            } else {
                classes += 'bg-white border-slate-300 text-slate-800 hover:bg-slate-100';
            }

            btn.className = classes;
            btn.addEventListener('click', () => goToQuestion(idx));
            grid.appendChild(btn);
        });

        const summaryText = `${answeredCount}/${questions.length} dijawab`;
        document.getElementById('nav-summary-counts').textContent = summaryText;
        const mobileProgress = document.getElementById('mobile-progress-text');
        if (mobileProgress) mobileProgress.textContent = summaryText;
    };

    const renderCurrentQuestion = () => {
        const q = questions[state.currentIndex];
        if (!q) return;

        const entry = state.answers[q.id] || { answer: null, is_doubtful: false };

        document.getElementById('q-number-badge').textContent = `Soal No. ${q.number}`;
        document.getElementById('q-type-badge').textContent = TYPE_LABELS[q.type] || q.type;
        document.getElementById('q-position-label').textContent = `${q.number} dari ${questions.length}`;
        document.getElementById('doubtful-checkbox').checked = Boolean(entry.is_doubtful);

        const imgWrap = document.getElementById('q-image-wrap');
        const imgEl = document.getElementById('q-image');
        if (q.image_url) {
            imgEl.src = q.image_url;
            imgWrap.classList.remove('hidden');
        } else {
            imgEl.src = '';
            imgWrap.classList.add('hidden');
        }

        const contentEl = document.getElementById('q-content');
        contentEl.innerHTML = q.content || '';
        if (typeof window.renderCbtMath === 'function') {
            window.renderCbtMath(contentEl);
        }

        const answerArea = document.getElementById('q-answer-area');
        answerArea.innerHTML = '';

        if (q.type === 'pg' || q.type === 'pg_kompleks') {
            const isMulti = q.type === 'pg_kompleks';
            const selectedSingle = entry.answer?.selected || '';
            const selectedMulti = Array.isArray(entry.answer?.selected) ? entry.answer.selected : [];

            q.options.forEach((opt) => {
                const isChecked = isMulti
                    ? selectedMulti.includes(opt.key)
                    : selectedSingle === opt.key;

                const labelEl = document.createElement('label');
                labelEl.className = 'flex items-start gap-3 border p-3.5 cursor-pointer transition-colors ' +
                    (isChecked ? 'border-academic-800 bg-academic-50' : 'border-slate-300 bg-white hover:bg-slate-50');

                const input = document.createElement('input');
                input.type = isMulti ? 'checkbox' : 'radio';
                input.name = `q_opt_${q.id}`;
                input.value = opt.key;
                input.checked = isChecked;
                input.className = 'mt-1 h-4 w-4 shrink-0';

                input.addEventListener('change', () => {
                    if (isMulti) {
                        const checkedKeys = Array.from(answerArea.querySelectorAll('input[type="checkbox"]:checked'))
                            .map((el) => el.value);
                        updateAnswer(q.id, { selected: checkedKeys }, undefined, true);
                    } else {
                        updateAnswer(q.id, { selected: opt.key }, undefined, true);
                    }
                    // Highlight selected row immediately
                    renderCurrentQuestion();
                });

                const letterSpan = document.createElement('span');
                letterSpan.className = 'font-mono text-sm font-bold text-slate-800 w-6 shrink-0 pt-0.5';
                letterSpan.textContent = `${opt.display_label}.`;

                const bodyWrap = document.createElement('div');
                bodyWrap.className = 'flex-1 min-w-0';

                if (opt.image_url) {
                    const optImg = document.createElement('img');
                    optImg.src = opt.image_url;
                    optImg.alt = `Opsi ${opt.display_label}`;
                    optImg.className = 'max-h-40 mb-2 border border-slate-200';
                    bodyWrap.appendChild(optImg);
                }

                const optContent = document.createElement('div');
                optContent.className = 'math-content text-slate-900';
                optContent.innerHTML = opt.content || '';
                bodyWrap.appendChild(optContent);

                labelEl.appendChild(input);
                labelEl.appendChild(letterSpan);
                labelEl.appendChild(bodyWrap);
                answerArea.appendChild(labelEl);

                if (typeof window.renderCbtMath === 'function') {
                    window.renderCbtMath(optContent);
                }
            });
        } else if (q.type === 'isian') {
            const input = document.createElement('input');
            input.type = 'text';
            input.value = entry.answer?.text || '';
            input.placeholder = 'Ketik jawaban singkat Anda di sini...';
            input.className = 'block w-full border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 focus:border-academic-800 focus:outline-none';

            input.addEventListener('input', () => {
                updateAnswer(q.id, { text: input.value }, undefined, false);
            });
            input.addEventListener('blur', () => {
                if (state.answers[q.id]?.synced === false) {
                    sendSingleAnswer(q.id);
                }
            });

            answerArea.appendChild(input);
        } else {
            const textarea = document.createElement('textarea');
            textarea.rows = 6;
            textarea.value = entry.answer?.text || '';
            textarea.placeholder = 'Tulis uraian jawaban Anda di sini...';
            textarea.className = 'block w-full border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 focus:border-academic-800 focus:outline-none';

            textarea.addEventListener('input', () => {
                updateAnswer(q.id, { text: textarea.value }, undefined, false);
            });
            textarea.addEventListener('blur', () => {
                if (state.answers[q.id]?.synced === false) {
                    sendSingleAnswer(q.id);
                }
            });

            answerArea.appendChild(textarea);
        }

        document.getElementById('prev-btn').disabled = state.currentIndex === 0;
        const nextBtn = document.getElementById('next-btn');
        if (state.currentIndex === questions.length - 1) {
            nextBtn.textContent = 'Selesai & Kumpulkan';
        } else {
            nextBtn.innerHTML = 'Berikutnya &rarr;';
        }

        renderNavigator();
    };

    const goToQuestion = (index) => {
        if (index < 0 || index >= questions.length) return;
        const currentQ = questions[state.currentIndex];
        if (currentQ && state.answers[currentQ.id]?.synced === false) {
            sendSingleAnswer(currentQ.id);
        }
        state.currentIndex = index;
        renderCurrentQuestion();
    };

    document.getElementById('prev-btn').addEventListener('click', () => goToQuestion(state.currentIndex - 1));
    document.getElementById('next-btn').addEventListener('click', () => {
        if (state.currentIndex === questions.length - 1) {
            openSubmitModal();
        } else {
            goToQuestion(state.currentIndex + 1);
        }
    });

    document.getElementById('doubtful-checkbox').addEventListener('change', (e) => {
        const q = questions[state.currentIndex];
        if (!q) return;
        updateAnswer(q.id, undefined, e.target.checked, true);
    });

    // Font size toggle
    const qBody = document.getElementById('question-body');
    document.querySelectorAll('.font-size-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            qBody.classList.remove('text-xs', 'text-sm', 'text-base', 'text-lg');
            const size = btn.dataset.fontSize;
            qBody.classList.add(size === 'sm' ? 'text-xs' : (size === 'lg' ? 'text-base' : 'text-sm'));
        });
    });

    // Submit modal & submit execution
    const modal = document.getElementById('submit-modal');
    const openSubmitModal = () => {
        let answered = 0;
        let doubtful = 0;
        questions.forEach((q) => {
            if (isQuestionAnswered(q)) answered++;
            if (state.answers[q.id]?.is_doubtful) doubtful++;
        });
        document.getElementById('modal-answered').textContent = String(answered);
        document.getElementById('modal-doubtful').textContent = String(doubtful);
        document.getElementById('modal-unanswered').textContent = String(questions.length - answered);
        modal.classList.remove('hidden');
    };

    const submitExam = async (timedOut = false) => {
        if (state.submitting) return;
        state.submitting = true;

        const confirmBtn = document.getElementById('confirm-submit-btn');
        if (confirmBtn) {
            confirmBtn.disabled = true;
            confirmBtn.textContent = 'Mengumpulkan...';
        }

        const pendingItems = getUnsyncedItems();

        try {
            const res = await fetch(routes.submit, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf
                },
                body: JSON.stringify({
                    timed_out: timedOut,
                    pending_items: pendingItems
                })
            });

            const json = await res.json();
            if (res.ok && json.redirect_url) {
                localStorage.removeItem(storageKey);
                window.location.href = json.redirect_url;
                return;
            }
        } catch (err) {
            // Fallback: submit via standard form if fetch failed
        }

        state.submitting = false;
        if (confirmBtn) {
            confirmBtn.disabled = false;
            confirmBtn.textContent = 'Ya, Kumpulkan Sekarang';
        }
        setSyncIndicator('offline', 'Koneksi terputus saat mengumpulkan, coba lagi.');
    };

    document.getElementById('open-submit-modal-btn').addEventListener('click', openSubmitModal);
    document.getElementById('cancel-submit-btn').addEventListener('click', () => modal.classList.add('hidden'));
    document.getElementById('confirm-submit-btn').addEventListener('click', () => submitExam(false));

    // Server-based countdown timer
    const timerDisplay = document.getElementById('timer-display');
    const timerBox = document.getElementById('timer-box');
    const formatTime = (sec) => {
        const s = Math.max(0, Math.floor(sec));
        const h = String(Math.floor(s / 3600)).padStart(2, '0');
        const m = String(Math.floor((s % 3600) / 60)).padStart(2, '0');
        const r = String(s % 60).padStart(2, '0');
        return `${h}:${m}:${r}`;
    };

    const tickTimer = () => {
        timerDisplay.textContent = formatTime(state.remainingSeconds);

        if (state.remainingSeconds <= 60) {
            timerBox.classList.add('border-rose-500', 'bg-rose-950');
        } else if (state.remainingSeconds <= 300) {
            timerBox.classList.add('border-amber-500');
        }

        if (state.remainingSeconds <= 0) {
            clearInterval(timerInterval);
            submitExam(true);
            return;
        }
        state.remainingSeconds -= 1;
    };

    tickTimer();
    const timerInterval = setInterval(tickTimer, 1000);

    // Signal recovery & periodic background retry for unsynced items
    window.addEventListener('online', flushPendingBatch);
    setInterval(flushPendingBatch, 20000);

    renderCurrentQuestion();
    flushPendingBatch();

    @if ($package->require_exam_browser)
    if (window.AndroidExamBridge && typeof window.AndroidExamBridge.enterExamMode === 'function') {
        window.AndroidExamBridge.enterExamMode();
    }
    @endif
});
</script>
@endsection
