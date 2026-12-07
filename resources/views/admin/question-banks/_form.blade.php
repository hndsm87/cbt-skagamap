<div class="grid sm:grid-cols-2 gap-4">
    <div>
        <label for="code" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Kode Bank Soal</label>
        <input id="code" name="code" type="text" required
               value="{{ old('code', $bank?->code) }}"
               placeholder="Contoh: MTK-X-ASAS26"
               class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm font-mono uppercase text-slate-900 focus:border-academic-800 focus:outline-none">
        <p class="mt-1 text-[11px] text-slate-500">Hanya huruf, angka, tanda hubung (-), atau garis bawah (_).</p>
    </div>

    <div>
        <label for="tingkatan" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Tingkatan Kelas</label>
        <select id="tingkatan" name="tingkatan" class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">
            <option value="">Semua Tingkat</option>
            @foreach (['X', 'XI', 'XII'] as $level)
                <option value="{{ $level }}" @selected(old('tingkatan', $bank?->tingkatan) === $level)>Kelas {{ $level }}</option>
            @endforeach
        </select>
    </div>
</div>

<div>
    <label for="title" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Judul Bank Soal</label>
    <input id="title" name="title" type="text" required
           value="{{ old('title', $bank?->title) }}"
           placeholder="Contoh: Bank Soal Matematika Kelas X — ASAS Ganjil 2026"
           class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">
</div>

<div>
    <label for="skagamap_mapel_id" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Mata Pelajaran (Sinkron SkagaMap)</label>
    <select id="skagamap_mapel_id" name="skagamap_mapel_id" class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">
        <option value="">-- Pilih Mata Pelajaran --</option>
        @foreach ($mapels as $mapel)
            <option value="{{ $mapel->skagamap_id }}" @selected((string) old('skagamap_mapel_id', $bank?->skagamap_mapel_id) === (string) $mapel->skagamap_id)>
                {{ $mapel->nama_mapel }} {{ $mapel->kode_mapel ? '(' . $mapel->kode_mapel . ')' : '' }}
            </option>
        @endforeach
    </select>
</div>

<div>
    <label for="description" class="block text-xs font-semibold uppercase tracking-wider text-slate-700">Deskripsi / Catatan Penyusun</label>
    <textarea id="description" name="description" rows="3"
              class="mt-1.5 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">{{ old('description', $bank?->description) }}</textarea>
</div>

<div class="grid sm:grid-cols-2 gap-4 pt-2">
    <label class="flex items-start gap-2.5 text-sm text-slate-700 cursor-pointer">
        <input type="checkbox" name="is_shared" value="1" @checked(old('is_shared', $bank?->is_shared ?? false)) class="mt-0.5 h-4 w-4 border-slate-300">
        <span>
            <strong class="block text-xs uppercase tracking-wider text-slate-800">Bagikan ke Sesama Guru</strong>
            <span class="text-xs text-slate-500">Guru lain dapat melihat bank soal ini.</span>
        </span>
    </label>

    <label class="flex items-start gap-2.5 text-sm text-slate-700 cursor-pointer">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $bank?->is_active ?? true)) class="mt-0.5 h-4 w-4 border-slate-300">
        <span>
            <strong class="block text-xs uppercase tracking-wider text-slate-800">Status Aktif</strong>
            <span class="text-xs text-slate-500">Dapat dipilih saat menyusun paket ujian.</span>
        </span>
    </label>
</div>
