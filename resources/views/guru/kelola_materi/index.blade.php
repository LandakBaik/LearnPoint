@extends('layouts.app')

@section('title', 'Materi Pembelajaran')

@section('content')
@php
    $statusAktif = $filters['status'] ?? '';
    $selectedMapelId = $filters['mapel_id'] ?? '';
    $stats = $stats ?? [
        'total' => $materis->count(),
        'published' => $materis->where('status', 'published')->count(),
        'scheduled' => $materis->where('status', 'scheduled')->count(),
        'draft' => $materis->where('status', 'draft')->count(),
    ];
    $totalSemuaMateri = $totalSemuaMateri ?? $stats['total'];
    $mapelMateriCounts = $mapelMateriCounts ?? collect();

    $colorSchemes = [
        ['active' => 'bg-gradient-to-br from-blue-600 to-indigo-600 text-white shadow-md shadow-blue-500/20 border-blue-600', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-blue-50/60 hover:border-blue-300 hover:text-blue-700', 'iconBg' => 'bg-blue-50 text-blue-600 border border-blue-100'],
        ['active' => 'bg-gradient-to-br from-emerald-600 to-teal-600 text-white shadow-md shadow-emerald-500/20 border-emerald-600', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-emerald-50/60 hover:border-emerald-300 hover:text-emerald-700', 'iconBg' => 'bg-emerald-50 text-emerald-600 border border-emerald-100'],
        ['active' => 'bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-md shadow-amber-500/20 border-amber-500', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-amber-50/60 hover:border-amber-300 hover:text-amber-700', 'iconBg' => 'bg-amber-50 text-amber-600 border border-amber-100'],
        ['active' => 'bg-gradient-to-br from-indigo-600 to-violet-600 text-white shadow-md shadow-indigo-500/20 border-indigo-600', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-indigo-50/60 hover:border-indigo-300 hover:text-indigo-700', 'iconBg' => 'bg-indigo-50 text-indigo-600 border border-indigo-100'],
        ['active' => 'bg-gradient-to-br from-rose-600 to-pink-600 text-white shadow-md shadow-rose-500/20 border-rose-600', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-rose-50/60 hover:border-rose-300 hover:text-rose-700', 'iconBg' => 'bg-rose-50 text-rose-600 border border-rose-100'],
        ['active' => 'bg-gradient-to-br from-sky-600 to-blue-600 text-white shadow-md shadow-sky-500/20 border-sky-600', 'inactive' => 'bg-white text-slate-700 border-slate-200/80 hover:bg-sky-50/60 hover:border-sky-300 hover:text-sky-700', 'iconBg' => 'bg-sky-50 text-sky-600 border border-sky-100'],
    ];
@endphp

<div class="space-y-6 max-w-7xl mx-auto text-slate-900">

    {{-- =========================================================
        HEADER HALAMAN (KONSISTEN DENGAN UJIAN & TUGAS)
    ========================================================== --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="space-y-1">
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight leading-tight">
                Materi Pembelajaran
            </h1>
            <p class="text-sm text-slate-500 leading-relaxed font-normal">
                Kelola modul ajar, jadwalkan peluncuran, dan bagikan materi pembelajaran untuk siswa.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('guru.materi.create') }}"
                class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-all duration-200 shadow-sm hover:shadow-md active:scale-[0.98] cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Tambah Materi</span>
            </a>
        </div>
    </div>

    {{-- =========================================================
        KARTU STATISTIK INTERAKTIF (KLIK UNTUK FILTER STATUS)
    ========================================================== --}}
    <section class="grid grid-cols-2 lg:grid-cols-4 gap-4">

        {{-- Total Materi --}}
        <a href="{{ route('guru.materi', request()->except(['status'])) }}"
            class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $statusAktif === '' ? 'bg-blue-50/40 border-2 border-blue-600 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-blue-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $statusAktif === '' ? 'text-blue-700' : 'text-slate-500' }}">
                @if ($statusAktif === '')
                    <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                @endif
                Total Materi
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $stats['total'] }}</div>
                <div class="w-9 h-9 rounded-xl bg-slate-100/90 text-slate-600 border border-slate-200/60 shadow-xs flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
<<<<<<< HEAD
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Seluruh modul materi</p>
        </a>

        {{-- Terbit / Dipublikasi --}}
        <a href="{{ route('guru.materi', array_merge(request()->all(), ['status' => 'published'])) }}"
            class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $statusAktif === 'published' ? 'bg-emerald-50/40 border-2 border-emerald-500 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-emerald-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $statusAktif === 'published' ? 'text-emerald-700' : 'text-slate-500' }}">
                @if ($statusAktif === 'published')
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                @endif
                Dipublikasi
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $stats['published'] }}</div>
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200/60 shadow-xs flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
=======
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Seluruh modul materi</p>
        </a>

        {{-- Terbit / Dipublikasi --}}
        <a href="{{ route('guru.materi', array_merge(request()->all(), ['status' => 'published'])) }}"
            class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $statusAktif === 'published' ? 'bg-emerald-50/40 border-2 border-emerald-500 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-emerald-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $statusAktif === 'published' ? 'text-emerald-700' : 'text-slate-500' }}">
                @if ($statusAktif === 'published')
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                @endif
                Dipublikasi
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $stats['published'] }}</div>
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200/60 shadow-xs flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Tampil di akun siswa</p>
        </a>

        {{-- Terjadwal --}}
        <a href="{{ route('guru.materi', array_merge(request()->all(), ['status' => 'scheduled'])) }}"
            class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $statusAktif === 'scheduled' ? 'bg-amber-50/40 border-2 border-amber-500 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-amber-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $statusAktif === 'scheduled' ? 'text-amber-700' : 'text-slate-500' }}">
                @if ($statusAktif === 'scheduled')
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                @endif
                Terjadwal
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $stats['scheduled'] }}</div>
                <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 border border-amber-200/60 shadow-xs flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Menunggu waktu rilis</p>
        </a>

        {{-- Draft --}}
        <a href="{{ route('guru.materi', array_merge(request()->all(), ['status' => 'draft'])) }}"
            class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $statusAktif === 'draft' ? 'bg-blue-50/40 border-2 border-blue-600 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-blue-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $statusAktif === 'draft' ? 'text-blue-700' : 'text-slate-500' }}">
                @if ($statusAktif === 'draft')
                    <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                @endif
                Draft
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $stats['draft'] }}</div>
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 border border-blue-100/80 shadow-xs flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Perlu dilengkapi</p>
        </a>

    </section>

    {{-- =========================================================
        PILIH MATA PELAJARAN (GAYA CARD SEPERTI DAFTAR TUGAS)
    ========================================================== --}}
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
                onclick="setMateriMapelFilter('')"
                class="flex items-center gap-2.5 p-3.5 rounded-xl border transition-all cursor-pointer text-left text-xs shadow-sm {{ empty($selectedMapelId) ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-200/80 hover:bg-slate-50 hover:border-slate-300' }}">
                <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ empty($selectedMapelId) ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-bold leading-tight">Semua Mapel</p>
                    <p class="text-[11px] mt-0.5 opacity-80">{{ $totalSemuaMateri }} materi</p>
