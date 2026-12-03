@extends('layouts.app')

@section('title', 'Detail Jawaban Siswa')

@section('content')
@php
$namaSiswa = $siswa?->nama_siswa ?? 'Nama tidak tersedia';

$inisialSiswa = collect(explode(' ', trim($namaSiswa)))
->filter()
->take(2)
->map(fn ($part) => strtoupper(mb_substr($part, 0, 1)))
->implode('') ?: 'S';

$deadline = $tugas->deadline ? \Carbon\Carbon::parse($tugas->deadline) : null;
$waktuKumpul = $pengumpulan?->created_at
? \Carbon\Carbon::parse($pengumpulan->created_at)
: null;

$terlambat = $waktuKumpul && $deadline
? $waktuKumpul->greaterThan($deadline)
: false;

$totalSoal = $soals->count();

// Total bobot seluruh soal adalah 100 poin.
$bobotPerSoal = $totalSoal > 0 ? 100 / $totalSoal : 0;

$jumlahTerjawab = 0;
$jumlahBenar = 0;
$jumlahSalah = 0;

foreach ($soals as $soal) {
$jawabanSiswa = $jawabans->get($soal->id);
$jawabanRaw = trim((string) ($jawabanSiswa?->jawaban_dipilih ?? ''));

if ($jawabanRaw !== '') {
$jumlahTerjawab++;

if ($jawabanSiswa->benar) {
$jumlahBenar++;
} else {
$jumlahSalah++;
}
}
}

$belumDijawab = $totalSoal - $jumlahTerjawab;

$nilaiAkhir = (float) ($pengumpulan->nilai ?? 0);

$nilaiFormatted = fmod($nilaiAkhir, 1.0) === 0.0
? (string) ((int) $nilaiAkhir)
: number_format($nilaiAkhir, 2, ',', '.');

$daftarPilihan = [
'a' => 'A',
'b' => 'B',
'c' => 'C',
'd' => 'D',
'e' => 'E',
];
@endphp

