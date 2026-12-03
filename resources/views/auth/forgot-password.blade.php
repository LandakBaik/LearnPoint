<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Kata Sandi - LearnPoint SMP</title>
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/logo_web_learnpoint_white.png') }}?v=2">
    <link rel="icon" type="image/png" href="{{ asset('images/logo_web_learnpoint_white.png') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('images/logo_web_learnpoint_white.png') }}?v=2">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" rel="stylesheet">

    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    colors: {
                        "surface-container": "#e5eeff",
                        "primary-fixed-dim": "#c0c1ff",
                        "secondary-fixed-dim": "#b4c5ff",
                        "on-secondary": "#ffffff",
                        "on-error-container": "#93000a",
                        "primary-fixed": "#e1e0ff",
                        "surface-tint": "#4242ed",
                        "error-container": "#ffdad6",
                        "surface": "#f8f9ff",
                        "on-surface": "#0b1c30",
                        "tertiary-container": "#00668b",
                        "on-tertiary": "#ffffff",
                        "on-primary-fixed-variant": "#251ed7",
                        "inverse-primary": "#c0c1ff",
                        "tertiary-fixed": "#c4e7ff",
                        "error": "#ba1a1a",
                        "surface-bright": "#f8f9ff",
                        "surface-container-high": "#dce9ff",
                        "background": "#f8f9ff",
                        "on-error": "#ffffff",
                        "outline-variant": "#e2e6f0",
                        "surface-container-lowest": "#ffffff",
                        "on-primary": "#ffffff",
                        "primary": "#261fd7",
                        "on-secondary-fixed": "#00174b",
                        "on-tertiary-fixed": "#001e2c",
                        "surface-container-highest": "#d3e4fe",
                        "on-primary-container": "#d6d6ff",
                        "primary-container": "#4343ee",
                        "tertiary-fixed-dim": "#7bd0ff",
                        "on-secondary-container": "#fefcff",
                        "on-primary-fixed": "#06006c",
                        "on-surface-variant": "#5a6578",
                        "secondary-container": "#316bf3",
                        "surface-dim": "#cbdbf5",
                        "secondary": "#0051d5",
                        "secondary-fixed": "#dbe1ff",
                        "on-background": "#0b1c30",
                        "tertiary": "#004d6a",
                        "outline": "#8a94a6",
                        "surface-container-low": "#f4f7fc",
                        "surface-variant": "#edf2fb"
                    },
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'sans-serif'],
                    },
                    boxShadow: {
                        xs: '0 1px 2px 0 rgba(11, 28, 48, 0.05)',
                    },
                    backdropBlur: {
                        xs: '2px',
                    }
                }
            }
        };
    </script>

    <style>
        html, body {
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
        body {
            overscroll-behavior: none;
        }
        [x-cloak] {
            display: none !important;
        }
        ::-webkit-scrollbar {
            display: none;
        }
    </style>
</head>
<body class="bg-background text-on-surface min-h-screen flex flex-col justify-between antialiased relative overflow-x-hidden selection:bg-primary/10 selection:text-primary">
    <!-- Animated GIF Background -->
    <div class="fixed inset-0 pointer-events-none overflow-hidden z-0">
        <div
            class="absolute inset-0 bg-cover bg-center bg-no-repeat opacity-55"
            style="background-image: url('{{ asset('images/latar-elearning-sekolah.gif') }}');"
        ></div>
        <div class="absolute inset-0 bg-[radial-gradient(circle_at_center,rgba(248,249,255,0.45)_0%,rgba(248,249,255,0.08)_55%,rgba(248,249,255,0.18)_100%)]"></div>
    </div>

    <!-- Top Header Bar -->
    <header class="w-full relative z-10 px-5 sm:px-10 py-4 sm:py-5 flex items-center justify-between">
        <a href="{{ route('login') }}" class="flex items-center gap-2.5 bg-white/85 backdrop-blur-md pl-2 pr-3.5 py-1.5 rounded-2xl border border-primary/10 shadow-[0_4px_16px_-4px_rgba(67,67,238,0.10)] hover:bg-white transition">
            <img src="{{ asset('images/logo_web_learnpoint.png') }}" alt="Logo LearnPoint" class="w-9 h-9 rounded-full object-contain shrink-0 shadow-sm">
            <div class="flex flex-col">
                <span class="font-bold text-[15px] tracking-tight text-on-surface leading-tight">LearnPoint</span>
                <span class="text-[10px] font-semibold uppercase tracking-wider text-primary">Portal Belajar SMP</span>
            </div>
        </a>
        <div class="flex items-center gap-2 text-[12px] font-medium text-on-surface-variant bg-white/85 backdrop-blur-md px-3.5 py-1.5 rounded-full border border-primary/10 shadow-[0_4px_16px_-4px_rgba(67,67,238,0.08)]">
            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
            <span class="hidden sm:inline">Tahun Ajaran {{ $tahunAjaran ?? '2025/2026' }}</span>
            <span class="sm:hidden">{{ $tahunAjaran ?? '2025/2026' }}</span>
        </div>
    </header>

    <!-- Main Center Content -->
    <main class="relative z-10 flex-1 flex items-center justify-center px-4 sm:px-6 py-4 sm:py-8">
        <div class="w-full max-w-[440px] space-y-4">
            <!-- 3-Step Progress Indicator -->
            <div class="grid grid-cols-3 gap-2 bg-white/85 backdrop-blur-md p-1.5 rounded-2xl border border-primary/10 shadow-[0_4px_16px_-4px_rgba(67,67,238,0.08)]">
                @foreach([1 => '1. NIS', 2 => '2. OTP', 3 => '3. Sandi Baru'] as $idx => $label)
                    <div class="py-2 rounded-xl text-center text-xs font-bold transition-all
                        {{ $step === $idx
                            ? 'bg-gradient-to-r from-primary to-primary-container text-white shadow-sm shadow-primary/25'
                            : ($step > $idx
                                ? 'bg-primary-fixed/70 text-primary'
                                : 'text-outline') }}">
                        {{ $label }}
                    </div>
                @endforeach
            </div>

            <div class="bg-white/95 backdrop-blur-xl rounded-2xl sm:rounded-3xl border border-primary/12 shadow-[0_24px_60px_-14px_rgba(67,67,238,0.16),0_2px_8px_rgba(11,28,48,0.04)] p-7 sm:p-9 transition-all">
                <!-- Header Text inside Card -->
                <div class="text-center mb-6">
                    <div class="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-primary-fixed/60 text-primary mb-4 border border-primary/15 shadow-xs">
                        <span class="material-symbols-outlined text-[25px]">
                            @if($step === 1)
                                badge
                            @elseif($step === 2)
                                mark_email_read
                            @else
                                lock_reset
                            @endif
                        </span>
                    </div>
                    <h1 class="text-2xl sm:text-[25px] font-bold text-on-surface tracking-tight mb-1.5">
                        @if($step === 1)
                            Lupa Kata Sandi
                        @elseif($step === 2)
                            Verifikasi Kode OTP
                        @else
                            Buat Kata Sandi Baru
                        @endif
                    </h1>
                    <p class="text-[13.5px] text-on-surface-variant leading-relaxed">
                        @if($step === 1)
                            Khusus akun siswa yang sudah menautkan Email Google. Masukkan NIS atau Email Google Anda untuk menerima kode OTP.
                        @elseif($step === 2)
                            Masukkan kode OTP 6 digit yang telah dikirim ke email Google Anda untuk melanjutkan.
                        @else
                            Kode OTP terverifikasi. Silakan buat kata sandi baru lalu masuk kembali.
                        @endif
                    </p>
                </div>

                @if (session('status'))
                    <div class="mb-5 flex items-start gap-2.5 rounded-xl bg-emerald-50 border border-emerald-200/80 px-3.5 py-3 text-xs text-emerald-800">
                        <span class="material-symbols-outlined text-[18px] text-emerald-600 shrink-0 mt-0.5">check_circle</span>
                        <p class="leading-relaxed">{{ session('status') }}</p>
                    </div>
                @endif

                @if (session('warning'))
                    <div class="mb-5 flex items-start gap-2.5 rounded-xl bg-amber-50 border border-amber-200/80 px-3.5 py-3 text-xs text-amber-800">
                        <span class="material-symbols-outlined text-[18px] text-amber-600 shrink-0 mt-0.5">schedule</span>
                        <p class="leading-relaxed">{{ session('warning') }}</p>
                    </div>
                @endif

                @if (session('error'))
                    <div class="mb-5 flex items-start gap-2.5 rounded-xl bg-rose-50 border border-rose-200/80 px-3.5 py-3 text-xs text-rose-800">
                        <span class="material-symbols-outlined text-[18px] text-rose-600 shrink-0 mt-0.5">error</span>
                        <p class="leading-relaxed">{{ session('error') }}</p>
                    </div>
                @endif

                @if ($step === 2)
                    <!-- Step 2: Verify OTP Only -->
                    <div class="mb-5 rounded-xl bg-surface-container-low border border-primary/15 px-4 py-3 text-xs text-on-surface-variant space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <span>Akun NIS:</span>
                            <span class="font-bold text-on-surface">{{ $resetNis }}</span>
                        </div>
                        @if($resetDestination)
                            <div class="flex items-center justify-between gap-2">
                                <span>Email Tujuan:</span>
                                <span class="font-bold text-primary">{{ $resetDestination }}</span>
                            </div>
                        @endif
                        <p class="text-[11px] text-on-surface-variant/90 pt-1">
                            Jika email belum masuk di Kotak Masuk, cek folder <strong>Spam / Promosi</strong>. Kode berlaku 10 menit.
                        </p>
                    </div>

                    <form
                        method="POST"
                        action="{{ route('password.otp.verify') }}"
                        class="space-y-4"
                        x-data="{ isSubmitting: false }"
                        @submit="if (isSubmitting) { $event.preventDefault(); return; } isSubmitting = true"
                        @pageshow.window="if ($event.persisted) isSubmitting = false"
                    >
                        @csrf

                        <div>
                            <label class="block text-xs font-semibold text-on-surface-variant mb-1.5 uppercase tracking-wider" for="otp">
                                Kode OTP 6 Digit
                            </label>
                            <div class="relative flex items-center group">
                                <span class="absolute left-3.5 material-symbols-outlined text-[20px] pointer-events-none transition-colors @error('otp') text-error @else text-outline group-focus-within:text-primary @enderror">
                                    pin
                                </span>
                                <input
                                    id="otp"
                                    name="otp"
                                    type="text"
                                    inputmode="numeric"
                                    pattern="[0-9]{6}"
                                    maxlength="6"
                                    autocomplete="one-time-code"
                                    value="{{ old('otp') }}"
                                    placeholder="000000"
                                    required
                                    autofocus
                                    class="w-full h-11 pl-11 pr-4 bg-surface-container-low/70 border rounded-xl text-base font-bold tracking-[0.45em] text-center text-on-surface placeholder:text-outline transition-all duration-150 focus:bg-white outline-none @error('otp') border-error/80 focus:border-error focus:ring-2 focus:ring-error/15 @else border-outline-variant/80 focus:border-primary focus:ring-2 focus:ring-primary/10 @enderror"
                                >
                            </div>
                            @error('otp')
                                <p class="mt-1.5 flex items-start gap-1.5 text-xs text-error leading-relaxed">
                                    <span class="material-symbols-outlined text-[15px] shrink-0 mt-0.5">error</span>
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </div>

                        <button
                            type="submit"
                            :disabled="isSubmitting"
                            class="w-full h-11 mt-2 bg-gradient-to-r from-primary to-primary-container hover:from-primary-container hover:to-secondary-container active:scale-[0.99] disabled:opacity-75 disabled:cursor-not-allowed text-white text-sm font-semibold rounded-xl flex items-center justify-center gap-2 shadow-[0_8px_20px_-4px_rgba(67,67,238,0.42)] transition-all duration-150"
                        >
                            <template x-if="!isSubmitting">
                                <span class="inline-flex items-center gap-2">
                                    <span>Verifikasi Kode OTP</span>
                                    <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                                </span>
                            </template>
                            <template x-if="isSubmitting">
                                <span class="inline-flex items-center gap-2">
                                    <span class="material-symbols-outlined animate-spin text-[18px]">progress_activity</span>
                                    <span>Memverifikasi OTP...</span>
                                </span>
                            </template>
                        </button>
                    </form>

                    <!-- Resend & Switch Account Actions -->
                    <div
                        class="mt-5 pt-4 border-t border-outline-variant/50 flex items-center justify-between gap-2 text-xs"
                        x-data="{
                            cooldown: {{ (int) ($resendCooldown ?? 0) }},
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
                        <form method="POST" action="{{ route('password.otp.send') }}" @submit="resending = true">
                            @csrf
                            <input type="hidden" name="identifier" value="{{ $resetNis }}">
                            <button
                                type="submit"
                                :disabled="cooldown > 0 || resending"
                                class="font-semibold text-primary hover:text-primary-container disabled:text-outline disabled:cursor-not-allowed transition-colors"
                            >
                                <span x-show="!resending && cooldown === 0">Kirim ulang kode OTP</span>
                                <span x-show="!resending && cooldown > 0" x-cloak x-text="'Kirim ulang (' + cooldown + ' dtk)'"></span>
                                <span x-show="resending" x-cloak>Mengirim ulang...</span>
                            </button>
                        </form>

                        <form method="POST" action="{{ route('password.otp.cancel') }}">
                            @csrf
                            <button type="submit" class="font-medium text-on-surface-variant hover:text-on-surface transition-colors">
                                Ganti NIS / Email
                            </button>
                        </form>
                    </div>
                @elseif ($step === 3)
                    <!-- Step 3: Set New Password Only -->
                    <div class="mb-5 flex items-center gap-2.5 rounded-xl bg-emerald-50/80 border border-emerald-200/80 px-3.5 py-3 text-xs text-emerald-800">
                        <span class="material-symbols-outlined text-[18px] text-emerald-600 shrink-0">verified</span>
                        <p class="leading-relaxed">
                            OTP terverifikasi untuk NIS <strong>{{ $resetNis }}</strong>. Buat kata sandi baru Anda di bawah ini.
                        </p>
                    </div>

                    <form
                        method="POST"
                        action="{{ route('password.reset.submit') }}"
                        class="space-y-4"
                        x-data="{ showPassword: false, showConfirm: false, isSubmitting: false }"
                        @submit="if (isSubmitting) { $event.preventDefault(); return; } isSubmitting = true"
                        @pageshow.window="if ($event.persisted) isSubmitting = false"
                    >
                        @csrf

                        <!-- New Password -->
                        <div>
                            <label class="block text-xs font-semibold text-on-surface-variant mb-1.5 uppercase tracking-wider" for="password">
                                Kata Sandi Baru
                            </label>
                            <div class="relative flex items-center group">
                                <span class="absolute left-3.5 material-symbols-outlined text-[20px] pointer-events-none transition-colors @error('password') text-error @else text-outline group-focus-within:text-primary @enderror">
                                    lock
                                </span>
                                <input
                                    id="password"
                                    name="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    placeholder="Minimal 8 karakter"
                                    required
                                    autofocus
                                    minlength="8"
                                    autocomplete="new-password"
                                    class="w-full h-11 pl-11 pr-11 bg-surface-container-low/70 border rounded-xl text-sm text-on-surface placeholder:text-outline transition-all duration-150 focus:bg-white outline-none @error('password') border-error/80 focus:border-error focus:ring-2 focus:ring-error/15 @else border-outline-variant/80 focus:border-primary focus:ring-2 focus:ring-primary/10 @enderror"
                                >
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    aria-label="Tampilkan atau sembunyikan kata sandi baru"
                                    class="absolute right-3 text-outline hover:text-on-surface transition-colors p-1 flex items-center justify-center focus:outline-none"
                                >
                                    <span class="material-symbols-outlined text-[19px]" x-text="showPassword ? 'visibility_off' : 'visibility'">visibility</span>
                                </button>
                            </div>
                            @error('password')
                                <p class="mt-1.5 flex items-start gap-1.5 text-xs text-error leading-relaxed">
                                    <span class="material-symbols-outlined text-[15px] shrink-0 mt-0.5">error</span>
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </div>

                        <!-- Confirm Password -->
                        <div>
                            <label class="block text-xs font-semibold text-on-surface-variant mb-1.5 uppercase tracking-wider" for="password_confirmation">
                                Konfirmasi Kata Sandi Baru
                            </label>
                            <div class="relative flex items-center group">
                                <span class="absolute left-3.5 material-symbols-outlined text-[20px] pointer-events-none transition-colors text-outline group-focus-within:text-primary">
                                    verified_user
                                </span>
                                <input
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    :type="showConfirm ? 'text' : 'password'"
                                    placeholder="Ulangi kata sandi baru"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                    class="w-full h-11 pl-11 pr-11 bg-surface-container-low/70 border border-outline-variant/80 rounded-xl text-sm text-on-surface placeholder:text-outline transition-all duration-150 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/10 outline-none"
                                >
                                <button
                                    type="button"
                                    @click="showConfirm = !showConfirm"
                                    aria-label="Tampilkan atau sembunyikan konfirmasi kata sandi"
                                    class="absolute right-3 text-outline hover:text-on-surface transition-colors p-1 flex items-center justify-center focus:outline-none"
                                >
                                    <span class="material-symbols-outlined text-[19px]" x-text="showConfirm ? 'visibility_off' : 'visibility'">visibility</span>
                                </button>
                            </div>
                        </div>

                        <button
                            type="submit"
                            :disabled="isSubmitting"
                            class="w-full h-11 mt-2 bg-gradient-to-r from-primary to-primary-container hover:from-primary-container hover:to-secondary-container active:scale-[0.99] disabled:opacity-75 disabled:cursor-not-allowed text-white text-sm font-semibold rounded-xl flex items-center justify-center gap-2 shadow-[0_8px_20px_-4px_rgba(67,67,238,0.42)] transition-all duration-150"
                        >
                            <template x-if="!isSubmitting">
                                <span class="inline-flex items-center gap-2">
                                    <span>Simpan Kata Sandi Baru</span>
                                    <span class="material-symbols-outlined text-[18px]">check</span>
                                </span>
                            </template>
                            <template x-if="isSubmitting">
                                <span class="inline-flex items-center gap-2">
                                    <span class="material-symbols-outlined animate-spin text-[18px]">progress_activity</span>
                                    <span>Menyimpan...</span>
                                </span>
                            </template>
                        </button>
                    </form>

                    <div class="mt-4 text-center">
                        <form method="POST" action="{{ route('password.otp.cancel') }}">
                            @csrf
                            <button type="submit" class="text-xs font-medium text-on-surface-variant hover:text-on-surface transition-colors">
                                Batalkan proses reset
                            </button>
                        </form>
                    </div>
                @else
                    <!-- Step 1: Input NIS or Linked Google Email -->
                    <form
                        method="POST"
                        action="{{ route('password.otp.send') }}"
                        class="space-y-4"
                        x-data="{ isSubmitting: false }"
                        @submit="if (isSubmitting) { $event.preventDefault(); return; } isSubmitting = true"
                        @pageshow.window="if ($event.persisted) isSubmitting = false"
                    >
                        @csrf

                        <div>
                            <label class="block text-xs font-semibold text-on-surface-variant mb-1.5 uppercase tracking-wider" for="identifier">
                                NIS Siswa atau Email Google Tertaut
                            </label>
                            <div class="relative flex items-center group">
                                <span class="absolute left-3.5 material-symbols-outlined text-[20px] pointer-events-none transition-colors @error('identifier') text-error @else text-outline group-focus-within:text-primary @enderror">
                                    badge
                                </span>
                                <input
                                    id="identifier"
                                    name="identifier"
                                    type="text"
                                    value="{{ old('identifier') }}"
                                    placeholder="Contoh: 1234 atau nama@gmail.com"
                                    required
                                    autofocus
                                    class="w-full h-11 pl-11 pr-4 bg-surface-container-low/70 border rounded-xl text-sm text-on-surface placeholder:text-outline transition-all duration-150 focus:bg-white outline-none @error('identifier') border-error/80 focus:border-error focus:ring-2 focus:ring-error/15 @else border-outline-variant/80 focus:border-primary focus:ring-2 focus:ring-primary/10 @enderror"
                                >
                            </div>
                            @error('identifier')
                                <p class="mt-1.5 flex items-start gap-1.5 text-xs text-error leading-relaxed">
                                    <span class="material-symbols-outlined text-[15px] shrink-0 mt-0.5">error</span>
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </div>

                        <button
                            type="submit"
                            :disabled="isSubmitting"
                            class="w-full h-11 mt-2 bg-gradient-to-r from-primary to-primary-container hover:from-primary-container hover:to-secondary-container active:scale-[0.99] disabled:opacity-75 disabled:cursor-not-allowed text-white text-sm font-semibold rounded-xl flex items-center justify-center gap-2 shadow-[0_8px_20px_-4px_rgba(67,67,238,0.42)] transition-all duration-150"
                        >
                            <template x-if="!isSubmitting">
                                <span class="inline-flex items-center gap-2">
                                    <span>Kirim Kode OTP</span>
                                    <span class="material-symbols-outlined text-[18px]">send</span>
                                </span>
                            </template>
                            <template x-if="isSubmitting">
                                <span class="inline-flex items-center gap-2">
                                    <span class="material-symbols-outlined animate-spin text-[18px]">progress_activity</span>
                                    <span>Mengirim OTP...</span>
                                </span>
                            </template>
                        </button>
                    </form>
                @endif

                <!-- Back to Login -->
                <div class="mt-6 pt-5 border-t border-outline-variant/50 text-center space-y-2">
                    <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-primary hover:text-primary-container transition-colors">
                        <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                        <span>Kembali ke Halaman Masuk</span>
                    </a>
                    <p class="text-[11.5px] text-on-surface-variant leading-relaxed">
                        Belum menautkan Email Google atau akun Guru/Admin? <span class="text-on-surface font-medium">Hubungi Administrator Sekolah / Tata Usaha.</span>
                    </p>
                </div>
            </div>
        </div>
    </main>

    <!-- Bottom Footer -->
    <footer class="relative z-10 w-full px-5 sm:px-10 py-4">
        <div class="w-full flex flex-col sm:flex-row items-center justify-between gap-2 text-center sm:text-left">
            <div class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-white/80 backdrop-blur-md border border-primary/10 shadow-[0_4px_16px_-4px_rgba(67,67,238,0.08)] text-[11.5px] text-on-surface-variant">
                <span>&copy; {{ date('Y') }} <span class="font-semibold text-on-surface">LearnPoint SMP</span></span>
                <span class="text-outline-variant">&bull;</span>
                <span>Portal E-Learning Terpadu</span>
            </div>
            <div class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-white/80 backdrop-blur-md border border-primary/10 shadow-[0_4px_16px_-4px_rgba(67,67,238,0.08)] text-[11px] font-medium text-on-surface-variant">
                <span class="material-symbols-outlined text-[14px] text-primary">verified_user</span>
                <span>Versi 1.0.0</span>
            </div>
        </div>
    </footer>
</body>
</html>
