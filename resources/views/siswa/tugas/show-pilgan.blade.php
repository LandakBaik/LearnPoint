@extends('layouts.siswa')

@section('title', 'Detail Tugas - ' . $tugas->judul)

@section('content')
<div class="space-y-2">

    <nav class="flex items-center gap-2 text-xs font-semibold text-slate-400">
        <a href="{{ route('siswa.dashboard') }}" class="flex items-center gap-1.5 transition hover:text-blue-600">
            <i class="fa-solid fa-house text-[11px]"></i>
            <span>Beranda</span>
        </a>
        <span class="font-bold text-blue-600">›</span>
        <a href="{{ route('siswa.tugas') }}" class="font-bold text-blue-600">Tugas</a>
    </nav>

    <div class="mx-auto w-full max-w-3xl space-y-2 px-3 sm:px-0">

        {{-- INFORMASI TUGAS --}}
        <section class="space-y-2 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm sm:p-4">

            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-sky-100 bg-sky-50 px-2.5 py-1 text-[11px] font-semibold text-sky-700">
                    <i class="fa-regular fa-calendar"></i>
                    {{ $tugas->deadline
                        ? \Carbon\Carbon::parse($tugas->deadline)->translatedFormat('d M Y, H:i')
                        : 'Tidak ditentukan' }}
                </span>

                <span class="inline-flex items-center gap-1.5 rounded-full border border-blue-100 bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700">
                    <i class="fa-solid fa-list-check"></i>
                    Pilihan Ganda
                </span>
            </div>

            <h1 class="text-xl font-extrabold leading-snug tracking-tight text-slate-900 sm:text-2xl">
                {{ $tugas->judul }}
            </h1>

            <div class="flex items-center gap-2.5">
                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-50 text-blue-600">
                    <i class="fa-solid fa-user-tie text-xs"></i>
                </div>
                <div class="min-w-0">
                    <p class="text-[10px] font-medium text-slate-400">Guru Pengampu</p>
                    <p class="truncate text-sm font-bold text-slate-700">
                        {{ $tugas->pengampuKelas?->guruMapel?->guru?->nama ?? 'Nama guru belum tersedia' }}
                    </p>
                </div>
            </div>

            <div class="border-t border-slate-100 pt-2">
                <h2 class="mb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                    Deskripsi Tugas
                </h2>
                <p class="whitespace-pre-line text-sm leading-relaxed text-slate-600">
                    {{ $tugas->deskripsi ?? 'Tidak ada deskripsi tugas.' }}
                </p>
            </div>

            @if($tugas->file_lampiran)
            <div class="border-t border-slate-100 pt-2">
                <h2 class="mb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                    Berkas Lampiran
                </h2>

                <div class="flex flex-col justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2.5 sm:flex-row sm:items-center">
                    <div class="flex min-w-0 items-center gap-2">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-rose-100 text-rose-600">
                            <i class="fa-regular fa-file-pdf"></i>
                        </div>
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-slate-800">Lampiran Tugas</p>
                            <p class="truncate text-[11px] text-slate-500">
                                {{ basename($tugas->file_lampiran) }}
                            </p>
                        </div>
                    </div>

                    <a href="{{ route('file.tugas', ['tugas' => $tugas->id, 'download' => 1]) }}"
                        class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100">
                        <i class="fa-solid fa-download"></i>
                        Unduh Berkas
                    </a>
                </div>
            </div>
            @endif
        </section>

        {{-- INFORMASI NILAI --}}
        @if($pengumpulan)
        <section class="space-y-2 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm sm:p-4">
            <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                <div class="flex items-center gap-2">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Tugas Selesai Dikerjakan</h2>
                        <p class="mt-0.5 text-[11px] text-slate-500">Jawaban berhasil dikumpulkan dan dinilai otomatis.</p>
                    </div>
                </div>

                <div class="rounded-xl border border-blue-100 bg-blue-50 px-3 py-1.5 text-center">
                    <p class="text-[11px] font-semibold text-blue-600">Nilai Akhir</p>
                    <p class="text-2xl font-extrabold text-blue-700">
                        {{ number_format($pengumpulan->nilai, 2) }}
                        <span class="text-xs font-semibold text-blue-400">/ 100</span>
                    </p>
                </div>
            </div>

            <div class="flex items-start gap-2 rounded-lg border border-emerald-100 bg-emerald-50 p-2.5 text-[11px] leading-relaxed text-emerald-800">
                <i class="fa-solid fa-lock mt-0.5 text-emerald-600"></i>
                <p>Jawaban tugas sudah dikunci. Kamu tidak dapat mengubah atau mengerjakan ulang tugas ini setelah dikumpulkan.</p>
            </div>
        </section>
        @endif

        {{-- DAFTAR SOAL --}}
        <section class="space-y-2">

            <div class="flex flex-col justify-between gap-1.5 sm:flex-row sm:items-center">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Soal Pilihan Ganda</h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        {{ $soals->count() }} soal tersedia. Setiap halaman menampilkan maksimal 10 soal.
                    </p>
                </div>

                @if(!$pengumpulan)
                <span class="inline-flex w-fit items-center gap-1.5 rounded-full border border-sky-100 bg-sky-50 px-3 py-1 text-[11px] font-semibold text-sky-700">
                    <i class="fa-solid fa-pen-to-square"></i>
                    Belum Dikerjakan
                </span>
                @else
                <span class="inline-flex w-fit items-center gap-1.5 rounded-full border border-emerald-100 bg-emerald-50 px-3 py-1 text-[11px] font-semibold text-emerald-700">
                    <i class="fa-solid fa-check-circle"></i>
                    Sudah Dikumpulkan
                </span>
                @endif
            </div>

            @if($soals->isEmpty())
            <div class="rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-sm">
                <div class="mx-auto mb-2 flex h-10 w-10 items-center justify-center rounded-xl bg-slate-100 text-slate-400">
                    <i class="fa-solid fa-file-circle-question text-xl"></i>
                </div>
                <p class="text-sm font-semibold text-slate-700">Belum ada soal tersedia</p>
                <p class="mt-1 text-xs text-slate-400">Guru belum menambahkan soal untuk tugas ini.</p>
            </div>
            @else

            <form action="{{ route('siswa.tugas.kumpulkan', $tugas->id) }}"
                method="POST"
                id="formTugas"
                class="space-y-2">

                @csrf

                @foreach($soals as $index => $soal)
                @php
                $tipeSoal = $soal->tipe_soal ?? 'single_choice';

                $pilihan = $soal->pilihan ?? [];

                if (is_string($pilihan)) {
                $pilihan = json_decode($pilihan, true) ?? [];
                }

                $jawabanTerpilih = $jawabanSiswa->get($soal->id)?->jawaban_dipilih;
                $jawabanTersimpan = $jawabanTerpilih;

                if (in_array($tipeSoal, ['multiple_choice', 'matching'], true)) {
                if (is_string($jawabanTerpilih)) {
                $jawabanTersimpan = json_decode($jawabanTerpilih, true) ?? [];
                } else {
                $jawabanTersimpan = [];
                }
                }

                $jawabanLama = old('jawaban.' . $soal->id);

                if ($jawabanLama !== null) {
                $jawabanTersimpan = $jawabanLama;
                }

                $daftarPertanyaan = $pilihan['pertanyaan'] ?? [];
                $daftarJawaban = $pilihan['jawaban'] ?? [];

                $labelPilihan = function ($item) {
                if (is_array($item)) {
                return $item['teks']
                ?? $item['text']
                ?? $item['label']
                ?? $item['isi']
                ?? $item['jawaban']
                ?? $item['pertanyaan']
                ?? '';
                }

                return $item;
                };
                @endphp

                {{-- SATU KARTU SOAL --}}
                <div
                    data-question-card
                    data-question-index="{{ $index }}"
                    class="flex flex-col gap-0 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm transition sm:p-4">

                    {{-- HEADER NOMOR SOAL --}}
                    <div class="mb-1 flex items-center justify-between gap-2">
                        <span class="inline-flex items-center rounded-lg bg-sky-50 px-2.5 py-1 text-xs font-bold text-sky-700">
                            Soal {{ $index + 1 }}
                        </span>
                        <span data-question-status class="text-[10px] font-semibold text-slate-400">
                            Belum dijawab
                        </span>
                    </div>

                    {{-- JENIS SOAL --}}
                    <div class="-mb-1 flex flex-wrap items-center gap-2">
                        @if($tipeSoal === 'single_choice')
                        <span class="rounded-md bg-blue-50 px-2.5 py-1 text-[10px] font-bold text-blue-700">
                            <i class="fa-regular fa-circle-dot mr-1"></i> Pilihan Ganda
                        </span>
                        <span class="text-[11px] text-slate-400">Pilih satu jawaban yang paling tepat.</span>

                        @elseif($tipeSoal === 'multiple_choice')
                        <span class="rounded-md bg-blue-50 px-2.5 py-1 text-[10px] font-bold text-blue-700">
                            <i class="fa-solid fa-list-check mr-1"></i> Pilihan Ganda Kompleks
                        </span>
                        <span class="text-[11px] text-slate-400">Pilih semua jawaban yang benar.</span>

                        @elseif($tipeSoal === 'matching')
                        <span class="rounded-md bg-blue-50 px-2.5 py-1 text-[10px] font-bold text-blue-700">
                            <i class="fa-solid fa-arrows-left-right mr-1"></i> Menjodohkan
                        </span>
                        <span class="text-[11px] text-slate-400">Pasangkan pertanyaan dengan jawaban yang sesuai.</span>
                        @endif
                    </div>

                    {{-- TEKS PERTANYAAN --}}
                    <div class="-mt-1.5 whitespace-pre-line text-sm font-semibold leading-snug text-slate-800">
                        {{ trim($soal->pertanyaan) }}
                    </div>

                    @if($soal->gambar)
                    <div class="mt-2 rounded-xl border border-slate-200 bg-slate-50 p-2.5">
                        <p class="mb-1.5 text-[11px] font-semibold text-slate-500">Gambar Soal</p>
                        <img
                            src="{{ \Illuminate\Support\Facades\Storage::url($soal->gambar) }}"
                            alt="Gambar soal {{ $index + 1 }}"
                            class="block max-h-80 max-w-full rounded-lg object-contain"
                            loading="lazy">
                    </div>
                    @endif

                    {{-- PILIHAN GANDA --}}
                    @if($tipeSoal === 'single_choice')
                    <div class="mt-2 space-y-1.5">
                        @foreach(['a', 'b', 'c', 'd', 'e'] as $huruf)
                        @if(isset($pilihan[$huruf]) && $pilihan[$huruf] !== null && $pilihan[$huruf] !== '')
                        @php
                        $isChecked = strtolower((string) $jawabanTersimpan) === $huruf;
                        @endphp

                        <label
                            data-choice-card
                            class="group flex cursor-pointer items-center gap-2.5 rounded-xl border p-2.5 transition
                                {{ $isChecked ? 'border-blue-300 bg-blue-50 ring-1 ring-blue-100' : 'border-slate-200 bg-white hover:border-blue-200 hover:bg-slate-50' }}
                                {{ $pengumpulan ? 'cursor-not-allowed' : '' }}">

                            <input
                                type="radio"
                                name="jawaban[{{ $soal->id }}]"
                                value="{{ $huruf }}"
                                data-choice-input
                                class="h-4 w-4 shrink-0 accent-blue-600"
                                {{ $isChecked ? 'checked' : '' }}
                                {{ $pengumpulan ? 'disabled' : '' }}
                                {{ !$pengumpulan ? 'required' : '' }}>

                            <span
                                data-choice-letter
                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-bold uppercase transition
                                    {{ $isChecked ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-500 group-hover:bg-blue-100 group-hover:text-blue-700' }}">
                                {{ $huruf }}
                            </span>

                            <span class="min-w-0 flex-1 text-sm leading-relaxed text-slate-700">
                                {{ $pilihan[$huruf] }}
                            </span>

                            <i data-choice-check class="fa-solid fa-circle-check text-sm text-blue-600 {{ $isChecked ? '' : 'hidden' }}"></i>
                        </label>
                        @endif
                        @endforeach
                    </div>

                    {{-- PILIHAN GANDA KOMPLEKS --}}
                    @elseif($tipeSoal === 'multiple_choice')
                    @php
                    $jawabanMultiple = is_array($jawabanTersimpan)
                    ? array_map(fn($item) => strtolower((string) $item), $jawabanTersimpan)
                    : [];
                    @endphp

                    <div class="mt-2 space-y-1.5">
                        @foreach(['a', 'b', 'c', 'd', 'e'] as $huruf)
                        @if(isset($pilihan[$huruf]) && $pilihan[$huruf] !== null && $pilihan[$huruf] !== '')
                        @php
                        $isChecked = in_array($huruf, $jawabanMultiple, true);
                        @endphp

                        <label
                            data-choice-card
                            class="group flex cursor-pointer items-center gap-2.5 rounded-xl border p-2.5 transition
                                {{ $isChecked ? 'border-blue-300 bg-blue-50 ring-1 ring-blue-100' : 'border-slate-200 bg-white hover:border-blue-200 hover:bg-slate-50' }}
                                {{ $pengumpulan ? 'cursor-not-allowed' : '' }}">

                            <input
                                type="checkbox"
                                name="jawaban[{{ $soal->id }}][]"
                                value="{{ $huruf }}"
                                data-choice-input
                                class="h-4 w-4 shrink-0 rounded accent-blue-600"
                                {{ $isChecked ? 'checked' : '' }}
                                {{ $pengumpulan ? 'disabled' : '' }}>

                            <span
                                data-choice-letter
                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-bold uppercase transition
                                    {{ $isChecked ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-500 group-hover:bg-blue-100 group-hover:text-blue-700' }}">
                                {{ $huruf }}
                            </span>

                            <span class="min-w-0 flex-1 text-sm leading-relaxed text-slate-700">
                                {{ $pilihan[$huruf] }}
                            </span>

                            <i data-choice-check class="fa-solid fa-check text-sm text-blue-600 {{ $isChecked ? '' : 'hidden' }}"></i>
                        </label>
                        @endif
                        @endforeach
                    </div>

                    {{-- MATCHING --}}
                    @elseif($tipeSoal === 'matching')
                    @php
                    $daftarPertanyaan = array_values($daftarPertanyaan);
                    $daftarJawaban = array_values($daftarJawaban);

                    $matchingId = 'matching-' . $soal->id;
                    $jawabanMatchingTersimpan = is_array($jawabanTersimpan)
                    ? $jawabanTersimpan
                    : [];
                    @endphp

                    <div
                        id="{{ $matchingId }}"
                        data-matching
                        data-disabled="{{ $pengumpulan ? 'true' : 'false' }}"
                        class="mt-2 space-y-2.5">

                        {{-- PROGRESS MATCHING --}}
                        <div class="space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-semibold text-slate-500">Pasangan terisi</span>
                                <span class="text-[11px] font-bold text-blue-700">
                                    <span data-match-count>0</span>/{{ count($daftarPertanyaan) }}
                                </span>
                            </div>
                            <div class="h-1.5 overflow-hidden rounded-full bg-slate-100">
                                <div data-match-progress class="h-full rounded-full bg-blue-600 transition-all duration-300" style="width:0%"></div>
                            </div>
                        </div>

                        {{-- PAPAN MATCHING --}}
                        <div class="relative" data-match-board>

                            <svg
                                data-match-lines
                                class="pointer-events-none absolute inset-0 z-20 h-full w-full overflow-visible"
                                aria-hidden="true">
                                <g data-match-line-group></g>
                            </svg>

                            {{-- JARAK HORIZONTAL ANTARKOLOM TETAP --}}
                            <div class="grid grid-cols-2 gap-x-12 gap-y-2 sm:gap-x-20 lg:gap-x-28">

                                {{-- PERTANYAAN --}}
                                <div class="relative z-10 min-w-0 space-y-2">
                                    <div class="rounded-xl border border-blue-100 bg-blue-50 px-2 py-2 text-center sm:px-3">
                                        <p class="text-xs font-bold text-blue-800 sm:text-sm">Pertanyaan</p>
                                    </div>

                                    @foreach($daftarPertanyaan as $pertanyaan)
                                    @php
                                    $pertanyaanId = (string) ($pertanyaan['id'] ?? '');
                                    $jawabanIdTersimpan = (string) ($jawabanMatchingTersimpan[$pertanyaanId] ?? '');

                                    $jawabanTeksTersimpan = '';
                                    $nomorJawabanTersimpan = '';

                                    foreach($daftarJawaban as $nomor => $itemJawaban) {
                                    if ((string) ($itemJawaban['id'] ?? '') === $jawabanIdTersimpan) {
                                    $jawabanTeksTersimpan = $labelPilihan($itemJawaban);
                                    $nomorJawabanTersimpan = $nomor + 1;
                                    break;
                                    }
                                    }
                                    @endphp

                                    <div data-match-target data-question="{{ $pertanyaanId }}" class="relative min-w-0">
                                        <button
                                            type="button"
                                            data-match-statement
                                            class="flex min-h-[70px] w-full items-center gap-2 rounded-xl border p-2 text-left transition sm:min-h-[80px] sm:gap-3 sm:p-3
                                                {{ $jawabanIdTersimpan ? 'border-blue-300 bg-blue-50' : 'border-slate-200 bg-white hover:border-blue-300 hover:bg-blue-50' }}"
                                            {{ $pengumpulan ? 'disabled' : '' }}>

                                            <span
                                                data-statement-label
                                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-extrabold transition sm:h-8 sm:w-8
                                                    {{ $jawabanIdTersimpan ? 'bg-blue-600 text-white' : 'bg-blue-100 text-blue-700' }}">
                                                {{ chr(65 + $loop->index) }}
                                            </span>

                                            <span class="min-w-0 flex-1">
                                                <span class="block text-[11px] font-medium leading-relaxed text-slate-700 sm:text-sm">
                                                    {{ $labelPilihan($pertanyaan) }}
                                                </span>

                                                <span
                                                    data-assigned-label
                                                    class="mt-1 block text-[10px] font-semibold leading-relaxed text-blue-700 {{ $jawabanIdTersimpan ? '' : 'hidden' }}">
                                                    {{ $nomorJawabanTersimpan ? 'Jawaban ' . $nomorJawabanTersimpan . ': ' : '' }}{{ $jawabanTeksTersimpan }}
                                                </span>
                                            </span>

                                            <i data-statement-check class="fa-solid fa-circle-check shrink-0 text-xs text-blue-600 {{ $jawabanIdTersimpan ? '' : 'hidden' }}"></i>
                                        </button>

                                        <input
                                            type="hidden"
                                            name="jawaban[{{ $soal->id }}][{{ $pertanyaanId }}]"
                                            value="{{ $jawabanIdTersimpan }}"
                                            data-match-input>
                                    </div>
                                    @endforeach
                                </div>

                                {{-- PILIHAN JAWABAN --}}
                                <div class="relative z-10 min-w-0 space-y-2">
                                    <div class="rounded-xl border border-blue-100 bg-blue-50 px-2 py-2 text-center sm:px-3">
                                        <p class="text-xs font-bold text-blue-800 sm:text-sm">Pilihan Jawaban</p>
                                    </div>

                                    @foreach($daftarJawaban as $jawabanPilihan)
                                    @php
                                    $opsiId = (string) ($jawabanPilihan['id'] ?? '');
                                    $sudahDipakai = in_array(
                                    $opsiId,
                                    array_map('strval', $jawabanMatchingTersimpan),
                                    true
                                    );
                                    @endphp

                                    <div class="relative min-w-0">
                                        <button
                                            type="button"
                                            data-match-option
                                            data-option="{{ $opsiId }}"
                                            data-option-text="{{ $labelPilihan($jawabanPilihan) }}"
                                            class="flex min-h-[70px] w-full items-center gap-2 rounded-xl border p-2 text-left transition sm:min-h-[80px] sm:gap-3 sm:p-3
                                                {{ $sudahDipakai ? 'border-blue-400 bg-blue-100 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:border-blue-300 hover:bg-blue-50' }}"
                                            {{ $pengumpulan ? 'disabled' : '' }}
                                            aria-pressed="{{ $sudahDipakai ? 'true' : 'false' }}">

                                            <span
                                                data-option-number
                                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-extrabold transition sm:h-8 sm:w-8
                                                    {{ $sudahDipakai ? 'bg-blue-600 text-white' : 'bg-blue-100 text-blue-700' }}">
                                                {{ $loop->iteration }}
                                            </span>

                                            <span
                                                data-option-label
                                                class="min-w-0 flex-1 text-[11px] font-medium leading-relaxed transition sm:text-sm
                                                    {{ $sudahDipakai ? 'font-bold text-blue-800' : 'text-slate-700' }}">
                                                {{ $labelPilihan($jawabanPilihan) }}
                                            </span>

                                            <i data-option-check class="fa-solid fa-circle-check shrink-0 text-xs text-blue-600 {{ $sudahDipakai ? '' : 'hidden' }}"></i>
                                        </button>
                                    </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        @if(!$pengumpulan)
                        <div class="flex items-center gap-2 rounded-lg bg-blue-50 px-3 py-2">
                            <i class="fa-solid fa-circle-info text-[11px] text-blue-500"></i>
                            <p class="text-[10px] leading-relaxed text-blue-700">
                                Setiap pilihan jawaban hanya dapat digunakan satu kali. Klik pertanyaan yang sudah dipasangkan untuk mengganti jawabannya.
                            </p>
                        </div>
                        @endif

                    </div>
                    @endif

                </div>
                @endforeach

                {{-- PAGINATION 10 SOAL PER HALAMAN --}}
                @if($soals->count() > 10)
                <div id="questionPagination" class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-2.5 shadow-sm sm:p-3">

                    <button
                        type="button"
                        id="previousPage"
                        class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 disabled:cursor-not-allowed disabled:opacity-40">
                        <i class="fa-solid fa-arrow-left text-[10px]"></i>
                        Sebelumnya
                    </button>

                    <div class="text-center">
                        <p class="text-xs font-bold text-slate-700">
                            Halaman <span id="currentPage">1</span>
                            <span class="font-medium text-slate-400">dari</span>
                            <span id="totalPages"></span>
                        </p>
                        <p class="mt-0.5 text-[10px] text-slate-400">
                            10 soal per halaman
                        </p>
                    </div>

                    <button
                        type="button"
                        id="nextPage"
                        class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-40">
                        Berikutnya
                        <i class="fa-solid fa-arrow-right text-[10px]"></i>
                    </button>
                </div>
                @endif

                {{-- TOMBOL PENGUMPULAN --}}
                @if(!$pengumpulan)
                <div class="space-y-2 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm sm:p-4">
                    <div class="flex items-start gap-2 rounded-lg border border-sky-100 bg-sky-50 p-2.5 text-[11px] leading-relaxed text-sky-800">
                        <i class="fa-solid fa-circle-info mt-0.5 text-sky-600"></i>
                        <p>
                            Periksa kembali seluruh jawaban sebelum mengumpulkan. Setelah dikirim, jawaban tidak dapat diubah atau dikerjakan ulang. Nilai dihitung otomatis oleh sistem.
                        </p>
                    </div>

                    <div class="flex justify-center">
                        <button
                            type="submit"
                            class="w-full rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-md shadow-blue-100 transition hover:bg-blue-700 active:scale-[0.98] sm:w-1/2">
                            <i class="fa-solid fa-paper-plane mr-1.5"></i>
                            Kirim Jawaban
                        </button>
                    </div>
                </div>
                @else
                <div class="flex items-start gap-2 rounded-xl border border-emerald-100 bg-emerald-50 p-2.5 text-[11px] leading-relaxed text-emerald-800">
                    <i class="fa-solid fa-circle-check mt-0.5 text-emerald-600"></i>
                    <p>Kamu sudah menyelesaikan tugas ini. Jawaban tidak dapat diubah kembali.</p>
                </div>
                @endif

            </form>
            @endif
        </section>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {

        const form = document.getElementById('formTugas');
        if (!form) return;

        const questionCards = Array.from(form.querySelectorAll('[data-question-card]'));

        // ==========================================
        // PAGINATION
        // ==========================================

        const QUESTIONS_PER_PAGE = 10;
        const totalQuestions = questionCards.length;
        const totalPages = Math.max(1, Math.ceil(totalQuestions / QUESTIONS_PER_PAGE));

        let currentPage = 0;

        const previousPageButton = document.getElementById('previousPage');
        const nextPageButton = document.getElementById('nextPage');
        const currentPageLabel = document.getElementById('currentPage');
        const totalPagesLabel = document.getElementById('totalPages');

        if (totalPagesLabel) {
            totalPagesLabel.textContent = totalPages;
        }

        function showPage(page, shouldScroll = true) {
            if (page < 0 || page >= totalPages) return;

            currentPage = page;

            questionCards.forEach(function(card, index) {
                const cardPage = Math.floor(index / QUESTIONS_PER_PAGE);
                card.classList.toggle('hidden', cardPage !== currentPage);
            });

            if (currentPageLabel) {
                currentPageLabel.textContent = currentPage + 1;
            }

            if (previousPageButton) {
                previousPageButton.disabled = currentPage === 0;
            }

            if (nextPageButton) {
                nextPageButton.disabled = currentPage === totalPages - 1;
            }

            if (shouldScroll) {
                const firstCard = questionCards[currentPage * QUESTIONS_PER_PAGE];

                if (firstCard) {
                    firstCard.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            }
        }

        if (previousPageButton) {
            previousPageButton.addEventListener('click', function() {
                showPage(currentPage - 1);
            });
        }

        if (nextPageButton) {
            nextPageButton.addEventListener('click', function() {
                showPage(currentPage + 1);
            });
        }

        showPage(0, false);

        // ==========================================
        // STATUS JAWABAN SETIAP SOAL
        // ==========================================

        function isQuestionAnswered(card) {
            const matching = card.querySelector('[data-matching]');

            if (matching) {
                const inputs = Array.from(matching.querySelectorAll('[data-match-input]'));

                return inputs.length > 0 && inputs.every(input => input.value !== '');
            }

            const radios = Array.from(card.querySelectorAll('input[type="radio"]'));
            const checkboxes = Array.from(card.querySelectorAll('input[type="checkbox"]'));

            if (radios.length > 0) {
                return radios.some(input => input.checked);
            }

            if (checkboxes.length > 0) {
                return checkboxes.some(input => input.checked);
            }

            return false;
        }

        function updateQuestionStatus(card) {
            const status = card.querySelector('[data-question-status]');
            if (!status) return;

            const answered = isQuestionAnswered(card);

            status.textContent = answered ? 'Sudah dijawab' : 'Belum dijawab';
            status.classList.toggle('text-blue-600', answered);
            status.classList.toggle('text-slate-400', !answered);
        }

        // ==========================================
        // PILIHAN GANDA DAN PILIHAN GANDA KOMPLEKS
        // ==========================================

        function updateChoiceCards(card) {
            const choiceCards = Array.from(card.querySelectorAll('[data-choice-card]'));

            choiceCards.forEach(function(choiceCard) {
                const input = choiceCard.querySelector('[data-choice-input]');
                const letter = choiceCard.querySelector('[data-choice-letter]');
                const check = choiceCard.querySelector('[data-choice-check]');

                if (!input) return;

                const selected = input.checked;

                choiceCard.classList.toggle('border-blue-300', selected);
                choiceCard.classList.toggle('bg-blue-50', selected);
                choiceCard.classList.toggle('ring-1', selected);
                choiceCard.classList.toggle('ring-blue-100', selected);

                choiceCard.classList.toggle('border-slate-200', !selected);
                choiceCard.classList.toggle('bg-white', !selected);

                if (letter) {
                    letter.classList.toggle('bg-blue-600', selected);
                    letter.classList.toggle('text-white', selected);
                    letter.classList.toggle('bg-slate-100', !selected);
                    letter.classList.toggle('text-slate-500', !selected);
                }

                if (check) {
                    check.classList.toggle('hidden', !selected);
                }
            });
        }

        form.querySelectorAll('[data-choice-input]').forEach(function(input) {
            input.addEventListener('change', function() {
                const card = input.closest('[data-question-card]');

                if (card) {
                    updateChoiceCards(card);
                    updateQuestionStatus(card);
                }
            });
        });

        questionCards.forEach(function(card) {
            updateChoiceCards(card);
            updateQuestionStatus(card);
        });

        // ==========================================
        // SISTEM MENJODOHKAN
        // ==========================================

        document.querySelectorAll('[data-matching]').forEach(function(container) {

            const options = Array.from(container.querySelectorAll('[data-match-option]'));
            const targets = Array.from(container.querySelectorAll('[data-match-target]'));

            const board = container.querySelector('[data-match-board]');
            const svg = container.querySelector('[data-match-lines]');
            const lineGroup = container.querySelector('[data-match-line-group]');

            let selectedTarget = null;

            function getInput(target) {
                return target.querySelector('[data-match-input]');
            }

            function getOption(id) {
                return options.find(option => option.dataset.option === String(id));
            }

            function getQuestionCard() {
                return container.closest('[data-question-card]');
            }

            function updateProgress() {
                const filled = targets.filter(target => getInput(target).value !== '').length;

                const count = container.querySelector('[data-match-count]');
                const progress = container.querySelector('[data-match-progress]');

                if (count) {
                    count.textContent = filled;
                }

                if (progress) {
                    progress.style.width =
                        (targets.length ? (filled / targets.length) * 100 : 0) + '%';
                }

                const card = getQuestionCard();

                if (card) {
                    updateQuestionStatus(card);
                }
            }

            // ==========================================
            // MENGGAMBAR GARIS TANPA UJUNG SEGITIGA
            // ==========================================

            function drawMatchingLines() {
                if (!board || !svg || !lineGroup) return;

                const boardRect = board.getBoundingClientRect();
                const width = board.clientWidth;
                const height = board.clientHeight;

                svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
                svg.setAttribute('width', width);
                svg.setAttribute('height', height);

                lineGroup.innerHTML = '';

                targets.forEach(function(target) {
                    const selectedId = getInput(target).value;

                    if (!selectedId) return;

                    const option = getOption(selectedId);
                    const statement = target.querySelector('[data-match-statement]');

                    if (!option || !statement) return;

                    const statementRect = statement.getBoundingClientRect();
                    const optionRect = option.getBoundingClientRect();

                    const startX = statementRect.right - boardRect.left;
                    const startY = statementRect.top + statementRect.height / 2 - boardRect.top;

                    const endX = optionRect.left - boardRect.left;
                    const endY = optionRect.top + optionRect.height / 2 - boardRect.top;

                    const distance = Math.max(20, (endX - startX) * 0.5);

                    const path = document.createElementNS(
                        'http://www.w3.org/2000/svg',
                        'path'
                    );

                    path.setAttribute(
                        'd',
                        `M ${startX} ${startY} C ${startX + distance} ${startY}, ${endX - distance} ${endY}, ${endX} ${endY}`
                    );

                    path.setAttribute('fill', 'none');
                    path.setAttribute('stroke', '#2563eb');
                    path.setAttribute('stroke-width', '2.5');
                    path.setAttribute('stroke-linecap', 'round');
                    path.setAttribute('opacity', '0.95');

                    lineGroup.appendChild(path);
                });
            }

            // ==========================================
            // MEMPERBARUI TAMPILAN PILIHAN DAN PERTANYAAN
            // ==========================================

            function refreshOptions() {
                const usedValues = targets
                    .map(target => getInput(target).value)
                    .filter(Boolean);

                options.forEach(function(option) {
                    const used = usedValues.includes(option.dataset.option);

                    const number = option.querySelector('[data-option-number]');
                    const label = option.querySelector('[data-option-label]');
                    const check = option.querySelector('[data-option-check]');

                    option.disabled =
                        container.dataset.disabled === 'true' ||
                        (!selectedTarget && used);

                    option.classList.toggle('border-blue-400', used);
                    option.classList.toggle('bg-blue-100', used);
                    option.classList.toggle('ring-2', used);
                    option.classList.toggle('ring-blue-100', used);

                    option.classList.toggle('border-slate-200', !used);
                    option.classList.toggle('bg-white', !used);

                    if (number) {
                        number.classList.toggle('bg-blue-600', used);
                        number.classList.toggle('text-white', used);
                        number.classList.toggle('bg-blue-100', !used);
                        number.classList.toggle('text-blue-700', !used);
                    }

                    if (label) {
                        label.classList.toggle('font-bold', used);
                        label.classList.toggle('text-blue-800', used);
                        label.classList.toggle('text-slate-700', !used);
                    }

                    if (check) {
                        check.classList.toggle('hidden', !used);
                    }

                    option.setAttribute('aria-pressed', used ? 'true' : 'false');
                });

                targets.forEach(function(target) {
                    const statement = target.querySelector('[data-match-statement]');
                    const input = getInput(target);
                    const assignedLabel = target.querySelector('[data-assigned-label]');
                    const statementLabel = target.querySelector('[data-statement-label]');
                    const statementCheck = target.querySelector('[data-statement-check]');

                    const isPaired = input.value !== '';
                    const isActive = selectedTarget === target;

                    statement.classList.toggle('border-blue-400', isPaired || isActive);
                    statement.classList.toggle('bg-blue-50', isPaired || isActive);

                    statement.classList.toggle('border-slate-200', !isPaired && !isActive);
                    statement.classList.toggle('bg-white', !isPaired && !isActive);

                    statement.classList.toggle('ring-2', isActive);
                    statement.classList.toggle('ring-blue-200', isActive);

                    if (statementLabel) {
                        statementLabel.classList.toggle('bg-blue-600', isPaired);
                        statementLabel.classList.toggle('text-white', isPaired);

                        statementLabel.classList.toggle('bg-blue-100', !isPaired);
                        statementLabel.classList.toggle('text-blue-700', !isPaired);
                    }

                    if (statementCheck) {
                        statementCheck.classList.toggle('hidden', !isPaired);
                    }

                    const selectedOption = input.value ?
                        getOption(input.value) :
                        null;

                    if (assignedLabel) {
                        if (selectedOption) {
                            const number = selectedOption
                                .querySelector('[data-option-number]')
                                .textContent.trim();

                            assignedLabel.textContent =
                                'Jawaban ' + number + ': ' + selectedOption.dataset.optionText;

                            assignedLabel.classList.remove('hidden');
                        } else {
                            assignedLabel.textContent = '';
                            assignedLabel.classList.add('hidden');
                        }
                    }
                });

                updateProgress();

                requestAnimationFrame(drawMatchingLines);
            }

            // ==========================================
            // MEMILIH PERTANYAAN
            // ==========================================

            function selectTarget(target) {
                if (container.dataset.disabled === 'true') return;

                selectedTarget = selectedTarget === target ? null : target;

                refreshOptions();
            }

            // ==========================================
            // MEMASANG ATAU MENGGANTI JAWABAN
            // ==========================================

            function assignOption(option) {
                if (
                    !selectedTarget ||
                    !option ||
                    container.dataset.disabled === 'true'
                ) {
                    return;
                }

                const selectedId = option.dataset.option;

                targets.forEach(function(target) {
                    if (
                        target !== selectedTarget &&
                        getInput(target).value === selectedId
                    ) {
                        getInput(target).value = '';
                    }
                });

                getInput(selectedTarget).value = selectedId;

                selectedTarget = null;

                refreshOptions();
            }

            targets.forEach(function(target) {
                const statement = target.querySelector('[data-match-statement]');

                statement.addEventListener('click', function() {
                    selectTarget(target);
                });
            });

            options.forEach(function(option) {
                option.addEventListener('click', function() {
                    if (option.disabled) return;

                    assignOption(option);
                });
            });

            window.addEventListener('resize', function() {
                requestAnimationFrame(drawMatchingLines);
            });

            if (window.ResizeObserver && board) {
                const resizeObserver = new ResizeObserver(function() {
                    requestAnimationFrame(drawMatchingLines);
                });

                resizeObserver.observe(board);
            }

            refreshOptions();
        });

    });
</script>
@endsection