@extends('layouts.siswa')

@section('title', 'Tautkan Email Google - LearnPoint')

@section('content')
@php
    $isVerified = (bool) ($user->siswa?->email_google_verified_at && $user->siswa?->email_google);
    $activeDestination = $pendingOtp?->destination ?? session('email_link_address');
    $showOtpStep = ($pendingOtp !== null || session('email_link_sent')) && ! empty($activeDestination);
    $isChangingPending = $pendingOtp?->purpose === 'email_change' || ($isVerified && $showOtpStep);
    $initialCooldown = (int) ($resendCooldown ?? 0);
    $hasChangeCooldown = $isVerified && ($changeCooldownSeconds ?? 0) > 0;
    $openChangeFormDefault = $errors->has('current_password') || $errors->has('email_google') || old('email_google');
@endphp

<div class="max-w-xl mx-auto space-y-6">
    <a href="{{ route('profile.show') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-600 hover:text-blue-700 transition">
        <i class="fa-solid fa-arrow-left"></i>
        <span>Kembali ke Profil</span>
    </a>

    <div class="bg-white p-6 sm:p-8 rounded-3xl border border-slate-200 shadow-sm space-y-6">
        <div class="text-center">
            <div class="w-14 h-14 mx-auto rounded-2xl {{ $isVerified ? 'bg-emerald-50 text-emerald-600' : 'bg-blue-50 text-blue-600' }} flex items-center justify-center">
                <i class="fa-regular {{ $isVerified ? 'fa-circle-check' : 'fa-envelope' }} text-2xl"></i>
            </div>
            <h1 class="text-xl font-extrabold text-slate-900 mt-4">
                {{ $isVerified ? 'Email Google Pemulihan' : 'Tautkan Email Google' }}
            </h1>
            <p class="text-sm text-slate-500 mt-2">
                Opsional. Email ini dipakai untuk menerima kode OTP saat lupa kata sandi.
            </p>
        </div>

        @if($isVerified)
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm space-y-1">
                <div class="flex items-center gap-2 font-bold">
                    <i class="fa-solid fa-circle-check text-emerald-600"></i>
                    <span>Email Google Aktif Saat Ini</span>
                </div>
                <p class="font-bold text-emerald-950 break-all">{{ $user->siswa->email_google }}</p>
                <p class="text-emerald-700 text-xs">
                    Terverifikasi pada {{ $user->siswa->email_google_verified_at->locale('id')->translatedFormat('d F Y, H:i') }} WIB dan siap digunakan untuk reset password.
                </p>
            </div>
        @endif

        @if($showOtpStep)
            <div class="p-4 rounded-2xl bg-blue-50/80 border border-blue-200 text-blue-900 text-sm space-y-1">
                <p class="font-semibold">
                    {{ $isChangingPending ? 'Kode OTP ganti email 6 digit telah dikirim ke email baru:' : 'Kode OTP 6 digit telah dikirim ke:' }}
                </p>
                <p class="font-bold break-all">{{ $activeDestination }}</p>
                <p class="text-xs text-blue-700">
                    Jika belum terlihat di Kotak Masuk, silakan periksa folder <strong>Spam / Promosi</strong>. Kode berlaku 10 menit.
                    @if($isChangingPending)
                        Selama belum diverifikasi, email lama tetap aktif.
                    @endif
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
                    <span x-show="!submitting">{{ $isChangingPending ? 'Verifikasi & Ganti Email' : 'Verifikasi dan Tautkan' }}</span>
                    <span x-show="submitting" x-cloak>Memverifikasi...</span>
                </button>
            </form>

            <div
                class="pt-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-sm"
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
                        {{ $isChangingPending ? 'Batalkan pergantian' : 'Ganti alamat email' }}
                    </button>
                </form>
            </div>
        @elseif($isVerified)
            @if($hasChangeCooldown)
                <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-sm space-y-1">
                    <div class="flex items-center gap-2 font-bold">
                        <i class="fa-regular fa-clock text-amber-600"></i>
                        <span>Batas Ganti Email (1x per 14 Hari)</span>
                    </div>
                    <p class="text-xs text-amber-800 leading-relaxed">
                        Anda baru saja mengganti email Google. Anda dapat mengganti email lagi dalam <strong>{{ $changeCooldownLabel }}</strong>
                        @if($changeCooldownEndsAt)
                            (pada {{ $changeCooldownEndsAt->locale('id')->translatedFormat('d F Y, H:i') }} WIB).
                        @endif
                        Jika mendesak, silakan hubungi Administrator / Tata Usaha sekolah.
                    </p>
                </div>
            @else
                <div x-data="{ showChangeForm: @js((bool) $openChangeFormDefault), showPass: false, submitting: false }" class="space-y-4">
                    <button
                        type="button"
                        x-show="!showChangeForm"
                        @click="showChangeForm = true"
                        class="w-full py-3 rounded-2xl border border-blue-200 bg-blue-50/50 hover:bg-blue-50 text-blue-700 font-bold text-sm transition inline-flex items-center justify-center gap-2"
                    >
                        <i class="fa-solid fa-arrows-rotate text-xs"></i>
                        <span>Ganti Email Google</span>
                    </button>

                    <form
                        x-show="showChangeForm"
                        x-cloak
                        action="{{ route('profile.google-email.request') }}"
                        method="POST"
                        class="space-y-4 p-5 rounded-2xl bg-slate-50/80 border border-slate-200"
                        @submit="submitting = true"
                    >
                        @csrf
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-extrabold text-slate-800">Ganti Email Google Pemulihan</h2>
                            <button type="button" @click="showChangeForm = false" class="text-xs font-semibold text-slate-400 hover:text-slate-600">
                                Batal
                            </button>
                        </div>
                        <p class="text-xs text-slate-500 leading-relaxed">
                            Demi keamanan, masukkan kata sandi akun LearnPoint Anda saat ini dan verifikasi OTP pada email Google baru. Perubahan email dibatasi maksimal 1x per 14 hari (2 minggu).
                        </p>

                        <div>
                            <label for="current_password" class="block text-xs font-bold text-slate-700 mb-1.5">Kata Sandi Akun Saat Ini</label>
                            <div class="relative">
                                <input
                                    id="current_password"
                                    :type="showPass ? 'text' : 'password'"
                                    name="current_password"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Masukkan kata sandi saat ini"
                                    class="w-full px-4 py-2.5 pr-11 rounded-xl border bg-white text-sm @error('current_password') border-rose-400 @else border-slate-200 @enderror"
                                >
                                <button
                                    type="button"
                                    @click="showPass = !showPass"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                    aria-label="Tampilkan kata sandi"
                                >
                                    <i class="fa-regular" :class="showPass ? 'fa-eye-slash' : 'fa-eye'"></i>
                                </button>
                            </div>
                            @error('current_password')
                                <p class="text-xs text-rose-600 mt-1.5 font-medium">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="email_google" class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Email Google Baru</label>
                            <input
                                id="email_google"
                                type="email"
                                name="email_google"
                                required
                                autocomplete="email"
                                value="{{ old('email_google') }}"
                                placeholder="emailbaru@gmail.com"
                                class="w-full px-4 py-2.5 rounded-xl border bg-white text-sm @error('email_google') border-rose-400 @else border-slate-200 @enderror"
                            >
                            @error('email_google')
                                <p class="text-xs text-rose-600 mt-1.5 font-medium">{{ $message }}</p>
                            @enderror
                        </div>

                        <button
                            type="submit"
                            :disabled="submitting"
                            class="w-full py-3 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-60 disabled:cursor-not-allowed text-white font-bold text-sm transition"
                        >
                            <span x-show="!submitting">Kirim Kode OTP ke Email Baru</span>
                            <span x-show="submitting" x-cloak>Mengirim Kode OTP...</span>
                        </button>
                    </form>
                </div>
            @endif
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
