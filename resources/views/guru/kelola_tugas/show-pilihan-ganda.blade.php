@extends('layouts.app')

@section('title', 'Detail Pengumpulan Pilihan Ganda')

@section('content')

@php
    $deadline = $tugas->deadline ? \Carbon\Carbon::parse($tugas->deadline) : null;
    $isDeadlineSoon = $deadline && $deadline->isFuture() && $deadline->lessThanOrEqualTo(now()->addHours(24));
    $isDeadlinePassed = $deadline && $deadline->isPast();

    $totalSiswa = $daftarSiswa->count();
    $totalMengerjakan = $daftarSiswa->whereNotNull('pengumpulan_id')->count();
    $totalBelum = $totalSiswa - $totalMengerjakan;
    $totalDinilai = $daftarSiswa->where('status_filter', 'sudah_dinilai')->count();
    $jumlahTerlambat = $daftarSiswa->where('terlambat', true)->count();
    $tepatWaktu = $totalMengerjakan - $jumlahTerlambat;
    $rataNilai = $daftarSiswa->whereNotNull('nilai')->avg('nilai');
@endphp

<style>
    [x-cloak] {
        display: none !important;
    }
</style>

<div class="space-y-6 max-w-7xl mx-auto text-slate-900"
     x-data="detailPengumpulanPilgan(@js($daftarSiswa->values()), @js(route('guru.tugas.detail-jawaban-siswa', ['id' => $tugas->id, 'pengumpulanId' => '__PID__'])))">

    <!-- Top Action Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <a href="{{ route('guru.tugas') }}"
           class="h-10 inline-flex w-fit items-center gap-2 px-4 rounded-xl border border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-sm transition-all">
            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
            <span>Kembali ke Daftar Tugas</span>
        </a>

        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('guru.tugas.edit', $tugas->id) }}"
               class="h-10 inline-flex items-center justify-center gap-2 px-4 rounded-xl border border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-sm transition-all">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                <span>Edit Tugas</span>
            </a>

            <a href="{{ route('guru.tugas.export-csv', $tugas->id) }}"
               class="h-10 inline-flex items-center justify-center gap-2 px-4 rounded-xl border border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-sm transition-all">
                <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>Export CSV</span>
            </a>

            <a href="{{ route('guru.tugas.export-pdf', $tugas->id) }}"
               class="h-10 inline-flex items-center justify-center gap-2 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-sm hover:shadow-md transition-all">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                <span>Export PDF</span>
            </a>
        </div>
    </div>

    <!-- Informasi Tugas Card -->
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 sm:p-6 shadow-sm space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
            <div class="min-w-0 flex-1 space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-100 text-[11px] font-bold">
                        Pilihan Ganda
                    </span>
                    <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-semibold">
                        {{ $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran' }}
                    </span>
                    <span class="px-2.5 py-1 rounded-lg bg-indigo-50/70 text-indigo-700 border border-indigo-100 text-[11px] font-bold">
                        {{ $tugas->pengampuKelas?->kelas?->nama_kelas ?? 'Kelas' }}
                    </span>
                    @if($isDeadlineSoon)
                        <span class="px-2.5 py-1 rounded-lg bg-amber-50 text-amber-700 border border-amber-200/80 text-[11px] font-bold">
                            Berakhir &lt; 24 Jam
                        </span>
                    @elseif($isDeadlinePassed)
                        <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-500 text-[11px] font-semibold">
                            Deadline Terlewat
                        </span>
                    @endif
                </div>

                <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight leading-snug">
                    {{ $tugas->judul }}
                </h1>

                <p class="text-sm text-slate-500 leading-relaxed">
                    {{ $tugas->deskripsi ?: 'Tidak ada deskripsi tugas.' }}
                </p>
            </div>

            <!-- Tombol Kunci Jawaban -->
            <a href="{{ route('guru.tugas.kunci-jawaban', $tugas->id) }}"
               class="inline-flex shrink-0 items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-bold shadow-xs transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                </svg>
                <span>Kunci Jawaban</span>
            </a>
        </div>

        <!-- 3 Info Tiles -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-4 border-t border-slate-100">
            <div class="flex items-center gap-3 rounded-xl bg-slate-50/80 border border-slate-100 px-3.5 py-3">
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <p class="text-[11px] font-semibold text-slate-400">Mata Pelajaran</p>
                    <p class="truncate text-xs font-bold text-slate-800 mt-0.5">
                        {{ $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran' }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-3 rounded-xl bg-slate-50/80 border border-slate-100 px-3.5 py-3">
                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <p class="text-[11px] font-semibold text-slate-400">Kelas Sasaran</p>
                    <p class="truncate text-xs font-bold text-slate-800 mt-0.5">
                        {{ $tugas->pengampuKelas?->kelas?->nama_kelas ?? 'Kelas' }}
                        @if($tugas->pengampuKelas?->kelas?->tingkatan)
                            &middot; Tingkat {{ $tugas->pengampuKelas->kelas->tingkatan }}
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-3 rounded-xl bg-slate-50/80 border border-slate-100 px-3.5 py-3">
                <div class="w-9 h-9 rounded-xl {{ $isDeadlineSoon ? 'bg-amber-50 text-amber-600 border-amber-100' : 'bg-rose-50 text-rose-600 border-rose-100' }} border flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <p class="text-[11px] font-semibold text-slate-400">Batas Pengumpulan</p>
                    <p class="truncate text-xs font-bold text-slate-800 mt-0.5">
                        {{ $deadline?->locale('id')->translatedFormat('d M Y, H:i') ?? 'Tidak ada deadline' }}
                    </p>
                </div>
            </div>
        </div>

        <!-- Strip Info Pilihan Ganda -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-xl border border-blue-100 bg-blue-50/50 p-3.5">
            <div class="flex min-w-0 items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-white text-blue-600 border border-blue-100 flex items-center justify-center shrink-0 shadow-xs">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2m-6 9l2 2 4-4"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <p class="text-xs font-bold text-slate-800">Penilaian Otomatis Pilihan Ganda</p>
                    <p class="text-xs text-slate-500 mt-0.5">
                        {{ $tugas->soals->count() }} butir soal &bull; Nilai maksimal 100
                        @if($rataNilai !== null)
                            &bull; Rata-rata kelas: <strong class="text-slate-700">{{ number_format((float) $rataNilai, 1) }}</strong>
                        @endif
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- 4 Highlight Stat Cards (Konsisten dengan Halaman Guru Lain) -->
    <section class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Siswa -->
        <button type="button"
                @click="filterAktif = 'semua'; halaman = 1"
                :class="filterAktif === 'semua'
                    ? 'bg-blue-50/40 border-2 border-blue-600 shadow-sm'
                    : 'bg-white border border-slate-200/80 hover:border-blue-200 shadow-sm hover:shadow-md'"
                class="group rounded-2xl p-4 sm:p-5 text-left transition-all duration-200 cursor-pointer">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5"
                  :class="filterAktif === 'semua' ? 'text-blue-700' : 'text-slate-500'">
                <span x-show="filterAktif === 'semua'" class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                Total Siswa
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $totalSiswa }}</div>
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 border border-blue-100/80 shadow-sm flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">
                Seluruh siswa dalam kelas
            </p>
        </button>

        <!-- Sudah Mengerjakan -->
        <button type="button"
                @click="filterAktif = 'sudah_mengerjakan'; halaman = 1"
                :class="filterAktif === 'sudah_mengerjakan'
                    ? 'bg-emerald-50/40 border-2 border-emerald-500 shadow-sm'
                    : 'bg-white border border-slate-200/80 hover:border-emerald-200 shadow-sm hover:shadow-md'"
                class="group rounded-2xl p-4 sm:p-5 text-left transition-all duration-200 cursor-pointer">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5"
                  :class="filterAktif === 'sudah_mengerjakan' ? 'text-emerald-700' : 'text-slate-500'">
                <span x-show="filterAktif === 'sudah_mengerjakan'" class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                Sudah Mengerjakan
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $totalMengerjakan }}</div>
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200/60 shadow-sm flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">
                {{ $tepatWaktu }} tepat waktu &bull; {{ $jumlahTerlambat }} terlambat
            </p>
        </button>

        <!-- Sudah Dinilai -->
        <button type="button"
                @click="filterAktif = 'sudah_dinilai'; halaman = 1"
                :class="filterAktif === 'sudah_dinilai'
                    ? 'bg-indigo-50/40 border-2 border-indigo-600 shadow-sm'
                    : 'bg-white border border-slate-200/80 hover:border-indigo-200 shadow-sm hover:shadow-md'"
                class="group rounded-2xl p-4 sm:p-5 text-left transition-all duration-200 cursor-pointer">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5"
                  :class="filterAktif === 'sudah_dinilai' ? 'text-indigo-700' : 'text-slate-500'">
                <span x-show="filterAktif === 'sudah_dinilai'" class="w-1.5 h-1.5 rounded-full bg-indigo-600"></span>
                Sudah Dinilai
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $totalDinilai }}</div>
                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-200/60 shadow-sm flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">
                Rata-rata: {{ $rataNilai !== null ? number_format((float) $rataNilai, 1) : '—' }}
            </p>
        </button>

        <!-- Belum Mengerjakan -->
        <button type="button"
                @click="filterAktif = 'belum_mengerjakan'; halaman = 1"
                :class="filterAktif === 'belum_mengerjakan'
                    ? 'bg-rose-50/40 border-2 border-rose-500 shadow-sm'
                    : 'bg-white border border-slate-200/80 hover:border-rose-200 shadow-sm hover:shadow-md'"
                class="group rounded-2xl p-4 sm:p-5 text-left transition-all duration-200 cursor-pointer">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5"
                  :class="filterAktif === 'belum_mengerjakan' ? 'text-rose-700' : 'text-slate-500'">
                <span x-show="filterAktif === 'belum_mengerjakan'" class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                Belum Mengerjakan
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $totalBelum }}</div>
                <div class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 border border-rose-200/60 shadow-sm flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">
                Belum mengirim jawaban
            </p>
        </button>
    </section>

    <!-- Daftar Pengumpulan Siswa (Unified Table + Filter Card) -->
    <section class="rounded-2xl border border-slate-200/80 bg-white shadow-sm overflow-hidden">
        <!-- Header, Search & Filter Tabs -->
        <div class="p-5 border-b border-slate-100 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-900">Daftar Pengumpulan Siswa</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Pantau status pengerjaan, nilai otomatis, dan rincian jawaban setiap siswa.</p>
                </div>

                <!-- Search -->
                <div class="relative w-full sm:w-64">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </span>
                    <input type="search"
                           x-model.debounce.200ms="kataKunci"
                           @input="halaman = 1"
                           placeholder="Cari nama siswa atau NIS..."
                           class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 bg-slate-50/70 text-xs text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition">
                </div>
            </div>

            <!-- Filter Pills -->
            <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                <template x-for="tab in tabs" :key="tab.key">
                    <button type="button"
                            @click="filterAktif = tab.key; halaman = 1"
                            :class="filterAktif === tab.key
                                ? 'bg-blue-600 text-white shadow-sm'
                                : 'bg-slate-100 text-slate-600 hover:bg-blue-50 hover:text-blue-700'"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold transition cursor-pointer">
                        <span x-text="tab.label"></span>
                        <span x-text="jumlahFilter(tab.key)"
                              :class="filterAktif === tab.key ? 'bg-white/20 text-white' : 'bg-white text-slate-600'"
                              class="rounded-full px-1.5 py-0.5 text-[10px] font-bold"></span>
                    </button>
                </template>
            </div>
        </div>

        <!-- Table -->
        <div class="overflow-x-auto">
            <table class="w-full min-w-[780px] text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3.5 px-5">Nama Siswa</th>
                        <th class="py-3.5 px-4">Waktu Mengerjakan</th>
                        <th class="py-3.5 px-4 text-center">Nilai</th>
                        <th class="py-3.5 px-4 text-center">Status</th>
                        <th class="py-3.5 px-5 text-right">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100 text-sm">
                    <template x-for="siswa in dataHalaman" :key="siswa.siswa_id">
                        <tr class="transition-colors hover:bg-slate-50/70">
                            <!-- Identitas -->
                            <td class="py-3.5 px-5">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-700 border border-blue-100 flex items-center justify-center text-xs font-bold shrink-0"
                                         x-text="inisial(siswa.nama)"></div>
                                    <div class="min-w-0">
                                        <p class="text-xs font-bold text-slate-900 truncate" x-text="siswa.nama"></p>
                                        <p class="text-[11px] text-slate-400" x-text="'NIS: ' + (siswa.nis || '-')"></p>
                                    </div>
                                </div>
                            </td>

                            <!-- Waktu -->
                            <td class="py-3.5 px-4">
                                <template x-if="siswa.pengumpulan_id">
                                    <div>
                                        <p class="text-xs font-semibold text-slate-700" x-text="siswa.waktu || '-'"></p>
                                        <span class="mt-1 inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[10px] font-bold"
                                              :class="siswa.terlambat ? 'bg-rose-50 text-rose-600 border border-rose-100' : 'bg-emerald-50 text-emerald-700 border border-emerald-100'"
                                              x-text="siswa.terlambat ? 'Terlambat' : 'Tepat Waktu'"></span>
                                    </div>
                                </template>
                                <template x-if="!siswa.pengumpulan_id">
                                    <span class="text-xs text-slate-400">&mdash;</span>
                                </template>
                            </td>

                            <!-- Nilai -->
                            <td class="py-3.5 px-4 text-center">
                                <template x-if="siswa.nilai !== null">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200/70 text-xs font-extrabold tabular-nums"
                                          x-text="formatNilai(siswa.nilai) + ' / 100'"></span>
                                </template>
                                <template x-if="siswa.nilai === null && siswa.pengumpulan_id">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-amber-50 text-amber-700 border border-amber-200/70 text-[11px] font-semibold">
                                        Belum Dinilai
                                    </span>
                                </template>
                                <template x-if="!siswa.pengumpulan_id">
                                    <span class="text-xs text-slate-400">&mdash;</span>
                                </template>
                            </td>

                            <!-- Status -->
                            <td class="py-3.5 px-4 text-center">
                                <span x-show="!siswa.pengumpulan_id"
                                      class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 border border-rose-200/70 px-2.5 py-1 text-[11px] font-bold text-rose-600">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                    Belum Mengerjakan
                                </span>
                                <span x-show="siswa.pengumpulan_id && siswa.nilai === null"
                                      class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 border border-amber-200/70 px-2.5 py-1 text-[11px] font-bold text-amber-700">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                    Perlu Diperiksa
                                </span>
                                <span x-show="siswa.pengumpulan_id && siswa.nilai !== null"
                                      class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200/70 px-2.5 py-1 text-[11px] font-bold text-emerald-700">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    Sudah Dinilai
                                </span>
                            </td>

                            <!-- Aksi -->
                            <td class="py-3.5 px-5 text-right">
                                <template x-if="siswa.pengumpulan_id">
                                    <a :href="detailUrl(siswa.pengumpulan_id)"
                                       class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-xs transition">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5s8.268 2.943 9.542 7c-1.274 4.057-5.065 7-9.542 7s-8.268-2.943-9.542-7z"/>
                                        </svg>
                                        <span>Lihat Jawaban</span>
                                    </a>
                                </template>
                                <template x-if="!siswa.pengumpulan_id">
                                    <span class="text-xs text-slate-300">&mdash;</span>
                                </template>
                            </td>
                        </tr>
                    </template>

                    <!-- Data Kosong -->
                    <tr x-show="dataFilter.length === 0">
                        <td colspan="5" class="p-8 text-center">
                            <div class="w-12 h-12 rounded-xl bg-slate-100 text-slate-400 mx-auto mb-3 flex items-center justify-center">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                </svg>
                            </div>
                            <p class="text-sm font-bold text-slate-800">Data Siswa Tidak Ditemukan</p>
                            <p class="mt-1 text-xs text-slate-500">Tidak ada siswa yang sesuai dengan kata kunci pencarian atau filter status.</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination Footer -->
        <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-3">
            <p class="text-xs text-slate-500">
                Menampilkan
                <span class="font-bold text-slate-800" x-text="dataFilter.length ? mulai + 1 : 0"></span>
                &ndash;
                <span class="font-bold text-slate-800" x-text="Math.min(mulai + perHalaman, dataFilter.length)"></span>
                dari
                <span class="font-bold text-slate-800" x-text="dataFilter.length"></span>
                siswa
            </p>

            <div class="flex items-center gap-1" x-show="totalHalaman > 1">
                <button type="button" @click="halaman--" :disabled="halaman <= 1"
                        class="h-8 px-2.5 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 transition cursor-pointer">
                    Sebelumnya
                </button>

                <template x-for="nomor in totalHalaman" :key="nomor">
                    <button type="button" @click="halaman = nomor"
                            :class="halaman === nomor ? 'bg-blue-600 border-blue-600 text-white' : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'"
                            class="h-8 min-w-8 rounded-lg border px-2 text-xs font-bold transition cursor-pointer"
                            x-text="nomor"></button>
                </template>

                <button type="button" @click="halaman++" :disabled="halaman >= totalHalaman"
                        class="h-8 px-2.5 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 transition cursor-pointer">
                    Selanjutnya
                </button>
            </div>
        </div>
    </section>

