@extends('layouts.app')

@section('title', 'Ubah Paket Ujian — ' . $package->title)

@section('content')
<div class="max-w-5xl space-y-6">
    <div class="pb-4 border-b border-slate-300 flex items-center justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-academic-700">Paket Ujian</p>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">Ubah: {{ $package->title }}</h1>
        </div>
        <a href="{{ route('admin.exam-packages.show', $package) }}" class="text-xs font-semibold uppercase tracking-wider text-slate-600 hover:text-slate-900">
            &larr; Kembali
        </a>
    </div>

    @if ($errors->any())
        <div class="border-l-4 border-rose-600 bg-rose-50 border-y border-r border-rose-200 px-4 py-3 text-sm text-rose-900">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('admin.exam-packages.update', $package) }}" class="bg-white border border-slate-300 p-6 space-y-6">
        @csrf
        @method('PUT')
        @include('admin.exam-packages._form', [
            'package' => $package,
            'selectedKelasIds' => $selectedKelasIds,
        ])

        <div class="pt-4 border-t border-slate-200 flex items-center justify-end gap-3">
            <a href="{{ route('admin.exam-packages.show', $package) }}" class="border border-slate-300 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-700 hover:bg-slate-50">
                Batal
            </a>
            <button type="submit" class="bg-academic-950 text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-academic-800 cursor-pointer">
                Simpan Perubahan
            </button>
        </div>
    </form>
</div>
@endsection
