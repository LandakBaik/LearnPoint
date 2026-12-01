@extends('layouts.siswa')

@section('title', 'Tautkan Email Google - LearnPoint')

@section('content')
@php
    $activeDestination = $pendingOtp?->destination ?? session('email_link_address');
    $showOtpStep = ! $user->siswa?->email_google_verified_at && ($pendingOtp !== null || session('email_link_sent'));
    $initialCooldown = (int) ($resendCooldown ?? 0);
@endphp

<div class="max-w-xl mx-auto space-y-6">
    <a href="{{ route('profile.show') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-600 hover:text-blue-700 transition">
        <i class="fa-solid fa-arrow-left"></i>
        <span>Kembali ke Profil</span>
    </a>

    <div class="bg-white p-6 sm:p-8 rounded-3xl border border-slate-200 shadow-sm">
        <div class="text-center mb-7">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center">
                <i class="fa-regular fa-envelope text-2xl"></i>
            </div>
            <h1 class="text-xl font-extrabold text-slate-900 mt-4">Tautkan Email Google</h1>
            <p class="text-sm text-slate-500 mt-2">
                Opsional. Email ini dipakai untuk menerima kode OTP saat lupa kata sandi.
            </p>
        </div>

        @if($user->siswa?->email_google_verified_at)
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm space-y-1">
                <div class="flex items-center gap-2 font-bold">
                    <i class="fa-solid fa-circle-check text-emerald-600"></i>
                    <span>Email Google Tertaut</span>
                </div>
                <p><strong>{{ $user->siswa->email_google }}</strong></p>
                <p class="text-emerald-700 text-xs">
                    Terverifikasi pada {{ $user->siswa->email_google_verified_at->locale('id')->translatedFormat('d F Y, H:i') }} dan siap digunakan untuk reset password.
                </p>
            </div>
        @elseif($showOtpStep && $activeDestination)
            <div class="mb-5 p-4 rounded-2xl bg-blue-50/80 border border-blue-200 text-blue-900 text-sm space-y-1">
                <p class="font-semibold">
                    Kode OTP 6 digit telah dikirim ke:
                </p>
                <p class="font-bold break-all">{{ $activeDestination }}</p>
                <p class="text-xs text-blue-700">
                    Jika belum terlihat di Kotak Masuk, silakan periksa folder <strong>Spam / Promosi</strong>. Kode berlaku 10 menit.
                </p>
            </div>

            <form action="{{ route('profile.google-email.verify') }}" method="POST" class="space-y-5" x-data="{ submitting: false }" @submit="submitting = true">
                @csrf
                <div>
                    <label for="otp" class="block text-sm font-bold text-slate-700 mb-2">Kode OTP 6 Digit</label>
                    <input
                        id="otp"
                        name="otp"
                        type="text"
                        inputmode="numeric"
                        pattern="[0-9]{6}"
                        maxlength="6"
                        autocomplete="one-time-code"
                        required
                        autofocus
                        value="{{ old('otp') }}"
                        class="w-full px-4 py-3 rounded-2xl border @error('otp') border-rose-400 @else border-slate-200 @enderror text-center tracking-[0.5em] text-lg font-bold"
                        placeholder="000000"
                    >
                    @error('otp')
                        <p class="text-xs text-rose-600 mt-2 font-medium">{{ $message }}</p>
                    @enderror
                </div>

                <button
                    type="submit"
                    :disabled="submitting"
                    class="w-full py-3 rounded-2xl bg-blue-600 hover:bg-blue-700 disabled:opacity-60 disabled:cursor-not-allowed text-white font-bold transition"
                >
                    <span x-show="!submitting">Verifikasi dan Tautkan</span>
                    <span x-show="submitting" x-cloak>Memverifikasi...</span>
                </button>
            </form>

            <div
                class="mt-4 pt-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-sm"
                x-data="{
                    cooldown: {{ $initialCooldown }},
                    resending: false,
                    init() {
                        if (this.cooldown > 0) {
                            const timer = setInterval(() => {
                                this.cooldown--;
                                if (this.cooldown <= 0) clearInterval(timer);
                            }, 1000);
                        }
                    }
                }"
            >
                <form action="{{ route('profile.google-email.request') }}" method="POST" @submit="resending = true">
                    @csrf
                    <input type="hidden" name="email_google" value="{{ $activeDestination }}">
                    <button
                        type="submit"
                        :disabled="cooldown > 0 || resending"
                        class="text-blue-600 hover:text-blue-700 disabled:text-slate-400 disabled:cursor-not-allowed font-semibold transition"
                    >
                        <span x-show="!resending && cooldown === 0">Kirim ulang kode OTP</span>
                        <span x-show="!resending && cooldown > 0" x-cloak x-text="'Kirim ulang dalam ' + cooldown + ' detik'"></span>
                        <span x-show="resending" x-cloak>Mengirim ulang...</span>
                    </button>
                </form>

                <form action="{{ route('profile.google-email.cancel') }}" method="POST">
                    @csrf
                    <button type="submit" class="text-slate-500 hover:text-slate-700 font-semibold transition">
                        Ganti alamat email
                    </button>
                </form>
            </div>
        @else
            <form action="{{ route('profile.google-email.request') }}" method="POST" class="space-y-5" x-data="{ submitting: false }" @submit="submitting = true">
                @csrf
                <div>
                    <label for="email_google" class="block text-sm font-bold text-slate-700 mb-2">Alamat Email Google</label>
                    <input
                        id="email_google"
                        type="email"
                        name="email_google"
                        required
                        autocomplete="email"
                        value="{{ old('email_google') }}"
                        placeholder="nama@gmail.com"
                        class="w-full px-4 py-3 rounded-2xl border @error('email_google') border-rose-400 @else border-slate-200 @enderror"
                    >
                    @error('email_google')
                        <p class="text-xs text-rose-600 mt-2 font-medium">{{ $message }}</p>
                    @enderror
                </div>

                <button
                    type="submit"
                    :disabled="submitting"
                    class="w-full py-3 rounded-2xl bg-blue-600 hover:bg-blue-700 disabled:opacity-60 disabled:cursor-not-allowed text-white font-bold transition"
                >
                    <span x-show="!submitting">Kirim Kode Verifikasi</span>
                    <span x-show="submitting" x-cloak>Mengirim Kode OTP...</span>
                </button>
            </form>
        @endif
    </div>
</div>
@endsection
