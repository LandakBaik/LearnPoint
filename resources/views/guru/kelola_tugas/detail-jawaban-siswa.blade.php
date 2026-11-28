@extends('layouts.app')

@section('title', 'Detail Jawaban Siswa')

@section('content')
@php
$namaSiswa = $siswa?->nama_siswa ?? 'Nama tidak tersedia';
$inisialSiswa = collect(explode(' ', trim($namaSiswa)))
->filter()
->take(2)
->map(fn($part) => strtoupper(mb_substr($part, 0, 1)))
->implode('') ?: 'S';

$deadline = $tugas->deadline ? \Carbon\Carbon::parse($tugas->deadline) : null;
$waktuKumpul = $pengumpulan?->created_at ? \Carbon\Carbon::parse($pengumpulan->created_at) : null;
$terlambat = $waktuKumpul && $deadline ? $waktuKumpul->greaterThan($deadline) : false;

$totalSoal = $soals->count();
$jumlahTerjawab = 0;
$jumlahBenar = 0;
$jumlahSalah = 0;

foreach ($soals as $soal) {
$jawabanSiswa = $jawabans->get($soal->id);

if ($jawabanSiswa && $jawabanSiswa->jawaban_dipilih) {
$jumlahTerjawab++;

if ($jawabanSiswa->benar) {
$jumlahBenar++;
} else {
$jumlahSalah++;
}
}
}

$belumDijawab = $totalSoal - $jumlahTerjawab;
$daftarPilihan = ['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D', 'e' => 'E'];
@endphp

