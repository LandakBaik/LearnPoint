@extends('layouts.siswa')

@section('title', 'Materi Pelajaran - LearnPoint')

@section('content')
<div class="min-h-screen space-y-4">

    {{-- Breadcrumb --}}
    <nav class="flex items-center gap-2 text-xs font-semibold text-slate-400">
        <a href="{{ route('siswa.dashboard') }}" class="flex items-center gap-1.5 transition hover:text-blue-600">
            <i class="fa-solid fa-house text-[10px]"></i>
            Beranda
        </a>
        <i class="fa-solid fa-chevron-right text-[9px]"></i>
        <span class="text-blue-600">Materi Pelajaran</span>
    </nav>

    @include('siswa.partials.unassigned-kelas-banner', ['kelas' => $kelas])

    {{-- Header --}}
    <section class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-blue-50 via-indigo-50 to-blue-100/70 px-5 py-6 sm:px-7 sm:py-7">

        <div class="relative z-10 max-w-2xl">

            <div class="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-100 text-blue-600 shadow-sm sm:h-16 sm:w-16">
                <i class="fa-solid fa-book-open text-2xl sm:text-3xl"></i>
            </div>

            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
                Timeline Materi
            </h1>

            <p class="mt-1.5 text-sm text-slate-500 sm:text-base">
                Akses materi, modul pembelajaran, dan rangkuman setiap mata pelajaran.
            </p>
        </div>

        {{-- Dekorasi --}}
        <div class="pointer-events-none absolute -right-8 -top-14 hidden h-64 w-64 rounded-full bg-blue-200/30 blur-3xl sm:block"></div>

        <i class="fa-solid fa-book-open pointer-events-none absolute right-12 top-1/2 hidden -translate-y-1/2 rotate-6 text-[120px] text-blue-200/50 sm:block"></i>

    </section>

    {{-- Jumlah Materi --}}
    <div class="flex items-center gap-2 text-xs font-semibold text-slate-600 sm:text-sm">
        <i class="fa-solid fa-book-open text-blue-600"></i>
        <span>Daftar Materi</span>

        <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-600">
            {{ $daftarMapel->count() }}
        </span>
    </div>

    {{-- Daftar Materi --}}
    <div class="space-y-3">

        @forelse ($daftarMapel as $mapel)

        @php
        $pengampuKelas = $mapel->pengampuKelases->first();
        $guruModel = $pengampuKelas?->guruMapel?->guru ?? $mapel->guruMapels?->first()?->guru;
        $namaGuru = $guruModel->nama ?? $guruModel->name ?? 'Guru Pengampu';

        // Ambil daftar materi unik untuk mata pelajaran ini pada kelas siswa
        $materiList = $mapel->pengampuKelases->flatMap->materis->unique('id');
        $jumlahMateri = $materiList->count();
        $jumlahBab = $jumlahMateri > 0 ? $jumlahMateri : 0;
        $latestMateri = $materiList->sortByDesc('created_at')->first();
        @endphp

        {{-- Materi Card --}}
        <article class="group rounded-2xl border border-slate-200/80 bg-white p-3 shadow-[0_2px_10px_rgba(30,64,175,0.035)] transition duration-200 hover:border-blue-200 hover:shadow-[0_5px_16px_rgba(30,64,175,0.08)] sm:p-4">

            <div class="flex items-center gap-3 sm:gap-4">

                {{-- Icon Materi --}}
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600 sm:h-14 sm:w-14">
                    <i class="fa-solid fa-book-open text-xl sm:text-2xl"></i>
                </div>

                {{-- Informasi Materi --}}
                <div class="min-w-0 flex-1">

                    {{-- Nama Guru --}}
                    <div class="mb-1 flex items-center gap-1.5 text-[10px] font-medium text-blue-600 sm:text-xs">
                        <i class="fa-solid fa-user-tie text-blue-500"></i>

                        <span class="truncate">
                            {{ $namaGuru }}
                        </span>
                    </div>

                    {{-- Nama Mata Pelajaran --}}
                    <div class="mb-0.5 flex items-center gap-1 text-[9px] font-semibold text-slate-400 sm:text-[10px]">
                        <i class="fa-solid fa-book-open text-blue-400"></i>
                        <span class="truncate">
                            {{ $mapel->nama_mapel }}
                        </span>
                    </div>

                    {{-- Judul Materi Terbaru --}}
                    <h2 class="text-sm font-semibold leading-snug text-slate-800 transition group-hover:text-blue-700 sm:text-base">
                        {{ $latestMateri?->judul ?? 'Belum Ada Materi' }}
                    </h2>

                    {{-- Jumlah Modul dan Bab --}}
                    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[10px] font-medium text-slate-400 sm:text-xs">

                        <span class="inline-flex items-center gap-1">
                            <i class="fa-regular fa-file-lines text-blue-500"></i>
                            {{ $jumlahBab }} Bab • {{ $jumlahMateri }} Modul
                        </span>

                        <span class="inline-flex items-center gap-1">
                            <i class="fa-regular fa-clock"></i>
                            {{ $latestMateri?->created_at ? 'Diperbarui ' . $latestMateri->created_at->diffForHumans() : 'Belum ada modul' }}
                        </span>

                    </div>

                </div>

                {{-- Tombol Buka Materi --}}
                <div class="flex shrink-0 items-center">

                    <a href="{{ route('siswa.mapel.show', $mapel->id) }}"
                        class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-blue-600 px-3 py-2 text-[10px] font-semibold text-white shadow-sm transition hover:bg-blue-700 active:scale-95 sm:min-w-[105px] sm:px-4 sm:text-xs">

                        Buka
                        <i class="fa-solid fa-arrow-right text-[9px]"></i>

                    </a>

                </div>

            </div>

        </article>

        @empty

        {{-- Empty State --}}
        <div class="rounded-2xl border border-dashed border-slate-200 bg-white px-4 py-10 text-center shadow-sm">

            <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-50 text-blue-500">
                <i class="fa-solid fa-book-open text-2xl"></i>
            </div>

            <h3 class="text-base font-bold text-slate-800">
                Belum Ada Materi
            </h3>

            <p class="mx-auto mt-1 max-w-sm text-xs leading-relaxed text-slate-500">
                Belum ada data mata pelajaran atau materi pembelajaran yang tersedia untuk kelas kamu saat ini.
            </p>

            <a href="{{ route('siswa.beranda') }}"
                class="mt-4 inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-blue-700">

                <i class="fa-solid fa-house text-[10px]"></i>
                Kembali ke Beranda

            </a>

        </div>

        @endforelse

    </div>

</div>
@endsection