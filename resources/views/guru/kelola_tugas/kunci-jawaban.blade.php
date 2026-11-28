@extends('layouts.app')

@section('title', 'Kunci Jawaban')

@section('content')
<div class="space-y-6 max-w-7xl mx-auto text-slate-800">

    {{-- HEADER --}}
    <div>
        <a href="{{ route('guru.tugas.show', $tugas->id) }}"
            class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 hover:text-blue-600">
            &larr; Kembali ke Detail Tugas
        </a>

        <div class="mt-3 flex items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold">Kunci Jawaban</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $tugas->judul }} · {{ $soals->count() }} soal
                </p>
            </div>

            <span class="rounded-lg bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700">
                Pilihan Ganda
            </span>
        </div>
    </div>

    {{-- DAFTAR SOAL --}}
    <div class="space-y-4">
        @forelse ($soals as $index => $soal)
        @php
        $pilihan = $soal->pilihan ?? [];
        $pilihan = is_string($pilihan) ? (json_decode($pilihan, true) ?? []) : $pilihan;

        $kunci = $soal->kunci_jawaban ?? '';
        $kunci = is_array($kunci) ? ($kunci['jawaban'] ?? $kunci[0] ?? '') : $kunci;
        $kunci = strtolower(trim((string) $kunci));

        $daftarPilihan = ['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D', 'e' => 'E'];
        @endphp

        <div class="rounded-xl border border-slate-200 bg-white p-4">

            {{-- PERTANYAAN --}}
            <div class="flex items-center justify-between gap-3">
                <span class="text-sm font-bold text-slate-700">Soal {{ $index + 1 }}</span>
                <span class="text-xs text-slate-500">{{ $soal->bobot ?? 0 }} poin</span>
            </div>

            <p class="mt-3 whitespace-pre-line text-sm font-medium leading-relaxed">
                {{ $soal->pertanyaan }}
            </p>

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
                $isCorrect = $kunci === $key;
                @endphp

                @if ($teksPilihan !== null && trim((string) $teksPilihan) !== '')
                <div class="flex items-start gap-3 rounded-lg border px-3 py-2.5
                                {{ $isCorrect ? 'border-emerald-300 bg-emerald-50' : 'border-slate-200' }}">

                    <span class="text-sm font-semibold {{ $isCorrect ? 'text-emerald-700' : 'text-slate-500' }}">
                        {{ $label }}.
                    </span>

                    <p class="flex-1 text-sm leading-relaxed {{ $isCorrect ? 'font-medium text-emerald-800' : 'text-slate-700' }}">
                        {{ $teksPilihan }}
                    </p>

                    @if ($isCorrect)
                    <span class="text-xs font-semibold text-emerald-600">Benar</span>
                    @endif
                </div>
                @endif
                @endforeach

                @if (!in_array($kunci, ['a', 'b', 'c', 'd', 'e']))
                <p class="text-xs text-amber-600">
                    Kunci jawaban belum tersedia atau formatnya belum sesuai.
                </p>
                @endif
            </div>
        </div>

        @empty
        <div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
            <p class="font-semibold text-slate-700">Belum Ada Soal</p>
            <p class="mt-1 text-sm text-slate-500">
                Belum ada soal pilihan ganda yang ditambahkan pada tugas ini.
            </p>
        </div>
        @endforelse
    </div>

    {{-- KEMBALI --}}
    <div class="flex justify-end">
        <a href="{{ route('guru.tugas.show', $tugas->id) }}"
            class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
            Kembali
        </a>
    </div>

</div>
@endsection