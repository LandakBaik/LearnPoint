@extends('layouts.siswa')

@section('title', 'Daftar Tugas - LearnPoint')

@section('content')
@php
$urutan = request('urutan', 'terdekat');
$sekarang = now();

$daftarTugas = $tugasBelumSelesai->sort(function ($a, $b) use ($urutan, $sekarang) {
$deadlineA = \Carbon\Carbon::parse($a->deadline);
$deadlineB = \Carbon\Carbon::parse($b->deadline);

$lewatA = $deadlineA->lt($sekarang);
$lewatB = $deadlineB->lt($sekarang);

// PRIORITAS 1: Tugas yang sudah melewati deadline selalu di atas
if ($lewatA !== $lewatB) {
return $lewatA ? -1 : 1;
}

// PRIORITAS 2: Pengurutan tugas yang sama-sama sudah melewati deadline
if ($lewatA && $lewatB) {
// Yang paling baru melewati deadline ditampilkan lebih dahulu
return $deadlineB->timestamp <=> $deadlineA->timestamp;
    }

    // PRIORITAS 3: Pengurutan tugas yang belum melewati deadline
    if ($urutan === 'terlama') {
    // Deadline paling jauh ke depan ditampilkan lebih dahulu
    return $deadlineB->timestamp <=> $deadlineA->timestamp;
        }

        // Deadline terdekat ditampilkan lebih dahulu
        return $deadlineA->timestamp <=> $deadlineB->timestamp;

            })->values();
            @endphp

            <div class="min-h-screen space-y-4">

                {{-- Breadcrumb --}}
                <nav class="flex items-center gap-2 text-xs font-semibold text-slate-400">
                    <a href="{{ route('siswa.dashboard') }}" class="flex items-center gap-1.5 transition hover:text-blue-600">
                        <i class="fa-solid fa-house text-[10px]"></i>
                        Beranda
                    </a>
                    <i class="fa-solid fa-chevron-right text-[9px]"></i>
                    <span class="text-blue-600">Tugas</span>
                </nav>

                @include('siswa.partials.unassigned-kelas-banner', ['kelas' => $kelas ?? null])

                {{-- Header --}}
                <section class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-blue-50 via-indigo-50 to-blue-100/70 px-5 py-6 sm:px-7 sm:py-7">

                    <div class="relative z-10 max-w-2xl">

                        <div class="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-100 text-blue-600 shadow-sm sm:h-16 sm:w-16">
                            <i class="fa-solid fa-clipboard-list text-2xl sm:text-3xl"></i>
                        </div>

                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
                            Timeline Tugas
                        </h1>

                        <p class="mt-1.5 text-sm text-slate-500 sm:text-base">
                            Daftar tugas yang perlu kamu selesaikan.
                        </p>
                    </div>

                    {{-- Dekorasi --}}
                    <div class="pointer-events-none absolute -right-8 -top-14 hidden h-64 w-64 rounded-full bg-blue-200/30 blur-3xl sm:block"></div>

                    <i class="fa-solid fa-clipboard-check pointer-events-none absolute right-12 top-1/2 hidden -translate-y-1/2 rotate-6 text-[120px] text-blue-200/50 sm:block"></i>

                </section>

                {{-- Filter dan Jumlah Tugas --}}
                <div class="flex items-center justify-between gap-2">

                    <div class="flex items-center gap-2 text-xs font-semibold text-slate-600 sm:text-sm">
                        <i class="fa-solid fa-list-check text-blue-600"></i>
                        <span>Daftar Tugas</span>

                        <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-600">
                            {{ $daftarTugas->count() }}
                        </span>
                    </div>

                    <form action="{{ route('siswa.tugas') }}" method="GET">
                        <div class="relative">

                            <i class="fa-solid fa-arrow-down-wide-short pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400"></i>

                            <select name="urutan"
                                onchange="this.form.submit()"
                                class="cursor-pointer appearance-none rounded-xl border border-slate-200 bg-white py-2 pl-8 pr-8 text-xs font-semibold text-slate-600 outline-none transition hover:border-blue-300 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">

                                <option value="terdekat" {{ $urutan == 'terdekat' ? 'selected' : '' }}>
                                    Deadline Terdekat
                                </option>

                                <option value="terlama" {{ $urutan == 'terlama' ? 'selected' : '' }}>
                                    Deadline Terlama
                                </option>

                            </select>

                            <i class="fa-solid fa-chevron-down pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[9px] text-slate-400"></i>
                        </div>
                    </form>

                </div>

                {{-- Daftar Tugas --}}
                <div class="space-y-3">

                    @forelse ($daftarTugas as $tugas)

                    @php
                    $guru = data_get($tugas, 'pengampuKelas.guruMapel.guru.nama_guru')
                    ?? data_get($tugas, 'pengampuKelas.guruMapel.guru.nama')
                    ?? data_get($tugas, 'guru.nama_guru')
                    ?? data_get($tugas, 'guru.nama')
                    ?? 'Guru Pengampu';

                    $namaMapel = data_get($tugas, 'pengampuKelas.guruMapel.mapel.nama_mapel')
                    ?? data_get($tugas, 'pengampuKelas.guruMapel.mapel.nama')
                    ?? data_get($tugas, 'pengampuKelas.mapel.nama_mapel')
                    ?? data_get($tugas, 'mapel.nama_mapel')
                    ?? data_get($tugas, 'mapel.nama')
                    ?? data_get($tugas, 'nama_mapel')
                    ?? 'Mata Pelajaran';

                    $deadline = \Carbon\Carbon::parse($tugas->deadline);

                    $deadlineIso = $deadline->toIso8601String();

                    $sisaHari = (int) ceil(now()->diffInSeconds($deadline, false) / 86400);

                    $deadlineLewat = $deadline->isPast();
                    @endphp

                    {{-- Task Card --}}
                    <article class="group rounded-2xl border border-slate-200/80 bg-white p-3 shadow-[0_2px_10px_rgba(30,64,175,0.035)] transition duration-200 hover:border-blue-200 hover:shadow-[0_5px_16px_rgba(30,64,175,0.08)] sm:p-4">

                        <div class="flex items-center gap-3 sm:gap-4">

                            {{-- Icon Tugas --}}
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600 sm:h-14 sm:w-14">
                                <i class="fa-solid fa-file-lines text-xl sm:text-2xl"></i>
                            </div>

                            {{-- Informasi Tugas --}}
                            <div class="min-w-0 flex-1">

                                {{-- Nama Guru --}}
                                <div class="mb-1 flex items-center gap-1.5 text-[10px] font-medium text-blue-600 sm:text-xs">
                                    <i class="fa-solid fa-user-tie text-blue-500"></i>

                                    <span class="truncate">
                                        {{ $guru }}
                                    </span>
                                </div>

                                {{-- Nama Mata Pelajaran --}}
                                <div class="mb-0.5 flex items-center gap-1 text-[9px] font-semibold text-slate-400 sm:text-[10px]">
                                    <i class="fa-solid fa-book-open text-blue-400"></i>
                                    <span class="truncate">
                                        {{ $namaMapel }}
                                    </span>
                                </div>

                                {{-- Judul Tugas --}}
                                <h2 class="text-sm font-semibold leading-snug text-slate-800 transition group-hover:text-blue-700 sm:text-base">
                                    {{ $tugas->judul }}
                                </h2>

                                {{-- Deadline --}}
                                <div class="mt-1 flex items-center gap-1.5 text-[10px] font-medium text-slate-400 sm:text-xs">
                                    <i class="fa-regular fa-clock"></i>

                                    <span>
                                        {{ $deadline->translatedFormat('d M Y, H.i') . ' WIB' }}
                                    </span>
                                </div>

                                {{-- Lampiran --}}
                                @if ($tugas->file_lampiran)
                                <a href="{{ route('file.tugas', $tugas->id) }}"
                                    target="_blank"
                                    class="mt-1.5 inline-flex items-center gap-1.5 text-[10px] font-medium text-slate-400 transition hover:text-blue-600 sm:text-xs">

                                    <i class="fa-solid fa-paperclip text-blue-500"></i>
                                    Lihat Lampiran
                                    <i class="fa-solid fa-arrow-up-right-from-square text-[8px]"></i>
                                </a>
                                @endif

                            </div>

                            {{-- Countdown dan Tombol --}}
                            <div class="flex shrink-0 flex-col items-end justify-center gap-2">

                                {{-- Status Deadline --}}
                                @if ($deadlineLewat)

                                <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-lg bg-red-50 px-2 py-1 text-[9px] font-semibold text-red-600 sm:text-[11px]">
                                    <i class="fa-solid fa-circle-exclamation"></i>
                                    Tenggat Terlewati
                                </span>

                                @else

                                <span
                                    data-deadline="{{ $deadlineIso }}"
                                    class="inline-flex items-center gap-1 whitespace-nowrap rounded-lg bg-amber-50 px-2 py-1 text-[9px] font-semibold text-amber-600 sm:text-[11px]">

                                    <i class="fa-solid fa-hourglass-half"></i>

                                    <span class="countdown-text">
                                        Sisa waktu: {{ $sisaHari }} hari
                                    </span>
                                </span>

                                @endif

                                {{-- Tombol Kerjakan --}}
                                <a href="{{ route('siswa.tugas.show', $tugas->id) }}"
                                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-blue-600 px-3 py-2 text-[10px] font-semibold text-white shadow-sm transition hover:bg-blue-700 active:scale-95 sm:min-w-[105px] sm:px-4 sm:text-xs">

                                    Kerjakan
                                    <i class="fa-solid fa-arrow-right text-[9px]"></i>

                                </a>

                            </div>

                        </div>

                    </article>

                    @empty

                    {{-- Empty State --}}
                    <div class="rounded-2xl border border-dashed border-slate-200 bg-white px-4 py-10 text-center shadow-sm">

                        <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-50 text-blue-500">
                            <i class="fa-solid fa-clipboard-check text-2xl"></i>
                        </div>

                        <h3 class="text-base font-bold text-slate-800">
                            Tidak Ada Tugas
                        </h3>

                        <p class="mx-auto mt-1 max-w-sm text-xs leading-relaxed text-slate-500">
                            Yeay! Saat ini tidak ada tugas yang perlu kamu kerjakan. Tetap semangat belajar!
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

            {{-- Countdown Deadline --}}
            <script>
                document.addEventListener('DOMContentLoaded', function() {

                    function updateCountdown() {

                        document.querySelectorAll('[data-deadline]').forEach(function(element) {

                            const deadline = new Date(element.dataset.deadline).getTime();
                            const now = Date.now();
                            const difference = deadline - now;

                            const text = element.querySelector('.countdown-text');

                            if (!text) return;

                            if (difference <= 0) {

                                element.classList.remove('bg-amber-50', 'text-amber-600');
                                element.classList.add('bg-red-50', 'text-red-600');

                                element.innerHTML = `
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <span>Tenggat Terlewati</span>
                    `;

                                return;
                            }

                            const days = Math.floor(difference / 86400000);
                            const hours = Math.floor((difference % 86400000) / 3600000);
                            const minutes = Math.floor((difference % 3600000) / 60000);

                            if (days > 0) {
                                text.textContent = `Sisa waktu: ${days} hari`;
                            } else if (hours > 0) {
                                text.textContent = `Sisa waktu: ${hours} jam`;
                            } else {
                                text.textContent = `Sisa waktu: ${Math.max(minutes, 1)} menit`;
                            }

                        });

                    }

                    updateCountdown();
                    setInterval(updateCountdown, 60000);

                });
            </script>
            @endsection