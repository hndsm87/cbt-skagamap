@php
    $attachedBanks = $package ? $package->questionBanks->keyBy('id') : collect();
    $oldBankIds = array_map('intval', (array) old('question_banks', $attachedBanks->keys()->all()));
    $oldScheduleIds = array_map('intval', (array) old('schedule_ids', $selectedScheduleIds ?? []));
    $oldKelasIds = array_map('intval', (array) old('kelas_ids', $selectedKelasIds ?? []));
    $oldStudentIds = array_map('intval', (array) old('student_ids', $selectedStudentIds ?? []));
    $selectedScheduleMode = old('schedule_mode', $package?->schedule_mode ?? ($defaultScheduleMode ?? \App\Models\ExamPackage::SCHEDULE_SKAGAMAP));
    $selectedSessionId = old('skagamap_exam_session_id', $package?->skagamap_exam_session_id ?? ($defaultSessionId ?? ''));
    $initialCode = old('code', $package?->code ?? ($defaultCode ?? ''));
    $initialTitle = old('title', $package?->title ?? ($defaultTitle ?? ''));
    $initialStartsAt = old('starts_at', $package?->starts_at?->format('Y-m-d\TH:i') ?? ($defaultStartsAt ?? now()->format('Y-m-d\TH:i')));
    $initialEndsAt = old('ends_at', $package?->ends_at?->format('Y-m-d\TH:i') ?? ($defaultEndsAt ?? now()->addHours(2)->format('Y-m-d\TH:i')));
    $initialAccessToken = old('access_token', $package?->access_token ?? ($defaultAccessToken ?? ''));
    $initialRequireExamBrowser = (bool) old('require_exam_browser', $package?->require_exam_browser ?? false);
@endphp

<div class="space-y-2 pb-5 border-b border-slate-200">
    <span class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Jenis Jadwal Ujian</span>
    <div class="grid sm:grid-cols-2 gap-3">
        <label class="flex items-start gap-3 border border-slate-300 bg-white p-3.5 cursor-pointer hover:bg-slate-50 has-[:checked]:border-academic-800 has-[:checked]:bg-academic-50">
            <input type="radio" name="schedule_mode" value="{{ \App\Models\ExamPackage::SCHEDULE_SKAGAMAP }}"
                   class="schedule-mode-radio mt-0.5"
                   @checked($selectedScheduleMode === \App\Models\ExamPackage::SCHEDULE_SKAGAMAP)>
            <div>
                <span class="block text-xs font-semibold uppercase tracking-wider text-slate-900">Jadwal Resmi SkagaMap</span>
                <span class="block mt-0.5 text-[11px] text-slate-600">Terhubung ke jadwal ujian resmi panitia (ASAS/PAS), menggunakan token harian SkagaMap &amp; ExamBrowser.</span>
            </div>
        </label>
        <label class="flex items-start gap-3 border border-slate-300 bg-white p-3.5 cursor-pointer hover:bg-slate-50 has-[:checked]:border-academic-800 has-[:checked]:bg-academic-50">
            <input type="radio" name="schedule_mode" value="{{ \App\Models\ExamPackage::SCHEDULE_MANDIRI }}"
                   class="schedule-mode-radio mt-0.5"
                   @checked($selectedScheduleMode === \App\Models\ExamPackage::SCHEDULE_MANDIRI)>
            <div>
                <span class="block text-xs font-semibold uppercase tracking-wider text-slate-900">Jadwal Mandiri Guru</span>
                <span class="block mt-0.5 text-[11px] text-slate-600">Untuk ulangan harian, kuis, atau remedial. Jadwal, target kelas/siswa, &amp; token akses diatur langsung oleh guru.</span>
            </div>
        </label>
    </div>
</div>

<div class="grid sm:grid-cols-3 gap-4">
    <div>
        <label for="code" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Kode Paket</label>
        <input id="code" name="code" type="text"
               value="{{ $initialCode }}"
               data-auto="{{ $package ? '0' : '1' }}"
               class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm font-mono uppercase text-slate-900 focus:border-academic-800 focus:outline-none">
        <p class="mt-1 text-[11px] text-slate-500">Terisi otomatis oleh sistem dan bebas diubah sebelum disimpan.</p>
    </div>

    <div class="sm:col-span-2">
        <label for="title" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Nama / Judul Paket Ujian</label>
        <input id="title" name="title" type="text"
               value="{{ $initialTitle }}"
               data-auto="{{ $package ? '0' : '1' }}"
               class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">
        <p class="mt-1 text-[11px] text-slate-500">Otomatis mengikuti Sesi, Mapel, dan Tingkatan yang dipilih (bisa langsung simpan atau ubah manual).</p>
    </div>
</div>

