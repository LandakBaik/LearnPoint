@extends('layouts.siswa')

@section('title', 'Mengerjakan: ' . $quiz->judul . ' - LearnPoint')

@push('styles')
<style>
    @keyframes pulse-urgent {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.03); }
    }
    .timer-urgent {
        animation: pulse-urgent 0.8s ease-in-out infinite;
    }
</style>
@endpush

@section('content')
@php
    // Siapkan metadata soal untuk mekanisme Power (tanpa menyertakan kunci jawaban ke client)
    $powerQuestionsMeta = [];
    $powerQuestionIds = [];
    foreach ($soals as $s) {
        $pilihanMap = $s->pilihan_shuffled ?? $s->pilihan ?? [];
        $powerQuestionIds[] = (int) $s->id;
        $powerQuestionsMeta[$s->id] = [
            'id' => (int) $s->id,
            'bobot' => (float) ($s->bobot ?: 10),
            'optionKeys' => is_array($pilihanMap) ? array_map('strtolower', array_keys($pilihanMap)) : ['a', 'b', 'c', 'd'],
            'options' => is_array($pilihanMap) ? $pilihanMap : [],
        ];
    }
@endphp

<div x-data="quizPlayer()" x-init="initPlayer()" class="max-w-3xl mx-auto space-y-5 pb-12">

    {{-- Komponen Modal & Toast Power (Terpisah di Partial) --}}
    @include('siswa.kuis.partials.power-panel')

    {{-- MODAL 1: KONFIRMASI SIAP MEMULAI KUIS (SEPERTI MOBILE) --}}
    <div
        x-show="showReadyModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
    >
        <div class="fixed inset-0 bg-slate-900/65 backdrop-blur-sm"></div>

        <div
            x-show="showReadyModal"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            class="relative w-full max-w-md bg-white rounded-3xl border border-slate-200 p-6 sm:p-7 shadow-2xl z-10 text-center space-y-5"
        >
            <div class="w-16 h-16 mx-auto rounded-2xl bg-blue-600 text-white flex items-center justify-center text-2xl shadow-lg shadow-blue-500/25">
                <i class="fa-solid fa-rocket"></i>
            </div>

            <div class="space-y-1.5">
                <h2 class="text-xl font-black text-slate-900">Siap Memulai Kuis?</h2>
                <p class="text-xs font-extrabold text-blue-600 uppercase tracking-wider">
                    {{ $quiz->judul }} • {{ $selectedArc ?? 'Mudah' }} • Level {{ $selectedLevel ?? 1 }}
                </p>
                <p class="text-xs sm:text-sm text-slate-600 leading-relaxed pt-1">
                    Setiap soal memiliki batas waktu <strong>60 detik</strong> (hitung mundur). Kamu harus menjawab soal saat ini untuk lanjut ke soal berikutnya dan tidak dapat kembali ke soal sebelumnya.
                </p>
            </div>

            <div class="grid grid-cols-2 gap-3 bg-slate-50 border border-slate-200/80 rounded-2xl p-4">
                <div class="flex flex-col items-center justify-center gap-1 border-r border-slate-200 pr-2">
                    <div class="flex items-center gap-1.5 text-blue-600">
                        <i class="fa-solid fa-list-check text-sm"></i>
                        <span class="text-[11px] font-bold text-slate-500 uppercase">Jumlah Soal</span>
                    </div>
                    <span class="text-lg font-black text-slate-900">{{ $soals->count() }} Soal</span>
                </div>
                <div class="flex flex-col items-center justify-center gap-1 pl-2">
                    <div class="flex items-center gap-1.5 text-amber-600">
                        <i class="fa-solid fa-stopwatch text-sm"></i>
                        <span class="text-[11px] font-bold text-slate-500 uppercase">Waktu / Soal</span>
                    </div>
                    <span class="text-lg font-black text-slate-900">60 Detik</span>
                </div>
            </div>

            <div class="flex items-center gap-3 pt-1">
                <a
                    href="{{ route('siswa.kuis.show', $quiz->id) }}"
                    class="flex-1 py-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs sm:text-sm transition text-center"
                >
                    Batal
                </a>
                <button
                    type="button"
                    @click="startQuiz()"
                    class="flex-1 py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-extrabold text-xs sm:text-sm shadow-md shadow-blue-500/25 transition cursor-pointer flex items-center justify-center gap-2"
                >
                    <span>Mulai!</span>
                    <i class="fa-solid fa-play text-[11px]"></i>
                </button>
            </div>
        </div>
    </div>

    {{-- MODAL 2: PERINGATAN TINGGALKAN KUIS (SEPERTI MOBILE) --}}
    <div
        x-show="showExitModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
    >
        <div class="fixed inset-0 bg-slate-900/65 backdrop-blur-sm"></div>

        <div
            x-show="showExitModal"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            class="relative w-full max-w-md bg-white rounded-3xl border border-slate-200 p-6 sm:p-7 shadow-2xl z-10 text-center space-y-5"
        >
            <div class="w-16 h-16 mx-auto rounded-2xl bg-rose-600 text-white flex items-center justify-center text-2xl shadow-lg shadow-rose-500/25">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>

            <div class="space-y-2">
                <h2 class="text-xl font-black text-slate-900">Tinggalkan Kuis?</h2>
                <p class="text-xs sm:text-sm text-slate-600 leading-relaxed" x-show="unansweredCount() > 0">
                    Kuis belum selesai! Masih ada <strong class="text-rose-600" x-text="unansweredCount()"></strong> soal yang belum terjawab.
                    Jika kamu tetap keluar, permainan langsung berakhir dan semua sisa soal yang belum terjawab akan dianggap <strong>salah</strong>.
                </p>
                <p class="text-xs sm:text-sm text-slate-600 leading-relaxed" x-show="unansweredCount() === 0">
                    Kuis belum selesai! Jika kamu tetap keluar sekarang, permainan langsung berakhir dan skor dihitung dari jawaban yang sudah masuk.
                </p>
            </div>

            <div class="flex items-center gap-3 pt-1">
                <button
                    type="button"
                    @click="forfeitAndSubmitQuiz()"
                    class="flex-1 py-3 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-extrabold text-xs sm:text-sm transition cursor-pointer"
                >
                    Keluar &amp; Akhiri
                </button>
                <button
                    type="button"
                    @click="cancelLeaveQuiz()"
                    class="flex-1 py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-extrabold text-xs sm:text-sm shadow-md shadow-blue-500/25 transition cursor-pointer"
                >
                    Kembali
                </button>
            </div>
        </div>
    </div>

    {{-- 1. Sticky Header Bar Pengerjaan (Gaya Mobile: Fokus 1 Soal + Timer 60 Detik) --}}
    <div class="sticky top-16 z-30 bg-white/95 backdrop-blur-md p-4 rounded-2xl border border-slate-200/90 shadow-sm space-y-3.5">
        <div class="flex items-center justify-between gap-3 flex-wrap">
            {{-- Kiri: Tombol Keluar + Info Soal X/Y --}}
            <div class="flex items-center gap-3 min-w-0">
                <button
                    type="button"
                    @click="attemptLeaveQuiz()"
                    class="w-10 h-10 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 flex items-center justify-center transition cursor-pointer shrink-0"
                    title="Keluar dari Kuis"
                >
                    <i class="fa-solid fa-arrow-left text-sm"></i>
                </button>
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-sm sm:text-base font-black text-slate-900 tracking-tight">
                            SOAL <span x-text="currentIndex + 1">1</span>/<span x-text="totalQuestions">{{ $soals->count() }}</span>
                        </span>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200">
                            {{ $selectedArc ?? 'Mudah' }} • Level {{ $selectedLevel ?? 1 }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 font-medium truncate max-w-[220px] sm:max-w-sm">
                        {{ $quiz->judul }} • <span class="text-blue-600 font-semibold">{{ $quiz->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran' }}</span>
                    </p>
                </div>
            </div>

            {{-- Kanan: Countdown 60 Detik/Soal + Power + Deadline (jika ada) --}}
            <div class="flex items-center gap-2.5 flex-wrap shrink-0">
                {{-- Countdown Per Soal (60 Detik) --}}
                <div
                    class="flex items-center gap-2 px-3.5 py-1.5 rounded-xl text-xs sm:text-sm font-black transition border"
                    :class="questionRemainingSeconds <= 10
                        ? 'bg-rose-50 text-rose-600 border-rose-300 timer-urgent'
                        : (questionRemainingSeconds <= 20
                            ? 'bg-amber-50 text-amber-700 border-amber-300'
                            : 'bg-blue-50 text-blue-700 border-blue-200')"
                    title="Sisa waktu pengerjaan untuk soal ini (maksimal 60 detik)"
                >
                    <i class="fa-solid fa-stopwatch"></i>
                    <span class="font-mono" x-text="formatQuestionCountdown()">01:00</span>
                </div>

                {{-- Tombol Power --}}
                <button
                    type="button"
                    @click="openPowerPanel()"
                    :disabled="!isQuizStarted || isAnswerLocked || isVerifyingSecondChance || isQuizFinished"
                    class="flex items-center gap-2 px-3.5 py-1.5 rounded-xl text-xs font-extrabold transition shadow-sm"
                    :class="(!isQuizStarted || isAnswerLocked || isVerifyingSecondChance || isQuizFinished)
                        ? 'bg-slate-200 text-slate-400 cursor-not-allowed shadow-none'
                        : 'bg-[#2563EB] hover:bg-[#1D4ED8] text-white cursor-pointer shadow-blue-500/20'"
                    title="Buka Tas Power Petualangan (Maks 1 Power per soal)"
                >
                    <i class="fa-solid fa-wand-magic-sparkles" :class="(!isQuizStarted || isAnswerLocked) ? 'text-slate-400' : 'text-amber-300'"></i>
                    <span>Power</span>
                    <span
                        class="px-1.5 py-0.2 rounded-md text-[11px] font-black"
                        :class="(!isQuizStarted || isAnswerLocked) ? 'bg-slate-300/60 text-slate-500' : 'bg-white/20 text-white'"
                        x-text="totalPowerRemaining()"
                    ></span>
                </button>

                {{-- Countdown Jadwal Kuis (jika waktu_selesai ditentukan guru) --}}
                @if(isset($remainingSeconds) && $remainingSeconds !== null)
                    <div
                        class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition border"
                        :class="remainingSeconds < 300 ? 'bg-rose-50 text-rose-600 border-rose-200' : 'bg-slate-50 text-slate-600 border-slate-200'"
                        title="Batas akhir jadwal kuis"
                    >
                        <i class="fa-regular fa-clock"></i>
                        <span class="hidden sm:inline">Jadwal:</span>
                        <span class="font-mono" x-text="formatRemainingTime()">--:--</span>
                    </div>
                @endif
            </div>
        </div>

        {{-- Progress Indikator Soal (Non-Clickable, sama seperti Mobile) --}}
        <div class="space-y-2">
            <div class="flex items-center gap-1.5">
                @foreach($soals as $index => $soal)
                    <div
                        class="h-2 flex-1 rounded-full transition-all duration-300"
                        :class="{
                            'bg-blue-600 ring-2 ring-blue-200': currentIndex === {{ $index }},
                            'bg-emerald-500': currentIndex > {{ $index }} && questionStatus[{{ $soal->id }}] === 'answered',
                            'bg-rose-400': currentIndex > {{ $index }} && questionStatus[{{ $soal->id }}] === 'timeout',
                            'bg-emerald-400': currentIndex > {{ $index }} && !questionStatus[{{ $soal->id }}],
                            'bg-slate-200': currentIndex < {{ $index }}
                        }"
                    ></div>
                @endforeach
            </div>

            {{-- Bar Waktu Hitung Mundur 60 Detik per Soal --}}
            <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                <div
                    class="h-full rounded-full transition-all duration-1000 ease-linear"
                    :class="questionRemainingSeconds <= 10
                        ? 'bg-rose-500'
                        : (questionRemainingSeconds <= 20 ? 'bg-amber-500' : 'bg-blue-600')"
                    :style="'width: ' + questionTimerPercent() + '%'"
                ></div>
            </div>
        </div>
    </div>

    {{-- Form Submit Kuis --}}
    <form id="quizForm" method="POST" action="{{ route('siswa.kuis.submit', $quiz->id) }}">
        @csrf
        <input type="hidden" name="durasi" id="durasiInput" value="00:00" />
        <input type="hidden" name="arc" value="{{ $selectedArc ?? 'Mudah' }}" />
        <input type="hidden" name="level" value="{{ $selectedLevel ?? 1 }}" />
        <input type="hidden" name="step" value="{{ $selectedStep ?? 1 }}" />

        {{-- Hidden Inputs Jawaban (menjamin seluruh jawaban terkirim meski tombol opsi dikunci) --}}
        @foreach($soals as $soal)
            <input type="hidden" name="jawaban[{{ $soal->id }}]" :value="answers[{{ $soal->id }}] || '-'" />
        @endforeach

        {{-- 2. Area Lembar Pertanyaan (Fokus 1 Soal per Layar, sama seperti Mobile) --}}
        <div x-show="isQuizStarted" x-cloak class="space-y-5">
            @foreach($soals as $index => $soal)
                @php
                    $bobotSoal = (int) ($soal->bobot ?: 10);
                    $pilihanMap = $soal->pilihan_shuffled ?? $soal->pilihan;
                    $displayLetters = ['A', 'B', 'C', 'D', 'E', 'F'];
                @endphp
                <div
                    x-show="currentIndex === {{ $index }}"
                    x-transition:enter="transition ease-out duration-250"
                    x-transition:enter-start="opacity-0 translate-y-3"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    class="bg-white rounded-3xl border p-6 md:p-8 shadow-xs space-y-6 transition-all"
                    :class="getActivePowersForQuestion({{ $soal->id }}).length > 0 ? 'border-blue-300 ring-2 ring-blue-100/80' : 'border-slate-200/90'"
                    style="{{ $index !== 0 ? 'display: none;' : '' }}"
                >
                    {{-- Question Header Badges --}}
                    <div class="flex items-center justify-between gap-2 pb-4 border-b border-slate-100 flex-wrap">
                        <div class="flex items-center gap-2.5">
                            <span class="w-8 h-8 rounded-xl bg-blue-600 text-white font-extrabold text-sm flex items-center justify-center shadow-xs">
                                {{ $index + 1 }}
                            </span>
                            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">
                                Pertanyaan No. {{ $index + 1 }}
                            </span>
                        </div>

                        <div class="flex items-center gap-2 flex-wrap">
                            {{-- Tombol Pintas Gunakan Power pada Soal Ini --}}
                            <button
                                type="button"
                                @click="openPowerPanel()"
                                :disabled="isAnswerLocked || isVerifyingSecondChance || isQuizFinished"
                                class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl font-bold text-xs transition select-none border"
                                :class="(isAnswerLocked || isVerifyingSecondChance || isQuizFinished)
                                    ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed'
                                    : 'bg-[#EFF6FF] hover:bg-blue-100/80 text-[#2563EB] border-blue-200 cursor-pointer'"
                                title="Gunakan item Power pada soal ini (maks 1 Power/soal)"
                            >
                                <i class="fa-solid fa-wand-magic-sparkles text-xs"></i>
                                <span>Gunakan Power</span>
                                <span
                                    class="px-1.5 py-0.2 rounded-md text-[10px] font-black"
                                    :class="(isAnswerLocked || isVerifyingSecondChance || isQuizFinished) ? 'bg-slate-300 text-slate-500' : 'bg-blue-600 text-white'"
                                    x-text="totalPowerRemaining()"
                                ></span>
                            </button>

                            @if($soal->kesulitan)
                                <span class="px-2.5 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider
                                    {{ $soal->kesulitan === 'Mudah' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' :
                                       ($soal->kesulitan === 'Sedang' ? 'bg-amber-50 text-amber-700 border border-amber-200' :
                                       'bg-rose-50 text-rose-700 border border-rose-200') }}">
                                    {{ $soal->kesulitan }}
                                </span>
                            @endif

                            {{-- Badge Bobot Soal (Berubah Dinamis Jika Power Pengganda Skor Aktif) --}}
                            <template x-if="!getQuestionMultiplier({{ $soal->id }})">
                                <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-100">
                                    Bobot: {{ $bobotSoal }} Poin
                                </span>
                            </template>
                            <template x-if="getQuestionMultiplier({{ $soal->id }}) === 'two_x_score'">
                                <span class="px-2.5 py-1 rounded-lg text-[11px] font-extrabold bg-amber-50 text-amber-700 border border-amber-300 flex items-center gap-1 animate-pulse">
                                    <i class="fa-solid fa-bolt text-[10px]"></i>
                                    <span>Bobot 2X: {{ $bobotSoal * 2 }} Poin</span>
                                </span>
                            </template>
                            <template x-if="getQuestionMultiplier({{ $soal->id }}) === 'double_side_knife'">
                                <span class="px-2.5 py-1 rounded-lg text-[11px] font-extrabold bg-rose-50 text-rose-700 border border-rose-300 flex items-center gap-1">
                                    <i class="fa-solid fa-khanda text-[10px]"></i>
                                    <span>Benar +{{ $bobotSoal * 2 }} | Salah -{{ round($bobotSoal * 0.5) }} Poin</span>
                                </span>
                            </template>
                        </div>
                    </div>

                    {{-- BANNER INDIKATOR POWER AKTIF PADA SOAL INI --}}
                    <div
                        x-show="getActivePowersForQuestion({{ $soal->id }}).length > 0"
                        x-cloak
                        x-transition
                        class="p-3.5 rounded-2xl bg-[#EFF6FF] border border-blue-200 space-y-2"
                    >
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#2563EB] flex items-center gap-1.5">
                                <i class="fa-solid fa-wand-magic-sparkles"></i>
                                <span>Efek Power Aktif pada Soal Ini:</span>
                            </span>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <template x-for="actPower in getActivePowersForQuestion({{ $soal->id }})" :key="actPower.id">
                                    <span
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-extrabold border shadow-2xs"
                                        :class="actPower.activePillClass"
                                    >
                                        <i :class="actPower.icon" class="text-[10px]"></i>
                                        <span x-text="actPower.name"></span>
                                    </span>
                                </template>
                            </div>
                        </div>

                        <template x-if="isSecondChanceArmed({{ $soal->id }})">
                            <div class="text-xs font-semibold text-emerald-800 bg-emerald-50/90 border border-emerald-200 rounded-xl px-3 py-2 flex items-center gap-2">
                                <i class="fa-solid fa-shield-heart text-emerald-600"></i>
                                <span><strong>Perisai Second Chance Siaga:</strong> Jika pilihan jawaban pertamamu salah, sistem otomatis menahan kesalahan tersebut dan memberimu kesempatan memilih ulang!</span>
                            </div>
                        </template>

                        <template x-if="isSecondChanceUsed({{ $soal->id }})">
                            <div class="text-xs font-semibold text-emerald-800 bg-emerald-100/80 border border-emerald-300 rounded-xl px-3 py-2 flex items-center gap-2">
                                <i class="fa-solid fa-circle-check text-emerald-600"></i>
                                <span><strong>Second Chance Telah Melindungimu!</strong> Pilihan yang kurang tepat sudah dicoret. Silakan pilih jawaban yang benar!</span>
                            </div>
                        </template>
                    </div>

                    {{-- Question Text --}}
                    <div class="space-y-3">
                        <h3 class="text-base md:text-lg font-bold text-slate-800 leading-relaxed whitespace-pre-line">
                            {{ $soal->pertanyaan }}
                        </h3>

                        {{-- Gambar Soal (jika ada) --}}
                        @if($soal->gambar)
                            <div class="mt-3 overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 max-h-80 flex items-center justify-center p-2">
                                <img
                                    src="{{ asset('storage/' . $soal->gambar) }}"
                                    alt="Gambar Soal {{ $index + 1 }}"
                                    class="max-h-72 w-auto object-contain rounded-xl hover:scale-105 transition-transform cursor-pointer"
                                    onclick="previewImage(this.src)"
                                />
                            </div>
                        @endif

                        {{-- KARTU BANTUAN COMPASS (EFEK PIRATES COMPASS) --}}
                        <div
                            x-show="getQuestionHint({{ $soal->id }})"
                            x-cloak
                            x-transition
                            class="p-4 rounded-2xl bg-teal-50/90 border border-teal-200 text-teal-900 flex items-start gap-3 shadow-2xs"
                        >
                            <div class="w-9 h-9 rounded-xl bg-teal-600 text-white flex items-center justify-center shrink-0 text-sm shadow-xs">
                                <i class="fa-solid fa-compass"></i>
                            </div>
                            <div class="space-y-0.5 text-xs sm:text-sm">
                                <span class="font-extrabold text-teal-800 uppercase tracking-wider text-[11px] block">
                                    Petunjuk Pirates Compass
                                </span>
                                <p class="font-semibold text-teal-900 leading-relaxed" x-text="getQuestionHint({{ $soal->id }})"></p>
                            </div>
                        </div>
                    </div>

                    {{-- Choice Options (Klik Langsung Mengunci Jawaban & Lanjut Otomatis Seperti Mobile) --}}
                    <div class="space-y-3 pt-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-400 uppercase tracking-wider block">
                                Pilih Jawaban (Langsung Terkunci):
                            </span>
                            <template x-if="questionPowerState[{{ $soal->id }}] && questionPowerState[{{ $soal->id }}].eliminatedOptions.length > 0">
                                <span class="text-[11px] font-bold text-indigo-600">
                                    <span x-text="questionPowerState[{{ $soal->id }}].eliminatedOptions.length"></span> Opsi Salah Dieliminasi
                                </span>
                            </template>
                        </div>

                        @if(is_array($pilihanMap) && count($pilihanMap) > 0)
                            <div class="space-y-2.5">
                                @foreach($pilihanMap as $optKey => $optVal)
                                    @php
                                        $optKeyLower = strtolower((string) $optKey);
                                        $displayLetter = $displayLetters[$loop->index] ?? strtoupper((string) $optKey);
                                    @endphp
                                    <button
                                        type="button"
                                        @click="selectOption({{ $soal->id }}, '{{ $optKey }}')"
                                        :disabled="isAnswerLocked || isVerifyingSecondChance || isOptionEliminated({{ $soal->id }}, '{{ $optKeyLower }}')"
                                        class="w-full text-left flex items-center justify-between gap-3.5 p-4 rounded-2xl border-2 transition select-none group"
                                        :class="isOptionEliminated({{ $soal->id }}, '{{ $optKeyLower }}')
                                            ? 'border-slate-200 bg-slate-100/80 opacity-55 cursor-not-allowed'
                                            : (isAnswerLocked && answers[{{ $soal->id }}] === '{{ $optKey }}'
                                                ? 'border-amber-400 bg-amber-50/90 ring-2 ring-amber-200/70 cursor-default'
                                                : (isAnswerLocked
                                                    ? 'border-slate-200/70 bg-slate-50/60 opacity-65 cursor-not-allowed'
                                                    : 'border-slate-200/90 bg-white hover:border-blue-500 hover:bg-blue-50/40 cursor-pointer'))"
                                    >
                                        <div class="flex items-center gap-3.5 min-w-0 flex-1">
                                            {{-- Letter Badge (A, B, C, D) --}}
                                            <span
                                                class="w-9 h-9 rounded-xl border-2 font-extrabold text-xs uppercase flex items-center justify-center shrink-0 transition"
                                                :class="isOptionEliminated({{ $soal->id }}, '{{ $optKeyLower }}')
                                                    ? 'border-slate-300 bg-slate-200 text-slate-400'
                                                    : (isAnswerLocked && answers[{{ $soal->id }}] === '{{ $optKey }}'
                                                        ? 'border-amber-500 bg-amber-500 text-white'
                                                        : 'border-slate-300 text-slate-600 group-hover:border-blue-500 group-hover:text-blue-600')"
                                            >
                                                {{ $displayLetter }}
                                            </span>

                                            <span
                                                class="text-sm font-semibold flex-1 leading-snug"
                                                :class="isOptionEliminated({{ $soal->id }}, '{{ $optKeyLower }}') ? 'line-through text-slate-400' : 'text-slate-700'"
                                            >
                                                {{ $optVal }}
                                            </span>
                                        </div>

                                        {{-- Status Terkunci saat opsi ini dipilih (seperti icon lock_clock kuning di Mobile) --}}
                                        <template x-if="isAnswerLocked && answers[{{ $soal->id }}] === '{{ $optKey }}'">
                                            <span class="px-2.5 py-1 rounded-lg text-[11px] font-extrabold shrink-0 bg-amber-100 text-amber-800 border border-amber-300 flex items-center gap-1.5">
                                                <i class="fa-solid fa-lock text-[10px]"></i>
                                                <span>Terkunci</span>
                                            </span>
                                        </template>

                                        {{-- Badge Keterangan jika Opsi Dieliminasi oleh Power --}}
                                        <template x-if="isOptionEliminated({{ $soal->id }}, '{{ $optKeyLower }}')">
                                            <span
                                                class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold shrink-0 border"
                                                :class="isOptionBlockedBySecondChance({{ $soal->id }}, '{{ $optKeyLower }}')
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                    : 'bg-slate-200/80 text-slate-600 border-slate-300'"
                                                x-text="isOptionBlockedBySecondChance({{ $soal->id }}, '{{ $optKeyLower }}') ? 'Salah • Ditahan Second Chance' : 'Dieliminasi Power'"
                                            ></span>
                                        </template>
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <div class="p-4 rounded-xl bg-slate-50 text-slate-400 text-xs text-center">
                                Pilihan jawaban tidak tersedia.
                            </div>
                        @endif
                    </div>

                    {{-- Footer Status Transisi / Panduan Singkat (Tanpa tombol Sebelumnya/Lompat) --}}
                    <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-3 flex-wrap text-xs">
                        <template x-if="isVerifyingSecondChance">
                            <div class="flex items-center gap-2 text-emerald-700 font-bold">
                                <i class="fa-solid fa-spinner fa-spin"></i>
                                <span>Memverifikasi Perisai Second Chance...</span>
                            </div>
                        </template>

                        <template x-if="!isVerifyingSecondChance && isAnswerLocked">
                            <div class="flex items-center gap-2 font-bold" :class="questionStatus[{{ $soal->id }}] === 'timeout' ? 'text-rose-600' : 'text-blue-600'">
                                <i class="fa-solid fa-circle-notch fa-spin"></i>
                                <span x-text="currentIndex < totalQuestions - 1 ? 'Melanjutkan ke soal berikutnya...' : 'Menyimpan jawaban & menyelesaikan kuis...'"></span>
                            </div>
                        </template>

                        <template x-if="!isVerifyingSecondChance && !isAnswerLocked">
                            <div class="flex items-center gap-2 text-slate-500 font-medium">
                                <i class="fa-solid fa-circle-info text-blue-500"></i>
                                <span>Pilih jawaban sebelum waktu 60 detik habis untuk lanjut ke soal berikutnya.</span>
                            </div>
                        </template>

                        <span class="text-[11px] font-bold text-slate-400">
                            Durasi Total: <span class="font-mono text-slate-600" x-text="formatElapsedTime()">00:00</span>
                        </span>
                    </div>
                </div>
            @endforeach
        </div>
    </form>

</div>
@endsection

@push('scripts')
{{-- Modul Logika Sistem Power (Terintegrasi Backend) --}}
@include('siswa.kuis.partials.power-script')

<script>
function quizPlayer() {
    const powerSystem = window.createLearnPointPowerSystem({
        quizId: {{ $quiz->id }},
        levelKey: '{{ ($selectedArc ?? "Mudah") . "_" . ($selectedLevel ?? 1) }}',
        questionIds: @json($powerQuestionIds),
        questionsMeta: @json($powerQuestionsMeta),
        csrfToken: '{{ csrf_token() }}',
        indexUrl: "{{ route('siswa.kuis.powers.index', $quiz->id) }}",
        useUrl: "{{ route('siswa.kuis.powers.use', $quiz->id) }}",
        secondChanceUrl: "{{ route('siswa.kuis.powers.second-chance', $quiz->id) }}"
    });

    const draftUrl = "{{ route('siswa.kuis.simpan-draft', $quiz->id) }}";
    const showQuizUrl = "{{ route('siswa.kuis.show', $quiz->id) }}";
    const csrfToken = '{{ csrf_token() }}';
    const allQuestionIds = @json($powerQuestionIds);

    return {
        ...powerSystem,
        currentIndex: 0,
        totalQuestions: {{ $soals->count() }},
        answers: {},
        questionStatus: {}, // { [soalId]: 'answered' | 'timeout' }

        // Batas waktu pengerjaan per soal: 60 detik (sama mekanismenya seperti Mobile)
        questionTimeLimitSeconds: 60,
        questionRemainingSeconds: 60,

        // Durasi total berjalan maju & sisa jadwal kuis (jika waktu_selesai diset)
        elapsedSeconds: 0,
        remainingSeconds: {{ $remainingSeconds !== null ? $remainingSeconds : 'null' }},

        // State sesi pengerjaan
        showReadyModal: true,
        showExitModal: false,
        isQuizStarted: false,
        isQuizFinished: false,
        isAnswerLocked: false,
        isVerifyingSecondChance: false,
        isSubmitting: false,
        processedQuestionCount: 0,

        timerInterval: null,
        autoNextTimeout: null,

        initPlayer() {
            this.initPowerBackend();

            // Peringatan browser jika siswa mencoba menutup tab / refresh saat kuis berlangsung
            window.addEventListener('beforeunload', (e) => {
                if (this.isInProgress() && !this.isSubmitting) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
        },

        isInProgress() {
            return this.isQuizStarted && !this.isQuizFinished && this.totalQuestions > 0;
        },

        unansweredCount() {
            return Math.max(0, this.totalQuestions - this.processedQuestionCount);
        },

        // Override openPowerPanel agar hanya bisa dibuka saat soal aktif dan belum terkunci
        openPowerPanel() {
            if (!this.isQuizStarted || this.isQuizFinished || this.isAnswerLocked || this.isVerifyingSecondChance) {
                return;
            }
            this.powerPanelOpen = true;
        },

        startQuiz() {
            if (this.totalQuestions <= 0) return;
            this.showReadyModal = false;
            this.isQuizStarted = true;
            this.isQuizFinished = false;
            this.isAnswerLocked = false;
            this.elapsedSeconds = 0;
            this.questionRemainingSeconds = this.questionTimeLimitSeconds;
            this.resumeTimer();
        },

        resumeTimer() {
            this.pauseTimer();
            this.timerInterval = setInterval(() => {
                if (!this.isQuizStarted || this.isQuizFinished || this.isAnswerLocked || this.isVerifyingSecondChance) {
                    return;
                }

                this.elapsedSeconds++;
                const durasiEl = document.getElementById('durasiInput');
                if (durasiEl) {
                    durasiEl.value = this.formatElapsedTime();
                }

                // Cek batas waktu jadwal kuis (waktu_selesai) jika ada
                if (this.remainingSeconds !== null) {
                    this.remainingSeconds = Math.max(0, this.remainingSeconds - 1);
                    if (this.remainingSeconds <= 0) {
                        this.pauseTimer();
                        this.autoSubmitOnScheduleDeadline();
                        return;
                    }
                }

                // Hitung mundur 60 detik per soal
                if (this.questionRemainingSeconds > 0) {
                    this.questionRemainingSeconds--;
                }

                if (this.questionRemainingSeconds <= 0) {
                    this.handleQuestionTimeUp();
                }
            }, 1000);
        },

        pauseTimer() {
            if (this.timerInterval) {
                clearInterval(this.timerInterval);
                this.timerInterval = null;
            }
        },

        questionTimerPercent() {
            if (this.questionTimeLimitSeconds <= 0) return 0;
            return Math.max(0, Math.min(100, (this.questionRemainingSeconds / this.questionTimeLimitSeconds) * 100));
        },

        formatQuestionCountdown() {
            const safe = Math.max(0, this.questionRemainingSeconds);
            const mins = Math.floor(safe / 60);
            const secs = safe % 60;
            return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
        },

        formatElapsedTime() {
            const mins = Math.floor(this.elapsedSeconds / 60);
            const secs = this.elapsedSeconds % 60;
            return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
        },

        formatRemainingTime() {
            if (this.remainingSeconds === null || this.remainingSeconds <= 0) return '00:00';
            const mins = Math.floor(this.remainingSeconds / 60);
            const secs = this.remainingSeconds % 60;
            return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
        },

        /**
         * Dipanggil saat hitung mundur 60 detik pada soal aktif mencapai 00:00.
         * Soal dianggap salah ('-') lalu otomatis lanjut ke soal berikutnya.
         */
        handleQuestionTimeUp() {
            this.pauseTimer();
            if (!this.isQuizStarted || this.isQuizFinished || this.isAnswerLocked) return;

            this.closePowerPanel();
            const soalId = this.getCurrentSoalId();
            if (soalId) {
                if (!this.answers[soalId]) {
                    this.answers[soalId] = '-';
                }
                this.questionStatus[soalId] = 'timeout';
            }

            this.isAnswerLocked = true;
            this.processedQuestionCount++;

            this.showPowerToast(
                'warning',
                'Waktu Habis!',
                'Batas waktu 60 detik untuk soal ini telah habis. Soal ini dianggap salah.',
                '00:00',
                'fa-solid fa-hourglass-end'
            );

            this.scheduleNextQuestion();
        },

        /**
         * Memilih jawaban pada soal aktif (sama seperti Mobile):
         * - Jika Second Chance aktif & pilihan salah -> ditahan, opsi dicoret, timer dilanjutkan.
         * - Jika valid -> jawaban langsung dikunci dan otomatis lanjut ke soal berikutnya.
         */
        async selectOption(soalId, optionKey) {
            if (
                !this.isQuizStarted ||
                this.isQuizFinished ||
                this.isAnswerLocked ||
                this.isVerifyingSecondChance
            ) {
                return;
            }

            const cleanOpt = String(optionKey).toLowerCase();
            if (this.isOptionEliminated(soalId, cleanOpt)) {
                return;
            }

            this.pauseTimer();

            // Verifikasi Perisai Second Chance ke backend sebelum mengunci jawaban
            if (this.isSecondChanceArmed(soalId)) {
                this.isVerifyingSecondChance = true;
                try {
                    const protectedWrong = await this.verifyAndTriggerSecondChance(soalId, cleanOpt);
                    this.isVerifyingSecondChance = false;
                    if (protectedWrong) {
                        // Kesalahan ditahan Second Chance: lanjutkan timer & izinkan pilih ulang
                        this.resumeTimer();
                        return;
                    }
                } catch (e) {
                    this.isVerifyingSecondChance = false;
                }
            }

            this.closePowerPanel();
            this.answers[soalId] = optionKey;
            this.questionStatus[soalId] = 'answered';
            this.isAnswerLocked = true;
            this.processedQuestionCount++;

            this.persistSessionPowerSummary();
            this.saveDraftInBackground(soalId, optionKey);
            this.scheduleNextQuestion();
        },

        saveDraftInBackground(soalId, optionKey) {
            try {
                fetch(draftUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        jawaban: { [soalId]: optionKey }
                    })
                }).catch(() => {});
            } catch (e) {}
        },

        scheduleNextQuestion() {
            if (this.autoNextTimeout) {
                clearTimeout(this.autoNextTimeout);
            }
            this.autoNextTimeout = setTimeout(() => {
                if (this.isQuizFinished) return;

                if (this.currentIndex < this.totalQuestions - 1) {
                    this.currentIndex++;
                    this.isAnswerLocked = false;
                    this.isVerifyingSecondChance = false;
                    this.questionRemainingSeconds = this.questionTimeLimitSeconds;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    this.resumeTimer();
                } else {
                    this.finishAndSubmitQuiz();
                }
            }, 1350);
        },

        attemptLeaveQuiz() {
            if (!this.isInProgress()) {
                window.location.href = showQuizUrl;
                return;
            }
            this.pauseTimer();
            this.closePowerPanel();
            this.showExitModal = true;
        },

        cancelLeaveQuiz() {
            this.showExitModal = false;
            if (this.isInProgress() && !this.isAnswerLocked && !this.isVerifyingSecondChance) {
                this.resumeTimer();
            }
        },

        forfeitAndSubmitQuiz() {
            this.showExitModal = false;
            this.finishAndSubmitQuiz();
        },

        autoSubmitOnScheduleDeadline() {
            this.isQuizFinished = true;
            this.isAnswerLocked = true;
            this.closePowerPanel();
            this.fillUnansweredWithDash();
            this.persistSessionPowerSummary();

            Swal.fire({
                title: 'Waktu Kuis Berakhir!',
                text: 'Batas jadwal pengerjaan kuis telah tercapai. Jawaban kamu akan otomatis dikumpulkan.',
                icon: 'warning',
                timer: 2500,
                showConfirmButton: false,
                allowOutsideClick: false
            }).then(() => {
                this.submitQuizForm();
            });
        },

        finishAndSubmitQuiz() {
            this.pauseTimer();
            if (this.autoNextTimeout) {
                clearTimeout(this.autoNextTimeout);
                this.autoNextTimeout = null;
            }
            this.isQuizFinished = true;
            this.isAnswerLocked = true;
            this.closePowerPanel();
            this.fillUnansweredWithDash();
            this.persistSessionPowerSummary();
            this.submitQuizForm();
        },

        fillUnansweredWithDash() {
            allQuestionIds.forEach((id) => {
                if (!this.answers[id]) {
                    this.answers[id] = '-';
                }
            });
        },

        submitQuizForm() {
            if (this.isSubmitting) return;
            this.isSubmitting = true;

            const durasiEl = document.getElementById('durasiInput');
            if (durasiEl) {
                durasiEl.value = this.formatElapsedTime();
            }

            // Pastikan DOM hidden input tersinkronisasi oleh Alpine sebelum submit
            this.$nextTick(() => {
                document.getElementById('quizForm').submit();
            });
        }
    };
}

function previewImage(src) {
    Swal.fire({
        imageUrl: src,
        imageAlt: 'Preview Gambar Soal',
        showCloseButton: true,
        showConfirmButton: false,
        width: 'auto'
    });
}
</script>
@endpush
