@extends('layouts.app')

@section('title', 'Data Guru & Tenaga Pengajar')

@section('content')
<div class="space-y-6 max-w-7xl mx-auto" x-data="{ csvModalOpen: false }">

    <!-- Header & Action Button -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Data Guru</h1>
            <p class="text-sm text-slate-500 mt-1">Daftar tenaga pendidik, NIP, status kepegawaian, penugasan wali kelas, dan akun sistem.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('guru.template-csv') }}" 
               class="inline-flex items-center gap-1.5 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold rounded-xl border border-slate-200/80 shadow-2xs transition-colors" 
               title="Unduh contoh template CSV Guru">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                <span>Format CSV</span>
            </a>
            <button type="button" 
                    @click="csvModalOpen = true" 
                    class="inline-flex items-center gap-1.5 px-4 py-2.5 bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-bold rounded-xl border border-blue-100/80 shadow-2xs transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                </svg>
                <span>Import CSV</span>
            </button>
            <a href="{{ route('guru.create') }}" 
               class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs sm:text-sm font-semibold rounded-xl shadow-md shadow-blue-500/20 hover:shadow-lg hover:shadow-blue-500/30 transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                <span>Tambah Guru</span>
            </a>
        </div>
    </div>

    <!-- 4 Highlight Stat Cards (Clickable Filters) -->
    @php $filterAktif = (string) request('filter', ''); @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Guru -->
        <a href="{{ route('guru.index', request()->except(['page', 'filter'])) }}"
           class="p-5 rounded-2xl transition-all duration-200 relative overflow-hidden group block {{ $filterAktif === '' ? 'bg-blue-50/40 border-2 border-blue-600 shadow-xs' : 'bg-white border border-slate-200/80 hover:border-blue-200 shadow-2xs hover:shadow-xs' }}">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $filterAktif === '' ? 'text-blue-700' : 'text-slate-400' }}">
                    @if($filterAktif === '')
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                    @endif
                    Total Guru
                </span>
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">{{ $totalGuru ?? $gurus->total() }}</div>
            <div class="text-[11px] font-medium text-slate-500 mt-1">Tenaga pendidik terdaftar</div>
        </a>

        <!-- Wali Kelas -->
        <a href="{{ route('guru.index', array_merge(request()->except('page'), ['filter' => 'wali_kelas'])) }}"
           class="p-5 rounded-2xl transition-all duration-200 relative overflow-hidden group block {{ $filterAktif === 'wali_kelas' ? 'bg-emerald-50/40 border-2 border-emerald-500 shadow-xs' : 'bg-white border border-slate-200/80 hover:border-emerald-200 shadow-2xs hover:shadow-xs' }}">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $filterAktif === 'wali_kelas' ? 'text-emerald-700' : 'text-slate-400' }}">
                    @if($filterAktif === 'wali_kelas')
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    @endif
                    Wali Kelas
                </span>
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5m3 0h1m-1-4h.01M9 16h.01M9 12h.01M9 8h.01M15 16h.01M15 12h.01M15 8h.01"/></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">{{ $countWaliKelas ?? 0 }}</div>
            <div class="text-[11px] font-medium text-slate-500 mt-1">Penugasan wali kelas</div>
        </a>

        <!-- Guru Pengampu -->
        <a href="{{ route('guru.index', array_merge(request()->except('page'), ['filter' => 'pengampu'])) }}"
           class="p-5 rounded-2xl transition-all duration-200 relative overflow-hidden group block {{ $filterAktif === 'pengampu' ? 'bg-amber-50/40 border-2 border-amber-500 shadow-xs' : 'bg-white border border-slate-200/80 hover:border-amber-200 shadow-2xs hover:shadow-xs' }}">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $filterAktif === 'pengampu' ? 'text-amber-700' : 'text-slate-400' }}">
                    @if($filterAktif === 'pengampu')
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                    @endif
                    Guru Pengampu
                </span>
                <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">{{ $countPengampu ?? 0 }}</div>
            <div class="text-[11px] font-medium text-slate-500 mt-1">Mengajar mata pelajaran</div>
        </a>

        <!-- Akun Aktif -->
        <a href="{{ route('guru.index', array_merge(request()->except('page'), ['filter' => 'aktif'])) }}"
           class="p-5 rounded-2xl transition-all duration-200 relative overflow-hidden group block {{ $filterAktif === 'aktif' ? 'bg-purple-50/40 border-2 border-purple-500 shadow-xs' : 'bg-white border border-slate-200/80 hover:border-purple-200 shadow-2xs hover:shadow-xs' }}">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $filterAktif === 'aktif' ? 'text-purple-700' : 'text-slate-400' }}">
                    @if($filterAktif === 'aktif')
                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                    @endif
                    Akun Aktif
                </span>
                <div class="w-9 h-9 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">{{ $countAktif ?? 0 }}</div>
            <div class="text-[11px] font-medium text-slate-500 mt-1">Akses login sistem aktif</div>
        </a>
    </div>

    <!-- Filter & Search Card -->
    <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('guru.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3">
            <div class="sm:col-span-5 relative">
                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
                <input type="text" 
                       name="search" 
                       value="{{ request('search') }}" 
                       placeholder="Cari berdasarkan nama, NIP, atau username guru..."
                       class="w-full pl-10 pr-4 py-2.5 text-xs sm:text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent bg-slate-50/50 text-slate-800 placeholder-slate-400">
            </div>

            <!-- Filter Status Kepegawaian -->
            <div class="sm:col-span-3">
                <select name="status_kepegawaian" class="w-full py-2.5 px-3 text-xs sm:text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent bg-slate-50/50 text-slate-700">
                    <option value="">Semua Kepegawaian</option>
                    <option value="pegawai_tetap" {{ request('status_kepegawaian') == 'pegawai_tetap' ? 'selected' : '' }}>Pegawai Tetap</option>
                    <option value="honorer" {{ request('status_kepegawaian') == 'honorer' ? 'selected' : '' }}>Honorer</option>
                </select>
            </div>

            <!-- Filter Tingkatan (7,8,9) -->
            <div class="sm:col-span-2">
                <select name="tingkatan" class="w-full py-2.5 px-3 text-xs sm:text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent bg-slate-50/50 text-slate-700">
                    <option value="">Semua Tingkatan</option>
                    <option value="7" {{ request('tingkatan') == '7' ? 'selected' : '' }}>Tingkatan 7</option>
                    <option value="8" {{ request('tingkatan') == '8' ? 'selected' : '' }}>Tingkatan 8</option>
                    <option value="9" {{ request('tingkatan') == '9' ? 'selected' : '' }}>Tingkatan 9</option>
                </select>
            </div>

            <div class="sm:col-span-2 flex gap-2">
                <button type="submit" class="flex-1 py-2.5 px-4 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-md shadow-blue-500/20 transition-all">
                    Filter
                </button>
                @if(request()->hasAny(['search', 'tingkatan', 'status_kepegawaian']))
                    <a href="{{ route('guru.index') }}" class="py-2.5 px-3 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl text-xs font-semibold transition-colors flex items-center justify-center">
                        Reset
                    </a>
                @endif
            </div>
        </form>

        <!-- Total Data Counter -->
        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500 font-medium">
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 font-bold text-xs border border-blue-100/60">
                    Total: {{ $gurus->total() }} / {{ $totalGuru }}
                </span>
                <span>Menampilkan <strong>{{ $gurus->total() }}</strong> dari total <strong>{{ $totalGuru }}</strong> data guru{{ request()->hasAny(['search', 'tingkatan', 'status_kepegawaian']) ? ' (setelah difilter)' : '' }}.</span>
            </div>
        </div>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/70 border-b border-slate-200/60 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3.5 px-4 sm:px-6 w-12">No</th>
                        <th class="py-3.5 px-4">Nama &amp; NIP</th>
                        <th class="py-3.5 px-4">Status Kepegawaian</th>
                        <th class="py-3.5 px-4">Status Data</th>
                        <th class="py-3.5 px-4">Akun Pengguna</th>
                        <th class="py-3.5 px-4">Wali Kelas</th>
                        <th class="py-3.5 px-4">Mapel Diampu</th>
                        <th class="py-3.5 px-4 text-right pr-6">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs sm:text-sm">
                    @forelse($gurus as $guru)
                        <tr class="hover:bg-slate-50/60 transition-colors {{ ($guru->status ?? 'aktif') === 'nonaktif' ? 'bg-slate-50/60 opacity-75' : '' }}">
                            <td class="py-4 px-4 sm:px-6 font-semibold text-slate-500">
                                {{ ($gurus->firstItem() ?? 1) + $loop->index }}
                            </td>
                            <td class="py-4 px-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl {{ ($guru->status ?? 'aktif') === 'nonaktif' ? 'bg-slate-200 text-slate-600' : 'bg-blue-50 text-blue-600 border border-blue-100/60' }} flex items-center justify-center font-bold text-xs shrink-0 shadow-2xs">
                                        {{ strtoupper(substr($guru->nama, 0, 2)) }}
                                    </div>
                                    <div>
                                        <p class="font-bold text-slate-800">{{ $guru->nama }}</p>
                                        <p class="text-xs text-slate-500 mt-0.5">NIP: {{ $guru->nip ?? '-' }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="py-4 px-4 whitespace-nowrap">
                                @if($guru->isHonorer())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200/70 shadow-2xs">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Honorer
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/70 shadow-2xs">
                                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                                        Pegawai Tetap
                                    </span>
                                @endif
                            </td>
                            <td class="py-4 px-4">
                                @if(($guru->status ?? 'aktif') === 'aktif')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/60 shadow-2xs">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Aktif
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200/60 shadow-2xs">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                        Nonaktif
                                    </span>
                                @endif
                            </td>
                            <td class="py-4 px-4">
                                @if($guru->user)
                                    <div class="flex items-center gap-1.5 text-xs text-slate-600">
                                        <span class="w-2 h-2 rounded-full {{ ($guru->user->status ?? 'aktif') === 'aktif' ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                                        <span class="text-slate-800 font-semibold">{{ $guru->user->username }}</span>
                                    </div>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-amber-50 text-amber-700 border border-amber-200">
                                        Belum Ada Akun
                                    </span>
                                @endif
                            </td>
                            <td class="py-4 px-4">
                                @if($guru->kelas)
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-100/60">
                                        Kelas {{ $guru->kelas->nama_kelas }} (Tingkat {{ $guru->kelas->tingkatan }})
                                    </span>
                                @else
                                    <span class="text-xs text-slate-400 italic">Bukan Wali Kelas</span>
                                @endif
                            </td>
                            <td class="py-4 px-4">
                                @php
                                    $groupedMapels = $guru->pengampuKelases->groupBy('guru_mapel_id');
                                @endphp
                                @if($groupedMapels->count() > 0)
                                    <div class="flex flex-wrap gap-1.5 max-w-sm">
                                        @foreach($groupedMapels->take(2) as $gmId => $items)
                                            @php
                                                $mapelName = $items->first()->mapel->nama_mapel ?? '-';
                                                $kelasList = $items->map(fn($i) => $i->kelas->nama_kelas ?? '-')->filter()->join(', ');
                                            @endphp
                                            <span class="px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-200/80 text-slate-700 text-xs font-medium">
                                                <strong class="font-bold text-slate-900">{{ $mapelName }}</strong> ({{ $kelasList }})
                                            </span>
                                        @endforeach
                                        @if($groupedMapels->count() > 2)
                                            <span class="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 font-semibold text-[11px] self-center">
                                                +{{ $groupedMapels->count() - 2 }} lainnya
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-slate-400 italic">Belum ada mapel</span>
                                @endif
                            </td>
                            <td class="py-4 px-4 text-right pr-6 whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1.5">
                                    <a href="{{ route('guru.show', $guru->id) }}" 
                                       class="p-2 text-slate-500 hover:text-blue-600 hover:bg-blue-50 rounded-xl transition-colors" 
                                       title="Lihat Detail Profil Guru">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        </svg>
                                    </a>
                                    <a href="{{ route('guru.edit', $guru->id) }}" 
                                       class="p-2 text-slate-500 hover:text-blue-600 hover:bg-blue-50 rounded-xl transition-colors" 
                                       title="Edit Guru &amp; Mapel">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                    </a>
                                    
                                    <!-- Tombol Toggle Status Nonaktif / Aktif -->
                                    <form action="{{ route('guru.toggle-status', $guru->id) }}" method="POST" data-confirm="{{ ($guru->status ?? 'aktif') === 'aktif' ? 'Apakah Anda yakin ingin menonaktifkan data guru ' . $guru->nama . '? Akun login yang terikat juga akan otomatis dinonaktifkan.' : 'Apakah Anda yakin ingin mengaktifkan kembali data guru ' . $guru->nama . '? Akun login yang terikat juga akan kembali aktif.' }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        @if(($guru->status ?? 'aktif') === 'aktif')
                                            <button type="submit" class="p-2 text-slate-400 hover:text-amber-600 hover:bg-amber-50 rounded-xl transition-colors" title="Nonaktifkan Guru">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                                                </svg>
                                            </button>
                                        @else
                                            <button type="submit" class="p-2 text-slate-400 hover:text-emerald-600 hover:bg-emerald-50 rounded-xl transition-colors" title="Aktifkan Guru">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                </svg>
                                            </button>
                                        @endif
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-12 text-center text-slate-400">
                                <div class="max-w-xs mx-auto text-center space-y-2">
                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                                        </svg>
                                    </div>
                                    <p class="font-bold text-slate-700 text-sm">Tidak ada data guru ditemukan</p>
                                    <p class="text-xs text-slate-400">Coba ubah kata kunci pencarian Anda atau tambahkan guru baru.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($gurus->hasPages())
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/30">
                {{ $gurus->links() }}
            </div>
        @endif
    </div>

    <!-- Modal Import CSV Guru -->
    <div x-show="csvModalOpen" 
         class="fixed inset-0 !mt-0 z-50 overflow-y-auto"
         style="display: none;">
        <div class="min-h-screen px-4 text-center flex items-center justify-center">
            <!-- Backdrop -->
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" 
                 @click="csvModalOpen = false"></div>

            <!-- Modal Card -->
            <div class="relative bg-white rounded-3xl max-w-lg w-full p-6 sm:p-8 text-left shadow-2xl border border-slate-100 z-10 space-y-5">
                <div class="flex items-center justify-between pb-3.5 border-b border-slate-100">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-100/60">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-slate-900">Import Data Guru via CSV</h3>
                            <p class="text-xs text-slate-400 mt-0.5">Unggah file CSV untuk menambahkan guru &amp; akun otomatis.</p>
                        </div>
                    </div>
                    <button type="button" 
                            @click="csvModalOpen = false"
                            class="p-1.5 text-slate-400 hover:text-slate-700 rounded-xl hover:bg-slate-100 transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <div class="bg-blue-50/60 p-4 rounded-2xl border border-blue-100 text-xs text-blue-900 space-y-2">
                    <p class="font-bold flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        Format Kolom Wajib CSV Guru:
                    </p>
                    <div class="bg-white p-2.5 rounded-xl border border-blue-200 text-blue-800 text-[11px] overflow-x-auto font-semibold">
                        nama,status_kepegawaian,nip
                    </div>
                    <p class="text-blue-700 text-[11px] leading-relaxed">
                        * Nilai <code class="font-bold">status_kepegawaian</code>: <code class="font-bold">pegawai_tetap</code> (NIP wajib 18 digit) atau <code class="font-bold">honorer</code> (NIP boleh kosong). Jika kolom <code class="font-bold">status_kepegawaian</code> tidak disertakan, baris dengan NIP terisi otomatis menjadi Pegawai Tetap dan NIP kosong menjadi Honorer.<br>
                        * Akun otomatis dibuat: Pegawai Tetap menggunakan NIP sebagai username; Honorer di-generate dari nama (contoh: <code class="font-bold">ahmad.fauzi</code>); Password default: <code class="font-bold">guru1234</code>.
                    </p>
                    <div class="pt-1">
                        <a href="{{ route('guru.template-csv') }}" class="text-blue-800 font-bold underline hover:text-blue-900 flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                            </svg>
                            Klik di sini untuk mengunduh template CSV Guru
                        </a>
                    </div>
                </div>

                <form action="{{ route('guru.import-csv') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                            Pilih File CSV (.csv) <span class="text-rose-500">*</span>
                        </label>
                        <input type="file" 
                               name="csv_file" 
                               accept=".csv,text/csv" 
                               required 
                               class="w-full text-xs text-slate-600 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 border border-slate-200 rounded-xl p-1 bg-slate-50/50">
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-3 border-t border-slate-100">
                        <button type="button" 
                                @click="csvModalOpen = false" 
                                class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition-colors">
                            Batal
                        </button>
                        <button type="submit" 
                                class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-md shadow-blue-500/20 transition-all">
                            Mulai Import Data Guru
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

</div>
@endsection