<div class="grid sm:grid-cols-3 gap-4">
    <div id="session-field-wrap" class="{{ $selectedScheduleMode === \App\Models\ExamPackage::SCHEDULE_MANDIRI ? 'opacity-50' : '' }}">
        <label for="skagamap_exam_session_id" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Sesi Ujian (SkagaMap)</label>
        <select id="skagamap_exam_session_id" name="skagamap_exam_session_id" class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
            <option value="">-- Semua / Tidak Terikat Sesi --</option>
            @foreach ($sessions as $session)
                <option value="{{ $session->skagamap_id }}"
                        data-name="{{ $session->nama_ujian }}"
                        @selected((string) $selectedSessionId === (string) $session->skagamap_id)>
                    {{ $session->nama_ujian }} {{ $session->is_aktif ? '(Aktif)' : '' }}
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="skagamap_mapel_id" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Mata Pelajaran</label>
        <select id="skagamap_mapel_id" name="skagamap_mapel_id" class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
            <option value="">-- Pilih Mapel --</option>
            @foreach ($mapels as $mapel)
                <option value="{{ $mapel->skagamap_id }}"
                        data-name="{{ $mapel->nama_mapel }}"
                        data-kode="{{ $mapel->kode_mapel }}"
                        @selected((string) old('skagamap_mapel_id', $package?->skagamap_mapel_id) === (string) $mapel->skagamap_id)>
                    {{ $mapel->nama_mapel }}
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="tingkatan" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Tingkatan</label>
        <select id="tingkatan" name="tingkatan" class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
            <option value="">Semua Tingkat</option>
            @foreach (['X', 'XI', 'XII'] as $level)
                <option value="{{ $level }}" @selected(old('tingkatan', $package?->tingkatan) === $level)>Kelas {{ $level }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="grid sm:grid-cols-4 gap-4 border-t border-slate-200 pt-5">
    <div>
        <label for="duration_minutes" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Durasi (Menit)</label>
        <input id="duration_minutes" name="duration_minutes" type="number" min="5" max="480" required
               value="{{ old('duration_minutes', $package?->duration_minutes ?? 90) }}"
               class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums focus:border-academic-800 focus:outline-none">
    </div>

    <div>
        <label for="max_questions" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Batas Maks. Soal</label>
        <input id="max_questions" name="max_questions" type="number" min="1" max="500"
               value="{{ old('max_questions', $package?->max_questions) }}"
               placeholder="Kosong = Semua"
               class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums focus:border-academic-800 focus:outline-none">
    </div>

    <div>
        <label for="passing_score" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">KKM / Nilai Tuntas</label>
        <input id="passing_score" name="passing_score" type="number" step="0.01" min="0" max="100" required
               value="{{ old('passing_score', $package?->passing_score ?? '75.00') }}"
               class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums focus:border-academic-800 focus:outline-none">
    </div>

    <div>
        <label for="exam_mode" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Mode Ujian</label>
        <select id="exam_mode" name="exam_mode" class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm focus:border-academic-800 focus:outline-none">
            @foreach (\App\Models\ExamPackage::modeLabels() as $val => $label)
                <option value="{{ $val }}" @selected(old('exam_mode', $package?->exam_mode ?? 'strict') === $val)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 border-t border-slate-200 pt-4">
    <label class="flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
        <input type="checkbox" name="shuffle_questions" value="1" @checked(old('shuffle_questions', $package?->shuffle_questions ?? true))>
        <span>Acak Urutan Soal</span>
    </label>
    <label class="flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
        <input type="checkbox" name="shuffle_options" value="1" @checked(old('shuffle_options', $package?->shuffle_options ?? true))>
        <span>Acak Opsi Jawaban</span>
    </label>
    <label class="flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
        <input type="checkbox" name="show_score_after_submit" value="1" @checked(old('show_score_after_submit', $package?->show_score_after_submit ?? false))>
        <span>Tampilkan Nilai Usai Submit</span>
    </label>
    <label class="flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $package?->is_active ?? true))>
        <span>Paket Aktif</span>
    </label>
</div>

{{-- Pilih Sumber Bank Soal --}}
<div class="border-t border-slate-200 pt-5 space-y-3">
    <div>
        <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-800">1. Sumber Bank Soal (Wajib)</h2>
        <p class="text-xs text-slate-500">Centang bank soal yang dipakai. Memilih bank soal otomatis mengisi Mapel &amp; Tingkatan jika masih kosong.</p>
    </div>

    <div class="border border-slate-300 max-h-64 overflow-y-auto">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 font-semibold uppercase tracking-wider text-slate-600">
                <tr>
                    <th class="w-10 px-3 py-2 text-center">Pilih</th>
                    <th class="px-3 py-2 text-left">Bank Soal</th>
                    <th class="px-3 py-2 text-left">Mapel</th>
                    <th class="px-3 py-2 text-right">Tersedia</th>
                    <th class="w-36 px-3 py-2 text-right">Ambil (Opsional)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 bg-white">
                @forelse ($questionBanks as $bank)
                    @php
                        $pivot = $attachedBanks->get($bank->id)?->pivot;
                        $checked = in_array($bank->id, $oldBankIds, true);
                        $takeCount = old("bank_counts.{$bank->id}", $pivot?->question_count);
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 text-center">
                            <input type="checkbox"
                                   class="bank-checkbox"
                                   name="question_banks[]"
                                   value="{{ $bank->id }}"
                                   data-mapel-id="{{ $bank->skagamap_mapel_id }}"
                                   data-tingkatan="{{ $bank->tingkatan }}"
                                   @checked($checked)>
                        </td>
                        <td class="px-3 py-2">
                            <span class="font-semibold text-slate-900">{{ $bank->title }}</span>
                            <span class="ml-1 font-mono text-slate-500">({{ $bank->code }})</span>
                        </td>
                        <td class="px-3 py-2 text-slate-600">{{ $bank->mapel?->nama_mapel ?? '-' }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-slate-700">{{ $bank->questions_count }} soal</td>
                        <td class="px-3 py-2 text-right">
                            <input type="number" min="1" max="{{ max(1, $bank->questions_count) }}"
                                   name="bank_counts[{{ $bank->id }}]"
                                   value="{{ $takeCount }}"
                                   placeholder="Semua"
                                   class="w-24 border border-slate-300 px-2 py-1 text-right text-xs tabular-nums">
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-3 py-6 text-center text-slate-500">
                            Belum ada Bank Soal aktif. Buat Bank Soal terlebih dahulu.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Jadwal Mandiri Guru & Target Peserta (Mode Mandiri) --}}
