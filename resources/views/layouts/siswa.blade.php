<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'E-Learning Dashboard - LearnPoint')</title>
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/logo_web_learnpoint_white.png') }}?v=2">
    <link rel="icon" type="image/png" href="{{ asset('images/logo_web_learnpoint_white.png') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('images/logo_web_learnpoint_white.png') }}?v=2">

    <!-- Google Font: Plus Jakarta Sans -->
    <link href="https://fonts.googleapis.com" rel="preconnect">
    <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- FontAwesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Alpine.js -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Tailwind CSS v3 CDN -->
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'sans-serif'],
                    },
                    colors: {
                        navy: {
                            900: '#0F1E36',
                            800: '#172B4D',
                        },
                        brand: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            200: '#bfdbfe',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                        }
                    }
                }
            }
        }
    </script>
    <!-- Custom Typography and Reset Styles -->
    <style data-purpose="custom-typography">
        [x-cloak] {
            display: none !important;
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .custom-shadow-card {
            box-shadow: 0 4px 20px -2px rgba(148, 163, 184, 0.12);
        }
    </style>
    @stack('styles')
</head>
<body class="bg-[#F8FAFC] min-h-screen flex flex-col text-slate-700 antialiased selection:bg-blue-100 selection:text-blue-700">
    <!-- BEGIN: MainHeader -->
    <header class="bg-white border-b border-slate-100 sticky top-0 z-50 px-6 lg:px-12 py-3.5 flex items-center justify-between shadow-2xs">
        <!-- Brand Logo -->
        <a href="{{ route('siswa.dashboard') }}" class="flex items-center gap-3 group">
            <img src="{{ asset('images/logo_web_learnpoint.png') }}" alt="Logo LearnPoint" class="w-9 h-9 rounded-full object-contain shrink-0 shadow-sm group-hover:scale-105 transition-transform duration-200">
            <span class="text-xl font-bold tracking-tight text-[#1E293B]">LearnPoint</span>
        </a>

        <!-- Header Actions (Notifications & Profile) -->
        <div class="flex items-center gap-4 lg:gap-6">
            <!-- Notification Dropdown with Badge -->
            @include('layouts.partials.notifikasi-dropdown', ['variant' => 'siswa'])

            <!-- User Profile Dropdown Pill -->
            <div class="relative" x-data="{ profileOpen: false }" @click.outside="profileOpen = false">
                @php
                    $authUser = auth()->user();
                    $siswaUser = $authUser?->siswa;
                    $fullName = $siswaUser?->nama_siswa ?? $authUser?->name ?? 'Siswa';
                    $firstName = explode(' ', trim($fullName))[0] ?? 'Siswa';
                    $namaKelas = null;
                    try {
                        $namaKelas = $siswaUser?->kelas?->nama_kelas;
                    } catch (\Throwable $e) {
                        $namaKelas = null;
                    }
                @endphp
                <button @click="profileOpen = !profileOpen" type="button" class="flex items-center gap-3 cursor-pointer focus:outline-none select-none group">
                    <div class="w-9 h-9 rounded-full bg-[#1D4ED8] text-white font-bold text-xs flex items-center justify-center shadow-xs">
                        {{ strtoupper(substr($firstName, 0, 2)) }}
                    </div>
                    <div class="text-left hidden sm:block">
                        <div class="text-xs font-bold text-slate-800 leading-tight">Halo, {{ $firstName }}</div>
                        <div class="text-[11px] font-medium text-slate-400">{{ $namaKelas ? 'Kelas ' . $namaKelas : 'Belum ada kelas' }}</div>
                    </div>
                </button>

                <!-- Dropdown Content -->
                <div x-show="profileOpen"
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 translate-y-2 scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                     x-transition:leave="transition ease-in duration-100"
                     x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                     x-transition:leave-end="opacity-0 translate-y-2 scale-95"
                     class="absolute right-0 mt-3 w-56 bg-white rounded-2xl shadow-xl border border-slate-100 py-2 z-50 divide-y divide-slate-100"
                     style="display: none;">
                    <div class="px-4 py-2.5">
                        <p class="text-xs font-bold text-slate-800 truncate">{{ $fullName }}</p>
                        <p class="text-[11px] text-slate-400 truncate">{{ auth()->user()->email ?? auth()->user()->username }}</p>
                    </div>
                    <div class="py-1">
                        <a href="{{ route('profile.show') }}" class="flex items-center gap-2.5 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-blue-600 transition">
                            <i class="fa-regular fa-user text-slate-400"></i> Profil Saya
                        </a>
                        <a href="{{ route('siswa.dashboard') }}" class="flex items-center gap-2.5 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-blue-600 transition">
                            <i class="fa-solid fa-house-chimney text-slate-400"></i> Beranda Belajar
                        </a>
                        <a href="{{ route('siswa.kuis') }}" class="flex items-center gap-2.5 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-blue-600 transition">
                            <i class="fa-solid fa-gamepad text-slate-400"></i> Kuis Petualangan
                        </a>
                        <a href="{{ route('siswa.jadwal') }}" class="flex items-center gap-2.5 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-blue-600 transition">
                            <i class="fa-regular fa-calendar text-slate-400"></i> Jadwal Pelajaran
                        </a>
                    </div>
                    <div class="py-1">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="w-full flex items-center gap-2.5 px-4 py-2 text-xs font-medium text-red-600 hover:bg-red-50 transition text-left">
                                <i class="fa-solid fa-arrow-right-from-bracket text-red-400"></i> Keluar
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>
    <!-- END: MainHeader -->

    <!-- BEGIN: MainContent -->
    <main class="max-w-[1440px] w-full mx-auto px-6 lg:px-12 py-7 space-y-6 flex-1">
        @yield('content')
    </main>
    <!-- END: MainContent -->

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            @if(session('success'))
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil!',
                    text: {!! json_encode(session('success')) !!},
                    confirmButtonColor: '#10b981',
                    timer: 3500,
                    timerProgressBar: true
                });
            @endif

            @if(isset($errors) && $errors->any())
                @php
                    $errList = $errors->all();
                    $errHtml = '<div style="text-align: left; font-size: 13px; background-color: #fff1f2; padding: 14px 16px; border-radius: 12px; border: 1px solid #fecdd3; max-height: 240px; overflow-y: auto; color: #9f1239;">';
                    $errHtml .= '<ul style="list-style-type: disc; padding-left: 18px; margin: 0; line-height: 1.6;">';
                    foreach ($errList as $err) {
                        $errHtml .= '<li style="margin-bottom: 4px;">' . e($err) . '</li>';
                    }
                    $errHtml .= '</ul></div>';
                @endphp
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal Menyimpan Data!',
                    html: {!! json_encode($errHtml) !!},
                    confirmButtonColor: '#e11d48'
                });
            @elseif(session('error'))
                Swal.fire({
                    icon: 'error',
                    title: 'Terjadi Kesalahan',
                    text: {!! json_encode(session('error')) !!},
                    confirmButtonColor: '#ef4444'
                });
            @endif

            @if(session('warning'))
                Swal.fire({
                    icon: 'warning',
                    title: 'Peringatan',
                    text: {!! json_encode(session('warning')) !!},
                    confirmButtonColor: '#f59e0b'
                });
            @endif

            // Global Confirmation Handler for Forms with data-confirm
            document.addEventListener('submit', function (e) {
                const form = e.target;
                const confirmMessage = form.getAttribute('data-confirm');
                if (confirmMessage && !form.dataset.confirmed) {
                    e.preventDefault();
                    Swal.fire({
                        title: 'Konfirmasi Tindakan',
                        text: confirmMessage,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#ef4444',
                        cancelButtonColor: '#64748b',
                        confirmButtonText: 'Ya, Lanjutkan!',
                        cancelButtonText: 'Batal',
                        reverseButtons: true
                    }).then((result) => {
                        if (result.isConfirmed) {
                            form.dataset.confirmed = 'true';
                            form.submit();
                        }
                    });
                }
            });
        });
    </script>

    @stack('scripts')
</body>
</html> 