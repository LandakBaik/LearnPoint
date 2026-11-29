@extends('layouts.app')

@section('title', 'Detail Pengumpulan Tugas')

@section('content')

@php
    $deadline = $tugas->deadline ? \Carbon\Carbon::parse($tugas->deadline) : null;
    $isDeadlineSoon = $deadline && $deadline->isFuture() && $deadline->lessThanOrEqualTo(now()->addHours(24));
    $isDeadlinePassed = $deadline && $deadline->isPast();

    $totalSiswa = $daftarSiswa->count();
    $sudahKumpul = $daftarSiswa->whereNotNull('pengumpulan_id')->count();
    $belumKumpul = $totalSiswa - $sudahKumpul;
    $perluDiperiksa = $daftarSiswa->where('status_filter', 'perlu_diperiksa')->count();
    $sudahDinilai = $daftarSiswa->where('status_filter', 'sudah_dinilai')->count();
    $jumlahTerlambat = $daftarSiswa->where('terlambat', true)->count();
    $tepatWaktu = $sudahKumpul - $jumlahTerlambat;
@endphp

<style>
    [x-cloak] {
        display: none !important;
    }
</style>

<div class="space-y-6 max-w-7xl mx-auto text-slate-900"
     x-data="detailPengumpulanUpload(@js($daftarSiswa->values()), @js(route('guru.pengumpulan.nilai', '__ID__')))"
     @keydown.escape.window="if (showReview) tutupReview()">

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
                        Upload File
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

        <!-- Lampiran Tugas (Jika Ada) -->
        @if($tugas->tipe === 'upload' && $tugas->file_lampiran)
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-xl border border-blue-100 bg-blue-50/50 p-3.5">
                <div class="flex min-w-0 items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-white text-blue-600 border border-blue-100 flex items-center justify-center shrink-0 shadow-xs">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 1H7a2 2 0 00-2 2v16a2 2 0 002 2z"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-slate-800">Lampiran Soal / Lembar Kerja</p>
                        <p class="truncate text-xs text-slate-500 mt-0.5">{{ basename($tugas->file_lampiran) }}</p>
                    </div>
                </div>

                <a href="{{ route('file.tugas', $tugas->id) }}"
                   target="_blank" rel="noopener"
                   class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-xs transition shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5s8.268 2.943 9.542 7c-1.274 4.057-5.065 7-9.542 7s-8.268-2.943-9.542-7z"/>
                    </svg>
                    <span>Lihat Lampiran</span>
                </a>
            </div>
        @endif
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
                Sudah dinilai: {{ $sudahDinilai }} siswa
            </p>
        </button>

        <!-- Sudah Kumpul -->
        <button type="button"
                @click="filterAktif = 'sudah_kumpul'; halaman = 1"
                :class="filterAktif === 'sudah_kumpul'
                    ? 'bg-emerald-50/40 border-2 border-emerald-500 shadow-sm'
                    : 'bg-white border border-slate-200/80 hover:border-emerald-200 shadow-sm hover:shadow-md'"
                class="group rounded-2xl p-4 sm:p-5 text-left transition-all duration-200 cursor-pointer">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5"
                  :class="filterAktif === 'sudah_kumpul' ? 'text-emerald-700' : 'text-slate-500'">
                <span x-show="filterAktif === 'sudah_kumpul'" class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                Sudah Kumpul
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $sudahKumpul }}</div>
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

        <!-- Perlu Diperiksa -->
        <button type="button"
                @click="filterAktif = 'perlu_diperiksa'; halaman = 1"
                :class="filterAktif === 'perlu_diperiksa'
                    ? 'bg-indigo-50/40 border-2 border-indigo-600 shadow-sm'
                    : 'bg-white border border-slate-200/80 hover:border-indigo-200 shadow-sm hover:shadow-md'"
                class="group rounded-2xl p-4 sm:p-5 text-left transition-all duration-200 cursor-pointer">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5"
                  :class="filterAktif === 'perlu_diperiksa' ? 'text-indigo-700' : 'text-slate-500'">
                <span x-show="filterAktif === 'perlu_diperiksa'" class="w-1.5 h-1.5 rounded-full bg-indigo-600"></span>
                Perlu Diperiksa
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $perluDiperiksa }}</div>
                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-200/60 shadow-sm flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">
                Menunggu penilaian guru
            </p>
        </button>

        <!-- Belum Kumpul -->
        <button type="button"
                @click="filterAktif = 'belum_kumpul'; halaman = 1"
                :class="filterAktif === 'belum_kumpul'
                    ? 'bg-rose-50/40 border-2 border-rose-500 shadow-sm'
                    : 'bg-white border border-slate-200/80 hover:border-rose-200 shadow-sm hover:shadow-md'"
                class="group rounded-2xl p-4 sm:p-5 text-left transition-all duration-200 cursor-pointer">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5"
                  :class="filterAktif === 'belum_kumpul' ? 'text-rose-700' : 'text-slate-500'">
                <span x-show="filterAktif === 'belum_kumpul'" class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                Belum Kumpul
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $belumKumpul }}</div>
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
                    <p class="text-xs text-slate-500 mt-0.5">Periksa berkas jawaban lalu klik tombol <strong class="text-slate-700">Beri Nilai</strong> untuk memberikan atau mengubah nilai.</p>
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
            <table class="w-full min-w-[820px] text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3.5 px-5">Nama Siswa</th>
                        <th class="py-3.5 px-4">Waktu Pengumpulan</th>
                        <th class="py-3.5 px-4">Berkas Jawaban</th>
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

                            <!-- Berkas -->
                            <td class="py-3.5 px-4">
                                <template x-if="siswa.file_url">
                                    <a :href="siswa.file_url" target="_blank" rel="noopener"
                                       class="inline-flex max-w-[200px] items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-blue-50/80 hover:bg-blue-100 text-blue-700 border border-blue-100 text-xs font-semibold transition-colors">
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 1H7a2 2 0 00-2 2v16a2 2 0 002 2z"/>
                                        </svg>
                                        <span class="truncate" x-text="namaFile(siswa.file)"></span>
                                    </a>
                                </template>
                                <template x-if="!siswa.file_url && siswa.pengumpulan_id">
                                    <span class="text-xs italic text-slate-400">Tidak ada berkas</span>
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
                                    Belum Kumpul
                                </span>
                                <span x-show="siswa.pengumpulan_id && siswa.nilai === null"
                                      class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 border border-indigo-200/70 px-2.5 py-1 text-[11px] font-bold text-indigo-700">
                                    <span class="w-1.5 h-1.5 rounded-full bg-indigo-600"></span>
                                    Perlu Diperiksa
                                </span>
                                <span x-show="siswa.pengumpulan_id && siswa.nilai !== null"
                                      class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200/70 px-2.5 py-1 text-[11px] font-bold text-emerald-700">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    Sudah Dinilai
                                </span>
                            </td>

                            <!-- Aksi Penilaian -->
                            <td class="py-3.5 px-5 text-right">
                                <template x-if="siswa.pengumpulan_id && siswa.nilai === null">
                                    <button type="button"
                                            @click="bukaReview(siswa)"
                                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-xs transition cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                        <span>Beri Nilai</span>
                                    </button>
                                </template>

                                <template x-if="siswa.pengumpulan_id && siswa.nilai !== null">
                                    <button type="button"
                                            @click="bukaReview(siswa)"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 text-slate-700 text-xs font-semibold transition cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                        </svg>
                                        <span>Ubah Nilai</span>
                                    </button>
                                </template>

                                <template x-if="!siswa.pengumpulan_id">
                                    <span class="text-xs text-slate-300">&mdash;</span>
                                </template>
                            </td>
                        </tr>
                    </template>

                    <!-- Data Kosong -->
                    <tr x-show="dataFilter.length === 0">
                        <td colspan="6" class="p-8 text-center">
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

    <!-- MODAL PENILAIAN (Terpusat & Cepat) -->
    <div x-show="showReview"
         x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
         x-transition.opacity>
        <div @click.outside="tutupReview()"
             class="w-full max-w-md rounded-2xl border border-slate-200 bg-white shadow-2xl overflow-hidden"
             x-transition.scale.95>

            <!-- Modal Header -->
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3 bg-slate-50/70">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900"
                            x-text="selected && selected.nilai !== null ? 'Ubah Nilai Siswa' : 'Beri Nilai Siswa'"></h3>
                        <p class="text-[11px] text-slate-500">Rentang penilaian 0 hingga 100</p>
                    </div>
                </div>
                <button type="button" @click="tutupReview()"
                        class="w-8 h-8 rounded-lg flex items-center justify-center text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <!-- Modal Body -->
            <form method="POST"
                  :action="actionUrl()"
                  class="p-5 space-y-4">
                @csrf

                <!-- Info Siswa -->
                <div class="flex items-center gap-3 rounded-xl bg-slate-50 border border-slate-100 p-3.5">
                    <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center text-xs font-extrabold shrink-0"
                         x-text="selected ? inisial(selected.nama) : ''"></div>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-slate-900 truncate" x-text="selected ? selected.nama : ''"></p>
                        <div class="flex flex-wrap items-center gap-2 mt-0.5 text-[11px] text-slate-500">
                            <span x-text="selected ? 'NIS: ' + (selected.nis || '-') : ''"></span>
                            <span>&bull;</span>
                            <span x-text="selected ? (selected.waktu || '-') : ''"></span>
                        </div>
                    </div>
                    <span class="shrink-0 rounded-md px-2 py-0.5 text-[10px] font-bold"
                          :class="selected && selected.terlambat ? 'bg-rose-50 text-rose-600 border border-rose-100' : 'bg-emerald-50 text-emerald-700 border border-emerald-100'"
                          x-text="selected && selected.terlambat ? 'Terlambat' : 'Tepat Waktu'"></span>
                </div>

                <!-- Berkas Jawaban Siswa -->
                <template x-if="selected && selected.file_url">
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-blue-100 bg-blue-50/50 px-3.5 py-2.5">
                        <div class="min-w-0 flex items-center gap-2.5">
                            <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 1H7a2 2 0 00-2 2v16a2 2 0 002 2z"/>
                            </svg>
                            <span class="truncate text-xs font-semibold text-slate-700" x-text="namaFile(selected.file)"></span>
                        </div>
                        <a :href="selected.file_url" target="_blank" rel="noopener"
                           class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-white border border-blue-200 text-blue-700 hover:bg-blue-600 hover:text-white text-[11px] font-bold transition-colors">
                            <span>Buka Berkas</span>
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                            </svg>
                        </a>
                    </div>
                </template>

                <!-- Input Nilai -->
                <div class="space-y-2">
                    <label for="nilaiAkhir" class="block text-xs font-bold text-slate-700">
                        Nilai Akhir <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative flex items-center">
                        <input id="nilaiAkhir"
                               type="number"
                               name="nilai"
                               min="0"
                               max="100"
                               step="0.01"
                               x-model="nilaiInput"
                               required
                               placeholder="0 - 100"
                               class="w-full rounded-xl border border-slate-200 bg-slate-50/70 pl-4 pr-14 py-3 text-lg font-extrabold text-slate-900 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition tabular-nums">
                        <span class="absolute right-4 text-xs font-bold text-slate-400">/ 100</span>
                    </div>

                    <!-- Preset Nilai Cepat -->
                    <div class="flex flex-wrap items-center gap-1.5 pt-1">
                        <span class="text-[11px] text-slate-400 mr-1">Cepat:</span>
                        <template x-for="preset in [100, 95, 90, 85, 80, 75, 70]" :key="preset">
                            <button type="button"
                                    @click="nilaiInput = preset"
                                    :class="String(nilaiInput) === String(preset) ? 'bg-blue-600 text-white border-blue-600' : 'bg-slate-50 text-slate-600 border-slate-200 hover:border-blue-300 hover:text-blue-700'"
                                    class="px-2.5 py-1 rounded-lg border text-[11px] font-bold transition cursor-pointer"
                                    x-text="preset"></button>
                        </template>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="tutupReview()"
                            class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 text-xs font-semibold transition cursor-pointer">
                        Batal
                    </button>
                    <button type="submit"
                            :disabled="!selected || !selected.pengumpulan_id || nilaiInput === '' || Number(nilaiInput) < 0 || Number(nilaiInput) > 100"
                            class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-sm transition disabled:cursor-not-allowed disabled:opacity-40 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                        </svg>
                        <span>Simpan Nilai</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
    function detailPengumpulanUpload(dataAwal, actionTemplate) {
        return {
            semuaData: dataAwal || [],
            actionTemplate: actionTemplate || '/guru/pengumpulan/__ID__/nilai',
            filterAktif: 'semua',
            kataKunci: '',
            halaman: 1,
            perHalaman: 10,
            showReview: false,
            selected: null,
            nilaiInput: '',

            tabs: [
                { key: 'semua', label: 'Semua Siswa' },
                { key: 'sudah_kumpul', label: 'Sudah Kumpul' },
                { key: 'perlu_diperiksa', label: 'Perlu Diperiksa' },
                { key: 'sudah_dinilai', label: 'Sudah Dinilai' },
                { key: 'terlambat', label: 'Terlambat' },
                { key: 'belum_kumpul', label: 'Belum Kumpul' },
            ],

            actionUrl() {
                if (!this.selected || !this.selected.pengumpulan_id) return '#';
                return this.actionTemplate.replace('__ID__', this.selected.pengumpulan_id);
            },

            get dataFilter() {
                let hasil = this.semuaData;

                const filter = {
                    sudah_kumpul: s => !!s.pengumpulan_id,
                    perlu_diperiksa: s => s.status_filter === 'perlu_diperiksa',
                    sudah_dinilai: s => s.status_filter === 'sudah_dinilai',
                    terlambat: s => s.pengumpulan_id && s.terlambat,
                    belum_kumpul: s => !s.pengumpulan_id,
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
                    sudah_kumpul: s => !!s.pengumpulan_id,
                    perlu_diperiksa: s => s.status_filter === 'perlu_diperiksa',
                    sudah_dinilai: s => s.status_filter === 'sudah_dinilai',
                    terlambat: s => s.pengumpulan_id && s.terlambat,
                    belum_kumpul: s => !s.pengumpulan_id,
                };

                return this.semuaData.filter(hitung[key] || (() => false)).length;
            },

            bukaReview(siswa) {
                if (!siswa.pengumpulan_id) return;

                this.selected = siswa;
                this.nilaiInput = siswa.nilai !== null && siswa.nilai !== undefined ? siswa.nilai : '';
                this.showReview = true;

                this.$nextTick(() => {
                    const input = document.getElementById('nilaiAkhir');
                    if (input) {
                        input.focus();
                        input.select();
                    }
                });
            },

            tutupReview() {
                this.showReview = false;
            },

            inisial(nama) {
                return String(nama || 'S')
                    .trim()
                    .split(/\s+/)
                    .slice(0, 2)
                    .map(kata => kata.charAt(0).toUpperCase())
                    .join('');
            },

            namaFile(path) {
                return path ? String(path).split('/').pop() : '-';
            },

            formatNilai(nilai) {
                const angka = Number(nilai);
                return Number.isInteger(angka) ? angka : angka.toFixed(2);
            },
        };
    }
</script>
@endsection