<div id="panel-schedule-mandiri" class="border-t border-slate-200 pt-5 space-y-5 {{ $selectedScheduleMode === \App\Models\ExamPackage::SCHEDULE_MANDIRI ? '' : 'hidden' }}">
    <div>
        <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-800">2. Jadwal Mandiri Guru, Token &amp; Target Peserta (Wajib)</h2>
        <p class="text-xs text-slate-500">
            Atur rentang waktu pengerjaan, password/token mandiri dari guru, serta pilih kelas dan/atau siswa tertentu (mis. remedial) yang berhak mengikuti ujian ini.
        </p>
    </div>

    <div class="grid sm:grid-cols-3 gap-4">
        <div>
            <label for="starts_at" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Waktu Mulai</label>
            <input id="starts_at" name="starts_at" type="datetime-local"
                   value="{{ $initialStartsAt }}"
                   class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums focus:border-academic-800 focus:outline-none">
        </div>
        <div>
            <label for="ends_at" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Waktu Selesai</label>
            <input id="ends_at" name="ends_at" type="datetime-local"
                   value="{{ $initialEndsAt }}"
                   class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums focus:border-academic-800 focus:outline-none">
        </div>
        <div>
            <label for="access_token" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Token / Password Mandiri</label>
            <div class="mt-1.5 flex">
                <input id="access_token" name="access_token" type="text" maxlength="32"
                       value="{{ $initialAccessToken }}"
                       placeholder="Mis. UH1BIO atau X8K2MN"
                       class="block w-full border border-slate-300 bg-white px-3 py-2 text-sm font-mono text-slate-900 focus:border-academic-800 focus:outline-none">
                <button type="button" id="regenerate-token-btn"
                        class="shrink-0 border border-l-0 border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                    Acak
                </button>
            </div>
            <p class="mt-1 text-[11px] text-slate-500">Siswa wajib memasukkan token/password ini untuk membuka soal.</p>
        </div>
    </div>

    <div class="border border-slate-200 bg-slate-50 px-4 py-3">
        <label class="flex items-start gap-2.5 text-xs text-slate-800 cursor-pointer">
            <input type="checkbox" name="require_exam_browser" value="1" class="mt-0.5" @checked($initialRequireExamBrowser)>
            <span>
                <strong class="font-semibold">Wajibkan Aplikasi ExamBrowser / SEB</strong>
                <span class="block text-[11px] text-slate-500 mt-0.5">Biarkan tidak tercentang jika ingin siswa mengerjakan langsung dari browser HP/laptop biasa tanpa ExamBrowser.</span>
            </span>
        </label>
    </div>

    <div class="grid lg:grid-cols-12 gap-5">
        {{-- Target Per Kelas --}}
        <div class="lg:col-span-5 space-y-2">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-800">Target Per Kelas</h3>
                    <p class="text-[11px] text-slate-500">Seluruh siswa aktif di kelas yang dicentang dapat masuk.</p>
                </div>
                <button type="button" id="toggle-visible-kelas-btn" aria-pressed="false"
                        class="shrink-0 border border-slate-300 bg-white px-2 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                    Centang Semua
                </button>
            </div>
            <div class="flex items-center gap-2">
                <input type="text" id="kelas-search-input" placeholder="Cari kelas (mis. X APL)..."
                       class="block w-full border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-academic-800 focus:outline-none">
            </div>
            <div class="border border-slate-300 max-h-64 overflow-y-auto divide-y divide-slate-200 bg-white">
                @forelse ($kelasList as $kelas)
                    @php
                        $kelasChecked = in_array((int) $kelas->skagamap_id, $oldKelasIds, true);
                    @endphp
                    <label class="kelas-row flex items-center justify-between px-3 py-2 text-xs hover:bg-slate-50 cursor-pointer"
                           data-tingkatan="{{ $kelas->tingkatan }}"
                           data-search="{{ strtolower($kelas->tingkatan . ' ' . $kelas->nama) }}">
                        <span class="flex items-center gap-2.5 font-medium text-slate-900">
                            <input type="checkbox" class="kelas-checkbox" name="kelas_ids[]"
                                   value="{{ $kelas->skagamap_id }}" @checked($kelasChecked)>
                            <span>{{ $kelas->nama }}</span>
                        </span>
                        <span class="text-[11px] text-slate-400">Tk. {{ $kelas->tingkatan }}</span>
                    </label>
                @empty
                    <p class="px-3 py-6 text-center text-xs text-slate-500">Belum ada data kelas tersinkron.</p>
                @endforelse
            </div>
        </div>

        {{-- Target Per Individu (Remedial / Khusus) --}}
        <div class="lg:col-span-7 space-y-2">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-800">Target Siswa Tertentu (Opsional / Remedial)</h3>
                    <p class="text-[11px] text-slate-500">Centang siswa spesifik jika hanya siswa tertentu (mis. remedial) yang mengikuti ujian.</p>
                </div>
                <button type="button" id="toggle-visible-students-btn" aria-pressed="false"
                        class="shrink-0 border border-slate-300 bg-white px-2 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                    Centang Terlihat
                </button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <input type="text" id="student-search-input" placeholder="Cari nama atau NIS siswa..."
                       class="block w-full border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-academic-800 focus:outline-none">
                <select id="student-kelas-filter"
                        class="block w-full border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-academic-800 focus:outline-none">
                    <option value="">-- Semua Kelas --</option>
                    @foreach ($kelasList as $kelas)
                        <option value="{{ $kelas->skagamap_id }}">{{ $kelas->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="border border-slate-300 max-h-64 overflow-y-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 font-semibold uppercase tracking-wider text-slate-600 sticky top-0">
                        <tr>
                            <th class="w-10 px-3 py-2 text-center">Pilih</th>
                            <th class="px-3 py-2 text-left">NIS</th>
                            <th class="px-3 py-2 text-left">Nama Siswa</th>
                            <th class="px-3 py-2 text-left">Kelas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($studentsList as $student)
                            @php
                                $studentChecked = in_array((int) $student->id, $oldStudentIds, true);
                            @endphp
                            <tr class="student-row hover:bg-slate-50"
                                data-kelas-id="{{ $student->skagamap_kelas_id }}"
                                data-search="{{ strtolower(($student->nis ?? '') . ' ' . $student->nama . ' ' . ($student->kelas_nama ?? '')) }}">
                                <td class="px-3 py-1.5 text-center">
                                    <input type="checkbox" class="student-checkbox" name="student_ids[]"
                                           value="{{ $student->id }}" @checked($studentChecked)>
                                </td>
                                <td class="px-3 py-1.5 font-mono text-slate-600">{{ $student->nis ?? '-' }}</td>
                                <td class="px-3 py-1.5 font-medium text-slate-900">{{ $student->nama }}</td>
                                <td class="px-3 py-1.5 text-slate-600">{{ $student->kelas_nama ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-3 py-6 text-center text-slate-500">
                                    Belum ada data siswa aktif tersinkron.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Pemetaan Jadwal Ujian SkagaMap (Mode Resmi) --}}
<input type="hidden" id="has-schedule-selector-input" name="has_schedule_selector" value="{{ $selectedScheduleMode === \App\Models\ExamPackage::SCHEDULE_SKAGAMAP ? '1' : '0' }}">
<div id="panel-schedule-skagamap" class="border-t border-slate-200 pt-5 space-y-3 {{ $selectedScheduleMode === \App\Models\ExamPackage::SCHEDULE_MANDIRI ? 'hidden' : '' }}">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
            <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-800">2. Pilih Jadwal Ujian Kelas yang Diampu (Wajib)</h2>
            <p class="text-xs text-slate-500">
                Hanya jadwal yang dicentang di bawah ini yang akan memakai CBT paket ini (agar tidak nyasar ke kelas pengajar lain). Jadwal yang tidak dicentang tetap memakai link dari SkagaMap (mis. Google Form).
            </p>
        </div>
        <div class="flex items-center gap-3 shrink-0 text-xs">
            <label class="inline-flex items-center gap-1.5 text-slate-700 cursor-pointer">
                <input type="checkbox" id="show-all-schedules-toggle">
                <span>Tampilkan semua mapel</span>
            </label>
            <button type="button" id="select-visible-schedules-btn" aria-pressed="false"
                    class="border border-slate-300 bg-white px-2.5 py-1 font-semibold text-slate-800 hover:bg-slate-100 cursor-pointer">
                Centang Semua Terlihat
            </button>
        </div>
    </div>

    <div class="border border-slate-300 max-h-72 overflow-y-auto">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 font-semibold uppercase tracking-wider text-slate-600 sticky top-0">
                <tr>
                    <th class="w-10 px-3 py-2 text-center">Pilih</th>
                    <th class="px-3 py-2 text-left">Tanggal &amp; Jam</th>
                    <th class="px-3 py-2 text-left">Kelas</th>
                    <th class="px-3 py-2 text-left">Mata Pelajaran</th>
                    <th class="px-3 py-2 text-left">Ruang</th>
                    <th class="px-3 py-2 text-left">Status Link</th>
                </tr>
            </thead>
            <tbody id="schedule-rows-body" class="divide-y divide-slate-200 bg-white">
                @forelse ($schedules as $sched)
                    @php
                        $isChecked = in_array((int) $sched->skagamap_schedule_id, $oldScheduleIds, true);
                        $mappedPkgCode = $mappedScheduleMap[$sched->skagamap_schedule_id] ?? null;
                    @endphp
                    <tr class="schedule-row hover:bg-slate-50"
                        data-session-id="{{ $sched->skagamap_exam_session_id }}"
                        data-mapel-id="{{ $sched->skagamap_mapel_id }}"
                        data-tingkatan="{{ $sched->tingkatan }}">
                        <td class="px-3 py-2 text-center">
                            <input type="checkbox"
                                   class="schedule-checkbox"
                                   name="schedule_ids[]"
                                   value="{{ $sched->skagamap_schedule_id }}"
                                   @checked($isChecked)>
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap tabular-nums">
                            <span class="font-medium text-slate-900">{{ $sched->exam_date?->format('d M Y') ?? '-' }}</span>
                            <span class="text-slate-500 ml-1">{{ $sched->start_time }}&ndash;{{ $sched->end_time }}</span>
                        </td>
                        <td class="px-3 py-2 font-semibold text-slate-900">{{ $sched->class_nama ?? '-' }}</td>
                        <td class="px-3 py-2 text-slate-700">{{ $sched->mapel_nama ?? '-' }}</td>
                        <td class="px-3 py-2 text-slate-600">{{ $sched->room_nama ?? '-' }}</td>
                        <td class="px-3 py-2">
                            @if ($mappedPkgCode)
                                <span class="border border-academic-300 bg-academic-50 px-1.5 py-0.5 font-mono text-[10px] text-academic-900">
                                    CBT: {{ $mappedPkgCode }}
                                </span>
                            @elseif ($sched->link_ujian)
                                <span class="border border-slate-300 bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-700">
                                    Link Eksternal
                                </span>
                            @else
                                <span class="text-slate-400">Belum terisi</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-3 py-6 text-center text-slate-500">
                            Belum ada jadwal tersinkron dari SkagaMap. Jalankan sinkronisasi terlebih dahulu.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Jadwal Mandiri Guru & Target Peserta (Mode Mandiri) --}}