<div class="space-y-6 max-w-7xl mx-auto text-slate-800">

    {{-- HEADER --}}
    <div>
        <a href="{{ route('guru.tugas.show', $tugas->id) }}"
            class="mb-3 inline-flex items-center gap-2 text-sm font-medium text-slate-500 hover:text-blue-600">
            <span>&larr;</span> Kembali ke Detail Tugas
        </a>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold">{{ $tugas->judul }}</h1>
                <p class="mt-1 text-sm text-slate-500">Hasil pengerjaan soal pilihan ganda siswa.</p>
            </div>

            <a href="{{ route('guru.tugas.kunci-jawaban', $tugas->id) }}"
                class="inline-flex w-fit items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700">
                <i class="fas fa-key"></i>
                Kunci Jawaban
            </a>
        </div>
    </div>

    {{-- INFORMASI SISWA --}}
    <div class="rounded-xl border border-slate-200 bg-white p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-full bg-blue-100 text-sm font-bold text-blue-700">
                    {{ $inisialSiswa }}
                </div>

                <div>
                    <h2 class="font-bold">{{ $namaSiswa }}</h2>
                    <p class="text-xs text-slate-500">NIS: {{ $siswa?->nis ?? '-' }}</p>
                </div>
            </div>

            <div>
                <p class="text-xs text-slate-500">Nilai Akhir</p>
                <p class="text-xl font-bold text-blue-700">
                    {{ number_format((float) ($pengumpulan->nilai ?? 0), 2, ',', '.') }}
                    <span class="text-xs font-medium text-slate-400">/ 100</span>
                </p>
            </div>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-3 border-t border-slate-100 pt-3 sm:grid-cols-3">
            <div>
                <p class="text-xs text-slate-500">Mata Pelajaran</p>
                <p class="mt-1 text-sm font-medium">
                    {{ $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">Kelas</p>
                <p class="mt-1 text-sm font-medium">
                    {{ $tugas->pengampuKelas?->kelas?->nama_kelas ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">Waktu Pengumpulan</p>
                <div class="mt-1 flex flex-wrap items-center gap-2">
                    <span class="text-sm font-medium">
                        {{ $waktuKumpul ? $waktuKumpul->locale('id')->translatedFormat('d M Y, H:i') : '-' }}
                    </span>

                    @if ($waktuKumpul)
                    <span class="text-xs font-semibold {{ $terlambat ? 'text-red-600' : 'text-emerald-600' }}">
                        {{ $terlambat ? 'Terlambat' : 'Tepat Waktu' }}
                    </span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- RINGKASAN --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-3">
            <p class="text-xs text-slate-500">Total Soal</p>
            <p class="mt-1 text-xl font-bold">{{ $totalSoal }}</p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-3">
            <p class="text-xs text-slate-500">Terjawab</p>
            <p class="mt-1 text-xl font-bold text-blue-600">{{ $jumlahTerjawab }}</p>
            @if ($belumDijawab > 0)
            <p class="text-xs text-amber-600">{{ $belumDijawab }} belum dijawab</p>
            @endif
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-3">
            <p class="text-xs text-slate-500">Jawaban Benar</p>
            <p class="mt-1 text-xl font-bold text-emerald-600">{{ $jumlahBenar }}</p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-3">
            <p class="text-xs text-slate-500">Jawaban Salah</p>
            <p class="mt-1 text-xl font-bold text-red-600">{{ $jumlahSalah }}</p>
        </div>
    </div>

    {{-- HASIL JAWABAN --}}
    <div class="space-y-4">
        <div>
            <h2 class="text-lg font-bold">Hasil Jawaban</h2>
            <p class="mt-1 text-sm text-slate-500">Jawaban siswa dan kunci jawaban guru.</p>
        </div>

        @forelse ($soals as $index => $soal)
        @php
        $pilihan = $soal->pilihan ?? [];
        $pilihan = is_string($pilihan) ? (json_decode($pilihan, true) ?? []) : $pilihan;

        $jawabanSiswa = $jawabans->get($soal->id);
        $dipilih = strtolower(trim((string) ($jawabanSiswa?->jawaban_dipilih ?? '')));

        $kunci = $soal->kunci_jawaban ?? '';
        $kunci = is_array($kunci) ? ($kunci['jawaban'] ?? $kunci[0] ?? '') : $kunci;
        $kunci = strtolower(trim((string) $kunci));

        $sudahMenjawab = $dipilih !== '';
        $benar = $sudahMenjawab && $jawabanSiswa->benar;
        @endphp

        <div class="rounded-xl border border-slate-200 bg-white p-4">

            {{-- PERTANYAAN --}}
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-sm font-bold text-slate-700">Soal {{ $index + 1 }}</span>

                <span class="text-xs text-slate-500">
                    Bobot: {{ number_format((float) ($soal->bobot ?? 0), 2, ',', '.') }} poin
                </span>

                <span class="text-xs font-semibold
                        {{ !$sudahMenjawab ? 'text-amber-600' : ($benar ? 'text-emerald-600' : 'text-red-600') }}">
                    {{ !$sudahMenjawab ? 'Belum Dijawab' : ($benar ? 'Jawaban Benar' : 'Jawaban Salah') }}
                </span>
            </div>

            <p class="mt-3 whitespace-pre-line text-sm font-medium leading-relaxed">
                {{ $soal->pertanyaan }}
            </p>

            {{-- GAMBAR --}}
            @if ($soal->gambar)
            <img src="{{ \Illuminate\Support\Facades\Storage::url($soal->gambar) }}"
                alt="Gambar soal {{ $index + 1 }}"
                class="mt-3 max-h-72 max-w-full rounded-lg object-contain"
                loading="lazy">
            @endif

            {{-- PILIHAN --}}
            <div class="mt-4 space-y-2">
                @foreach ($daftarPilihan as $key => $label)
                @php
                $teksPilihan = $pilihan[$key] ?? null;
                $isKunci = $kunci === $key;
                $isDipilih = $dipilih === $key;
                @endphp

                @if ($teksPilihan !== null && trim((string) $teksPilihan) !== '')
                <div class="flex items-start gap-3 rounded-lg border px-3 py-2.5
                                {{ $isKunci ? 'border-emerald-300 bg-emerald-50' : ($isDipilih ? 'border-red-300 bg-red-50' : 'border-slate-200') }}">

                    <span class="text-sm font-semibold
                                    {{ $isKunci ? 'text-emerald-700' : ($isDipilih ? 'text-red-700' : 'text-slate-500') }}">
                        {{ $label }}.
                    </span>

                    <p class="flex-1 text-sm leading-relaxed
                                    {{ $isKunci ? 'font-medium text-emerald-800' : ($isDipilih ? 'font-medium text-red-800' : 'text-slate-700') }}">
                        {{ $teksPilihan }}
                    </p>

                    <div class="flex flex-wrap justify-end gap-1">
                        @if ($isKunci)
                        <span class="text-xs font-semibold text-emerald-600">Kunci</span>
                        @endif

                        @if ($isDipilih)
                        <span class="text-xs font-semibold {{ $isKunci ? 'text-blue-600' : 'text-red-600' }}">
                            Dipilih
                        </span>
                        @endif
                    </div>
                </div>
                @endif
                @endforeach

                @if (!$sudahMenjawab)
                <p class="text-xs text-amber-600">Siswa belum memilih jawaban untuk soal ini.</p>
                @endif
            </div>
        </div>

        @empty
        <div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
            <p class="font-semibold text-slate-700">Belum Ada Soal</p>
            <p class="mt-1 text-sm text-slate-500">Belum ada soal pada tugas ini.</p>
        </div>
        @endforelse
    </div>

    {{-- KEMBALI --}}
    <div class="flex justify-end">
        <a href="{{ route('guru.tugas.show', $tugas->id) }}"
            class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700">
            <i class="fas fa-arrow-left text-xs"></i>
            Kembali
        </a>
    </div>

</div>
@endsection