</div>

<script>
    function detailPengumpulanPilgan(dataAwal, detailUrlTemplate) {
        return {
            semuaData: dataAwal || [],
            detailUrlTemplate: detailUrlTemplate || '#',
            filterAktif: 'semua',
            kataKunci: '',
            halaman: 1,
            perHalaman: 10,

            tabs: [
                { key: 'semua', label: 'Semua Siswa' },
                { key: 'sudah_mengerjakan', label: 'Sudah Mengerjakan' },
                { key: 'sudah_dinilai', label: 'Sudah Dinilai' },
                { key: 'terlambat', label: 'Terlambat' },
                { key: 'belum_mengerjakan', label: 'Belum Mengerjakan' },
            ],

            detailUrl(pengumpulanId) {
                if (!pengumpulanId) return '#';
                return this.detailUrlTemplate.replace('__PID__', pengumpulanId);
            },

            get dataFilter() {
                let hasil = this.semuaData;

                const filter = {
                    sudah_mengerjakan: s => !!s.pengumpulan_id,
                    sudah_dinilai: s => s.status_filter === 'sudah_dinilai',
                    terlambat: s => s.pengumpulan_id && s.terlambat,
                    belum_mengerjakan: s => !s.pengumpulan_id,
                };

                if (filter[this.filterAktif]) {
                    hasil = hasil.filter(filter[this.filterAktif]);
                }

                const cari = this.kataKunci.trim().toLowerCase();
                if (cari) {
                    hasil = hasil.filter(s =>
                        String(s.nama || '').toLowerCase().includes(cari) ||
                        String(s.nis || '').toLowerCase().includes(cari)
                    );
                }

                return hasil;
            },

            get totalHalaman() {
                return Math.max(1, Math.ceil(this.dataFilter.length / this.perHalaman));
            },

            get mulai() {
                return (this.halaman - 1) * this.perHalaman;
            },

            get dataHalaman() {
                return this.dataFilter.slice(this.mulai, this.mulai + this.perHalaman);
            },

            jumlahFilter(key) {
                const hitung = {
                    semua: () => true,
                    sudah_mengerjakan: s => !!s.pengumpulan_id,
                    sudah_dinilai: s => s.status_filter === 'sudah_dinilai',
                    terlambat: s => s.pengumpulan_id && s.terlambat,
                    belum_mengerjakan: s => !s.pengumpulan_id,
                };

                return this.semuaData.filter(hitung[key] || (() => false)).length;
            },

            inisial(nama) {
                return String(nama || 'S')
                    .trim()
                    .split(/\s+/)
                    .slice(0, 2)
                    .map(kata => kata.charAt(0).toUpperCase())
                    .join('');
            },

            formatNilai(nilai) {
                const angka = Number(nilai);
                return Number.isInteger(angka) ? angka : angka.toFixed(2);
            },
        };
    }
</script>
@endsection
