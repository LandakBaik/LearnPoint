@extends('layouts.siswa')

@section('title', 'Daftar Tugas - LearnPoint')

@section('content')
<div class="space-y-6">

    {{-- 1. Breadcrumb Navigation --}}
    <nav class="flex items-center gap-2 text-xs font-semibold text-slate-400">
        <a href="{{ route('siswa.dashboard') }}" class="hover:text-blue-600 transition flex items-center gap-1.5">
            <i class="fa-solid fa-house text-[11px]"></i>
            <span>Beranda</span>
        </a>
        <span class="text-[#2563EB] font-bold">›</span>
        <a href="{{ route('siswa.tugas') }}" class="text-[#2563EB] font-bold">
            Tugas
        </a>
    </nav>

    @include('siswa.partials.unassigned-kelas-banner', ['kelas' => $kelas ?? null])

    <!-- 3. Header Daftar Tugas -->
    <div id="tugas-terbaru" class="space-y-5">

        <header class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="space-y-1">
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-extrabold tracking-tight text-slate-800">
                        Timeline Tugas
                    </h1>
                    <span class="px-2.5 py-1 bg-blue-50 text-blue-600 font-bold text-xs rounded-full border border-blue-100">
                        {{ $tugasBelumSelesai->count() }} Tugas
                    </span>
                </div>
                <p class="text-sm text-slate-500 font-normal">
                    Daftar tugas yang belum kamu kerjakan.
                </p>
            </div>

            <!-- Filter Deadline -->
            <form method="GET" action="{{ route('siswa.tugas') }}">
                <div class="relative">
                    <select
                        name="urutan"
                        onchange="this.form.submit()"
                        class="appearance-none w-full sm:w-auto min-w-[190px] pl-10 pr-10 py-2.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 shadow-sm outline-none focus:ring-2 focus:ring-blue-100 focus:border-blue-400 cursor-pointer">

                        <option value="terbaru" {{ request('urutan', 'terbaru') === 'terbaru' ? 'selected' : '' }}>
                            Deadline Terbaru
                        </option>

                        <option value="terlama" {{ request('urutan') === 'terlama' ? 'selected' : '' }}>
                            Deadline Terlama
                        </option>
                    </select>

                    <i class="fa-solid fa-arrow-down-wide-short absolute left-3.5 top-1/2 -translate-y-1/2 text-blue-600 text-sm pointer-events-none"></i>

                    <i class="fa-solid fa-chevron-down absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-[10px] pointer-events-none"></i>
                </div>
            </form>
        </header>

        <!-- 4. Daftar Item Tugas -->
        <div class="space-y-4">

            @forelse($tugasBelumSelesai as $tugas)

            @php
            $tenggatFormatted = $tugas->deadline
            ? \Carbon\Carbon::parse($tugas->deadline)->isoFormat('D MMM YYYY, HH:mm') . ' WIB'
            : 'Tidak ada tenggat';
            @endphp

            <!-- Card Tugas -->
            <div
                class="bg-white p-5 rounded-2xl border border-blue-200/80 shadow-xs hover:shadow-md transition flex flex-col md:flex-row md:items-center justify-between gap-4"
                data-deadline="{{ $tugas->deadline ? \Carbon\Carbon::parse($tugas->deadline)->toIso8601String() : '' }}">

                <div class="flex items-start gap-4">

                    <!-- Icon -->
                    <div class="p-3.5 rounded-xl bg-blue-50 text-blue-600 text-xl flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-clipboard-list"></i>
                    </div>

                    <div class="space-y-1">

                        <div class="flex items-center gap-2 flex-wrap">

                            <!-- Nama Guru -->
                            <span class="px-2.5 py-0.5 rounded-md text-[10px] font-bold tracking-wide uppercase bg-blue-100 text-blue-800">
                                {{ $tugas->pengampuKelas?->guruMapel?->guru?->nama
                                        ?? $tugas->pengampuKelas?->guru?->nama
                                        ?? 'GURU PENGAMPU' }}
                            </span>

                            <!-- Status -->
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-600">
                                <i class="fa-regular fa-circle-dot mr-1"></i>
                                Belum Dikerjakan
                            </span>

                            <!-- Deadline -->
                            <span class="text-xs text-slate-400">
                                <i class="fa-regular fa-clock mr-1"></i>
                                Tenggat: {{ $tenggatFormatted }}
                            </span>

                        </div>

                        <h3 class="text-base font-bold text-slate-800">
                            {{ $tugas->judul }}
                        </h3>

                        @if($tugas->file_lampiran)
                        <a href="{{ route('file.tugas', $tugas->id) }}"
                            target="_blank"
                            class="inline-flex items-center gap-1.5 text-xs text-blue-600 font-semibold hover:underline pt-2">
                            <i class="fa-solid fa-paperclip"></i>
                            Lihat Lampiran Guru
                        </a>
                        @endif

                    </div>
                </div>

                <!-- Timer dan Tombol Kerjakan -->
                <div class="shrink-0 self-end md:self-center flex flex-col items-end gap-3">

                    <!-- Countdown Timer -->
                    <span class="text-xs font-bold text-orange-600 countdown-timer text-right">
                        <i class="fa-solid fa-hourglass-half mr-1"></i>
                        Menghitung waktu...
                    </span>

                    <!-- Tombol Kerjakan -->
                    <a href="{{ route('siswa.tugas.show', $tugas->id) }}"
                        class="px-5 py-2.5 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-xl transition flex items-center gap-2 shadow-md">
                        <i class="fa-solid fa-arrow-up-from-bracket"></i>
                        Kerjakan
                    </a>

                </div>

            </div>

            @empty

            <!-- Empty State -->
            <div class="p-10 sm:p-12 bg-white rounded-2xl border border-dashed border-slate-200 text-center">

                <div class="w-16 h-16 mx-auto mb-4 rounded-2xl bg-emerald-50 text-emerald-500 flex items-center justify-center text-2xl">
                    <i class="fa-solid fa-circle-check"></i>
                </div>

                <p class="text-base font-bold text-slate-800">
                    Tidak Ada Tugas
                </p>

                <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto leading-relaxed">
                    Semua tugas sudah kamu kerjakan. Belum ada tugas lain yang perlu dikumpulkan.
                </p>

                <a href="{{ route('siswa.beranda') }}"
                    class="inline-flex items-center gap-2 mt-5 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-xl transition">
                    <i class="fa-solid fa-house"></i>
                    Kembali ke Beranda
                </a>

            </div>

            @endforelse

        </div>
    </div>

