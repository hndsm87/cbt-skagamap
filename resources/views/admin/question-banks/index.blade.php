@extends('layouts.app')

@section('title', 'Bank Soal — ' . config('app.name'))

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pb-5 border-b border-slate-300">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-academic-700">Manajemen Konten Ujian</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Bank Soal</h1>
            <p class="mt-1 text-sm text-slate-600">
                Kelola kumpulan soal per mata pelajaran beserta import dokumen Word (.docx).
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.question-banks.template-docx') }}"
               class="border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-700 hover:bg-slate-100">
                Unduh Template .docx
            </a>
            @can('create', App\Models\QuestionBank::class)
                <a href="{{ route('admin.question-banks.create') }}"
                   class="bg-academic-950 text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800">
                    + Buat Bank Soal
                </a>
            @endcan
        </div>
    </div>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('admin.question-banks.index') }}" class="bg-white border border-slate-300 p-4 grid sm:grid-cols-12 gap-3 items-end">
        <div class="sm:col-span-5">
            <label for="q" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Cari Kode / Judul</label>
            <input id="q" name="q" type="text" value="{{ $filters['q'] }}" placeholder="Mis. MTK-X-ASAS atau Matematika"
                   class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">
        </div>

        <div class="sm:col-span-4">
            <label for="mapel_id" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Mata Pelajaran</label>
            <select id="mapel_id" name="mapel_id" class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">
                <option value="">Semua Mata Pelajaran</option>
                @foreach ($mapels as $mapel)
                    <option value="{{ $mapel->skagamap_id }}" @selected((string) $filters['mapel_id'] === (string) $mapel->skagamap_id)>
                        {{ $mapel->nama_mapel }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="sm:col-span-2">
            <label for="tingkatan" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Tingkat</label>
            <select id="tingkatan" name="tingkatan" class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">
                <option value="">Semua</option>
                @foreach (['X', 'XI', 'XII'] as $level)
                    <option value="{{ $level }}" @selected($filters['tingkatan'] === $level)>Kelas {{ $level }}</option>
                @endforeach
            </select>
        </div>

        <div class="sm:col-span-1 flex gap-2">
            <button type="submit" class="w-full bg-academic-900 text-white px-3 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                Filter
            </button>
        </div>
    </form>

    {{-- Tabel Daftar Bank Soal --}}
    <div class="bg-white border border-slate-300 overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-600">
                <tr>
                    <th class="px-4 py-3 text-left">Kode &amp; Judul Bank Soal</th>
                    <th class="px-4 py-3 text-left">Mata Pelajaran</th>
                    <th class="px-4 py-3 text-left">Tingkat</th>
                    <th class="px-4 py-3 text-left">Komposisi Soal</th>
                    <th class="px-4 py-3 text-left">Pembuat</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 bg-white">
                @forelse ($banks as $bank)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.question-banks.show', $bank) }}" class="font-semibold text-academic-900 hover:underline">
                                {{ $bank->title }}
                            </a>
                            <div class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                                <span class="font-mono">{{ $bank->code }}</span>
                                @if ($bank->is_shared)
                                    <span class="border border-slate-300 bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-slate-700">Berbagi Mapel</span>
                                @endif
                                @if (! $bank->is_active)
                                    <span class="border border-amber-300 bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-amber-800">Nonaktif</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3 text-slate-800">
                            {{ $bank->mapel?->nama_mapel ?? '-' }}
                        </td>
                        <td class="px-4 py-3 text-slate-700">
                            {{ $bank->tingkatan ? 'Kelas ' . $bank->tingkatan : 'Semua' }}
                        </td>
                        <td class="px-4 py-3 text-xs tabular-nums text-slate-700">
                            <span class="font-semibold text-slate-900">{{ $bank->questions_count }} soal</span>
                            <span class="text-slate-400 mx-1">|</span>
                            <span>PG: {{ $bank->pg_count }}</span>,
                            <span>PGK: {{ $bank->pgk_count }}</span>,
                            <span>Isian: {{ $bank->isian_count }}</span>,
                            <span>Esai: {{ $bank->esai_count }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600">
                            {{ $bank->creator?->name ?? '-' }}
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-xs font-semibold">
                            <div class="inline-flex items-center gap-3">
                                <a href="{{ route('admin.question-banks.show', $bank) }}" class="text-academic-800 hover:underline">Kelola Soal</a>
                                @can('update', $bank)
                                    <a href="{{ route('admin.question-banks.import.form', $bank) }}" class="text-emerald-700 hover:underline">Import Word</a>
                                    <a href="{{ route('admin.question-banks.edit', $bank) }}" class="text-slate-600 hover:underline">Ubah</a>
                                @endcan
                                @can('delete', $bank)
                                    <form method="POST" action="{{ route('admin.question-banks.destroy', $bank) }}" class="inline"
                                          onsubmit="return confirm('Hapus bank soal {{ addslashes($bank->title) }} beserta seluruh soalnya?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-700 hover:underline cursor-pointer">Hapus</button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">
                            Belum ada bank soal yang tersedia. Klik <strong>+ Buat Bank Soal</strong> untuk memulai.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>
        {{ $banks->links() }}
    </div>
</div>
@endsection
