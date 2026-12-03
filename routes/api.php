<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\GachaBannerController;
use App\Http\Controllers\Api\JadwalController;
use App\Http\Controllers\Api\MateriController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PowerController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\QuizController;
use App\Http\Controllers\Api\StudentStatisticsController;
use App\Http\Controllers\Api\TugasController;
use App\Http\Controllers\Api\UjianController;
use App\Http\Controllers\Api\WaliMuridController;
use App\Http\Controllers\FileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Mobile Version
|--------------------------------------------------------------------------
| Endpoints untuk integrasi aplikasi mobile Flutter (Siswa & Wali Murid).
*/

// Public Authentication Route
Route::post('/login', [AuthController::class, 'login']);
Route::post('/password/otp', [PasswordResetController::class, 'requestOtp']);
Route::post('/password/verify-otp', [PasswordResetController::class, 'verifyOtp']);
Route::post('/password/reset', [PasswordResetController::class, 'reset']);

// Authenticated Routes (Sanctum)
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    // Auth & Identity
    Route::get('/user', [AuthController::class, 'me']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/auth/check', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Registrasi FCM Token Perangkat (Push Notification)
    Route::post('/device-tokens', [DeviceTokenController::class, 'store']);
    Route::delete('/device-tokens', [DeviceTokenController::class, 'destroy']);

    // Berkas Privat Terautentikasi (Materi, Lampiran Tugas, Jawaban Siswa)
    Route::get('/file/materi/{materi}', [FileController::class, 'materi']);
    Route::get('/file/tugas/{tugas}', [FileController::class, 'tugas']);
    Route::get('/file/jawaban/{nilai}', [FileController::class, 'jawaban']);

    // Profile Management (Siswa)
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile/password', [ProfileController::class, 'updatePassword']);
    Route::post('/profile/google-email/link', [ProfileController::class, 'requestGoogleEmailVerification']);
    Route::post('/profile/google-email/verify', [ProfileController::class, 'verifyGoogleEmail']);
    Route::post('/profile/google-email/cancel', [ProfileController::class, 'cancelGoogleEmailVerification']);

    // Notifikasi Interaktif
    Route::get('/notifikasi', [NotifikasiController::class, 'index']);
    Route::get('/notifikasi/preview', [NotifikasiController::class, 'preview']);
    Route::get('/notifikasi/counts', [NotifikasiController::class, 'counts']);
    Route::patch('/notifikasi/{notifikasi}/toggle', [NotifikasiController::class, 'toggleRead']);
    Route::post('/notifikasi/{notifikasi}/read', [NotifikasiController::class, 'markAsRead']);
    Route::post('/notifikasi/mark-all-read', [NotifikasiController::class, 'markAllRead']);
    Route::post('/notifikasi/tandai-semua-dibaca', [NotifikasiController::class, 'markAllRead']);
    Route::delete('/notifikasi/read', [NotifikasiController::class, 'clearRead']);
    Route::delete('/notifikasi/{notifikasi}', [NotifikasiController::class, 'destroy']);
    Route::delete('/notifikasi', [NotifikasiController::class, 'clearAll']);

    // ==========================================
    // Fitur Wali Murid API (Monitoring Nilai Multi-Anak)
    // ==========================================
    Route::middleware(['role:wali_murid'])->prefix('wali-murid')->group(function () {
        Route::get('/anak', [WaliMuridController::class, 'anak']);
        Route::get('/dashboard', [WaliMuridController::class, 'dashboard']);
        Route::get('/statistik', [WaliMuridController::class, 'statistik']);
        Route::get('/nilai', [WaliMuridController::class, 'nilai']);
    });

    // ==========================================
    // Fitur Siswa API
    // ==========================================
    Route::middleware(['role:siswa', 'period.unlocked'])->prefix('siswa')->group(function () {
        // Dashboard Siswa
        Route::get('/dashboard', [DashboardController::class, 'siswaDashboard']);
        Route::get('/beranda', [DashboardController::class, 'siswaDashboard']);
        Route::get('/statistik', [StudentStatisticsController::class, 'index']);

        // Jadwal Kelas Siswa
        Route::get('/jadwal', [JadwalController::class, 'siswaIndex']);

        // Mata Pelajaran & Materi Pembelajaran Siswa
        Route::get('/mapel', [MateriController::class, 'siswaIndex']);
        Route::get('/mapel/{mapelId}', [MateriController::class, 'siswaShow']);

        // Tugas Siswa
        Route::get('/tugas', [TugasController::class, 'siswaIndex']);
        Route::get('/tugas/{id}', [TugasController::class, 'siswaShow']);
        Route::post('/tugas/{id}/kumpulkan', [TugasController::class, 'siswaKumpulkan']);

        // Kuis Petualangan Siswa
        Route::get('/kuis', [QuizController::class, 'siswaIndex']);
        Route::get('/kuis/leaderboard', [QuizController::class, 'siswaLeaderboard']);
        Route::get('/kuis/panduan', [QuizController::class, 'siswaPanduan']);
        Route::get('/kuis/{quiz}', [QuizController::class, 'siswaShow']);
        Route::get('/kuis/{quiz}/kerjakan', [QuizController::class, 'siswaKerjakan']);
        Route::post('/kuis/{quiz}/simpan-draft', [QuizController::class, 'siswaSimpanDraft']);
        Route::post('/kuis/{quiz}/submit', [QuizController::class, 'siswaSubmit']);
        Route::post('/kuis/{quiz}/selesaikan', [QuizController::class, 'siswaSubmit']);
        Route::post('/kuis/{quiz}/kerjakan', [QuizController::class, 'siswaSubmit']); // Aliasing
        Route::get('/kuis/{quiz}/hasil', [QuizController::class, 'siswaHasil']);
        Route::get('/kuis/{quiz}/hasil-petualangan', [QuizController::class, 'siswaHasilPetualangan']);

        // Sistem Power Kuis Petualangan Siswa
        Route::get('/kuis/{quiz}/powers', [PowerController::class, 'index']);
        Route::post('/kuis/{quiz}/powers/use', [PowerController::class, 'usePower']);
        Route::post('/kuis/{quiz}/powers/second-chance', [PowerController::class, 'verifySecondChance']);

        // Gacha Power & Banner Siswa
        Route::get('/gacha', [GachaBannerController::class, 'status']);
        Route::get('/gacha/status', [GachaBannerController::class, 'status']);
        Route::get('/gacha/panduan', [GachaBannerController::class, 'panduan']);
        Route::post('/gacha/pull', [GachaBannerController::class, 'pull']);
        Route::post('/banner/equip', [GachaBannerController::class, 'equipBanner']);

        // Ujian Evaluasi Siswa (CBT)
        Route::get('/ujian', [UjianController::class, 'siswaIndex']);
        Route::get('/ujian/{ujian}', [UjianController::class, 'siswaShow']);
        Route::get('/ujian/{ujian}/konfirmasi', [UjianController::class, 'siswaKonfirmasi']);
        Route::post('/ujian/{ujian}/validasi-token', [UjianController::class, 'siswaValidasiToken']);
        Route::get('/ujian/{ujian}/kerjakan', [UjianController::class, 'siswaKerjakan']);
        Route::post('/ujian/{ujian}/simpan-jawaban', [UjianController::class, 'siswaSimpanJawaban']);
        Route::post('/ujian/{ujian}/submit', [UjianController::class, 'siswaSubmit']);
        Route::get('/ujian/{ujian}/hasil', [UjianController::class, 'siswaHasil']);
        Route::post('/ujian/{ujian}/pelanggaran', [UjianController::class, 'siswaCatatPelanggaran']);
        Route::get('/ujian/{ujian}/status-sesi', [UjianController::class, 'siswaCekStatusSesi']);
        Route::post('/ujian/{ujian}/buka-kunci-kode', [UjianController::class, 'siswaBukaKunciDenganKode']);
    });
});