>>>>>>> 60fe35edfa521d6603b4797fe79a09c4157dc987
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Tampil di akun siswa</p>
        </a>

<<<<<<< HEAD
        {{-- Terjadwal --}}
        <a href="{{ route('guru.materi', array_merge(request()->all(), ['status' => 'scheduled'])) }}"
            class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $statusAktif === 'scheduled' ? 'bg-amber-50/40 border-2 border-amber-500 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-amber-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $statusAktif === 'scheduled' ? 'text-amber-700' : 'text-slate-500' }}">
                @if ($statusAktif === 'scheduled')
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                @endif
                Terjadwal
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $stats['scheduled'] }}</div>
                <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 border border-amber-200/60 shadow-xs flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Menunggu waktu rilis</p>
        </a>

        {{-- Draft --}}
        <a href="{{ route('guru.materi', array_merge(request()->all(), ['status' => 'draft'])) }}"
            class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $statusAktif === 'draft' ? 'bg-blue-50/40 border-2 border-blue-600 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-blue-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $statusAktif === 'draft' ? 'text-blue-700' : 'text-slate-500' }}">
                @if ($statusAktif === 'draft')
                    <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                @endif
                Draft
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $stats['draft'] }}</div>
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 border border-blue-100/80 shadow-xs flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Perlu dilengkapi</p>
        </a>

    </section>

    {{-- =========================================================
        KARTU UTAMA: FILTER BAR & TABEL MATERI (GAYA UJIAN & TUGAS)
    ========================================================== --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm hover:shadow-md transition-shadow overflow-hidden">

=======
            @foreach($mapels as $index => $mapel)
                @php
                    $isSelected = (string) $selectedMapelId === (string) $mapel->id;
                    $scheme = $colorSchemes[$index % count($colorSchemes)];
                    $jumlahMateriMapel = $mapelMateriCounts->get((string) $mapel->id, 0);
                @endphp

                <button type="button"
                    onclick="setMateriMapelFilter('{{ $mapel->id }}')"
                    class="flex items-center gap-2.5 p-3.5 rounded-xl border transition-all cursor-pointer text-left text-xs shadow-sm {{ $isSelected ? $scheme['active'] : $scheme['inactive'] }}">
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $isSelected ? 'bg-white/20 text-white' : $scheme['iconBg'] }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-bold leading-tight">{{ $mapel->nama_mapel }}</p>
                        <p class="text-[11px] mt-0.5 opacity-80">{{ $jumlahMateriMapel }} materi</p>
                    </div>
                </button>
            @endforeach
        </div>
    </div>

    {{-- =========================================================
        KARTU UTAMA: FILTER BAR & TABEL MATERI (GAYA UJIAN & TUGAS)
    ========================================================== --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm hover:shadow-md transition-shadow overflow-hidden">

>>>>>>> 60fe35edfa521d6603b4797fe79a09c4157dc987
        {{-- BAR FILTER & PENCARIAN --}}
        <div class="px-6 py-4 border-b border-slate-100 bg-white space-y-3.5">

            {{-- Tab Filter Status Cepat (Gaya Daftar Tugas) --}}
            <div class="flex items-center justify-between gap-3 flex-wrap">
                <div class="flex items-center gap-2 overflow-x-auto pb-1">
                    <a href="{{ route('guru.materi', request()->except('status')) }}"
                        class="whitespace-nowrap rounded-lg px-3.5 py-2 text-xs font-bold transition {{ $statusAktif === '' ? 'bg-blue-700 text-white shadow-2xs' : 'bg-slate-100 text-slate-600 hover:bg-blue-50 hover:text-blue-700' }}">
                        Semua Materi
                    </a>
                    <a href="{{ route('guru.materi', array_merge(request()->all(), ['status' => 'published'])) }}"
                        class="whitespace-nowrap rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $statusAktif === 'published' ? 'bg-blue-700 text-white shadow-2xs' : 'bg-slate-100 text-slate-600 hover:bg-blue-50 hover:text-blue-700' }}">
                        Dipublikasi
                    </a>
                    <a href="{{ route('guru.materi', array_merge(request()->all(), ['status' => 'scheduled'])) }}"
                        class="whitespace-nowrap rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $statusAktif === 'scheduled' ? 'bg-blue-700 text-white shadow-2xs' : 'bg-slate-100 text-slate-600 hover:bg-blue-50 hover:text-blue-700' }}">
                        Terjadwal
                    </a>
                    <a href="{{ route('guru.materi', array_merge(request()->all(), ['status' => 'draft'])) }}"
                        class="whitespace-nowrap rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $statusAktif === 'draft' ? 'bg-blue-700 text-white shadow-2xs' : 'bg-slate-100 text-slate-600 hover:bg-blue-50 hover:text-blue-700' }}">
                        Draft
                    </a>
                </div>

                <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-slate-50/80 border border-slate-200/80 text-xs text-slate-500">
                    Menampilkan: <strong class="font-bold text-slate-800">{{ $materis->count() }}</strong> materi
                </span>
            </div>

<<<<<<< HEAD
            {{-- Form Filter Pencarian, Mapel, Tingkatan, Kelas, Urutan --}}
            <form id="materiFilterForm" method="GET" action="{{ route('guru.materi') }}"
                class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5">
=======
            {{-- Form Filter Pencarian, Tingkatan, Kelas, Urutan --}}
            <form id="materiFilterForm" method="GET" action="{{ route('guru.materi') }}"
                class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5">
                <input type="hidden" name="mapel_id" id="filter_mapel_id" value="{{ $selectedMapelId }}">
>>>>>>> 60fe35edfa521d6603b4797fe79a09c4157dc987
                <input type="hidden" name="status" value="{{ $statusAktif }}">

                {{-- Input Pencarian --}}
                <div class="relative flex-1 min-w-0">
                    <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400 pointer-events-none"
                        fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="m21 21-4.35-4.35m2.35-5.65a8 8 0 11-16 0 8 8 0 0116 0z" />
                    </svg>
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}"
                        placeholder="Cari judul materi pembelajaran..."
                        class="h-10 w-full pl-9 pr-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-medium text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                </div>

                <div class="flex flex-wrap sm:flex-nowrap items-center gap-2.5">
<<<<<<< HEAD
                    {{-- Dropdown Mapel --}}
                    <select name="mapel_id" id="filter_mapel_id" onchange="onMapelChange()"
                        class="h-10 px-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-semibold text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                        <option value="">Semua Mata Pelajaran</option>
                        @foreach($mapels as $mapel)
                            <option value="{{ $mapel->id }}" @selected((string)$selectedMapelId === (string)$mapel->id)>
                                {{ $mapel->nama_mapel }}
=======
                    {{-- Dropdown Tingkatan --}}
                    <select name="tingkatan" id="filter_tingkatan" onchange="onTingkatanChange()"
                        class="h-10 px-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-semibold text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                        <option value="">Semua Tingkat</option>
                        @foreach($tingkatanOptions as $tingkatan)
                            <option value="{{ $tingkatan }}" @selected(($filters['tingkatan'] ?? '') == $tingkatan)>
                                Tingkat {{ $tingkatan }}
>>>>>>> 60fe35edfa521d6603b4797fe79a09c4157dc987
                            </option>
                        @endforeach
                    </select>

<<<<<<< HEAD
                    {{-- Dropdown Tingkatan --}}
                    <select name="tingkatan" id="filter_tingkatan" onchange="onTingkatanChange()"
                        class="h-10 px-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-semibold text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                        <option value="">Semua Tingkat</option>
                        @foreach($tingkatanOptions as $tingkatan)
                            <option value="{{ $tingkatan }}" @selected(($filters['tingkatan'] ?? '') == $tingkatan)>
                                Tingkat {{ $tingkatan }}
=======
                    {{-- Dropdown Kelas --}}
                    <select name="kelas_id" id="filter_kelas_id" onchange="this.form.submit()"
                        class="h-10 px-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-semibold text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                        <option value="">Semua Kelas</option>
                        @foreach($kelasOptions as $kelas)
                            <option value="{{ $kelas->id }}" @selected(($filters['kelas_id'] ?? '') == $kelas->id)>
                                {{ $kelas->nama_kelas }}
>>>>>>> 60fe35edfa521d6603b4797fe79a09c4157dc987
                            </option>
                        @endforeach
                    </select>

<<<<<<< HEAD
                    {{-- Dropdown Kelas --}}
                    <select name="kelas_id" id="filter_kelas_id" onchange="this.form.submit()"
                        class="h-10 px-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-semibold text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                        <option value="">Semua Kelas</option>
                        @foreach($kelasOptions as $kelas)
                            <option value="{{ $kelas->id }}" @selected(($filters['kelas_id'] ?? '') == $kelas->id)>
                                {{ $kelas->nama_kelas }}
                            </option>
                        @endforeach
                    </select>

                    {{-- Dropdown Urutan --}}
                    <select name="sort" id="filter_sort" onchange="this.form.submit()"
                        class="h-10 px-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-semibold text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                        <option value="terbaru" @selected(($filters['sort'] ?? 'terbaru') === 'terbaru')>Terbaru</option>
                        <option value="terlama" @selected(($filters['sort'] ?? '') === 'terlama')>Terlama</option>
                        <option value="judul_asc" @selected(($filters['sort'] ?? '') === 'judul_asc')>Judul (A-Z)</option>
                        <option value="judul_desc" @selected(($filters['sort'] ?? '') === 'judul_desc')>Judul (Z-A)</option>
                    </select>

=======
                    {{-- Dropdown Urutan --}}
                    <select name="sort" id="filter_sort" onchange="this.form.submit()"
                        class="h-10 px-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60 text-xs font-semibold text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                        <option value="terbaru" @selected(($filters['sort'] ?? 'terbaru') === 'terbaru')>Terbaru</option>
                        <option value="terlama" @selected(($filters['sort'] ?? '') === 'terlama')>Terlama</option>
                        <option value="judul_asc" @selected(($filters['sort'] ?? '') === 'judul_asc')>Judul (A-Z)</option>
                        <option value="judul_desc" @selected(($filters['sort'] ?? '') === 'judul_desc')>Judul (Z-A)</option>
                    </select>

>>>>>>> 60fe35edfa521d6603b4797fe79a09c4157dc987
                    {{-- Tombol Reset Filter (Gaya Daftar Tugas) --}}
                    @if(request()->hasAny(['search', 'status', 'mapel_id', 'tingkatan', 'kelas_id', 'sort']))
                        <a href="{{ route('guru.materi') }}" title="Reset Filter"
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 text-slate-500 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <script>
<<<<<<< HEAD
            function onMapelChange() {
=======
            function setMateriMapelFilter(mapelId) {
                document.getElementById('filter_mapel_id').value = mapelId;
>>>>>>> 60fe35edfa521d6603b4797fe79a09c4157dc987
                document.getElementById('filter_tingkatan').value = '';
                document.getElementById('filter_kelas_id').value = '';
                document.getElementById('materiFilterForm').submit();
            }

            function onTingkatanChange() {
                document.getElementById('filter_kelas_id').value = '';
                document.getElementById('materiFilterForm').submit();
            }
        </script>

        {{-- TABEL DAFTAR MATERI (KONSISTEN DENGAN TABEL UJIAN) --}}
        <div class="overflow-x-auto">
            @if($materis->count() > 0)
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/70 text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200/60">
                            <th class="py-3.5 pl-6 pr-4">Judul Materi</th>
                            <th class="py-3.5 px-4 whitespace-nowrap">Status</th>
                            <th class="py-3.5 px-4 whitespace-nowrap">Mata Pelajaran</th>
                            <th class="py-3.5 px-4">Kelas</th>
                            <th class="py-3.5 pl-4 pr-6 text-right whitespace-nowrap">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @foreach($materis as $materi)
                            @php
                                $mapelNama = $materi->guruMapel?->mapel?->nama_mapel
                                    ?? $materi->pengampuKelases->first()?->guruMapel?->mapel?->nama_mapel;
                                $kelasGrup = $materi->pengampuKelases
                                    ->map(fn ($pk) => $pk->kelas)
                                    ->filter()
                                    ->unique('id')
                                    ->sortBy('nama_kelas');
                                $isReadyToPublish = filled($materi->file_materi) && $kelasGrup->isNotEmpty();

                                $badgeClass = match ($materi->status) {
                                    'published' => 'bg-emerald-50 text-emerald-700 border-emerald-200/70',
                                    'scheduled' => 'bg-amber-50 text-amber-700 border-amber-200/70',
                                    'draft'     => 'bg-blue-50 text-blue-600 border-blue-200/70',
                                    default     => 'bg-slate-100 text-slate-600 border-slate-200',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/60 transition-colors">

                                {{-- KOLOM 1: JUDUL MATERI (TANPA DESKRIPSI) --}}
                                <td class="py-4 pl-6 pr-4 min-w-[230px]">
                                    <div class="font-bold text-slate-900 text-xs sm:text-[13px] leading-snug">
                                        {{ $materi->judul }}
                                    </div>
                                    <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-slate-400">
                                        @if($materi->status === 'scheduled' && $materi->published_at)
                                            <span class="text-amber-600 font-semibold">
                                                Jadwal Rilis: {{ $materi->published_at->format('d M Y, H:i') }} WIB
                                            </span>
                                        @elseif($materi->status === 'published')
                                            <span>
                                                Terbit: {{ ($materi->published_at ?? $materi->created_at)?->format('d M Y, H:i') }} WIB
                                            </span>
                                        @else
                                            <span class="italic">
                                                Disimpan: {{ $materi->updated_at?->format('d M Y, H:i') }} WIB
                                            </span>
                                        @endif
                                    </div>
                                </td>

                                {{-- KOLOM 2: STATUS --}}
                                <td class="py-4 px-4 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2.5 py-1 rounded-full border shadow-2xs before:content-[''] before:inline-block before:w-1.5 before:h-1.5 before:rounded-full before:bg-current {{ $badgeClass }}">
                                        {{ $materi->status === 'published' ? 'Dipublikasi' : $materi->status_label }}
                                    </span>
                                </td>

                                {{-- KOLOM 3: MATA PELAJARAN --}}
                                <td class="py-4 px-4 whitespace-nowrap">
                                    @if($mapelNama)
                                        <span class="font-medium text-slate-700">
                                            {{ $mapelNama }}
                                        </span>
                                    @else
                                        <span class="text-[11px] italic text-slate-400">Belum dipilih</span>
                                    @endif
                                </td>

                                {{-- KOLOM 4: KELAS --}}
                                <td class="py-4 px-4 min-w-[140px]">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @forelse($kelasGrup as $kelas)
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-600 border border-blue-100/80 whitespace-nowrap">
                                                {{ $kelasGrup->count() > 2 ? $kelas->nama_kelas : 'Kelas ' . $kelas->nama_kelas }}
                                            </span>
                                        @empty
                                            @if($materi->tingkatan)
                                                <span class="rounded-full bg-slate-50 border border-slate-200 px-2 py-0.5 text-[11px] text-slate-500">
                                                    Tingkat {{ $materi->tingkatan }}
                                                </span>
                                            @else
                                                <span class="text-xs text-slate-400">-</span>
                                            @endif
                                        @endforelse
                                    </div>
                                </td>

                                {{-- KOLOM 5: AKSI --}}
                                <td class="py-4 pl-4 pr-6 whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if($materi->status !== 'published' && $isReadyToPublish)
                                            <form action="{{ route('guru.materi.publish', $materi->id) }}" method="POST"
                                                data-confirm="Publikasikan materi '{{ addslashes($materi->judul) }}' sekarang ke {{ $kelasGrup->count() }} kelas? Setelah dipublikasikan, materi tidak dapat dikembalikan ke Draft.">
                                                @csrf
                                                <button type="submit"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200/80 text-xs font-semibold transition-colors shadow-2xs cursor-pointer">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                    Publikasikan
                                                </button>
                                            </form>
                                        @endif

                                        <a href="{{ route('guru.materi.edit', $materi->id) }}"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-600 border border-blue-200/70 text-xs font-semibold transition-colors shadow-2xs">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                            {{ $materi->status === 'draft' && !$isReadyToPublish ? 'Lengkapi Draft' : 'Edit' }}
                                        </a>

                                        <form action="{{ route('guru.materi.destroy', $materi->id) }}" method="POST"
                                            data-confirm="Apakah Anda yakin ingin menghapus materi '{{ addslashes($materi->judul) }}'? Tindakan ini tidak dapat dibatalkan.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="Hapus Materi"
                                                class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="py-16 px-6 text-center">
                    <div class="w-16 h-16 mx-auto mb-3 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </div>
                    <p class="text-base font-bold text-slate-800">Belum Ada Data Materi</p>
                    <p class="text-xs text-slate-400 mt-1">Materi pembelajaran yang Anda buat atau jadwalkan akan muncul di sini.</p>
                </div>
            @endif
        </div>

        {{-- FOOTER JUMLAH MATERI --}}
        <div class="px-6 py-4 border-t border-slate-100 bg-white flex flex-col sm:flex-row items-center justify-between gap-4">
            <p class="text-xs text-slate-500">
                Menampilkan <strong class="font-bold text-slate-800">{{ $materis->count() }}</strong> dari <strong class="font-bold text-slate-800">{{ $stats['total'] }}</strong> total materi
            </p>
        </div>

    </div>

</div>
@endsection