<div class="space-y-6 max-w-7xl mx-auto text-slate-900"
    x-data="{ filterSoal: 'semua' }">

    <!-- Top Action Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <a href="{{ route('guru.tugas.show', $tugas->id) }}"
            class="h-10 inline-flex w-fit items-center gap-2 px-4 rounded-xl border border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-sm transition-all">
            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            <span>Kembali ke Daftar Pengumpulan</span>
        </a>

        <a href="{{ route('guru.tugas.kunci-jawaban', $tugas->id) }}"
            class="h-10 inline-flex w-fit items-center justify-center gap-2 px-4 rounded-xl border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-bold shadow-sm transition-all">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
            </svg>
            <span>Kunci Jawaban</span>
        </a>
    </div>

    <!-- Informasi Siswa & Tugas -->
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 sm:p-6 shadow-sm space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-start sm:items-center gap-3.5 min-w-0">
                <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-700 border border-blue-100 flex items-center justify-center text-sm font-extrabold shrink-0 shadow-sm">
                    {{ $inisialSiswa }}
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 border border-blue-100 text-[10px] font-bold">
                            Pilihan Ganda
                        </span>

                        <span class="text-xs text-slate-400 truncate">
                            {{ $tugas->judul }}
                        </span>
                    </div>

                    <h1 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight truncate mt-0.5">
                        {{ $namaSiswa }}
                    </h1>

                    <p class="text-xs text-slate-500">
                        NIS: {{ $siswa?->nis ?? '-' }}
                    </p>
                </div>
            </div>

            <!-- Nilai Akhir -->
            <div class="flex sm:flex-col items-center sm:items-end justify-between gap-1 rounded-xl border border-blue-100 bg-blue-50/60 px-4 py-2.5 shrink-0">
                <span class="text-[11px] font-bold uppercase tracking-wider text-blue-700">
                    Nilai Akhir
                </span>

                <p class="text-2xl font-extrabold text-slate-900 leading-tight tabular-nums">
                    {{ $nilaiFormatted }}
                    <span class="text-xs font-semibold text-slate-400">/ 100</span>
                </p>
            </div>
        </div>

        <!-- Informasi -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-4 border-t border-slate-100">

            <div class="flex items-center gap-3 rounded-xl bg-slate-50/80 border border-slate-100 px-3.5 py-3">
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                    </svg>
                </div>

                <div class="min-w-0">
                    <p class="text-[11px] font-semibold text-slate-400">Mata Pelajaran</p>
                    <p class="truncate text-xs font-bold text-slate-800 mt-0.5">
                        {{ $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? '-' }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-3 rounded-xl bg-slate-50/80 border border-slate-100 px-3.5 py-3">
                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </div>

                <div class="min-w-0">
                    <p class="text-[11px] font-semibold text-slate-400">Kelas</p>
                    <p class="truncate text-xs font-bold text-slate-800 mt-0.5">
                        {{ $tugas->pengampuKelas?->kelas?->nama_kelas ?? '-' }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-3 rounded-xl bg-slate-50/80 border border-slate-100 px-3.5 py-3">
                <div class="w-9 h-9 rounded-xl {{ $terlambat ? 'bg-rose-50 text-rose-600 border-rose-100' : 'bg-emerald-50 text-emerald-600 border-emerald-100' }} border flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>

                <div class="min-w-0">
                    <p class="text-[11px] font-semibold text-slate-400">Waktu Pengumpulan</p>

                    <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                        <span class="text-xs font-bold text-slate-800">
                            {{ $waktuKumpul ? $waktuKumpul->locale('id')->translatedFormat('d M Y, H:i') : '-' }}
                        </span>

                        @if($waktuKumpul)
                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $terlambat ? 'bg-rose-50 text-rose-600 border border-rose-100' : 'bg-emerald-50 text-emerald-700 border border-emerald-100' }}">
                            {{ $terlambat ? 'Terlambat' : 'Tepat Waktu' }}
                        </span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Daftar Hasil Jawaban -->
    <section class="space-y-4">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-1">
            <div>
                <h2 class="text-sm font-extrabold text-slate-900">
                    Rincian Jawaban Siswa
                </h2>

                <p class="text-xs text-slate-500 mt-0.5">
                    Perbandingan jawaban siswa dengan kunci jawaban guru.
                </p>
            </div>

            <!-- Filter -->
            <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                <button type="button"
                    @click="filterSoal = 'semua'"
                    :class="filterSoal === 'semua' ? 'bg-blue-600 text-white shadow-sm' : 'bg-white border border-slate-200/80 text-slate-600 hover:bg-blue-50 hover:text-blue-700'"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold transition whitespace-nowrap">
                    Semua ({{ $totalSoal }})
                </button>

                <button type="button"
                    @click="filterSoal = 'benar'"
                    :class="filterSoal === 'benar' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-white border border-slate-200/80 text-slate-600 hover:bg-emerald-50 hover:text-emerald-700'"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold transition whitespace-nowrap">
                    Benar ({{ $jumlahBenar }})
                </button>

                <button type="button"
                    @click="filterSoal = 'salah'"
                    :class="filterSoal === 'salah' ? 'bg-rose-600 text-white shadow-sm' : 'bg-white border border-slate-200/80 text-slate-600 hover:bg-rose-50 hover:text-rose-700'"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold transition whitespace-nowrap">
                    Salah ({{ $jumlahSalah }})
                </button>

                @if($belumDijawab > 0)
                <button type="button"
                    @click="filterSoal = 'belum'"
                    :class="filterSoal === 'belum' ? 'bg-amber-500 text-white shadow-sm' : 'bg-white border border-slate-200/80 text-slate-600 hover:bg-amber-50 hover:text-amber-700'"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold transition whitespace-nowrap">
                    Belum Dijawab ({{ $belumDijawab }})
                </button>
                @endif
            </div>
        </div>

        @forelse ($soals as $index => $soal)
        @php
        $jenisSoal = $soal->tipe_soal ?? 'single_choice';

        $pilihan = $soal->pilihan ?? [];

        if (is_string($pilihan)) {
        $pilihan = json_decode($pilihan, true) ?? [];
        }

        $kunci = $soal->kunci_jawaban ?? [];

        if (is_string($kunci)) {
        $kunci = json_decode($kunci, true) ?? $kunci;
        }

        $jawabanSiswa = $jawabans->get($soal->id);
        $jawabanRaw = trim((string) ($jawabanSiswa?->jawaban_dipilih ?? ''));

        $dipilih = [];

        if ($jenisSoal === 'single_choice') {
        $dipilih = $jawabanRaw !== ''
        ? strtolower($jawabanRaw)
        : '';
        } elseif ($jawabanRaw !== '') {
        $dipilih = json_decode($jawabanRaw, true) ?? [];
        }

        $sudahMenjawab = $jawabanRaw !== '';

        $benar = $sudahMenjawab && (bool) ($jawabanSiswa?->benar ?? false);

        $statusKey = !$sudahMenjawab
        ? 'belum'
        : ($benar ? 'benar' : 'salah');

        $poinDiperoleh = (float) ($jawabanSiswa?->poin_diperoleh ?? 0);

        // Bobot maksimal setiap soal berdasarkan total 100 poin.
        $bobot = $bobotPerSoal;

        // Normalisasi kunci single choice.
        if ($jenisSoal === 'single_choice') {
        $kunciSingle = is_array($kunci)
        ? strtolower((string) ($kunci[0] ?? ''))
        : strtolower((string) $kunci);
        }

        // Normalisasi kunci multiple choice.
        if ($jenisSoal === 'multiple_choice') {
        $kunciMultiple = is_array($kunci)
        ? array_map('strtolower', array_values($kunci))
        : [];

        $dipilihMultiple = is_array($dipilih)
        ? array_map('strtolower', array_values($dipilih))
        : [];

        // Bobot dibagi rata berdasarkan jumlah kunci jawaban benar.
        $jumlahKunciMultiple = count($kunciMultiple);

        $poinPerPilihan = $jumlahKunciMultiple > 0
        ? $bobot / $jumlahKunciMultiple
        : 0;
        }

        // Data matching.
        if ($jenisSoal === 'matching') {
        $daftarPertanyaan = $pilihan['pertanyaan'] ?? [];
        $daftarJawaban = $pilihan['jawaban'] ?? [];

        $kunciMatching = is_array($kunci) ? $kunci : [];
        $dipilihMatching = is_array($dipilih) ? $dipilih : [];

        // Bobot dibagi rata berdasarkan jumlah pasangan benar.
        $jumlahPasangan = count($kunciMatching);

        $poinPerPasangan = $jumlahPasangan > 0
        ? $bobot / $jumlahPasangan
        : 0;

        $mapTeksJawaban = collect($daftarJawaban)
        ->mapWithKeys(fn ($item) => [
        (string) ($item['id'] ?? '') => $item['teks'] ?? ''
        ])
        ->all();

        $mapLabelJawaban = [];

        foreach ($daftarJawaban as $posisi => $item) {
        $mapLabelJawaban[(string) ($item['id'] ?? '')] =
        chr(65 + $posisi);
        }
        }
        @endphp

        <article x-show="filterSoal === 'semua' || filterSoal === '{{ $statusKey }}'"
            x-transition
            class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm space-y-4">

            <!-- Header Soal -->
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-white text-xs font-bold">
                        Soal {{ $index + 1 }}
                    </span>

                    <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold">
                        Bobot {{ number_format($bobot, 2, ',', '.') }} poin
                    </span>

                    <span class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-100 text-[10px] font-bold">
                        @if($jenisSoal === 'single_choice')
                        Single Choice
                        @elseif($jenisSoal === 'multiple_choice')
                        Multiple Choice
                        @elseif($jenisSoal === 'matching')
                        Matching
                        @else
                        Tipe Tidak Dikenali
                        @endif
                    </span>
                </div>

                @if (!$sudahMenjawab)
                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 border border-amber-200/70 px-2.5 py-1 text-[11px] font-bold text-amber-700">
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                    Belum Dijawab
                </span>
                @elseif ($benar)
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200/70 px-2.5 py-1 text-[11px] font-bold text-emerald-700">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    Jawaban Benar
                </span>
                @else
                <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 border border-rose-200/70 px-2.5 py-1 text-[11px] font-bold text-rose-600">
                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                    Jawaban Salah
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

            <!-- SINGLE CHOICE -->
            @if ($jenisSoal === 'single_choice')
            <div class="space-y-2">
                @foreach ($daftarPilihan as $key => $label)
                @php
                $teksPilihan = $pilihan[$key] ?? null;

                $isKunci = $kunciSingle === $key;
                $isDipilih = $dipilih === $key;
                @endphp

                @if ($teksPilihan !== null && trim((string) $teksPilihan) !== '')
                <div class="flex items-start gap-3 rounded-xl border px-3.5 py-2.5 transition-colors
                    {{ $isKunci
                        ? 'border-emerald-300 bg-emerald-50/70'
                        : ($isDipilih
                            ? 'border-rose-300 bg-rose-50/70'
                            : 'border-slate-200/80 bg-white') }}">

                    <span class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-extrabold shrink-0
                        {{ $isKunci
                            ? 'bg-emerald-600 text-white'
                            : ($isDipilih
                                ? 'bg-rose-600 text-white'
                                : 'bg-slate-100 text-slate-600') }}">
                        {{ $label }}
                    </span>

                    <p class="flex-1 text-sm leading-relaxed pt-0.5
                        {{ $isKunci
                            ? 'font-semibold text-emerald-900'
                            : ($isDipilih
                                ? 'font-semibold text-rose-900'
                                : 'text-slate-700') }}">
                        {{ $teksPilihan }}
                    </p>

                    <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0 pt-0.5">
                        @if ($isKunci)
                        <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-bold">
                            Kunci Jawaban
                        </span>
                        @endif

                        @if ($isDipilih)
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold {{ $isKunci ? 'bg-blue-100 text-blue-700' : 'bg-rose-100 text-rose-700' }}">
                            Pilihan Siswa
                        </span>
                        @endif
                    </div>
                </div>
                @endif
                @endforeach

                @if (!$sudahMenjawab)
                <div class="flex items-center gap-2 rounded-xl bg-amber-50/70 border border-amber-200/70 px-3.5 py-2 text-xs font-medium text-amber-800">
                    <span>Siswa tidak memilih jawaban pada soal ini.</span>
                </div>
                @endif
            </div>

            <!-- MULTIPLE CHOICE -->
            @elseif ($jenisSoal === 'multiple_choice')
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2 mb-3">
                    <span class="text-[11px] font-semibold text-slate-500">
                        Siswa dapat memilih lebih dari satu jawaban.
                    </span>
                </div>

                @foreach ($daftarPilihan as $key => $label)
                @php
                $teksPilihan = $pilihan[$key] ?? null;

                $isKunci = in_array($key, $kunciMultiple ?? [], true);
                $isDipilih = in_array($key, $dipilihMultiple ?? [], true);

                $isSalahDipilih = $isDipilih && !$isKunci;

                $kelasPilihan = $isKunci
                ? 'border-emerald-300 bg-emerald-50/70'
                : ($isSalahDipilih
                ? 'border-rose-300 bg-rose-50/70'
                : 'border-slate-200/80 bg-white');

                $kelasHuruf = $isKunci
                ? 'bg-emerald-600 text-white'
                : ($isSalahDipilih
                ? 'bg-rose-600 text-white'
                : 'bg-slate-100 text-slate-600');
                @endphp

                @if ($teksPilihan !== null && trim((string) $teksPilihan) !== '')
                <div class="flex items-start gap-3 rounded-xl border px-3.5 py-2.5 {{ $kelasPilihan }}">
                    <span class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-extrabold shrink-0 {{ $kelasHuruf }}">
                        {{ $label }}
                    </span>

                    <p class="flex-1 text-sm leading-relaxed pt-0.5
                        {{ $isKunci
                            ? 'font-semibold text-emerald-900'
                            : ($isSalahDipilih
                                ? 'font-semibold text-rose-900'
                                : 'text-slate-700') }}">
                        {{ $teksPilihan }}
                    </p>

                    <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0 pt-0.5">
                        @if ($isKunci)
                        <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-bold">
                            Kunci Jawaban
                        </span>
                        @endif

                        @if ($isDipilih)
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold {{ $isKunci ? 'bg-blue-100 text-blue-700' : 'bg-rose-100 text-rose-700' }}">
                            Pilihan Siswa
                        </span>
                        @endif
                    </div>
                </div>
                @endif
                @endforeach

                @if (!$sudahMenjawab)
                <div class="flex items-center gap-2 rounded-xl bg-amber-50/70 border border-amber-200/70 px-3.5 py-2 text-xs font-medium text-amber-800">
                    Siswa belum memilih jawaban pada soal ini.
                </div>
                @endif
            </div>

            @if ($sudahMenjawab)
            <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3">
                <p class="text-[11px] font-bold text-slate-500 mb-1">
                    Hasil Penilaian
                </p>

                <p class="text-xs text-slate-700">
                    Jawaban benar:
                    <span class="font-bold text-emerald-700">
                        {{ count(array_intersect($dipilihMultiple ?? [], $kunciMultiple ?? [])) }}
                    </span>
                    dari
                    <span class="font-bold">
                        {{ $jumlahKunciMultiple }}
                    </span>
                    pilihan benar.
                </p>

                <p class="text-xs text-slate-700 mt-1">
                    Bobot setiap jawaban benar:
                    <span class="font-bold">
                        {{ number_format($poinPerPilihan, 2, ',', '.') }} poin
                    </span>
                </p>

                <p class="text-xs text-slate-700 mt-1">
                    Poin diperoleh:
                    <span class="font-bold text-blue-700">
                        {{ number_format($poinDiperoleh, 2, ',', '.') }}
                        / {{ number_format($bobot, 2, ',', '.') }}
                    </span>
                </p>
            </div>
            @endif

            <!-- MATCHING -->
            @elseif ($jenisSoal === 'matching')
            <div class="space-y-3">
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
                    <p class="text-[11px] font-semibold text-slate-600">
                        Perbandingan pasangan jawaban siswa dengan kunci jawaban guru.
                    </p>
                </div>

                @foreach ($daftarPertanyaan as $posisi => $itemPertanyaan)
                @php
                $pertanyaanId = (string) ($itemPertanyaan['id'] ?? '');

                $jawabanBenarId = (string) ($kunciMatching[$pertanyaanId] ?? '');
                $jawabanSiswaId = (string) ($dipilihMatching[$pertanyaanId] ?? '');

                $isPasanganBenar = $jawabanSiswaId !== ''
                && $jawabanSiswaId === $jawabanBenarId;

                $teksJawabanBenar = $mapTeksJawaban[$jawabanBenarId] ?? '-';
                $teksJawabanSiswa = $mapTeksJawaban[$jawabanSiswaId] ?? 'Belum dipilih';

                $labelJawabanBenar = $mapLabelJawaban[$jawabanBenarId] ?? '-';
                $labelJawabanSiswa = $mapLabelJawaban[$jawabanSiswaId] ?? '-';
                @endphp

                <div class="rounded-xl border px-3.5 py-3 space-y-3
                    {{ $isPasanganBenar
                        ? 'border-emerald-200 bg-emerald-50/40'
                        : ($jawabanSiswaId !== ''
                            ? 'border-rose-200 bg-rose-50/40'
                            : 'border-amber-200 bg-amber-50/40') }}">

                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold text-slate-500">
                            Pasangan {{ $posisi + 1 }}
                        </span>

                        @if ($jawabanSiswaId === '')
                        <span class="text-[10px] font-bold text-amber-700">
                            Belum Dipilih
                        </span>
                        @elseif ($isPasanganBenar)
                        <span class="text-[10px] font-bold text-emerald-700">
                            <i class="fa-solid fa-check mr-1"></i> Benar
                        </span>
                        @else
                        <span class="text-[10px] font-bold text-rose-600">
                            <i class="fa-solid fa-xmark mr-1"></i> Salah
                        </span>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="rounded-lg border border-slate-200 bg-white px-3 py-2.5">
                            <p class="text-[10px] font-bold uppercase tracking-wide text-slate-400 mb-1">
                                Pertanyaan
                            </p>

                            <p class="text-sm font-semibold text-slate-800">
                                {{ $itemPertanyaan['teks'] ?? '-' }}
                            </p>
                        </div>

                        <div class="rounded-lg border border-slate-200 bg-white px-3 py-2.5">
                            <p class="text-[10px] font-bold uppercase tracking-wide text-slate-400 mb-1">
                                Jawaban Siswa
                            </p>

                            <p class="text-sm font-semibold {{ $isPasanganBenar ? 'text-emerald-700' : ($jawabanSiswaId !== '' ? 'text-rose-700' : 'text-amber-700') }}">
                                @if($jawabanSiswaId !== '')
                                {{ $labelJawabanSiswa }}. {{ $teksJawabanSiswa }}
                                @else
                                Belum memilih jawaban
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-semibold text-slate-500">
                            Kunci yang benar:
                        </span>

                        <span class="font-bold text-emerald-700">
                            {{ $labelJawabanBenar }}. {{ $teksJawabanBenar }}
                        </span>
                    </div>
                </div>
                @endforeach

                @if (!$sudahMenjawab)
                <div class="flex items-center gap-2 rounded-xl bg-amber-50/70 border border-amber-200/70 px-3.5 py-2 text-xs font-medium text-amber-800">
                    Siswa belum mengerjakan pasangan pada soal ini.
                </div>
                @endif

                @if ($sudahMenjawab)
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3">
                    <p class="text-[11px] font-bold text-slate-500 mb-1">
                        Hasil Penilaian
                    </p>

                    <p class="text-xs text-slate-700">
                        Bobot setiap pasangan benar:
                        <span class="font-bold">
                            {{ number_format($poinPerPasangan, 2, ',', '.') }} poin
                        </span>
                    </p>

                    <p class="text-xs text-slate-700 mt-1">
                        Poin diperoleh:
                        <span class="font-bold text-blue-700">
                            {{ number_format($poinDiperoleh, 2, ',', '.') }}
                            / {{ number_format($bobot, 2, ',', '.') }}
                        </span>
                    </p>
                </div>
                @endif
            </div>

            @else
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-3 text-xs text-amber-800">
                Tipe soal ini tidak dikenali.
            </div>
            @endif

        </article>

        @empty
        <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
            <div class="py-10 px-4 text-center bg-slate-50/60 rounded-xl border border-dashed border-slate-200">
                <p class="text-sm font-bold text-slate-800">
                    Belum Ada Soal
                </p>

                <p class="mt-1 text-xs text-slate-500">
                    Belum ada butir soal pada tugas pilihan ganda ini.
                </p>
            </div>
        </div>
        @endforelse
    </section>

    <!-- Bottom Back Button -->
    <div class="flex justify-end">
        <a href="{{ route('guru.tugas.show', $tugas->id) }}"
            class="h-10 inline-flex items-center gap-2 px-4 rounded-xl border border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-sm transition-all">
            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>

            <span>Kembali</span>
        </a>
    </div>

</div>
@endsection