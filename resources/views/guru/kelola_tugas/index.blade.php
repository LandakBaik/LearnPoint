@extends('layouts.app')

@section('title', 'Daftar Tugas')

@section('content')
@php
$selectedMapelId = $filters['mapel_id'] ?? '';
$selectedTingkatan = $filters['tingkatan'] ?? '';
$selectedKelasId = $filters['kelas_id'] ?? '';
$selectedStatus = $filters['status'] ?? 'semua';
$selectedTipe = $filters['tipe'] ?? '';
$searchQuery = $filters['search'] ?? '';
$selectedSort = $filters['sort'] ?? 'terbaru';

$baseQuery = array_filter([
'mapel_id' => $selectedMapelId !== '' ? $selectedMapelId : null,
'tingkatan' => $selectedTingkatan !== '' ? $selectedTingkatan : null,
'kelas_id' => $selectedKelasId !== '' ? $selectedKelasId : null,
'tipe' => $selectedTipe !== '' ? $selectedTipe : null,
'search' => $searchQuery !== '' ? $searchQuery : null,
'sort' => $selectedSort !== 'terbaru' ? $selectedSort : null,
], fn ($v) => $v !== null && $v !== '');

$statusUrl = function (string $targetStatus) use ($baseQuery) {
$params = $baseQuery;

if ($targetStatus !== 'semua') {
$params['status'] = $targetStatus;
}

return route('guru.tugas', $params);
};

$hasActiveFilter = $selectedMapelId !== ''
|| $selectedTingkatan !== ''
|| $selectedKelasId !== ''
|| $selectedStatus !== 'semua'
|| $selectedTipe !== ''
|| $searchQuery !== ''
|| $selectedSort !== 'terbaru';

