@extends('layouts.app')

@section('title', 'Paket Ujian — ' . config('app.name'))

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pb-5 border-b border-slate-300">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-academic-700">Perakitan &amp; Penjadwalan Ujian</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Paket Ujian</h1>
            <p class="mt-1 text-sm text-slate-600">
                Rakit paket ujian dari Bank Soal, atur durasi, pengacakan, mode ujian, dan tautkan ke jadwal SkagaMap.
            </p>
        </div>

        @can('create', App\Models\ExamPackage::class)
            <a href="{{ route('admin.exam-packages.create') }}"
               class="bg-academic-950 text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800">
                + Buat Paket Ujian
            </a>
        @endcan
    </div>

    <form method="GET" action="{{ route('admin.exam-packages.index') }}" class="bg-white border border-slate-300 p-4 grid sm:grid-cols-12 gap-3 items-end">
        <div class="sm:col-span-4">
            <label for="q" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Cari Kode / Judul</label>
            <input id="q" name="q" type="text" value="{{ $filters['q'] }}" placeholder="Mis. MTK-X-01"
                   class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">
        </div>

        <div class="sm:col-span-4">
            <label for="session_id" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Sesi Ujian</label>
            <select id="session_id" name="session_id" class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">
                <option value="">Semua Sesi Ujian</option>
                @foreach ($sessions as $session)
                    <option value="{{ $session->skagamap_id }}" @selected((string) $filters['session_id'] === (string) $session->skagamap_id)>
                        {{ $session->nama_ujian }} {{ $session->is_aktif ? '(Aktif)' : '' }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="sm:col-span-3">
            <label for="mapel_id" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">Mata Pelajaran</label>
            <select id="mapel_id" name="mapel_id" class="mt-1 block w-full border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-academic-800 focus:outline-none">
                <option value="">Semua Mapel</option>
                @foreach ($mapels as $mapel)
                    <option value="{{ $mapel->skagamap_id }}" @selected((string) $filters['mapel_id'] === (string) $mapel->skagamap_id)>
                        {{ $mapel->nama_mapel }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="sm:col-span-1">
            <button type="submit" class="w-full bg-academic-900 text-white px-3 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                Filter
            </button>
        </div>
    </form>

    <div class="bg-white border border-slate-300 overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-600">
                <tr>
                    <th class="px-4 py-3 text-left">Kode &amp; Paket Ujian</th>
                    <th class="px-4 py-3 text-left">Mapel &amp; Sesi</th>
                    <th class="px-4 py-3 text-left">Durasi &amp; Soal</th>
                    <th class="px-4 py-3 text-left">Pengaturan</th>
                    <th class="px-4 py-3 text-left">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 bg-white">
                @forelse ($packages as $package)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.exam-packages.show', $package) }}" class="font-semibold text-academic-900 hover:underline">
                                {{ $package->title }}
                            </a>
                            <div class="mt-0.5 text-xs font-mono text-slate-500">{{ $package->code }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="text-slate-900">{{ $package->mapel?->nama_mapel ?? '-' }}</div>
                            @if ($package->isMandiri())
                                <div class="mt-0.5 text-[11px] text-amber-800 font-semibold">
                                    Jadwal Mandiri &middot; Token: <span class="font-mono">{{ $package->access_token }}</span>
                                </div>
                                <div class="text-[11px] text-slate-500 tabular-nums">
                                    {{ $package->starts_at?->format('d M H:i') }} &ndash; {{ $package->ends_at?->format('d M H:i') }}
                                </div>
                            @else
                                <div class="text-xs text-slate-500">{{ $package->examSession?->nama_ujian ?? 'Semua sesi' }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs tabular-nums text-slate-700">
                            <div class="font-semibold text-slate-900">{{ $package->duration_minutes }} menit</div>
                            <div>{{ $package->totalAvailableQuestions() }} soal ({{ $package->questionBanks->count() }} bank)</div>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600 space-y-0.5">
                            <div>Mode: <strong class="text-slate-800">{{ strtoupper($package->exam_mode) }}</strong></div>
                            <div>
                                {{ $package->shuffle_questions ? 'Acak Soal' : 'Urut' }} &middot;
                                {{ $package->shuffle_options ? 'Acak Opsi' : 'Opsi Tetap' }}
                            </div>
                        </td>
                        <td class="px-4 py-3 text-xs">
                            @if ($package->is_active)
                                <span class="inline-block border border-emerald-300 bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-800">Aktif</span>
                            @else
                                <span class="inline-block border border-slate-300 bg-slate-100 px-2 py-0.5 font-semibold text-slate-600">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-xs font-semibold">
                            <div class="inline-flex items-center gap-3">
                                <a href="{{ route('admin.exam-packages.show', $package) }}" class="text-academic-800 hover:underline">Detail &amp; Link</a>
                                @can('update', $package)
                                    <a href="{{ route('admin.exam-packages.edit', $package) }}" class="text-slate-600 hover:underline">Ubah</a>
                                @endcan
                                @can('delete', $package)
                                    <form method="POST" action="{{ route('admin.exam-packages.destroy', $package) }}" class="inline"
                                          onsubmit="return confirm('Hapus paket ujian {{ addslashes($package->title) }}?');">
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
                            Belum ada paket ujian. Klik <strong>+ Buat Paket Ujian</strong> untuk membuat paket baru dari Bank Soal.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>
        {{ $packages->links() }}
    </div>
</div>
@endsection