</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {

        function updateCountdown() {
            document.querySelectorAll('[data-deadline]').forEach(card => {

                const timer = card.querySelector('.countdown-timer');
                const deadline = card.dataset.deadline;

                if (!timer) return;

                if (!deadline) {
                    timer.innerHTML =
                        '<i class="fa-regular fa-clock mr-1"></i> Tidak ada batas waktu';

                    timer.classList.remove('text-orange-600', 'text-red-600');
                    timer.classList.add('text-slate-400');
                    return;
                }

                const selisih = new Date(deadline).getTime() - Date.now();

                if (selisih <= 0) {
                    timer.innerHTML =
                        '<i class="fa-solid fa-circle-exclamation mr-1"></i> Waktu telah habis';

                    timer.classList.remove('text-orange-600', 'text-slate-400');
                    timer.classList.add('text-red-600');
                    return;
                }

                const hari = Math.floor(selisih / (1000 * 60 * 60 * 24));

                timer.classList.remove('text-red-600', 'text-slate-400');
                timer.classList.add('text-orange-600');

                if (hari >= 1) {
                    timer.innerHTML =
                        '<i class="fa-solid fa-hourglass-half mr-1"></i> Sisa waktu: ' +
                        `${hari} hari`;
                } else {
                    const jam = Math.floor(selisih / (1000 * 60 * 60));
                    const menit = Math.floor((selisih / (1000 * 60)) % 60);
                    const detik = Math.floor((selisih / 1000) % 60);

                    timer.innerHTML =
                        '<i class="fa-solid fa-hourglass-half mr-1"></i> Sisa waktu: ' +
                        `${jam} jam ${menit} menit ${detik} detik`;
                }
            });
        }

        updateCountdown();
        setInterval(updateCountdown, 1000);

    });
</script>

@endsection