$colorSchemes = [
['active' => 'bg-gradient-to-br from-blue-600 to-indigo-600 text-white shadow-md shadow-blue-500/20 border-blue-600', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-blue-50/60 hover:border-blue-300 hover:text-blue-700', 'iconBg' => 'bg-blue-50 text-blue-600 border border-blue-100'],
['active' => 'bg-gradient-to-br from-emerald-600 to-teal-600 text-white shadow-md shadow-emerald-500/20 border-emerald-600', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-emerald-50/60 hover:border-emerald-300 hover:text-emerald-700', 'iconBg' => 'bg-emerald-50 text-emerald-600 border border-emerald-100'],
['active' => 'bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-md shadow-amber-500/20 border-amber-500', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-amber-50/60 hover:border-amber-300 hover:text-amber-700', 'iconBg' => 'bg-amber-50 text-amber-600 border border-amber-100'],
['active' => 'bg-gradient-to-br from-indigo-600 to-violet-600 text-white shadow-md shadow-indigo-500/20 border-indigo-600', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-indigo-50/60 hover:border-indigo-300 hover:text-indigo-700', 'iconBg' => 'bg-indigo-50 text-indigo-600 border border-indigo-100'],
['active' => 'bg-gradient-to-br from-rose-600 to-pink-600 text-white shadow-md shadow-rose-500/20 border-rose-600', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-rose-50/60 hover:border-rose-300 hover:text-rose-700', 'iconBg' => 'bg-rose-50 text-rose-600 border border-rose-100'],
['active' => 'bg-gradient-to-br from-sky-600 to-blue-600 text-white shadow-md shadow-sky-500/20 border-sky-600', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-sky-50/60 hover:border-sky-300 hover:text-sky-700', 'iconBg' => 'bg-sky-50 text-sky-600 border border-sky-100'],
];

/*
|--------------------------------------------------------------------------
| Pengelompokan Tugas Berdasarkan Data Tugas
|--------------------------------------------------------------------------
| Tidak menggunakan group_id.
| Tugas dengan data yang sama dan dibuat pada waktu yang sama
| dianggap sebagai satu penugasan untuk beberapa kelas.
*/

$groupedTugases = $tugases->getCollection()->groupBy(function ($item) {
return md5(json_encode([
'judul' => $item->judul,
'deskripsi' => $item->deskripsi,
'deadline' => $item->deadline,
'tipe' => $item->tipe,
'file_lampiran' => $item->file_lampiran,
'guru_mapel_id' => $item->pengampuKelas?->guruMapel?->id,
'mapel_id' => $item->pengampuKelas?->guruMapel?->mapel?->id,
'created_at' => $item->created_at?->format('Y-m-d H:i:s'),
]));
});
@endphp

<div class="space-y-6 max-w-7xl mx-auto text-slate-900">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="space-y-1">
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight leading-tight">
                Daftar Tugas
            </h1>
            <p class="text-sm text-slate-500 leading-relaxed font-normal">
                Kelola penugasan, pengumpulan, dan penilaian siswa.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('guru.tugas.create') }}"
                class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-all duration-200 shadow-sm hover:shadow-md active:scale-[0.98] cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                </svg>
                <span>Tambah Tugas</span>
            </a>
        </div>
    </div>

    {{-- Statistik --}}
    <section class="grid grid-cols-2 lg:grid-cols-4 gap-4">

        {{-- Total Tugas --}}
        <a href="{{ $statusUrl('semua') }}"
            class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $selectedStatus === 'semua' ? 'bg-blue-50/40 border-2 border-blue-600 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-blue-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $selectedStatus === 'semua' ? 'text-blue-700' : 'text-slate-500' }}">
                @if($selectedStatus === 'semua')
                <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                @endif
                Total Tugas
            </span>

            <div class="mt-2.5 flex items-center justify-between gap-2">
                <span class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $totalTugas ?? 0 }}</span>
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 border border-blue-100/80 shadow-xs flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">
                Seluruh penugasan
            </p>
        </a>

        {{-- Tugas Aktif --}}
        <a href="{{ $statusUrl('aktif') }}"
            class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $selectedStatus === 'aktif' ? 'bg-indigo-50/40 border-2 border-indigo-600 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-indigo-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $selectedStatus === 'aktif' ? 'text-indigo-700' : 'text-slate-500' }}">
                @if($selectedStatus === 'aktif')
                <span class="w-1.5 h-1.5 rounded-full bg-indigo-600"></span>
                @endif
                Tugas Aktif
            </span>

            <div class="mt-2.5 flex items-center justify-between gap-2">
                <span class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $totalAktif ?? 0 }}</span>
                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100/80 shadow-xs flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">
                Sudah dimulai dan deadline masih lebih dari 24 jam
            </p>
        </a>

        {{-- Perlu Dinilai --}}
        <a href="{{ $statusUrl('perlu_dinilai') }}"
            class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $selectedStatus === 'perlu_dinilai' ? 'bg-rose-50/40 border-2 border-rose-500 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-rose-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $selectedStatus === 'perlu_dinilai' ? 'text-rose-700' : 'text-slate-500' }}">
                @if($selectedStatus === 'perlu_dinilai')
                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                @endif
                Perlu Dinilai
            </span>

            <div class="mt-2.5 flex items-center justify-between gap-2">
                <span class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $perluDinilai ?? 0 }}</span>
                <div class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 border border-rose-100/80 shadow-xs flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">
                Pengumpulan menunggu nilai
            </p>
        </a>

        {{-- Deadline Terdekat --}}
        <a href="{{ $statusUrl('deadline_terdekat') }}"
            class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $selectedStatus === 'deadline_terdekat' ? 'bg-amber-50/40 border-2 border-amber-500 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-amber-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $selectedStatus === 'deadline_terdekat' ? 'text-amber-700' : 'text-slate-500' }}">
                @if($selectedStatus === 'deadline_terdekat')
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                @endif
                Deadline Terdekat
            </span>

            <div class="mt-2.5 flex items-center justify-between gap-2">
                <span class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $deadlineTerdekat ?? 0 }}</span>
                <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 border border-amber-100/80 shadow-xs flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">
                Berakhir dalam 24 jam
            </p>
        </a>
    </section>

    {{-- Pilih Mata Pelajaran --}}
    <div class="space-y-3.5">
        <div class="flex items-center justify-between px-1">
            <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wider flex items-center gap-2">
                <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                </svg>
                Pilih Mata Pelajaran
            </h3>
            <span class="text-xs text-slate-400 font-medium">{{ $mapels->count() }} Mapel Diampu</span>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6 gap-3">
            <button type="button"
                onclick="setTugasMapelFilter('')"
                class="flex items-center gap-2.5 p-3.5 rounded-xl border transition-all cursor-pointer text-left text-xs shadow-sm {{ empty($selectedMapelId) ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-200/80 hover:bg-slate-50 hover:border-slate-300' }}">
                <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ empty($selectedMapelId) ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-bold leading-tight">Semua Mapel</p>
                    <p class="text-[11px] mt-0.5 opacity-80">{{ $totalSemuaTugas }} tugas</p>
                </div>
            </button>

            @foreach($mapels as $index => $mapel)
            @php
            $isSelected = (string) $selectedMapelId === (string) $mapel->id;
            $scheme = $colorSchemes[$index % count($colorSchemes)];
            $jumlahTugasMapel = $mapelTugasCounts->get((string) $mapel->id, 0);
            @endphp

            <button type="button"
                onclick="setTugasMapelFilter('{{ $mapel->id }}')"
                class="flex items-center gap-2.5 p-3.5 rounded-xl border transition-all cursor-pointer text-left text-xs shadow-sm {{ $isSelected ? $scheme['active'] : $scheme['inactive'] }}">
                <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $isSelected ? 'bg-white/20 text-white' : $scheme['iconBg'] }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2m-6 9l2 2 4-4" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-bold leading-tight">{{ $mapel->nama_mapel }}</p>
                    <p class="text-[11px] mt-0.5 opacity-80">{{ $jumlahTugasMapel }} tugas</p>
                </div>
            </button>
            @endforeach
        </div>
    </div>

    {{-- Filter dan Daftar Tugas dalam Satu Container --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm hover:shadow-md transition-shadow overflow-hidden">

        {{-- Filter --}}
        <div class="px-6 py-4 border-b border-slate-100 bg-white space-y-3.5">
            <form id="tugasFilterForm" method="GET" action="{{ route('guru.tugas') }}" class="space-y-3.5">
                <input type="hidden" name="mapel_id" id="filter_tugas_mapel_id" value="{{ $selectedMapelId }}">
                <input type="hidden" name="status" id="filter_tugas_status" value="{{ $selectedStatus }}">

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5">
                    {{-- Pencarian --}}
                    <div class="relative lg:col-span-4">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </span>
                        <input type="search"
                            name="search"
                            value="{{ $searchQuery }}"
                            placeholder="Cari judul tugas..."
                            class="h-10 w-full pl-10 pr-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-medium text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                    </div>

                    {{-- Tingkatan --}}
                    <div class="lg:col-span-2">
                        <select name="tingkatan"
                            id="filter_tugas_tingkatan"
                            onchange="onTugasTingkatanChange()"
                            class="h-10 w-full px-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-semibold text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                            <option value="">Semua Tingkatan</option>
                            @foreach($tingkatanOptions as $tingkatan)
                            <option value="{{ $tingkatan }}" @selected((string) $selectedTingkatan===(string) $tingkatan)>
                                Tingkat {{ $tingkatan }}
                            </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Kelas --}}
                    <div class="lg:col-span-2">
                        <select name="kelas_id"
                            id="filter_tugas_kelas_id"
                            onchange="document.getElementById('tugasFilterForm').submit()"
                            class="h-10 w-full px-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-semibold text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                            <option value="">Semua Kelas</option>
                            @foreach($kelasOptions as $kelas)
                            <option value="{{ $kelas->id }}" @selected((string) $selectedKelasId===(string) $kelas->id)>
                                {{ $kelas->nama_kelas }} (Tingkat {{ $kelas->tingkatan }})
                            </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Tipe --}}
                    <div class="lg:col-span-2">
                        <select name="tipe"
                            onchange="document.getElementById('tugasFilterForm').submit()"
                            class="h-10 w-full px-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-semibold text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                            <option value="">Semua Tipe</option>
                            <option value="upload" @selected($selectedTipe==='upload' )>Upload File</option>
                            <option value="pilihan_ganda" @selected($selectedTipe==='pilihan_ganda' )>Pilihan Ganda</option>
                        </select>
                    </div>

                    {{-- Urutan --}}
                    <div class="lg:col-span-2">
                        <select name="sort"
                            onchange="document.getElementById('tugasFilterForm').submit()"
                            class="h-10 w-full px-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-semibold text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                            <option value="terbaru" @selected($selectedSort==='terbaru' )>Terbaru</option>
                            <option value="terlama" @selected($selectedSort==='terlama' )>Terlama</option>
                            <option value="deadline" @selected($selectedSort==='deadline' )>Deadline Terdekat</option>
                            <option value="judul_asc" @selected($selectedSort==='judul_asc' )>Judul (A - Z)</option>
                            <option value="judul_desc" @selected($selectedSort==='judul_desc' )>Judul (Z - A)</option>
                        </select>
                    </div>
                </div>

                {{-- Filter Status dan Tombol --}}
                <div class="pt-3.5 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-2 overflow-x-auto pb-1">
                        @foreach([
                        'semua' => 'Semua Tugas',
                        'draft' => 'Draft',
                        'aktif' => 'Tugas Aktif',
                        'perlu_dinilai' => 'Perlu Dinilai',
                        'deadline_terdekat' => 'Segera Berakhir',
                        'selesai' => 'Riwayat / Selesai',
                        ] as $statusKey => $statusLabel)
                        <a href="{{ $statusUrl($statusKey) }}"
                            class="whitespace-nowrap rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $selectedStatus === $statusKey ? 'bg-blue-700 text-white shadow-2xs' : 'bg-slate-100 text-slate-600 hover:bg-blue-50 hover:text-blue-700' }}">
                            {{ $statusLabel }}
                        </a>
                        @endforeach
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold transition shadow-sm active:scale-[0.98] cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                            </svg>
                            Filter
                        </button>

                        @if($hasActiveFilter)
                        <a href="{{ route('guru.tugas') }}"
                            title="Reset Filter"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:text-slate-900 hover:bg-slate-50 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                            Reset
                        </a>
                        @endif
                    </div>
                </div>
            </form>
        </div>

        {{-- Tabel Tugas --}}
        @if($groupedTugases->count() > 0)
        <div class="overflow-x-auto">
            <table class="w-full min-w-[850px] border-collapse text-left">
                <thead>
                    <tr class="bg-slate-50/70 text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200/60">
                        <th class="py-3.5 pl-6 pr-4 w-[32%]">Judul Tugas</th>
                        <th class="py-3.5 px-4 whitespace-nowrap">Pengumpulan</th>
                        <th class="py-3.5 px-4 whitespace-nowrap">Mata Pelajaran</th>
                        <th class="py-3.5 px-4">Kelas</th>
                        <th class="py-3.5 pl-4 pr-6 text-right whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100 text-xs">
                    @foreach($groupedTugases as $groupIndex => $group)
                    @php
                    $items = $group->values();
                    $tugas = $items->first();

                    $totalKumpul = $items->sum(fn ($item) => (int) ($item->pengumpulans_count ?? 0));
                    $totalDinilai = $items->sum(fn ($item) => (int) ($item->pengumpulans_dinilai_count ?? 0));
                    $belumDinilai = max(0, $totalKumpul - $totalDinilai);

                    $mapelNama = $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran';

                    $deadlineCarbon = $tugas->deadline
                    ? \Carbon\Carbon::parse($tugas->deadline)
                    : null;

                    $waktuMulaiCarbon = $tugas->waktu_mulai
                    ? \Carbon\Carbon::parse($tugas->waktu_mulai)
                    : null;

                    $isDraft = ($tugas->status ?? 'published') === 'draft';

                    $isNotStarted = !$isDraft
                    && $waktuMulaiCarbon
                    && $waktuMulaiCarbon->isFuture();

                    $isDeadlineSoon = !$isDraft
                    && !$isNotStarted
                    && $deadlineCarbon
                    && $deadlineCarbon->isFuture()
                    && $deadlineCarbon->lessThanOrEqualTo(now()->copy()->addHours(24));

                    $isDeadlinePassed = !$isDraft
                    && !$isNotStarted
                    && $deadlineCarbon
                    && $deadlineCarbon->isPast();

                    $isActive = !$isDraft
                    && !$isNotStarted
                    && $deadlineCarbon
                    && $deadlineCarbon->isFuture()
                    && $deadlineCarbon->greaterThan(now()->copy()->addHours(24));

                    $modalId = 'kelas-modal-' . $tugas->id;
                    @endphp

                    <tr class="group transition-colors hover:bg-slate-50/60">

                        {{-- Judul Tugas dan Status --}}
                        <td class="py-4 pl-6 pr-4 align-middle min-w-[260px]">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-xs sm:text-[13px] font-bold text-slate-900 leading-snug">
                                        {{ $tugas->judul }}
                                    </h3>

                                    @if($isDraft)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-600">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-500"></span>
                                        Draft
                                    </span>
                                    @elseif($isNotStarted)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700">
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                                        Belum Dimulai
                                    </span>
                                    @elseif($isDeadlinePassed)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-500">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Terlewati
                                    </span>
                                    @elseif($isDeadlineSoon)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-700">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Segera Berakhir
                                    </span>
                                    @elseif($isActive)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Aktif
                                    </span>
                                    @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Aktif
                                    </span>
                                    @endif
                                </div>

                                <p class="mt-1 text-[11px] text-slate-400">
                                    @if($isDraft)
                                    Belum diterbitkan
                                    @elseif($isNotStarted)
                                    Dimulai {{ $waktuMulaiCarbon->locale('id')->translatedFormat('d M Y, H:i') }} WIB
                                    @else
                                    {{ $deadlineCarbon ? $deadlineCarbon->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : 'Tidak ada batas waktu' }}
                                    @endif
                                </p>

                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center rounded-md bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700">
                                        {{ $tugas->tipe === 'upload' ? 'Upload File' : 'Pilihan Ganda' }}
                                    </span>

                                    @if($tugas->file_lampiran)
                                    <a href="{{ route('file.tugas', $tugas->id) }}"
                                        target="_blank"
                                        rel="noopener"
                                        class="inline-flex items-center gap-1 rounded-md bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-600 transition hover:bg-blue-50 hover:text-blue-700">
                                        <i class="fa-solid fa-paperclip"></i>
                                        Lampiran
                                    </a>
                                    @endif
                                </div>
                            </div>
                        </td>

                        {{-- Pengumpulan --}}
                        <td class="px-4 py-4 align-middle">
                            <div class="space-y-1.5">
                                <p class="text-xs font-bold text-slate-800">
                                    {{ $totalKumpul }}
                                    <span class="font-normal text-slate-400">mengumpulkan</span>
                                </p>

                                <p class="text-[11px] text-slate-500">
                                    {{ $totalDinilai }} dinilai
                                    @if($belumDinilai > 0)
                                    <span class="text-rose-500 font-semibold">· {{ $belumDinilai }} perlu dinilai</span>
                                    @endif
                                </p>
                            </div>
                        </td>

                        {{-- Mata Pelajaran --}}
                        <td class="px-4 py-4 align-middle">
                            <span class="text-xs font-medium text-slate-700">
                                {{ $mapelNama }}
                            </span>
                        </td>

                        {{-- Kelas --}}
                        <td class="px-4 py-4 align-middle">
                            <div class="flex flex-wrap items-center gap-1.5 max-w-[220px]">
                                @foreach($items as $item)
                                @php
                                $kelasItem = $item->pengampuKelas?->kelas;
                                @endphp

                                <span class="inline-flex items-center rounded-full border border-blue-100 bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700 whitespace-nowrap">
                                    {{ $kelasItem?->nama_kelas ?? 'Kelas -' }}
                                </span>
                                @endforeach
                            </div>
                        </td>

                        {{-- Aksi --}}
                        <td class="py-4 pl-4 pr-6 align-middle">
                            <div class="flex items-center justify-end">
                                <button type="button"
                                    onclick="openKelasModal('{{ $modalId }}')"
                                    class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-blue-200 bg-blue-50 px-3.5 py-2 text-xs font-semibold text-blue-700 transition hover:border-blue-300 hover:bg-blue-100 cursor-pointer">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5s8.268 2.943 9.542 7c-1.274 4.057-5.065 7-9.542 7s-8.268-2.943-9.542-7z" />
                                    </svg>
                                    Kelola
                                </button>
                            </div>
                        </td>
                    </tr>

                    {{-- Modal Pilih Kelas --}}
                    <div id="{{ $modalId }}"
                        class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4"
                        aria-modal="true"
                        role="dialog">

                        <div class="absolute inset-0 bg-slate-900/50 backdrop-blur-sm"
                            onclick="closeKelasModal('{{ $modalId }}')">
                        </div>

                        <div class="relative w-full max-w-lg max-h-[85vh] overflow-hidden rounded-2xl bg-white shadow-2xl flex flex-col">

                            {{-- Header Modal --}}
                            <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3">
                                <div>
                                    <div class="flex items-center gap-2 text-blue-600 mb-1.5">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                        <span class="text-[11px] font-bold uppercase tracking-wider">Daftar Kelas</span>
                                    </div>

                                    <h3 class="text-base font-extrabold text-slate-900">Pilih Kelas Tujuan</h3>
                                    <p class="text-xs text-slate-500 mt-0.5">{{ $tugas->judul }}</p>
                                </div>

                                <button type="button"
                                    onclick="closeKelasModal('{{ $modalId }}')"
                                    class="w-9 h-9 flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            {{-- Isi Modal --}}
                            <div class="p-4 space-y-3 overflow-y-auto">
                                @foreach($items as $item)
                                @php
                                $kelasItem = $item->pengampuKelas?->kelas;

                                $itemTotalKumpul = $item->pengumpulans_count ?? 0;
                                $itemTotalDinilai = $item->pengumpulans_dinilai_count ?? 0;
                                $itemBelumDinilai = max(0, $itemTotalKumpul - $itemTotalDinilai);
                                @endphp

                                <div class="rounded-xl border border-slate-200 p-3.5 hover:border-blue-200 hover:bg-blue-50/30 transition">
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-2">
                                                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                                    </svg>
                                                </div>

                                                <div class="min-w-0">
                                                    <p class="text-sm font-bold text-slate-800">
                                                        {{ $kelasItem?->nama_kelas ?? 'Belum ada kelas' }}
                                                    </p>
                                                    <p class="text-xs text-slate-500">
                                                        Tingkat {{ $kelasItem?->tingkatan ?? '-' }}
                                                    </p>
                                                </div>
                                            </div>

                                            <div class="flex flex-wrap items-center gap-2.5 mt-2 ml-11">
                                                <span class="text-xs text-slate-500">
                                                    {{ $itemTotalKumpul }} mengumpulkan
                                                </span>
                                                <span class="text-xs text-emerald-600 font-semibold">
                                                    {{ $itemTotalDinilai }} dinilai
                                                </span>
                                                @if($itemBelumDinilai > 0)
                                                <span class="text-xs text-rose-600 font-semibold">
                                                    {{ $itemBelumDinilai }} perlu dinilai
                                                </span>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-2 shrink-0">
                                            <a href="{{ route('guru.tugas.show', $item->id) }}"
                                                class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold transition">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5s8.268 2.943 9.542 7c-1.274 4.057-5.065 7-9.542 7s-8.268-2.943-9.542-7z" />
                                                </svg>
                                                Lihat
                                            </a>

                                            <a href="{{ route('guru.tugas.edit', $item->id) }}"
                                                class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-amber-50 hover:text-amber-600 hover:border-amber-200 transition"
                                                title="Edit tugas kelas ini">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                            </a>

                                            <form action="{{ route('guru.tugas.destroy', $item->id) }}"
                                                method="POST"
                                                data-confirm="Apakah Anda yakin ingin menghapus tugas '{{ addslashes($item->judul) }}' untuk kelas {{ addslashes($kelasItem?->nama_kelas ?? '') }}? Semua soal dan pengumpulan siswa akan ikut terhapus.">
                                                @csrf
                                                @method('DELETE')

                                                <button type="submit"
                                                    title="Hapus tugas kelas ini"
                                                    class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-rose-200 bg-rose-50/70 text-rose-600 hover:bg-rose-100 transition cursor-pointer">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                    </svg>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                @endforeach
                            </div>

                            {{-- Footer Modal --}}
                            <div class="px-5 py-4 border-t border-slate-100 bg-slate-50/70 flex items-center justify-between gap-3">
                                <span class="text-xs text-slate-500">
                                    {{ $items->count() }} kelas menerima tugas ini
                                </span>

                                <button type="button"
                                    onclick="closeKelasModal('{{ $modalId }}')"
                                    class="px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition cursor-pointer">
                                    Tutup
                                </button>
                            </div>
                        </div>
                    </div>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else

        {{-- Empty State --}}
        <div class="border-t border-slate-100 px-6 py-16 text-center">
            <div class="w-16 h-16 mx-auto mb-3 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                <i class="fa-solid fa-clipboard-check text-2xl"></i>
            </div>

            <h3 class="text-base font-bold text-slate-800">
                {{ $hasActiveFilter ? 'Tugas Tidak Ditemukan' : 'Belum Ada Tugas' }}
            </h3>

            <p class="mt-1 text-sm leading-relaxed text-slate-500 max-w-sm mx-auto">
                {{ $hasActiveFilter
                    ? 'Tidak ada tugas yang sesuai dengan pencarian atau filter yang dipilih. Coba ubah atau reset filter.'
                    : 'Belum ada tugas yang diterbitkan. Buat tugas untuk mulai memberikan penugasan kepada siswa.' }}
            </p>

            @if($hasActiveFilter)
            <a href="{{ route('guru.tugas') }}"
                class="mt-4 inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-blue-700">
                <i class="fa-solid fa-rotate-left"></i>
                Reset Filter
            </a>
            @else
            <a href="{{ route('guru.tugas.create') }}"
                class="mt-4 inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-blue-700">
                <i class="fa-solid fa-plus"></i>
                Tambah Tugas
            </a>
            @endif
        </div>
        @endif

        {{-- Pagination --}}
        @if($tugases->total() > 0)
        <div class="border-t border-slate-100 px-6 py-4 flex flex-col sm:flex-row items-center justify-between gap-4">
            <p class="text-xs text-slate-500">
                Menampilkan
                <span class="font-bold text-slate-800">{{ $tugases->firstItem() }}–{{ $tugases->lastItem() }}</span>
                dari
                <span class="font-bold text-slate-800">{{ $tugases->total() }}</span>
                tugas
            </p>

            @if($tugases->hasPages())
            <div>{{ $tugases->links() }}</div>
            @endif
        </div>
        @endif
    </div>
</div>

<script>
    function setTugasMapelFilter(mapelId) {
        document.getElementById('filter_tugas_mapel_id').value = mapelId;
        document.getElementById('filter_tugas_tingkatan').value = '';
        document.getElementById('filter_tugas_kelas_id').value = '';
        document.getElementById('tugasFilterForm').submit();
    }

    function onTugasTingkatanChange() {
        document.getElementById('filter_tugas_kelas_id').value = '';
        document.getElementById('tugasFilterForm').submit();
    }

    function openKelasModal(modalId) {
        const modal = document.getElementById(modalId);

        if (!modal) return;

        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeKelasModal(modalId) {
        const modal = document.getElementById(modalId);

        if (!modal) return;

        modal.classList.add('hidden');

        if (!document.querySelector('[id^="kelas-modal-"]:not(.hidden)')) {
            document.body.classList.remove('overflow-hidden');
        }
    }

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            document.querySelectorAll('[id^="kelas-modal-"]:not(.hidden)').forEach(function(modal) {
                modal.classList.add('hidden');
            });

            document.body.classList.remove('overflow-hidden');
        }
    });
</script>
@endsection