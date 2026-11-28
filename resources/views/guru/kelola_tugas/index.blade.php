@extends('layouts.app')

@section('title', 'Daftar Tugas')

@section('content')
<div
    class="space-y-5 text-slate-900"
    x-data="{
        searchQuery: '',
        selectedStatus: 'semua',
        selectedKelas: '',
        selectedMapel: '',
        selectedTipe: '',
        sortBy: 'terbaru',
        deadlineFilter: false,
        currentPage: 1,
        perPage: 10,

        get filteredCards() {
            const cards = [...this.$refs.daftarTugas.querySelectorAll('article')];
            const sekarang = Math.floor(Date.now() / 1000);

            return cards.filter(card => {
                const judul = (card.dataset.judul || '').toLowerCase();
                const kelas = (card.dataset.kelas || '').split(',');
                const mapel = card.dataset.mapel || '';
                const tipe = card.dataset.tipe || '';
                const deadline = Number(card.dataset.deadline || 0);

                const aktif = card.dataset.aktif === '1';
                const perluDinilai = card.dataset.perluDinilai === '1';
                const selesai = card.dataset.selesai === '1';

                const cocokStatus =
                    this.selectedStatus === 'semua' ||
                    (this.selectedStatus === 'aktif' && aktif) ||
                    (this.selectedStatus === 'perlu_dinilai' && perluDinilai) ||
                    (this.selectedStatus === 'selesai' && selesai);

                const cocokSearch = judul.includes(this.searchQuery.toLowerCase());
                const cocokKelas = !this.selectedKelas || kelas.includes(this.selectedKelas);
                const cocokMapel = !this.selectedMapel || mapel === this.selectedMapel;
                const cocokTipe = !this.selectedTipe || tipe === this.selectedTipe;

                const cocokDeadline = !this.deadlineFilter ||
                    (deadline >= sekarang && deadline <= sekarang + 86400);

                return cocokStatus &&
                    cocokSearch &&
                    cocokKelas &&
                    cocokMapel &&
                    cocokTipe &&
                    cocokDeadline;
            });
        },

        get sortedCards() {
            const cards = [...this.filteredCards];

            cards.sort((a, b) => {
                const A = Number(a.dataset.created || 0);
                const B = Number(b.dataset.created || 0);
                const D1 = Number(a.dataset.deadline || 0);
                const D2 = Number(b.dataset.deadline || 0);

                if (this.sortBy === 'terlama') return A - B;
                if (this.sortBy === 'deadline') return D1 - D2;

                return B - A;
            });

            return cards;
        },

        get totalPages() {
            return Math.max(1, Math.ceil(this.sortedCards.length / this.perPage));
        },

        get paginatedCards() {
            const start = (this.currentPage - 1) * this.perPage;
            return this.sortedCards.slice(start, start + this.perPage);
        },

        get visibleTaskCount() {
            return this.filteredCards.length;
        },

        resetPage() {
            this.currentPage = 1;
        },

        goToPage(page) {
            if (page >= 1 && page <= this.totalPages) {
                this.currentPage = page;
            }
        }
    }">

    {{-- HEADER --}}
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
                Daftar Tugas
            </h1>

            <p class="mt-1 text-sm text-slate-500">
                Kelola penugasan, pengumpulan, dan penilaian siswa secara terpusat.
            </p>
        </div>

        <a href="{{ route('guru.tugas.create') }}"
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                    d="M12 4v16m8-8H4" />
            </svg>
            Tambah Tugas
        </a>
    </div>

    {{-- RINGKASAN --}}
    <section class="grid grid-cols-2 gap-4 lg:grid-cols-4">

        {{-- TOTAL TUGAS --}}
        <button type="button"
            @click="selectedStatus = 'semua'; deadlineFilter = false; resetPage()"
            :class="selectedStatus === 'semua' && !deadlineFilter
                ? 'border-blue-300 bg-blue-50/50'
                : 'border-slate-200 hover:border-blue-300'"
            class="rounded-xl border bg-white p-3 text-left transition">

            <div class="flex items-center justify-between">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Total Tugas</p>
                    <p class="mt-1 text-xl font-extrabold text-slate-900">{{ $totalTugas ?? 0 }}</p>
                    <p class="mt-1 text-[10px] text-slate-500">Seluruh penugasan</p>
                </div>

                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 border-t border-slate-100 pt-2 text-xs text-slate-400 truncate">Seluruh penugasan</p>
        </button>

        {{-- TUGAS AKTIF --}}
        <button type="button"
            @click="selectedStatus = 'aktif'; deadlineFilter = false; resetPage()"
            :class="selectedStatus === 'aktif' && !deadlineFilter
                ? 'border-indigo-300 bg-indigo-50/50'
                : 'border-slate-200 hover:border-indigo-300'"
            class="rounded-xl border bg-white p-3 text-left transition">

            <div class="flex items-center justify-between">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Tugas Aktif</p>
                    <p class="mt-1 text-xl font-extrabold text-slate-900">{{ $totalAktif ?? 0 }}</p>
                    <p class="mt-1 text-[10px] text-slate-500">Belum melewati deadline</p>
                </div>

                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 border-t border-slate-100 pt-2 text-xs text-slate-400 truncate">Belum melewati deadline</p>
        </button>

        {{-- PERLU DINILAI --}}
        <button type="button"
            @click="selectedStatus = 'perlu_dinilai'; deadlineFilter = false; resetPage()"
            :class="selectedStatus === 'perlu_dinilai' && !deadlineFilter
                ? 'border-rose-300 bg-rose-50/50'
                : 'border-slate-200 hover:border-rose-300'"
            class="rounded-xl border bg-white p-3 text-left transition">

            <div class="flex items-center justify-between">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Perlu Dinilai</p>
                    <p class="mt-1 text-xl font-extrabold text-slate-900">{{ $perluDinilai ?? 0 }}</p>
                    <p class="mt-1 text-[10px] text-slate-500">Pengumpulan menunggu nilai</p>
                </div>

                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-rose-50 text-rose-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2.121 2.121 0 113 3L11.828 15H9v-2.828z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 border-t border-slate-100 pt-2 text-xs text-slate-400 truncate">Menunggu penilaian</p>
        </button>

        {{-- DEADLINE TERDEKAT --}}
        <button type="button"
            @click="deadlineFilter = !deadlineFilter; selectedStatus = 'semua'; resetPage()"
            :class="deadlineFilter
                ? 'border-amber-300 bg-amber-50/50'
                : 'border-slate-200 hover:border-amber-300'"
            class="rounded-xl border bg-white p-3 text-left transition">

            <div class="flex items-center justify-between">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Deadline Terdekat</p>

                    {{-- ANGKA TETAP, TIDAK IKUT BERUBAH SAAT FILTER DIKLIK --}}
                    <p class="mt-1 text-xl font-extrabold text-slate-900">
                        {{ $deadlineTerdekat ?? 0 }}
                    </p>

                    <p class="mt-1 text-[10px] text-slate-500">Segera berakhir</p>
                </div>

                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-amber-50 text-amber-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
            </div>
            <p class="mt-2.5 border-t border-slate-100 pt-2 text-xs text-slate-400 truncate">Berakhir dalam 24 jam</p>
        </button>
    </section>

    {{-- FILTER DAN PENCARIAN --}}
    <div class="space-y-3 rounded-xl border border-slate-200 bg-white p-3.5">

        {{-- FILTER STATUS --}}
        <div class="flex items-center gap-2 overflow-x-auto pb-1">
            @foreach([
            'semua' => 'Semua Tugas',
            'aktif' => 'Tugas Aktif',
            'perlu_dinilai' => 'Perlu Dinilai',
            'selesai' => 'Riwayat / Selesai'
            ] as $status => $label)
            <button type="button"
                @click="selectedStatus = '{{ $status }}'; deadlineFilter = false; resetPage()"
                :class="selectedStatus === '{{ $status }}' && !deadlineFilter
                    ? 'bg-blue-700 text-white'
                    : 'bg-slate-100 text-slate-600 hover:bg-blue-50 hover:text-blue-700'"
                class="whitespace-nowrap rounded-lg px-3 py-2 text-xs font-semibold transition">
                {{ $label }}
            </button>
            @endforeach
        </div>

        {{-- PENCARIAN --}}
        <div class="flex flex-col gap-2 md:flex-row">
            <div class="relative min-w-0 flex-[2]">
                <svg class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>

                <input type="text"
                    x-model="searchQuery"
                    @input="resetPage()"
                    placeholder="Cari tugas berdasarkan judul..."
                    class="h-10 w-full rounded-lg border border-slate-200 bg-slate-50 pl-10 pr-3 text-xs focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-100">
            </div>

            {{-- KELAS --}}
            <select x-model="selectedKelas" @change="resetPage()"
                class="h-10 min-w-0 flex-1 rounded-lg border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-600 focus:border-blue-400 focus:outline-none">
                <option value="">Semua Kelas</option>
                @foreach($kelases ?? [] as $kelas)
                <option value="{{ $kelas->id }}">{{ $kelas->nama_kelas }}</option>
                @endforeach
            </select>

            {{-- MAPEL --}}
            <select x-model="selectedMapel" @change="resetPage()"
                class="h-10 min-w-0 flex-1 rounded-lg border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-600 focus:border-blue-400 focus:outline-none">
                <option value="">Semua Mata Pelajaran</option>
                @foreach($mapels ?? [] as $mapel)
                <option value="{{ $mapel->id }}">{{ $mapel->nama_mapel }}</option>
                @endforeach
            </select>

            {{-- TIPE TUGAS --}}
            <select x-model="selectedTipe" @change="resetPage()"
                class="h-10 min-w-0 flex-1 rounded-lg border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-600 focus:border-blue-400 focus:outline-none">
                <option value="">Semua Tipe</option>
                <option value="upload">Upload File</option>
                <option value="pilihan_ganda">Pilihan Ganda</option>
            </select>

            {{-- SORT --}}
            <select x-model="sortBy" @change="resetPage()"
                class="h-10 min-w-0 flex-1 rounded-lg border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-600 focus:border-blue-400 focus:outline-none">
                <option value="terbaru">Terbaru</option>
                <option value="terlama">Terlama</option>
                <option value="deadline">Deadline Terdekat</option>
            </select>

            {{-- RESET --}}
            <button type="button"
                @click="
                    searchQuery = '';
                    selectedKelas = '';
                    selectedMapel = '';
                    selectedTipe = '';
                    selectedStatus = 'semua';
                    deadlineFilter = false;
                    sortBy = 'terbaru';
                    resetPage();
                "
                title="Reset Filter"
                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
            </button>
        </div>
    </div>

    {{-- DAFTAR TUGAS --}}
    <div class="space-y-3">

        {{-- HEADER DAFTAR --}}
        <div class="flex flex-col justify-between gap-2 px-1 sm:flex-row sm:items-center">
            <div class="flex items-center gap-2">
                <h3 class="text-base font-bold text-slate-900">Daftar Tugas</h3>

                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-600"
                    x-text="filteredCards.length + ' Tugas'">
                </span>
            </div>

            <p class="text-xs text-slate-400">
                Kelola pengumpulan dan penilaian siswa
            </p>
        </div>

        {{-- CONTAINER CARD --}}
        <div x-ref="daftarTugas" class="space-y-3">

            @forelse ($tugases as $tugas)

            @php
            $totalKumpul = $tugas->pengumpulans_count ?? 0;
            $totalDinilai = $tugas->pengumpulans_dinilai_count ?? 0;
            $belumDinilai = max(0, $totalKumpul - $totalDinilai);

            $deadlineTimestamp = $tugas->deadline
            ? \Carbon\Carbon::parse($tugas->deadline)->timestamp
            : 0;

            $statusDeadline = $deadlineTimestamp >= now()->timestamp;

            $statusPenilaian = $belumDinilai > 0;
            $statusSelesai = !$statusDeadline && !$statusPenilaian;

            $judulTugas = strtolower($tugas->judul ?? '');

            $kelasIds = $tugas->pengampuKelas
            ? (string) $tugas->pengampuKelas->kelas_id
            : '';

            $namaMapel = (string) (
            $tugas->pengampuKelas?->guruMapel?->mapel_id ?? ''
            );

            $mapelLabel = $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? 'Mapel';

            $tipeFilter = ($tugas->tipe ?? '') === 'upload'
            ? 'upload'
            : 'pilihan_ganda';
            @endphp

            {{-- CARD TUGAS --}}
            <article
                data-created="{{ $tugas->created_at?->timestamp ?? 0 }}"
                data-deadline="{{ $deadlineTimestamp }}"
                data-judul="{{ $judulTugas }}"
                data-kelas="{{ $kelasIds }}"
                data-mapel="{{ $namaMapel }}"
                data-tipe="{{ $tipeFilter }}"
                data-aktif="{{ $statusDeadline ? '1' : '0' }}"
                data-perlu-dinilai="{{ $statusPenilaian ? '1' : '0' }}"
                data-selesai="{{ $statusSelesai ? '1' : '0' }}"
                x-show="paginatedCards.includes($el)"
                class="rounded-xl border border-slate-200 bg-white transition hover:border-slate-300">

                <div class="p-3.5 sm:p-4">

                    {{-- TOP INFO --}}
                    <div class="flex flex-wrap items-center justify-between gap-2">

                        <div class="flex flex-wrap items-center gap-1.5">

                            {{-- STATUS --}}
                            @if ($totalKumpul == 0)
                            <span class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-semibold text-slate-600">
                                Belum Ada Pengumpulan
                            </span>
                            @elseif ($totalDinilai >= $totalKumpul)
                            <span class="rounded-md bg-emerald-50 px-2 py-1 text-[10px] font-semibold text-emerald-700">
                                {{ $totalDinilai }} Selesai Dinilai
                            </span>
                            @elseif ($totalDinilai > 0)
                            <span class="rounded-md bg-indigo-50 px-2 py-1 text-[10px] font-semibold text-indigo-700">
                                {{ $totalDinilai }}/{{ $totalKumpul }} Dinilai
                            </span>
                            @else
                            <span class="rounded-md bg-rose-50 px-2 py-1 text-[10px] font-semibold text-rose-700">
                                Perlu Dinilai
                            </span>
                            @endif

                            {{-- TIPE --}}
                            <span class="rounded-md bg-blue-50 px-2 py-1 text-[10px] font-semibold text-blue-700">
                                {{ $tugas->tipe === 'upload' ? 'Upload File' : 'Pilihan Ganda' }}
                            </span>

                            {{-- MAPEL --}}
                            <span class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-medium text-slate-600">
                                {{ $mapelLabel }}
                            </span>

                            {{-- KELAS --}}
                            <span class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-medium text-slate-600">
                                {{ $tugas->pengampuKelas?->kelas?->nama_kelas ?? 'Belum ada kelas' }}
                            </span>
                        </div>

                        {{-- DEADLINE --}}
                        <div class="flex items-center gap-1.5 text-[11px] text-slate-500">
                            <svg class="h-3.5 w-3.5" xmlns="http://www.w3.org/2000/svg"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>

                            <span>
                                {{ $tugas->deadline
                                    ? \Carbon\Carbon::parse($tugas->deadline)->locale('id')->translatedFormat('d M Y, H:i')
                                    : 'Tidak ada deadline' }}
                            </span>
                        </div>
                    </div>

                    {{-- JUDUL --}}
                    <div class="mt-3">
                        <h4 class="text-sm font-bold leading-snug text-slate-900">
                            {{ $tugas->judul }}
                        </h4>

                        <p class="mt-1 line-clamp-2 text-xs leading-relaxed text-slate-500">
                            {{ $tugas->deskripsi ?? 'Tidak ada deskripsi' }}
                        </p>

                        {{-- LAMPIRAN --}}
                        @if ($tugas->file_lampiran)
                        <a href="{{ route('file.tugas', $tugas->id) }}"
                            target="_blank"
                            class="mt-2 inline-flex items-center gap-1.5 text-[11px] font-semibold text-blue-600 hover:underline">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Lihat Berkas Lampiran
                        </a>
                        @endif
                    </div>

                    {{-- PROGRES --}}
                    <div class="mt-3 rounded-lg bg-slate-50 p-2.5">

                        <div class="mb-2 flex flex-wrap items-center justify-between gap-1.5">
                            <span class="text-[11px] font-semibold text-slate-600">
                                Progres Pengumpulan
                            </span>

                            <span class="text-[11px] text-slate-500">
                                <strong class="text-slate-800">{{ $totalKumpul }}</strong>
                                mengumpulkan

                                @if ($belumDinilai > 0)
                                <span class="text-rose-600">
                                    · {{ $belumDinilai }} perlu dinilai
                                </span>
                                @endif
                            </span>
                        </div>

                        {{-- PROGRESS BAR --}}
                        <div class="flex h-1.5 w-full overflow-hidden rounded-full bg-slate-200">
                            @if ($totalKumpul > 0)
                            <div class="bg-emerald-500"
                                style="width: {{ ($totalDinilai / $totalKumpul) * 100 }}%">
                            </div>

                            <div class="bg-rose-400"
                                style="width: {{ ($belumDinilai / $totalKumpul) * 100 }}%">
                            </div>
                            @endif
                        </div>

                        <div class="mt-2 flex flex-wrap gap-3 text-[10px] text-slate-500">
                            <span class="inline-flex items-center gap-1">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                {{ $totalDinilai }} Selesai dinilai
                            </span>

                            <span class="inline-flex items-center gap-1">
                                <span class="h-1.5 w-1.5 rounded-full bg-rose-400"></span>
                                {{ $belumDinilai }} Menunggu penilaian
                            </span>
                        </div>
                    </div>

                    {{-- ACTION --}}
                    <div class="mt-3 flex flex-wrap justify-end gap-2">

                        {{-- EDIT --}}
                        <a href="{{ route('guru.tugas.edit', $tugas->id) }}"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-2 text-[11px] font-semibold text-slate-600 transition hover:bg-slate-50">

                            <svg class="h-3.5 w-3.5" xmlns="http://www.w3.org/2000/svg"
                                fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M16.862 4.487l1.687-1.687a2.121 2.121 0 013 3l-9.5 9.5a4 4 0 01-1.897 1.13l-3.152.9.9-3.152a4 4 0 011.13-1.897l7.832-7.794z" />
                            </svg>

                            Edit
                        </a>

                        {{-- LIHAT --}}
                        <a href="{{ route('guru.tugas.show', $tugas->id) }}"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-[11px] font-semibold text-white transition hover:bg-blue-700">

                            <svg class="h-3.5 w-3.5" xmlns="http://www.w3.org/2000/svg"
                                fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M2.458 12C3.732 7.943 7.523 5 12 5s8.268 2.943 9.542 7c-1.274 4.057-5.065 7-9.542 7s-8.268-2.943-9.542-7z" />
                            </svg>

                            Lihat Pengumpulan
                        </a>

                        {{-- FORM DELETE --}}
                        <form id="delete-form-{{ $tugas->id }}"
                            action="{{ route('guru.tugas.destroy', $tugas->id) }}"
                            method="POST"
                            class="hidden">
                            @csrf
                            @method('DELETE')
                        </form>

                    </div>

                </div>
            </article>

            @empty
            <div class="rounded-xl border border-slate-200 bg-white px-6 py-14 text-center">
                <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-xl bg-slate-100 text-slate-400">
                    <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2m-6 9l2 2 4-4" />
                    </svg>
                </div>

                <p class="text-sm font-bold text-slate-800">Belum Ada Data Tugas</p>
                <p class="mt-1 text-xs text-slate-400">Tugas yang Anda buat akan ditampilkan di sini.</p>
            </div>
            @endforelse

        </div>

        {{-- EMPTY FILTER --}}
        <div x-show="filteredCards.length === 0 && {{ $tugases->count() > 0 ? 'true' : 'false' }}"
            x-cloak
            class="rounded-xl border border-slate-200 bg-white px-6 py-10 text-center">
            <p class="text-sm font-semibold text-slate-700">Tugas tidak ditemukan</p>
            <p class="mt-1 text-xs text-slate-400">Coba ubah pencarian atau filter yang digunakan.</p>
        </div>

        {{-- PAGINATION --}}
        <div x-show="filteredCards.length > 0"
            x-cloak
            class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 sm:flex-row sm:items-center sm:justify-between">

            <p class="text-xs text-slate-500">
                Menampilkan
                <span class="font-semibold text-slate-800"
                    x-text="Math.min((currentPage - 1) * perPage + 1, filteredCards.length)"></span>
                –
                <span class="font-semibold text-slate-800"
                    x-text="Math.min(currentPage * perPage, filteredCards.length)"></span>
                dari
                <span class="font-semibold text-slate-800" x-text="filteredCards.length"></span>
                tugas
            </p>

            <div class="flex flex-wrap items-center justify-center gap-1.5">

                {{-- SEBELUMNYA --}}
                <button type="button"
                    @click="goToPage(currentPage - 1)"
                    :disabled="currentPage === 1"
                    class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">
                    Sebelumnya
                </button>

                {{-- NOMOR HALAMAN --}}
                <template x-for="page in totalPages" :key="page">
                    <button type="button"
                        @click="goToPage(page)"
                        :class="currentPage === page
                            ? 'border-blue-600 bg-blue-600 text-white'
                            : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                        class="min-w-9 rounded-lg border px-3 py-2 text-xs font-semibold transition"
                        x-text="page">
                    </button>
                </template>

                {{-- SELANJUTNYA --}}
                <button type="button"
                    @click="goToPage(currentPage + 1)"
                    :disabled="currentPage === totalPages"
                    class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">
                    Selanjutnya
                </button>
            </div>
        </div>

    </div>
</div>
@endsection