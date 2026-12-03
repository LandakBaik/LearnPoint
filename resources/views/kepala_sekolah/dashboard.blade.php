@extends('layouts.app')

@section('title', 'Dashboard Kepala Sekolah')

@section('content')
@php
$totalStatusNilai = $jumlahTuntas + $jumlahBelumTuntas + $jumlahBelumAdaNilai;

$persenTuntasChart = $totalStatusNilai > 0
? ($jumlahTuntas / $totalStatusNilai) * 100 : 0;

$persenBelumTuntasChart = $totalStatusNilai > 0
? ($jumlahBelumTuntas / $totalStatusNilai) * 100 : 0;

$persenBelumAdaChart = $totalStatusNilai > 0
? ($jumlahBelumAdaNilai / $totalStatusNilai) * 100 : 0;

$rekapPerTingkatan = $rekapPerTingkatan ?? collect();
@endphp

<div class="space-y-5">

    {{-- Welcome Banner --}}
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-blue-700 via-blue-600 to-indigo-700 p-6 text-white shadow-md sm:p-8">
        <div class="relative z-10">
            <span class="inline-flex rounded-full border border-white/20 bg-white/15 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-blue-50">
                Halaman Kepala Sekolah
            </span>

            <h2 class="mt-3 text-2xl font-extrabold sm:text-3xl">
                Selamat Datang, Bapak/Ibu {{ auth()->user()->name }}!
            </h2>

            <p class="mt-2 max-w-2xl text-sm text-blue-100 sm:text-base">
                Pantau perkembangan akademik dan aktivitas pembelajaran sekolah melalui LearnPoint.
            </p>
        </div>

        <div class="absolute -bottom-10 -right-10 h-48 w-48 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute -top-16 right-24 h-36 w-36 rounded-full bg-indigo-400/20 blur-2xl"></div>
    </div>


    {{-- STATISTIK SEKOLAH --}}
    <section>
        <div class="mb-3">
            <h3 class="text-lg font-bold text-gray-900">Statistik Sekolah</h3>
            <p class="mt-1 text-sm text-gray-500">Ringkasan data umum sekolah.</p>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">

            {{-- Total Siswa --}}
            <div class="relative overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="absolute left-0 top-0 h-1 w-full bg-blue-600"></div>

                <div class="flex items-center gap-3">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>

                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wide text-gray-400">Total Siswa</p>
                        <h3 class="mt-1 text-2xl font-extrabold text-gray-900">
                            {{ number_format($totalSiswa, 0, ',', '.') }}
                        </h3>
                        <p class="mt-1 text-xs text-gray-400">Siswa terdaftar</p>
                    </div>
                </div>
            </div>

            {{-- Total Guru --}}
            <div class="relative overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="absolute left-0 top-0 h-1 w-full bg-emerald-500"></div>

                <div class="flex items-center gap-3">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 14l9-5-9-5-9 5 9 5zm0 0v7m-7-10v5c3 3 11 3 14 0v-5" />
                        </svg>
                    </div>

                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wide text-gray-400">Total Guru</p>
                        <h3 class="mt-1 text-2xl font-extrabold text-gray-900">
                            {{ number_format($totalGuru, 0, ',', '.') }}
                        </h3>
                        <p class="mt-1 text-xs text-gray-400">Tenaga pengajar</p>
                    </div>
                </div>
            </div>

            {{-- Total Kelas --}}
            <div class="relative overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="absolute left-0 top-0 h-1 w-full bg-amber-500"></div>

                <div class="flex items-center gap-3">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M4 21V5a2 2 0 012-2h12a2 2 0 012 2v16M4 21h16M9 7h2m-2 4h2m-2 4h2m4-8h1m-1 4h1m-1 4h1" />
                        </svg>
                    </div>

                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wide text-gray-400">Jumlah Kelas</p>
                        <h3 class="mt-1 text-2xl font-extrabold text-gray-900">
                            {{ number_format($totalKelas, 0, ',', '.') }}
                        </h3>
                        <p class="mt-1 text-xs text-gray-400">Kelas tersedia</p>
                    </div>
                </div>
            </div>

            {{-- Total Mapel --}}
            <div class="relative overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="absolute left-0 top-0 h-1 w-full bg-indigo-500"></div>

                <div class="flex items-center gap-3">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18s-3.332.477-4.5 1.253" />
                        </svg>
                    </div>

                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wide text-gray-400">Mata Pelajaran</p>
                        <h3 class="mt-1 text-2xl font-extrabold text-gray-900">
                            {{ number_format($totalMapel, 0, ',', '.') }}
                        </h3>
                        <p class="mt-1 text-xs text-gray-400">Mapel tersedia</p>
                    </div>
                </div>
            </div>

        </div>
    </section>


    {{-- DIAGRAM AKADEMIK --}}
    <section>
        <div class="mb-3">
            <h3 class="text-lg font-bold text-gray-900">Gambaran Akademik</h3>
            <p class="mt-1 text-sm text-gray-500">
                Ringkasan pencapaian hasil belajar siswa.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-5">

            {{-- DONUT CHART --}}
            <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5 xl:col-span-2">

                <div class="flex items-center gap-3 border-b border-gray-100 pb-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                        <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M12 2a10 10 0 1010 10H12V2z" />
                            <path d="M14 2.2V10h7.8A10 10 0 0014 2.2z" />
                        </svg>
                    </div>

                    <div>
                        <h4 class="text-sm font-bold text-gray-900">Ketuntasan Hasil Belajar</h4>
                        <p class="text-xs text-gray-400">Distribusi status nilai siswa</p>
                    </div>
                </div>

                <div class="flex flex-col items-center gap-5 py-5 sm:flex-row sm:justify-center">

                    <div class="relative flex h-36 w-36 shrink-0 items-center justify-center rounded-full"
                        style="background: conic-gradient(
                            #10b981 0% {{ $persenTuntasChart }}%,
                            #f59e0b {{ $persenTuntasChart }}% {{ $persenTuntasChart + $persenBelumTuntasChart }}%,
                            #d1d5db {{ $persenTuntasChart + $persenBelumTuntasChart }}% 100%
                        );">

                        <div class="flex h-24 w-24 flex-col items-center justify-center rounded-full bg-white">
                            <span class="text-2xl font-extrabold text-gray-900">
                                {{ number_format($persenTuntasChart, 1, ',', '.') }}%
                            </span>
                            <span class="text-xs text-gray-400">Tuntas</span>
                        </div>
                    </div>

                    <div class="w-full space-y-3">

                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="h-3 w-3 shrink-0 rounded-full bg-emerald-500"></span>
                                <span class="text-xs text-gray-600">Tuntas</span>
                            </div>
                            <span class="text-sm font-bold text-gray-900">
                                {{ number_format($jumlahTuntas, 0, ',', '.') }}
                            </span>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="h-3 w-3 shrink-0 rounded-full bg-amber-500"></span>
                                <span class="text-xs text-gray-600">Belum Tuntas</span>
                            </div>
                            <span class="text-sm font-bold text-gray-900">
                                {{ number_format($jumlahBelumTuntas, 0, ',', '.') }}
                            </span>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="h-3 w-3 shrink-0 rounded-full bg-gray-300"></span>
                                <span class="text-xs text-gray-600">Belum Ada Nilai</span>
                            </div>
                            <span class="text-sm font-bold text-gray-900">
                                {{ number_format($jumlahBelumAdaNilai, 0, ',', '.') }}
                            </span>
                        </div>

                        <div class="border-t border-gray-100 pt-3">
                            <p class="text-xs text-gray-400">Total siswa</p>
                            <p class="text-lg font-extrabold text-gray-900">
                                {{ number_format($totalStatusNilai, 0, ',', '.') }}
                            </p>
                        </div>

                    </div>
                </div>
            </div>


            {{-- BAR CHART --}}
            <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5 xl:col-span-3">

                <div class="flex items-center justify-between gap-2 border-b border-gray-100 pb-3">
                    <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 19V9a2 2 0 012-2h2a2 2 0 012 2v10m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14m0 0v-7a2 2 0 012-2h2a2 2 0 012 2v7M3 19h18" />
                            </svg>
                        </div>

                        <div>
                            <h4 class="text-sm font-bold text-gray-900">
                                Rata-rata Nilai per Tingkatan
                            </h4>
                            <p class="text-xs text-gray-400">
                                Perbandingan hasil belajar siswa
                            </p>
                        </div>
                    </div>

                    <div class="hidden items-center gap-2 text-xs text-gray-500 sm:flex">
                        <span class="h-3 w-3 rounded-sm bg-blue-600"></span>
                        Rata-rata Nilai
                    </div>
                </div>

                @if($rekapPerTingkatan->isNotEmpty())

                <div class="mt-4 flex h-48">

                    <div class="flex w-8 shrink-0 flex-col justify-between pb-6 pr-2 text-right text-xs text-gray-400">
                        <span>100</span>
                        <span>75</span>
                        <span>50</span>
                        <span>25</span>
                        <span>0</span>
                    </div>

                    <div class="relative flex-1 border-b border-l border-gray-200">

                        <div class="absolute inset-0 flex flex-col justify-between">
                            @foreach([100, 75, 50, 25, 0] as $garis)
                            <div class="border-t border-dashed border-gray-100"></div>
                            @endforeach
                        </div>

                        <div class="absolute inset-0 flex items-end justify-around px-2 sm:px-6">

                            @foreach($rekapPerTingkatan as $tingkat)
                            @php
                            $nilai = $tingkat['rata_nilai'];
                            $tinggiBatang = $nilai !== null
                            ? max(0, min(100, (float) $nilai))
                            : 0;
                            @endphp

                            <div class="relative z-10 flex h-full w-16 flex-col items-center justify-end">

                                @if($nilai !== null)
                                <span class="mb-1 text-xs font-bold text-blue-700">
                                    {{ number_format($nilai, 1, ',', '.') }}
                                </span>

                                <div class="w-8 rounded-t-md bg-blue-600 transition-all duration-300 hover:bg-blue-700 sm:w-10"
                                    style="height: {{ $tinggiBatang }}%;">
                                </div>
                                @else
                                <span class="mb-2 text-center text-xs text-gray-400">-</span>
                                <div class="w-8 sm:w-10"></div>
                                @endif

                            </div>
                            @endforeach

                        </div>
                    </div>
                </div>

                <div class="ml-8 flex justify-around px-2 pt-2 sm:px-6">
                    @foreach($rekapPerTingkatan as $tingkat)
                    <div class="w-16 text-center">
                        <p class="text-xs font-semibold text-gray-700">
                            Tingkat {{ $tingkat['label'] }}
                        </p>
                        <p class="mt-1 text-[10px] text-gray-400">
                            {{ number_format($tingkat['siswa_dinilai'], 0, ',', '.') }} siswa
                        </p>
                    </div>
                    @endforeach
                </div>

                @else
                <div class="flex h-48 flex-col items-center justify-center text-center">
                    <p class="text-sm font-semibold text-gray-700">
                        Belum ada data akademik
                    </p>
                    <p class="mt-1 text-xs text-gray-400">
                        Diagram akan ditampilkan setelah tersedia data nilai siswa.
                    </p>
                </div>
                @endif

            </div>
        </div>
    </section>


    {{-- MENU MONITORING GURU DAN REKAP NILAI --}}
    <section>
        <div class="mb-3">
            <h3 class="text-lg font-bold text-gray-900">Menu Pengelolaan</h3>
            <p class="mt-1 text-sm text-gray-500">
                Akses informasi aktivitas guru dan laporan hasil belajar siswa.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

            {{-- CARD MONITORING GURU --}}
            <a href="{{ route('kepala_sekolah.monitoring-guru.index') }}"
                class="group relative flex min-h-[170px] flex-col justify-between overflow-hidden rounded-2xl border border-blue-100 bg-gradient-to-br from-white via-white to-blue-50 p-5 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-blue-300 hover:shadow-lg">

                <div class="absolute -right-8 -top-8 h-32 w-32 rounded-full bg-blue-100/60 transition duration-300 group-hover:scale-125"></div>

                <div class="relative z-10 flex items-start justify-between gap-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-100 text-blue-600 transition duration-300 group-hover:bg-blue-600 group-hover:text-white">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>

                    <span class="rounded-lg bg-blue-100 px-3 py-1 text-xs font-semibold text-blue-700">
                        {{ number_format($totalGuru, 0, ',', '.') }} Guru
                    </span>
                </div>

                <div class="relative z-10 mt-5 flex items-end justify-between gap-3">
                    <div>
                        <h4 class="text-base font-bold text-gray-900 transition group-hover:text-blue-700">
                            Monitoring Aktivitas Guru
                        </h4>
                        <p class="mt-1 max-w-sm text-sm leading-relaxed text-gray-500">
                            Pantau aktivitas materi, tugas, kuis, dan ujian yang dikelola guru.
                        </p>
                    </div>

                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white text-blue-600 shadow-sm transition duration-300 group-hover:translate-x-1 group-hover:bg-blue-600 group-hover:text-white">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M5 12h14m-7-7l7 7-7 7" />
                        </svg>
                    </div>
                </div>
            </a>


            {{-- CARD REKAP NILAI --}}
            <a href="{{ route('kepala_sekolah.rekap-nilai.index') }}"
                class="group relative flex min-h-[170px] flex-col justify-between overflow-hidden rounded-2xl border border-indigo-100 bg-gradient-to-br from-white via-white to-indigo-50 p-5 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-indigo-300 hover:shadow-lg">

                <div class="absolute -right-8 -top-8 h-32 w-32 rounded-full bg-indigo-100/60 transition duration-300 group-hover:scale-125"></div>

                <div class="relative z-10 flex items-start justify-between gap-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-indigo-100 text-indigo-600 transition duration-300 group-hover:bg-indigo-600 group-hover:text-white">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a2 2 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </div>

                    <span class="rounded-lg bg-indigo-100 px-3 py-1 text-xs font-semibold text-indigo-700">
                        Laporan Akademik
                    </span>
                </div>

                <div class="relative z-10 mt-5 flex items-end justify-between gap-3">
                    <div>
                        <h4 class="text-base font-bold text-gray-900 transition group-hover:text-indigo-700">
                            Rekap Nilai Siswa
                        </h4>
                        <p class="mt-1 max-w-sm text-sm leading-relaxed text-gray-500">
                            Lihat detail nilai, rata-rata kelas, ketuntasan KKM, dan hasil belajar siswa.
                        </p>
                    </div>

                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white text-indigo-600 shadow-sm transition duration-300 group-hover:translate-x-1 group-hover:bg-indigo-600 group-hover:text-white">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M5 12h14m-7-7l7 7-7 7" />
                        </svg>
                    </div>
                </div>
            </a>

        </div>
    </section>

</div>
@endsection