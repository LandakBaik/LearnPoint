@extends('layouts.app')

@section('title', 'Kunci Jawaban')

@section('content')
@php
    $daftarPilihan = ['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D', 'e' => 'E'];
    $totalSoal = $soals->count();
@endphp

<div class="space-y-6 max-w-7xl mx-auto text-slate-900">

    <!-- Top Action Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <a href="{{ route('guru.tugas.show', $tugas->id) }}"
           class="h-10 inline-flex w-fit items-center gap-2 px-4 rounded-xl border border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-sm transition-all">
            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
            <span>Kembali ke Daftar Pengumpulan</span>
        </a>

        <a href="{{ route('guru.tugas.edit', $tugas->id) }}"
           class="h-10 inline-flex w-fit items-center justify-center gap-2 px-4 rounded-xl border border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-sm transition-all">
            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
            </svg>
            <span>Edit Soal &amp; Kunci</span>
        </a>
    </div>

    <!-- Header Info Card -->
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 sm:p-6 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-start sm:items-center gap-3.5 min-w-0">
                <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0 shadow-xs">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 border border-blue-100 text-[10px] font-bold">
                            Pilihan Ganda
                        </span>
                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[10px] font-semibold">
                            {{ $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran' }}
                        </span>
                        <span class="px-2 py-0.5 rounded-md bg-indigo-50/70 text-indigo-700 border border-indigo-100 text-[10px] font-bold">
                            {{ $tugas->pengampuKelas?->kelas?->nama_kelas ?? 'Kelas' }}
                        </span>
                    </div>
                    <h1 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight mt-1">
                        Kunci Jawaban &mdash; {{ $tugas->judul }}
                    </h1>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Total {{ $totalSoal }} butir soal &bull; Nilai maksimal 100 poin
                    </p>
                </div>
            </div>

            <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-emerald-50 border border-emerald-200/70 text-emerald-700 text-xs font-bold shrink-0 w-fit">
                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                <span>{{ $totalSoal }} Soal Tersedia</span>
            </div>
        </div>
    </section>

    <!-- Daftar Soal & Kunci -->
    <section class="space-y-4">
        @forelse ($soals as $index => $soal)
            @php
                $pilihan = $soal->pilihan ?? [];
                $pilihan = is_string($pilihan) ? (json_decode($pilihan, true) ?? []) : $pilihan;

                $kunci = $soal->kunci_jawaban ?? '';
                $kunci = is_array($kunci) ? ($kunci['jawaban'] ?? $kunci[0] ?? '') : $kunci;
                $kunci = strtolower(trim((string) $kunci));
                $kunciValid = in_array($kunci, ['a', 'b', 'c', 'd', 'e'], true);
            @endphp

            <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm space-y-4">
                <!-- Header Soal -->
                <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-white text-xs font-bold">
                            Soal {{ $index + 1 }}
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold">
                            Bobot {{ number_format((float) ($soal->bobot ?? 0), 2, ',', '.') }} poin
                        </span>
                    </div>

                    @if ($kunciValid)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200/70 px-2.5 py-1 text-[11px] font-bold text-emerald-700">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            Kunci: {{ strtoupper($kunci) }}
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 border border-amber-200/70 px-2.5 py-1 text-[11px] font-bold text-amber-700">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                            Kunci Belum Diatur
                        </span>
                    @endif
                </div>

                <!-- Pertanyaan -->
                <p class="whitespace-pre-line text-sm font-semibold text-slate-900 leading-relaxed">
                    {{ $soal->pertanyaan }}
                </p>

                <!-- Gambar Soal -->
                @if ($soal->gambar)
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-3 w-fit">
                        <img src="{{ \Illuminate\Support\Facades\Storage::url($soal->gambar) }}"
                             alt="Gambar soal {{ $index + 1 }}"
                             class="max-h-72 max-w-full rounded-lg object-contain"
                             loading="lazy">
                    </div>
                @endif

                <!-- Daftar Pilihan -->
                <div class="space-y-2">
                    @foreach ($daftarPilihan as $key => $label)
                        @php
                            $teksPilihan = $pilihan[$key] ?? null;
                            $isCorrect = $kunci === $key;
                        @endphp

                        @if ($teksPilihan !== null && trim((string) $teksPilihan) !== '')
                            <div class="flex items-start gap-3 rounded-xl border px-3.5 py-2.5 transition-colors {{ $isCorrect ? 'border-emerald-300 bg-emerald-50/70' : 'border-slate-200/80 bg-white' }}">
                                <span class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-extrabold shrink-0 {{ $isCorrect ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $label }}
                                </span>

                                <p class="flex-1 text-sm leading-relaxed pt-0.5 {{ $isCorrect ? 'font-semibold text-emerald-900' : 'text-slate-700' }}">
                                    {{ $teksPilihan }}
                                </p>

                                @if ($isCorrect)
                                    <span class="shrink-0 mt-0.5 px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-bold">
                                        Kunci Jawaban
                                    </span>
                                @endif
                            </div>
                        @endif
                    @endforeach

                    @if (!$kunciValid)
                        <div class="flex items-center gap-2 rounded-xl bg-amber-50/70 border border-amber-200/70 px-3.5 py-2 text-xs font-medium text-amber-800">
                            <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                            </svg>
                            <span>Kunci jawaban belum tersedia atau formatnya belum sesuai.</span>
                        </div>
                    @endif
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
                <div class="py-10 px-4 text-center bg-slate-50/60 rounded-xl border border-dashed border-slate-200">
                    <p class="text-sm font-bold text-slate-800">Belum Ada Soal</p>
                    <p class="mt-1 text-xs text-slate-500">Belum ada soal pilihan ganda yang ditambahkan pada tugas ini.</p>
                </div>
            </div>
        @endforelse
    </section>

    <!-- Bottom Back Button -->
    <div class="flex justify-end">
        <a href="{{ route('guru.tugas.show', $tugas->id) }}"
           class="h-10 inline-flex items-center gap-2 px-4 rounded-xl border border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-sm transition-all">
            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
            <span>Kembali ke Daftar Pengumpulan</span>
        </a>
    </div>

</div>
@endsection
