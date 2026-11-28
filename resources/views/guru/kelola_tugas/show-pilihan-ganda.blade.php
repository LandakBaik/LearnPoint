@extends('layouts.app')

@section('title', 'Detail Pengumpulan Pilihan Ganda')

@section('content')
<div class="space-y-4 text-slate-800"
    x-data="{
        semuaData: @js($daftarSiswa->values()),
        filterAktif: 'semua',
        currentPage: 1,
        perPage: 10,

        get dataFilter() {
            let data = this.semuaData;

            const filter = {
                sudah_mengerjakan: s => !!s.pengumpulan_id,
                belum_mengerjakan: s => !s.pengumpulan_id,
                sudah_dinilai: s => s.status_filter === 'sudah_dinilai'
            };

            if (filter[this.filterAktif]) {
                data = data.filter(filter[this.filterAktif]);
            }

            return data;
        },

        get totalRows() {
            return this.dataFilter.length;
        },

        get totalPages() {
            return Math.max(1, Math.ceil(this.totalRows / this.perPage));
        },

        get indeksDataFilter() {
            return this.semuaData
                .map((s, index) => ({ s, index }))
                .filter(item => {
                    const filter = {
                        sudah_mengerjakan: s => !!s.pengumpulan_id,
                        belum_mengerjakan: s => !s.pengumpulan_id,
                        sudah_dinilai: s => s.status_filter === 'sudah_dinilai'
                    };

                    return filter[this.filterAktif]
                        ? filter[this.filterAktif](item.s)
                        : true;
                })
                .map(item => item.index);
        },

        get indeksHalaman() {
            const mulai = (this.currentPage - 1) * this.perPage;
            return this.indeksDataFilter.slice(mulai, mulai + this.perPage);
        },

        goToPage(page) {
            if (page >= 1 && page <= this.totalPages) {
                this.currentPage = page;
            }
        },

        pilihFilter(filter) {
            this.filterAktif = filter;
            this.currentPage = 1;
        },

        jumlahFilter(filter) {
            const hitung = {
                semua: s => true,
                sudah_mengerjakan: s => !!s.pengumpulan_id,
                belum_mengerjakan: s => !s.pengumpulan_id,
                sudah_dinilai: s => s.status_filter === 'sudah_dinilai'
            };

            return this.semuaData.filter(hitung[filter]).length;
        }
    }">

    {{-- HEADER DAN TOMBOL AKSI --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">

        {{-- KEMBALI --}}
        <a href="{{ route('guru.tugas') }}"
            class="inline-flex w-fit items-center gap-2 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
            <i class="fas fa-arrow-left"></i>
            Kembali
        </a>

        {{-- EXPORT --}}
        <div class="flex flex-wrap gap-2 sm:justify-end">

            <a href="{{ route('guru.tugas.export-csv', $tugas->id) }}"
                class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-emerald-700">
                <i class="fas fa-file-csv"></i>
                Export CSV
            </a>

            <a href="{{ route('guru.tugas.export-pdf', $tugas->id) }}"
                class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-blue-700">
                <i class="fas fa-file-pdf"></i>
                Export PDF
            </a>

        </div>
    </div>

    {{-- INFORMASI TUGAS --}}
    <div class="rounded-xl border border-slate-200 bg-white p-4">

        {{-- JUDUL DAN DESKRIPSI --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">

            <div class="min-w-0">
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <span class="rounded-md bg-blue-50 px-2 py-1 text-[10px] font-semibold text-blue-700">
                        Pilihan Ganda
                    </span>

                    <span class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-medium text-slate-600">
                        {{ $tugas->pengampuKelas?->kelas?->nama_kelas ?? '-' }}
                    </span>
                </div>

                <h1 class="text-lg font-bold leading-snug text-slate-900 sm:text-xl">
                    {{ $tugas->judul }}
                </h1>

                <p class="mt-1.5 text-xs leading-relaxed text-slate-500">
                    {{ $tugas->deskripsi ?: 'Tidak ada deskripsi tugas.' }}
                </p>
            </div>

            {{-- KUNCI JAWABAN --}}
            <a href="{{ route('guru.tugas.kunci-jawaban', $tugas->id) }}"
                class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 transition hover:bg-blue-100">
                <i class="fas fa-key"></i>
                Kunci Jawaban
            </a>

        </div>

        {{-- DETAIL TUGAS --}}
        <div class="mt-4 grid grid-cols-1 gap-3 border-t border-slate-100 pt-3 sm:grid-cols-3">

            <div>
                <p class="text-[11px] text-slate-400">Mata Pelajaran</p>
                <p class="mt-1 text-sm font-semibold text-slate-700">
                    {{ $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-[11px] text-slate-400">Kelas</p>
                <p class="mt-1 text-sm font-semibold text-slate-700">
                    {{ $tugas->pengampuKelas?->kelas?->nama_kelas ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-[11px] text-slate-400">Deadline</p>
                <p class="mt-1 text-sm font-semibold text-slate-700">
                    {{ $tugas->deadline
                        ? \Carbon\Carbon::parse($tugas->deadline)->locale('id')->translatedFormat('d F Y, H:i')
                        : '-' }}
                </p>
            </div>

        </div>

        {{-- INFO PILGAN --}}
        <div class="mt-3 flex items-center gap-2.5 rounded-lg bg-slate-50 px-3 py-2.5">

            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-600">
                <i class="fas fa-list-ol text-sm"></i>
            </div>

            <div>
                <p class="text-xs font-semibold text-slate-700">
                    Tugas Pilihan Ganda
                </p>
                <p class="text-[11px] text-slate-500">
                    {{ $tugas->soals->count() }} soal · Nilai maksimal 100
                </p>
            </div>

        </div>

    </div>

    {{-- RINGKASAN --}}
    @php
    $totalSiswa = $daftarSiswa->count();

    $totalMengerjakan = $daftarSiswa
        ->whereNotNull('pengumpulan_id')
        ->count();

    $totalBelum = $totalSiswa - $totalMengerjakan;

    $totalDinilai = $daftarSiswa
        ->where('status_filter', 'sudah_dinilai')
        ->count();
    @endphp

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">

        {{-- TOTAL SISWA --}}
        <button type="button"
            @click="pilihFilter('semua')"
            :class="filterAktif === 'semua'
                ? 'border-blue-400 bg-blue-50 ring-2 ring-blue-100'
                : 'border-slate-200 bg-white hover:border-blue-300 hover:bg-blue-50/50'"
            class="w-full rounded-xl border p-3 text-left shadow-sm transition focus:outline-none focus:ring-2 focus:ring-blue-300">

            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-medium text-slate-500">Total Siswa</p>
                    <p class="mt-1 text-xl font-bold text-slate-800">
                        {{ $totalSiswa }}
                    </p>
                </div>

                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                    <i class="fas fa-users text-sm"></i>
                </div>
            </div>

            <p class="mt-1 truncate text-[10px] text-slate-400">
                Seluruh siswa dalam kelas
            </p>
        </button>

        {{-- SUDAH MENGERJAKAN --}}
        <button type="button"
            @click="pilihFilter('sudah_mengerjakan')"
            :class="filterAktif === 'sudah_mengerjakan'
                ? 'border-emerald-400 bg-emerald-50 ring-2 ring-emerald-100'
                : 'border-slate-200 bg-white hover:border-emerald-300 hover:bg-emerald-50/50'"
            class="w-full rounded-xl border p-3 text-left shadow-sm transition focus:outline-none focus:ring-2 focus:ring-emerald-300">

            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-medium text-slate-500">Sudah Mengerjakan</p>
                    <p class="mt-1 text-xl font-bold text-blue-600">
                        {{ $totalMengerjakan }}
                    </p>
                </div>

                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                    <i class="fas fa-check-circle text-sm"></i>
                </div>
            </div>

            <p class="mt-1 truncate text-[10px] text-slate-400">
                Siswa yang telah mengerjakan
            </p>
        </button>

        {{-- BELUM MENGERJAKAN --}}
        <button type="button"
            @click="pilihFilter('belum_mengerjakan')"
            :class="filterAktif === 'belum_mengerjakan'
                ? 'border-amber-400 bg-amber-50 ring-2 ring-amber-100'
                : 'border-slate-200 bg-white hover:border-amber-300 hover:bg-amber-50/50'"
            class="w-full rounded-xl border p-3 text-left shadow-sm transition focus:outline-none focus:ring-2 focus:ring-amber-300">

            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-medium text-slate-500">Belum Mengerjakan</p>
                    <p class="mt-1 text-xl font-bold text-amber-600">
                        {{ $totalBelum }}
                    </p>
                </div>

                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-amber-50 text-amber-600">
                    <i class="fas fa-clock text-sm"></i>
                </div>
            </div>

            <p class="mt-1 truncate text-[10px] text-slate-400">
                Siswa belum mengerjakan
            </p>
        </button>

        {{-- SUDAH DINILAI --}}
        <button type="button"
            @click="pilihFilter('sudah_dinilai')"
            :class="filterAktif === 'sudah_dinilai'
                ? 'border-indigo-400 bg-indigo-50 ring-2 ring-indigo-100'
                : 'border-slate-200 bg-white hover:border-indigo-300 hover:bg-indigo-50/50'"
            class="w-full rounded-xl border p-3 text-left shadow-sm transition focus:outline-none focus:ring-2 focus:ring-indigo-300">

            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-medium text-slate-500">Sudah Dinilai</p>
                    <p class="mt-1 text-xl font-bold text-emerald-600">
                        {{ $totalDinilai }}
                    </p>
                </div>

                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                    <i class="fas fa-clipboard-check text-sm"></i>
                </div>
            </div>

            <p class="mt-1 truncate text-[10px] text-slate-400">
                Hasil penilaian selesai
            </p>
        </button>

    </div>

    {{-- DAFTAR SISWA --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">

        {{-- HEADER --}}
        <div class="flex flex-col justify-between gap-1.5 border-b border-slate-100 p-3 sm:flex-row sm:items-center">

            <div>
                <h2 class="text-sm font-bold text-slate-800">
                    Daftar Pengumpulan Siswa
                </h2>

                <p class="mt-0.5 text-xs text-slate-500">
                    Status pengerjaan dan hasil jawaban siswa.
                </p>
            </div>

            <span class="text-xs font-medium text-slate-400">
                <span x-text="totalRows"></span> siswa
            </span>

        </div>

        {{-- TABEL --}}
        <div class="overflow-x-auto">

            <table class="w-full min-w-[800px] text-left text-xs">

                <thead class="border-b border-slate-200 bg-slate-50 text-slate-500">

                    <tr>
                        <th class="px-3 py-3 font-semibold">No.</th>
                        <th class="px-3 py-3 font-semibold">Nama Siswa</th>
                        <th class="px-3 py-3 font-semibold">NIS</th>
                        <th class="px-3 py-3 font-semibold">Waktu Mengerjakan</th>
                        <th class="px-3 py-3 font-semibold">Nilai</th>
                        <th class="px-3 py-3 font-semibold">Status</th>
                        <th class="px-3 py-3 text-center font-semibold">Aksi</th>
                    </tr>

                </thead>

                <tbody class="divide-y divide-slate-100">

                    @forelse($daftarSiswa as $index => $siswa)

                    <tr
                        x-show="indeksHalaman.includes({{ $index }})"
                        class="transition hover:bg-slate-50">

                        {{-- NOMOR --}}
                        <td class="px-3 py-3 text-slate-400">
                            {{ $index + 1 }}
                        </td>

                        {{-- NAMA --}}
                        <td class="px-3 py-3 font-semibold text-slate-700">
                            {{ $siswa['nama'] }}
                        </td>

                        {{-- NIS --}}
                        <td class="px-3 py-3 text-slate-500">
                            {{ $siswa['nis'] }}
                        </td>

                        {{-- WAKTU --}}
                        <td class="px-3 py-3 text-slate-500">

                            @if($siswa['waktu'])
                            {{ $siswa['waktu'] }}

                            @if($siswa['terlambat'])
                            <span class="ml-1 text-[10px] font-medium text-rose-600">
                                Terlambat
                            </span>
                            @endif
                            @else
                            -
                            @endif

                        </td>

                        {{-- NILAI --}}
                        <td class="px-3 py-3 font-semibold text-slate-700">
                            {{ $siswa['nilai'] !== null ? $siswa['nilai'] : '-' }}
                        </td>

                        {{-- STATUS --}}
                        <td class="px-3 py-3">

                            @if($siswa['status_filter'] === 'sudah_dinilai')

                            <span class="inline-flex rounded-md bg-emerald-50 px-2 py-1 text-[10px] font-semibold text-emerald-700">
                                Sudah Dinilai
                            </span>

                            @elseif($siswa['status_filter'] === 'perlu_diperiksa')

                            <span class="inline-flex rounded-md bg-amber-50 px-2 py-1 text-[10px] font-semibold text-amber-700">
                                Perlu Diperiksa
                            </span>

                            @else

                            <span class="inline-flex rounded-md bg-slate-100 px-2 py-1 text-[10px] font-semibold text-slate-600">
                                Belum Mengerjakan
                            </span>

                            @endif

                        </td>

                        {{-- AKSI --}}
                        <td class="px-3 py-3 text-center">

                            @if($siswa['pengumpulan_id'])

                            <a href="{{ route('guru.tugas.detail-jawaban-siswa', [
                                        'id' => $tugas->id,
                                        'pengumpulanId' => $siswa['pengumpulan_id']
                                    ]) }}"
                                class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-[10px] font-semibold text-blue-600 transition hover:bg-blue-50">

                                <i class="fas fa-eye"></i>
                                Lihat Jawaban

                            </a>

                            @else

                            <span class="text-[10px] text-slate-400">
                                Belum tersedia
                            </span>

                            @endif

                        </td>

                    </tr>

                    @empty

                    <tr>
                        <td colspan="7" class="px-3 py-10 text-center text-slate-400">
                            Belum ada siswa di kelas ini.
                        </td>
                    </tr>

                    @endforelse

                    {{-- DATA FILTER KOSONG --}}
                    <tr x-show="totalRows === 0">
                        <td colspan="7" class="px-3 py-10 text-center text-slate-400">
                            <i class="fas fa-filter text-xl text-slate-300"></i>
                            <p class="mt-2 font-semibold">Tidak ada siswa pada filter ini.</p>
                        </td>
                    </tr>

                </tbody>

            </table>

        </div>

        {{-- PAGINATION --}}
        <div class="flex flex-col gap-3 border-t border-slate-100 p-3 sm:flex-row sm:items-center sm:justify-between">

            {{-- INFORMASI HALAMAN --}}
            <p class="text-xs text-slate-500">
                Menampilkan
                <span class="font-semibold text-slate-700"
                    x-text="totalRows === 0 ? 0 : ((currentPage - 1) * perPage) + 1"></span>
                –
                <span class="font-semibold text-slate-700"
                    x-text="Math.min(currentPage * perPage, totalRows)"></span>
                dari
                <span class="font-semibold text-slate-700" x-text="totalRows"></span>
                siswa
            </p>

            {{-- TOMBOL PAGINATION --}}
            <div class="flex items-center justify-center gap-1.5">

                {{-- SEBELUMNYA --}}
                <button type="button"
                    @click="goToPage(currentPage - 1)"
                    :disabled="currentPage === 1"
                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">

                    <i class="fas fa-chevron-left text-[10px]"></i>
                    Sebelumnya
                </button>

                {{-- NOMOR HALAMAN --}}
                <template x-for="page in totalPages" :key="page">

                    <button type="button"
                        @click="goToPage(page)"
                        :class="currentPage === page
                                ? 'border-blue-600 bg-blue-600 text-white'
                                : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
                        class="min-w-9 rounded-lg border px-3 py-2 text-xs font-semibold transition"
                        x-text="page">
                    </button>

                </template>

                {{-- SELANJUTNYA --}}
                <button type="button"
                    @click="goToPage(currentPage + 1)"
                    :disabled="currentPage === totalPages"
                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">

                    Selanjutnya
                    <i class="fas fa-chevron-right text-[10px]"></i>
                </button>

            </div>

        </div>

    </div>

</div>
@endsection