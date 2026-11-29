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
@endphp

<div class="space-y-6 max-w-7xl mx-auto">

    <!-- Header Title & Action Button -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-start sm:items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0 shadow-sm">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                </svg>
            </div>
            <div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Daftar Tugas</h1>
                <p class="text-sm text-slate-500 mt-0.5">Kelola penugasan, pengumpulan, dan penilaian siswa secara terpusat.</p>
            </div>
        </div>
        <a
            href="{{ route('guru.tugas.create') }}"
            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 text-white font-semibold text-sm hover:bg-blue-700 active:scale-[0.98] transition-all shadow-sm hover:shadow-md cursor-pointer shrink-0"
        >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
            <span>Tambah Tugas</span>
        </a>
    </div>

    <!-- 4 Highlight Stat Cards -->
    <section class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Tugas -->
        <a href="{{ $statusUrl('semua') }}"
           class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $selectedStatus === 'semua' ? 'bg-blue-50/40 border-2 border-blue-600 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-blue-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $selectedStatus === 'semua' ? 'text-blue-700' : 'text-slate-500' }}">
                @if($selectedStatus === 'semua')
                    <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                @endif
                Total Tugas
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $totalTugas ?? 0 }}</div>
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 border border-blue-100/80 shadow-sm flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Seluruh penugasan</p>
        </a>

        <!-- Tugas Aktif -->
        <a href="{{ $statusUrl('aktif') }}"
           class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $selectedStatus === 'aktif' ? 'bg-indigo-50/40 border-2 border-indigo-600 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-indigo-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $selectedStatus === 'aktif' ? 'text-indigo-700' : 'text-slate-500' }}">
                @if($selectedStatus === 'aktif')
                    <span class="w-1.5 h-1.5 rounded-full bg-indigo-600"></span>
                @endif
                Tugas Aktif
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $totalAktif ?? 0 }}</div>
                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-200/60 shadow-sm flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Belum melewati deadline</p>
        </a>

        <!-- Perlu Dinilai -->
        <a href="{{ $statusUrl('perlu_dinilai') }}"
           class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $selectedStatus === 'perlu_dinilai' ? 'bg-rose-50/40 border-2 border-rose-500 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-rose-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $selectedStatus === 'perlu_dinilai' ? 'text-rose-700' : 'text-slate-500' }}">
                @if($selectedStatus === 'perlu_dinilai')
                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                @endif
                Perlu Dinilai
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $perluDinilai ?? 0 }}</div>
                <div class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 border border-rose-200/60 shadow-sm flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Pengumpulan menunggu nilai</p>
        </a>

        <!-- Deadline Terdekat -->
        <a href="{{ $statusUrl('deadline_terdekat') }}"
           class="group rounded-2xl p-4 sm:p-5 transition-all duration-200 block {{ $selectedStatus === 'deadline_terdekat' ? 'bg-amber-50/40 border-2 border-amber-500 shadow-sm' : 'bg-white border border-slate-200/80 hover:border-amber-200 shadow-sm hover:shadow-md' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider flex items-center gap-1.5 {{ $selectedStatus === 'deadline_terdekat' ? 'text-amber-700' : 'text-slate-500' }}">
                @if($selectedStatus === 'deadline_terdekat')
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                @endif
                Deadline Terdekat
            </span>
            <div class="mt-2.5 flex items-center justify-between gap-2">
                <div class="text-2xl font-extrabold text-slate-900 leading-tight">{{ $deadlineTerdekat ?? 0 }}</div>
                <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 border border-amber-200/60 shadow-sm flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 pt-2 border-t border-slate-100 text-xs text-slate-400 truncate">Berakhir dalam 24 jam</p>
        </a>
    </section>

    <!-- Section Filter Mapel (Konsisten dengan Kelola Materi) -->
    <div class="space-y-2.5">
        <div class="flex items-center justify-between px-1">
            <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wider flex items-center gap-2">
                <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                Pilih Mata Pelajaran
            </h3>
            <span class="text-xs text-slate-400 font-medium">{{ $mapels->count() }} Mata Pelajaran Diampu</span>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6 gap-3">
            {{-- Tombol: Semua Mapel --}}
            <button
                type="button"
                onclick="setTugasMapelFilter('')"
                class="group relative flex items-center gap-3 p-3.5 rounded-2xl border transition-all duration-200 cursor-pointer text-left font-semibold text-xs shadow-sm {{ empty($selectedMapelId) ? 'bg-slate-900 text-white shadow-md shadow-slate-900/20 border-slate-900' : 'bg-white text-slate-700 border-slate-200/80 hover:bg-slate-50 hover:border-slate-300' }}"
            >
                <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 transition-colors {{ empty($selectedMapelId) ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 group-hover:bg-slate-200' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-bold leading-tight">Semua Mapel</p>
                    <p class="text-[10px] mt-0.5 opacity-80 font-normal">{{ $totalSemuaTugas }} tugas</p>
                </div>
            </button>

            {{-- Tombol per Mapel yang diampu Guru --}}
            @foreach($mapels as $index => $mapel)
                @php
                    $isSelected = (string) $selectedMapelId === (string) $mapel->id;
                    $scheme = $colorSchemes[$index % count($colorSchemes)];
                    $jumlahTugasMapel = $mapelTugasCounts->get((string) $mapel->id, 0);
                @endphp
                <button
                    type="button"
                    onclick="setTugasMapelFilter('{{ $mapel->id }}')"
                    class="group relative flex items-center gap-3 p-3.5 rounded-2xl border transition-all duration-200 cursor-pointer text-left font-semibold text-xs shadow-sm {{ $isSelected ? $scheme['active'] : $scheme['inactive'] }}"
                >
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 transition-colors {{ $isSelected ? 'bg-white/20 text-white' : $scheme['iconBg'] }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2m-6 9l2 2 4-4"/></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-bold leading-tight">{{ $mapel->nama_mapel }}</p>
                        <p class="text-[10px] mt-0.5 opacity-80 font-normal">{{ $jumlahTugasMapel }} tugas</p>
                    </div>
                </button>
            @endforeach
        </div>
    </div>

    <!-- Filter & Search Bar -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-sm">
        <form id="tugasFilterForm" method="GET" action="{{ route('guru.tugas') }}" class="space-y-3.5">
            <input type="hidden" name="mapel_id" id="filter_tugas_mapel_id" value="{{ $selectedMapelId }}">
            <input type="hidden" name="status" id="filter_tugas_status" value="{{ $selectedStatus }}">

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3">
                <!-- Cari Judul -->
                <div class="relative lg:col-span-4">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </span>
                    <input
                        type="search"
                        name="search"
                        value="{{ $searchQuery }}"
                        placeholder="Cari judul tugas..."
                        class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/70 text-sm text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition"
                    >
                </div>

                <!-- Tingkatan -->
                <div class="lg:col-span-2">
                    <select name="tingkatan" id="filter_tugas_tingkatan" onchange="onTugasTingkatanChange()" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/70 text-sm text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                        <option value="">Semua Tingkatan</option>
                        @foreach($tingkatanOptions as $tingkatan)
                            <option value="{{ $tingkatan }}" @selected((string) $selectedTingkatan === (string) $tingkatan)>Tingkat {{ $tingkatan }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Kelas -->
                <div class="lg:col-span-2">
                    <select name="kelas_id" id="filter_tugas_kelas_id" onchange="document.getElementById('tugasFilterForm').submit()" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/70 text-sm text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                        <option value="">Semua Kelas</option>
                        @foreach($kelasOptions as $kelas)
                            <option value="{{ $kelas->id }}" @selected((string) $selectedKelasId === (string) $kelas->id)>{{ $kelas->nama_kelas }} (Tingkat {{ $kelas->tingkatan }})</option>
                        @endforeach
                    </select>
                </div>

                <!-- Tipe Tugas -->
                <div class="lg:col-span-2">
                    <select name="tipe" id="filter_tugas_tipe" onchange="document.getElementById('tugasFilterForm').submit()" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/70 text-sm text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                        <option value="">Semua Tipe</option>
                        <option value="upload" @selected($selectedTipe === 'upload')>Upload File</option>
                        <option value="pilihan_ganda" @selected($selectedTipe === 'pilihan_ganda')>Pilihan Ganda</option>
                    </select>
                </div>

                <!-- Urutkan -->
                <div class="lg:col-span-2">
                    <select name="sort" id="filter_tugas_sort" onchange="document.getElementById('tugasFilterForm').submit()" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/70 text-sm text-slate-700 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none transition cursor-pointer">
                        <option value="terbaru" @selected($selectedSort === 'terbaru')>Terbaru</option>
                        <option value="terlama" @selected($selectedSort === 'terlama')>Terlama</option>
                        <option value="deadline" @selected($selectedSort === 'deadline')>Deadline Terdekat</option>
                        <option value="judul_asc" @selected($selectedSort === 'judul_asc')>Judul (A - Z)</option>
                        <option value="judul_desc" @selected($selectedSort === 'judul_desc')>Judul (Z - A)</option>
                    </select>
                </div>
            </div>

            <!-- Baris Bawah: Quick Status Pills & Tombol Aksi -->
            <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                    @foreach([
                        'semua' => 'Semua Tugas',
                        'aktif' => 'Tugas Aktif',
                        'perlu_dinilai' => 'Perlu Dinilai',
                        'deadline_terdekat' => 'Deadline < 24 Jam',
                        'selesai' => 'Riwayat / Selesai',
                    ] as $statusKey => $statusLabel)
                        <a href="{{ $statusUrl($statusKey) }}"
                           class="whitespace-nowrap px-3 py-1.5 rounded-xl text-xs font-semibold transition {{ $selectedStatus === $statusKey ? 'bg-blue-600 text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-blue-50 hover:text-blue-700' }}">
                            {{ $statusLabel }}
                        </a>
                    @endforeach
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button type="submit" class="py-2 px-4 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-semibold active:scale-[0.98] transition shadow-sm cursor-pointer inline-flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                        <span>Filter</span>
                    </button>
                    @if($hasActiveFilter)
                        <a href="{{ route('guru.tugas') }}" title="Reset Filter" class="py-2 px-3 border border-slate-200 rounded-xl text-xs font-semibold text-slate-600 hover:text-slate-900 hover:bg-slate-50 transition inline-flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            <span>Reset</span>
                        </a>
                    @endif
                </div>
            </div>
        </form>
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
    </script>

    <!-- Daftar Tugas (Card List per Kelas) -->
    <div class="space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-1">
            <div class="flex items-center gap-2.5">
                <h2 class="text-sm font-bold text-slate-900">Daftar Tugas</h2>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200/80">
                    {{ $tugases->total() }} Tugas
                </span>
            </div>
            <p class="text-xs text-slate-400">Kelola pengumpulan, deadline, dan penilaian tiap kelas secara mandiri</p>
        </div>

        @forelse($tugases as $tugas)
            @php
                $totalKumpul = $tugas->pengumpulans_count ?? 0;
                $totalDinilai = $tugas->pengumpulans_dinilai_count ?? 0;
                $belumDinilai = max(0, $totalKumpul - $totalDinilai);

                $mapelNama = $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran';
                $kelasItem = $tugas->pengampuKelas?->kelas;

                $deadlineCarbon = $tugas->deadline ? \Carbon\Carbon::parse($tugas->deadline) : null;
                $isDeadlineSoon = $deadlineCarbon && $deadlineCarbon->isFuture() && $deadlineCarbon->lessThanOrEqualTo(now()->addHours(24));
                $isDeadlinePassed = $deadlineCarbon && $deadlineCarbon->isPast();
            @endphp

            <article class="rounded-2xl border border-slate-200/80 bg-white shadow-sm hover:shadow-md hover:border-slate-300/80 transition-all overflow-hidden">
                <div class="p-5 space-y-4">
                    <!-- Top Metadata & Deadline -->
                    <div class="flex flex-wrap items-center justify-between gap-2.5">
                        <div class="flex flex-wrap items-center gap-1.5">
                            @if($totalKumpul === 0)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 border border-slate-200/70 text-[11px] font-bold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                    Belum Ada Pengumpulan
                                </span>
                            @elseif($belumDinilai === 0)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200/70 text-[11px] font-bold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    {{ $totalDinilai }} Selesai Dinilai
                                </span>
                            @elseif($totalDinilai > 0)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200/70 text-[11px] font-bold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                                    {{ $totalDinilai }}/{{ $totalKumpul }} Dinilai
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 border border-rose-200/70 text-[11px] font-bold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                    {{ $belumDinilai }} Perlu Dinilai
                                </span>
                            @endif

                            <span class="px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-100 text-[11px] font-semibold">
                                {{ $tugas->tipe === 'upload' ? 'Upload File' : 'Pilihan Ganda' }}
                            </span>

                            <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-semibold">
                                {{ $mapelNama }}
                            </span>

                            <span class="px-2.5 py-1 rounded-lg bg-indigo-50/70 text-indigo-700 border border-indigo-100 text-[11px] font-bold">
                                {{ $kelasItem?->nama_kelas ?? 'Belum ada kelas' }}@if($kelasItem?->tingkatan) &middot; Tingkat {{ $kelasItem->tingkatan }}@endif
                            </span>
                        </div>

                        <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold {{ $isDeadlineSoon ? 'bg-amber-50 text-amber-700 border border-amber-200/80' : ($isDeadlinePassed ? 'bg-slate-100 text-slate-500' : 'bg-slate-50 text-slate-600 border border-slate-200/60') }}">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span>
                                {{ $deadlineCarbon ? $deadlineCarbon->locale('id')->translatedFormat('d M Y, H:i') : 'Tidak ada deadline' }}
                            </span>
                        </div>
                    </div>

                    <!-- Title, Description & Attachment -->
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900 leading-snug">
                            {{ $tugas->judul }}
                        </h3>
                        @if($tugas->deskripsi)
                            <p class="mt-1 line-clamp-2 text-xs leading-relaxed text-slate-500">
                                {{ $tugas->deskripsi }}
                            </p>
                        @endif

                        @if($tugas->file_lampiran)
                            <a href="{{ route('file.tugas', $tugas->id) }}"
                               target="_blank"
                               rel="noopener"
                               class="mt-2.5 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-100 hover:bg-blue-100 text-xs font-semibold transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                Lihat Berkas Lampiran
                            </a>
                        @endif
                    </div>

                    <!-- Progres Pengumpulan -->
                    <div class="rounded-xl bg-slate-50/80 border border-slate-100 p-3.5 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-700">Progres Pengumpulan</span>
                            <div class="flex flex-wrap items-center gap-3 text-[11px] text-slate-500">
                                <span><strong class="text-slate-800">{{ $totalKumpul }}</strong> mengumpulkan</span>
                                <span class="inline-flex items-center gap-1 text-emerald-700 font-semibold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    {{ $totalDinilai }} selesai dinilai
                                </span>
                                @if($belumDinilai > 0)
                                    <span class="inline-flex items-center gap-1 text-rose-600 font-semibold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                        {{ $belumDinilai }} perlu dinilai
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="flex h-1.5 w-full overflow-hidden rounded-full bg-slate-200/80">
                            @if($totalKumpul > 0)
                                <div class="bg-emerald-500 transition-all" style="width: {{ ($totalDinilai / $totalKumpul) * 100 }}%"></div>
                                <div class="bg-rose-400 transition-all" style="width: {{ ($belumDinilai / $totalKumpul) * 100 }}%"></div>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Card Footer Actions -->
                <div class="px-5 py-3 bg-slate-50/50 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                    <span class="text-xs text-slate-400">
                        Dibuat {{ $tugas->created_at?->locale('id')->translatedFormat('d M Y') ?? '-' }}
                    </span>

                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('guru.tugas.edit', $tugas->id) }}"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-700 text-xs font-semibold hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            <span>Edit</span>
                        </a>

                        <form action="{{ route('guru.tugas.destroy', $tugas->id) }}"
                              method="POST"
                              data-confirm="Apakah Anda yakin ingin menghapus tugas '{{ addslashes($tugas->judul) }}' untuk kelas {{ addslashes($kelasItem?->nama_kelas ?? '') }}? Semua soal dan pengumpulan siswa akan ikut terhapus.">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-rose-200 bg-rose-50/70 text-rose-600 text-xs font-semibold hover:bg-rose-100 transition-colors cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                                <span>Hapus</span>
                            </button>
                        </form>

                        <a href="{{ route('guru.tugas.show', $tugas->id) }}"
                           class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold transition-all shadow-xs">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5s8.268 2.943 9.542 7c-1.274 4.057-5.065 7-9.542 7s-8.268-2.943-9.542-7z"/>
                            </svg>
                            <span>Lihat Pengumpulan</span>
                        </a>
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
                <div class="py-12 px-4 text-center bg-slate-50/60 rounded-xl border border-dashed border-slate-200">
                    <div class="w-12 h-12 rounded-xl bg-white text-blue-600 border border-slate-200/80 mx-auto mb-3 flex items-center justify-center shadow-sm">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2m-6 9l2 2 4-4"/>
                        </svg>
                    </div>
                    <p class="text-sm font-bold text-slate-800">
                        {{ $hasActiveFilter ? 'Tugas Tidak Ditemukan' : 'Belum Ada Data Tugas' }}
                    </p>
                    <p class="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
                        {{ $hasActiveFilter ? 'Coba ubah kata kunci pencarian atau reset filter yang sedang aktif.' : 'Tugas yang Anda terbitkan untuk kelas sasaran akan ditampilkan di sini.' }}
                    </p>
                    @if($hasActiveFilter)
                        <a href="{{ route('guru.tugas') }}" class="mt-4 inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 transition shadow-sm">
                            Reset Filter
                        </a>
                    @else
                        <a href="{{ route('guru.tugas.create') }}" class="mt-4 inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-semibold hover:bg-blue-700 transition shadow-sm">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                            Tambah Tugas Pertama
                        </a>
                    @endif
                </div>
            </div>
        @endforelse

        <!-- Pagination -->
        @if($tugases->total() > 0)
            <div class="rounded-2xl border border-slate-200/80 bg-white px-5 py-3.5 shadow-sm flex flex-col sm:flex-row items-center justify-between gap-3">
                <p class="text-xs text-slate-500">
                    Menampilkan <span class="font-bold text-slate-900">{{ $tugases->firstItem() }}–{{ $tugases->lastItem() }}</span>
                    dari <span class="font-bold text-slate-900">{{ $tugases->total() }}</span> tugas
                </p>
                @if($tugases->hasPages())
                    <div>
                        {{ $tugases->links() }}
                    </div>
                @endif
            </div>
        @endif
    </div>

</div>
@endsection