<div id="panel-schedule-mandiri" class="border-t border-slate-200 pt-5 space-y-5 {{ $selectedScheduleMode === \App\Models\ExamPackage::SCHEDULE_MANDIRI ? '' : 'hidden' }}">
    <div>
        <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-800">2. Jadwal Mandiri Guru, Token &amp; Target Peserta (Wajib)</h2>
        <p class="text-xs text-slate-500">
            Atur rentang waktu pengerjaan, password/token mandiri dari guru, serta pilih kelas dan/atau siswa tertentu (mis. remedial) yang berhak mengikuti ujian ini.
        </p>
    </div>

    <div class="grid sm:grid-cols-3 gap-4">
        <div>
            <label for="starts_at" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Waktu Mulai</label>
            <input id="starts_at" name="starts_at" type="datetime-local"
                   value="{{ $initialStartsAt }}"
                   class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums focus:border-academic-800 focus:outline-none">
        </div>
        <div>
            <label for="ends_at" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Waktu Selesai</label>
            <input id="ends_at" name="ends_at" type="datetime-local"
                   value="{{ $initialEndsAt }}"
                   class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums focus:border-academic-800 focus:outline-none">
        </div>
        <div>
            <label for="access_token" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Token / Password Mandiri</label>
            <div class="mt-1.5 flex">
                <input id="access_token" name="access_token" type="text" maxlength="32"
                       value="{{ $initialAccessToken }}"
                       placeholder="Mis. UH1BIO atau X8K2MN"
                       class="block w-full border border-slate-300 bg-white px-3 py-2 text-sm font-mono text-slate-900 focus:border-academic-800 focus:outline-none">
                <button type="button" id="regenerate-token-btn"
                        class="shrink-0 border border-l-0 border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                    Acak
                </button>
            </div>
            <p class="mt-1 text-[11px] text-slate-500">Siswa wajib memasukkan token/password ini untuk membuka soal.</p>
        </div>
    </div>

    <div class="border border-slate-200 bg-slate-50 px-4 py-3">
        <label class="flex items-start gap-2.5 text-xs text-slate-800 cursor-pointer">
            <input type="checkbox" name="require_exam_browser" value="1" class="mt-0.5" @checked($initialRequireExamBrowser)>
            <span>
                <strong class="font-semibold">Wajibkan Aplikasi ExamBrowser / SEB</strong>
                <span class="block text-[11px] text-slate-500 mt-0.5">Biarkan tidak tercentang jika ingin siswa mengerjakan langsung dari browser HP/laptop biasa tanpa ExamBrowser.</span>
            </span>
        </label>
    </div>

    <div class="grid lg:grid-cols-12 gap-5">
        {{-- Target Per Kelas --}}
        <div class="lg:col-span-5 space-y-2">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-800">Target Per Kelas</h3>
                    <p class="text-[11px] text-slate-500">Seluruh siswa aktif di kelas yang dicentang dapat masuk.</p>
                </div>
                <button type="button" id="toggle-visible-kelas-btn" aria-pressed="false"
                        class="shrink-0 border border-slate-300 bg-white px-2 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                    Centang Semua
                </button>
            </div>
            <div class="flex items-center gap-2">
                <input type="text" id="kelas-search-input" placeholder="Cari kelas (mis. X APL)..."
                       class="block w-full border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-academic-800 focus:outline-none">
            </div>
            <div class="border border-slate-300 max-h-64 overflow-y-auto divide-y divide-slate-200 bg-white">
                @forelse ($kelasList as $kelas)
                    @php
                        $kelasChecked = in_array((int) $kelas->skagamap_id, $oldKelasIds, true);
                    @endphp
                    <label class="kelas-row flex items-center justify-between px-3 py-2 text-xs hover:bg-slate-50 cursor-pointer"
                           data-tingkatan="{{ $kelas->tingkatan }}"
                           data-search="{{ strtolower($kelas->tingkatan . ' ' . $kelas->nama) }}">
                        <span class="flex items-center gap-2.5 font-medium text-slate-900">
                            <input type="checkbox" class="kelas-checkbox" name="kelas_ids[]"
                                   value="{{ $kelas->skagamap_id }}" @checked($kelasChecked)>
                            <span>{{ $kelas->nama }}</span>
                        </span>
                        <span class="text-[11px] text-slate-400">Tk. {{ $kelas->tingkatan }}</span>
                    </label>
                @empty
                    <p class="px-3 py-6 text-center text-xs text-slate-500">Belum ada data kelas tersinkron.</p>
                @endforelse
            </div>
        </div>

        {{-- Target Per Individu (Remedial / Khusus) --}}
        <div class="lg:col-span-7 space-y-2">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-800">Target Siswa Tertentu (Opsional / Remedial)</h3>
                    <p class="text-[11px] text-slate-500">Centang siswa spesifik jika hanya siswa tertentu (mis. remedial) yang mengikuti ujian.</p>
                </div>
                <button type="button" id="toggle-visible-students-btn" aria-pressed="false"
                        class="shrink-0 border border-slate-300 bg-white px-2 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer">
                    Centang Terlihat
                </button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <input type="text" id="student-search-input" placeholder="Cari nama atau NIS siswa..."
                       class="block w-full border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-academic-800 focus:outline-none">
                <select id="student-kelas-filter"
                        class="block w-full border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-academic-800 focus:outline-none">
                    <option value="">-- Semua Kelas --</option>
                    @foreach ($kelasList as $kelas)
                        <option value="{{ $kelas->skagamap_id }}">{{ $kelas->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="border border-slate-300 max-h-64 overflow-y-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 font-semibold uppercase tracking-wider text-slate-600 sticky top-0">
                        <tr>
                            <th class="w-10 px-3 py-2 text-center">Pilih</th>
                            <th class="px-3 py-2 text-left">NIS</th>
                            <th class="px-3 py-2 text-left">Nama Siswa</th>
                            <th class="px-3 py-2 text-left">Kelas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($studentsList as $student)
                            @php
                                $studentChecked = in_array((int) $student->id, $oldStudentIds, true);
                            @endphp
                            <tr class="student-row hover:bg-slate-50"
                                data-kelas-id="{{ $student->skagamap_kelas_id }}"
                                data-search="{{ strtolower(($student->nis ?? '') . ' ' . $student->nama . ' ' . ($student->kelas_nama ?? '')) }}">
                                <td class="px-3 py-1.5 text-center">
                                    <input type="checkbox" class="student-checkbox" name="student_ids[]"
                                           value="{{ $student->id }}" @checked($studentChecked)>
                                </td>
                                <td class="px-3 py-1.5 font-mono text-slate-600">{{ $student->nis ?? '-' }}</td>
                                <td class="px-3 py-1.5 font-medium text-slate-900">{{ $student->nama }}</td>
                                <td class="px-3 py-1.5 text-slate-600">{{ $student->kelas_nama ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-3 py-6 text-center text-slate-500">
                                    Belum ada data siswa aktif tersinkron.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="border-t border-slate-200 pt-4">
    <label for="instructions" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Petunjuk Pengerjaan (Opsional)</label>
    <textarea id="instructions" name="instructions" rows="3"
              placeholder="Mis. Bacalah setiap soal dengan teliti. Dilarang keluar dari aplikasi ExamBrowser selama ujian berlangsung."
              class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">{{ old('instructions', $package?->instructions) }}</textarea>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const codeInput = document.getElementById('code');
    const titleInput = document.getElementById('title');
    const sessionSelect = document.getElementById('skagamap_exam_session_id');
    const sessionFieldWrap = document.getElementById('session-field-wrap');
    const mapelSelect = document.getElementById('skagamap_mapel_id');
    const tingkatanSelect = document.getElementById('tingkatan');
    const showAllToggle = document.getElementById('show-all-schedules-toggle');
    const selectVisibleBtn = document.getElementById('select-visible-schedules-btn');
    const scheduleRows = document.querySelectorAll('.schedule-row');
    const scheduleModeRadios = document.querySelectorAll('.schedule-mode-radio');
    const panelSkagamap = document.getElementById('panel-schedule-skagamap');
    const panelMandiri = document.getElementById('panel-schedule-mandiri');
    const hasScheduleSelectorInput = document.getElementById('has-schedule-selector-input');
    const regenerateTokenBtn = document.getElementById('regenerate-token-btn');
    const accessTokenInput = document.getElementById('access_token');
    const kelasSearchInput = document.getElementById('kelas-search-input');
    const kelasRows = document.querySelectorAll('.kelas-row');
    const toggleVisibleKelasBtn = document.getElementById('toggle-visible-kelas-btn');
    const studentSearchInput = document.getElementById('student-search-input');
    const studentKelasFilter = document.getElementById('student-kelas-filter');
    const studentRows = document.querySelectorAll('.student-row');
    const toggleVisibleStudentsBtn = document.getElementById('toggle-visible-students-btn');

    if (!codeInput || !titleInput) return;

    const currentScheduleMode = () => {
        const checked = document.querySelector('.schedule-mode-radio:checked');
        return checked ? checked.value : 'skagamap';
    };

    const toggleSchedulePanels = () => {
        const isMandiri = currentScheduleMode() === 'mandiri';
        panelSkagamap?.classList.toggle('hidden', isMandiri);
        panelMandiri?.classList.toggle('hidden', !isMandiri);
        sessionFieldWrap?.classList.toggle('opacity-50', isMandiri);
        if (hasScheduleSelectorInput) {
            hasScheduleSelectorInput.value = isMandiri ? '0' : '1';
        }
    };

    regenerateTokenBtn?.addEventListener('click', () => {
        if (!accessTokenInput) return;
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        let out = '';
        for (let i = 0; i < 6; i++) {
            out += chars[Math.floor(Math.random() * chars.length)];
        }
        accessTokenInput.value = out;
    });

    const getVisibleBy = (rows, cbSelector) => Array.from(rows)
        .filter((row) => row.style.display !== 'none')
        .map((row) => row.querySelector(cbSelector))
        .filter(Boolean);

    const updateToggleBtn = (btn, rows, cbSelector, labels) => {
        if (!btn) return;
        const visible = getVisibleBy(rows, cbSelector);
        const allChecked = visible.length > 0 && visible.every((cb) => cb.checked);
        btn.textContent = allChecked ? labels.uncheck : labels.check;
        btn.setAttribute('aria-pressed', allChecked ? 'true' : 'false');
    };

    const filterKelas = () => {
        const q = (kelasSearchInput?.value || '').trim().toLowerCase();
        const level = tingkatanSelect.value;
        kelasRows.forEach((row) => {
            const cb = row.querySelector('.kelas-checkbox');
            if (cb?.checked) {
                row.style.display = '';
                return;
            }
            const matchText = !q || (row.dataset.search || '').includes(q);
            const matchLevel = !level || q !== '' || row.dataset.tingkatan === level;
            row.style.display = (matchText && matchLevel) ? '' : 'none';
        });
        updateToggleBtn(toggleVisibleKelasBtn, kelasRows, '.kelas-checkbox', {
            check: 'Centang Semua',
            uncheck: 'Hapus Centang',
        });
    };

    const filterStudents = () => {
        const q = (studentSearchInput?.value || '').trim().toLowerCase();
        const kId = studentKelasFilter?.value || '';
        studentRows.forEach((row) => {
            const cb = row.querySelector('.student-checkbox');
            if (cb?.checked) {
                row.style.display = '';
                return;
            }
            const matchText = !q || (row.dataset.search || '').includes(q);
            const matchKelas = !kId || row.dataset.kelasId === kId;
            row.style.display = (matchText && matchKelas) ? '' : 'none';
        });
        updateToggleBtn(toggleVisibleStudentsBtn, studentRows, '.student-checkbox', {
            check: 'Centang Terlihat',
            uncheck: 'Hapus Centang',
        });
    };

    kelasSearchInput?.addEventListener('input', filterKelas);
    studentSearchInput?.addEventListener('input', filterStudents);
    studentKelasFilter?.addEventListener('change', filterStudents);

    toggleVisibleKelasBtn?.addEventListener('click', () => {
        const visible = getVisibleBy(kelasRows, '.kelas-checkbox');
        if (visible.length === 0) return;
        const allChecked = visible.every((cb) => cb.checked);
        visible.forEach((cb) => { cb.checked = !allChecked; });
        filterKelas();
    });

    toggleVisibleStudentsBtn?.addEventListener('click', () => {
        const visible = getVisibleBy(studentRows, '.student-checkbox');
        if (visible.length === 0) return;
        const allChecked = visible.every((cb) => cb.checked);
        visible.forEach((cb) => { cb.checked = !allChecked; });
        filterStudents();
    });

    document.querySelectorAll('.kelas-checkbox').forEach((cb) => {
        cb.addEventListener('change', () => updateToggleBtn(toggleVisibleKelasBtn, kelasRows, '.kelas-checkbox', {
            check: 'Centang Semua',
            uncheck: 'Hapus Centang',
        }));
    });

    document.querySelectorAll('.student-checkbox').forEach((cb) => {
        cb.addEventListener('change', () => updateToggleBtn(toggleVisibleStudentsBtn, studentRows, '.student-checkbox', {
            check: 'Centang Terlihat',
            uncheck: 'Hapus Centang',
        }));
    });

    codeInput.addEventListener('input', () => { codeInput.dataset.auto = '0'; });
    titleInput.addEventListener('input', () => { titleInput.dataset.auto = '0'; });

    const getVisibleScheduleCheckboxes = () => Array.from(scheduleRows)
        .filter((row) => row.style.display !== 'none')
        .map((row) => row.querySelector('.schedule-checkbox'))
        .filter(Boolean);

    const updateSelectVisibleBtn = () => {
        if (!selectVisibleBtn) return;
        const visibleCbs = getVisibleScheduleCheckboxes();
        const allChecked = visibleCbs.length > 0 && visibleCbs.every((cb) => cb.checked);
        selectVisibleBtn.textContent = allChecked ? 'Hapus Centang Terlihat' : 'Centang Semua Terlihat';
        selectVisibleBtn.setAttribute('aria-pressed', allChecked ? 'true' : 'false');
    };

    const filterSchedules = () => {
        const showAll = showAllToggle?.checked;
        const sId = sessionSelect.value;
        const mId = mapelSelect.value;
        const level = tingkatanSelect.value;

        scheduleRows.forEach((row) => {
            const cb = row.querySelector('.schedule-checkbox');
            if (showAll || cb?.checked) {
                row.style.display = '';
                return;
            }
            const matchSession = !sId || row.dataset.sessionId === sId;
            const matchMapel = !mId || row.dataset.mapelId === mId;
            const matchLevel = !level || row.dataset.tingkatan === level;
            row.style.display = (matchSession && matchMapel && matchLevel) ? '' : 'none';
        });

        updateSelectVisibleBtn();
    };

    const refreshDefaults = () => {
        const isMandiri = currentScheduleMode() === 'mandiri';
        const sessionOpt = sessionSelect.options[sessionSelect.selectedIndex];
        const mapelOpt = mapelSelect.options[mapelSelect.selectedIndex];
        const sessionName = sessionOpt?.dataset?.name || '';
        const mapelName = mapelOpt?.dataset?.name || '';
        const mapelKode = (mapelOpt?.dataset?.kode || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
        const tingkatan = tingkatanSelect.value || '';

        if (titleInput.dataset.auto === '1') {
            const parts = [];
            if (isMandiri) {
                parts.push('Ujian Mandiri');
            } else if (sessionName) {
                parts.push(sessionName);
            }
            parts.push(mapelName || 'Paket Ujian');
            if (tingkatan) parts.push('Kelas ' + tingkatan);
            titleInput.value = parts.join(' — ');
        }

        if (codeInput.dataset.auto === '1') {
            const fallbackPrefix = isMandiri ? 'UH' : 'CBT';
            let prefix = mapelKode ? mapelKode.slice(0, 8) : fallbackPrefix;
            if (tingkatan) prefix += '-' + tingkatan;
            const suffix = String({{ now()->format('Hi') }});
            codeInput.value = `${prefix}-${suffix}`;
        }

        filterSchedules();
        filterKelas();
    };

    scheduleModeRadios.forEach((radio) => {
        radio.addEventListener('change', () => {
            toggleSchedulePanels();
            refreshDefaults();
        });
    });

    sessionSelect.addEventListener('change', refreshDefaults);
    mapelSelect.addEventListener('change', refreshDefaults);
    tingkatanSelect.addEventListener('change', refreshDefaults);
    showAllToggle?.addEventListener('change', filterSchedules);

    selectVisibleBtn?.addEventListener('click', () => {
        const visibleCbs = getVisibleScheduleCheckboxes();
        if (visibleCbs.length === 0) return;
        const allChecked = visibleCbs.every((cb) => cb.checked);
        visibleCbs.forEach((cb) => {
            cb.checked = !allChecked;
        });
        filterSchedules();
    });

    document.querySelectorAll('.schedule-checkbox').forEach((cb) => {
        cb.addEventListener('change', updateSelectVisibleBtn);
    });

    document.querySelectorAll('.bank-checkbox').forEach((cb) => {
        cb.addEventListener('change', () => {
            if (!cb.checked) return;
            if (!mapelSelect.value && cb.dataset.mapelId) {
                mapelSelect.value = cb.dataset.mapelId;
            }
            if (!tingkatanSelect.value && cb.dataset.tingkatan) {
                tingkatanSelect.value = cb.dataset.tingkatan;
            }
            refreshDefaults();
        });
    });

    toggleSchedulePanels();
    filterStudents();

    if (titleInput.dataset.auto === '1') {
        refreshDefaults();
    } else {
        filterSchedules();
        filterKelas();
    }
});
</script>
