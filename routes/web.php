<?php

use App\Http\Controllers\Admin\AcademicPeriodController as AdminAcademicPeriodController;
use App\Http\Controllers\Admin\GuruController as AdminGuruController;
// Shared & Auth Controllers
use App\Http\Controllers\Admin\GuruMapelController as AdminGuruMapelController;
use App\Http\Controllers\Admin\JadwalController as AdminJadwalController;
use App\Http\Controllers\Admin\KelasController as AdminKelasController;
use App\Http\Controllers\Admin\MapelController as AdminMapelController;
use App\Http\Controllers\Admin\MonitoringGuruController as AdminMonitoringGuruController;
// Admin / Operator Controllers
use App\Http\Controllers\Admin\RekapNilaiController as AdminRekapNilaiController;
use App\Http\Controllers\Admin\SiswaController as AdminSiswaController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\Guru\JadwalController as GuruJadwalController;
use App\Http\Controllers\Guru\MateriController as GuruMateriController;
use App\Http\Controllers\Guru\QuizController as GuruQuizController;
use App\Http\Controllers\Guru\RekapNilaiController as GuruRekapNilaiController;
// Guru Controllers
use App\Http\Controllers\Guru\RelokasiAktivitasController as GuruRelokasiAktivitasController;
use App\Http\Controllers\Guru\TugasController as GuruTugasController;
use App\Http\Controllers\Guru\UjianController as GuruUjianController;
use App\Http\Controllers\KepalaSekolah\MonitoringGuruController;
use App\Http\Controllers\KepalaSekolah\RekapNilaiController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\ProfileController;
// Siswa Controllers
use App\Http\Controllers\Siswa\GachaBannerController as SiswaGachaBannerController;
use App\Http\Controllers\Siswa\MapelController as SiswaMapelController;
use App\Http\Controllers\Siswa\PowerController as SiswaPowerController;
use App\Http\Controllers\Siswa\QuizController as SiswaQuizController;
use App\Http\Controllers\Siswa\TugasController as SiswaTugasController;
use App\Http\Controllers\Siswa\UjianController as SiswaUjianController;
// Kepala Sekolah Controllers
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
});

// Guest Routes
Route::middleware(['guest'])->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
    Route::get('/forgot-password', [PasswordResetController::class, 'showRequestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'requestOtp'])->name('password.otp.send');
    Route::post('/forgot-password/verify-otp', [PasswordResetController::class, 'verifyOtp'])->name('password.otp.verify');
    Route::post('/forgot-password/cancel', [PasswordResetController::class, 'cancel'])->name('password.otp.cancel');
    Route::post('/forgot-password/reset', [PasswordResetController::class, 'reset'])->name('password.reset.submit');
});

// Authenticated Routes
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // Profile Routes
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/profile/google-email', [ProfileController::class, 'editGoogleEmail'])->name('profile.google-email.edit');
    Route::post('/profile/google-email', [ProfileController::class, 'requestGoogleEmail'])->name('profile.google-email.request');
    Route::post('/profile/google-email/verify', [ProfileController::class, 'verifyGoogleEmail'])->name('profile.google-email.verify');
    Route::post('/profile/google-email/cancel', [ProfileController::class, 'cancelGoogleEmail'])->name('profile.google-email.cancel');

    // Notifikasi Routes
    Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::get('/notifikasi/{notifikasi}/baca', [NotifikasiController::class, 'readAndRedirect'])->name('notifikasi.read');
    Route::patch('/notifikasi/{notifikasi}/toggle', [NotifikasiController::class, 'toggleRead'])->name('notifikasi.toggle');
    Route::post('/notifikasi/tandai-semua-dibaca', [NotifikasiController::class, 'markAllRead'])->name('notifikasi.mark-all-read');
    Route::delete('/notifikasi-dibaca', [NotifikasiController::class, 'clearRead'])->name('notifikasi.clear-read');
    Route::delete('/notifikasi/{notifikasi}', [NotifikasiController::class, 'destroy'])->name('notifikasi.destroy');
    Route::delete('/notifikasi-semua', [NotifikasiController::class, 'clearAll'])->name('notifikasi.clear-all');

    // Main Dashboard Router
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Berkas Privat Terautentikasi (Materi, Lampiran Tugas, Jawaban Siswa)
    Route::get('/file/materi/{materi}', [FileController::class, 'materi'])->name('file.materi');
    Route::get('/file/tugas/{tugas}', [FileController::class, 'tugas'])->name('file.tugas');
    Route::get('/file/jawaban/{nilai}', [FileController::class, 'jawaban'])->name('file.jawaban');

    // ==========================================
    // Fitur Guru
    // ==========================================
    Route::middleware(['role:guru', 'period.unlocked'])->group(function () {
        Route::get('/guru/dashboard', [DashboardController::class, 'guruDashboard'])->name('guru.dashboard');
        Route::get('/guru/materi', [GuruMateriController::class, 'index'])->name('guru.materi');
        Route::get('/guru/materi/create', [GuruMateriController::class, 'create'])->name('guru.materi.create');
        Route::post('/guru/materi', [GuruMateriController::class, 'store'])->name('guru.materi.store');
        Route::get('/guru/materi/{id_grub_materi}/edit', [GuruMateriController::class, 'edit'])->name('guru.materi.edit');
        Route::put('/guru/materi/{id_grub_materi}', [GuruMateriController::class, 'update'])->name('guru.materi.update');
        Route::post('/guru/materi/{id_grub_materi}/publish', [GuruMateriController::class, 'publish'])->name('guru.materi.publish');
        Route::delete('/guru/materi/{id_grub_materi}', [GuruMateriController::class, 'destroy'])->name('guru.materi.destroy');

        // KELOLA TUGAS GURU
        Route::get('/guru/tugas', [GuruTugasController::class, 'index'])->name('guru.tugas');
        Route::get('/guru/tugas/create', [GuruTugasController::class, 'create'])
            ->name('guru.tugas.create');
        // SIMPAN TUGAS
        Route::post('/guru/tugas', [GuruTugasController::class, 'store'])
            ->name('guru.tugas.store');
        Route::get('/guru/tugas/{id}/edit', [GuruTugasController::class, 'edit'])
            ->name('guru.tugas.edit');
        // DETAIL TUGAS
        Route::get('/guru/tugas/{id}', [GuruTugasController::class, 'show'])
            ->name('guru.tugas.show');
        // LAPORAN / EXPORT CSV & PDF
        Route::get('/guru/tugas/{tugas}/export-csv', [GuruTugasController::class, 'exportCsv'])
            ->name('guru.tugas.export-csv');
        Route::get('/guru/tugas/{tugas}/export-pdf', [GuruTugasController::class, 'exportPdf'])
            ->name('guru.tugas.export-pdf');
        // SIMPAN / PERBARUI NILAI SISWA
        Route::post('/guru/pengumpulan/{id}/nilai', [GuruTugasController::class, 'berikanNilai'])
            ->name('guru.pengumpulan.nilai');
        Route::put('/guru/tugas/{id}', [GuruTugasController::class, 'update'])
            ->name('guru.tugas.update');
        Route::delete('/guru/tugas/{id}', [GuruTugasController::class, 'destroy'])
            ->name('guru.tugas.destroy');
        // HALAMAN KUNCI JAWABAN PILIHAN GANDA
        Route::get('/guru/tugas/{id}/kunci-jawaban', [GuruTugasController::class, 'kunciJawaban'])
            ->name('guru.tugas.kunci-jawaban');
        // HALAMAN DETAIL JAWABAN SISWA
        Route::get('/guru/tugas/{id}/jawaban-siswa/{pengumpulanId}', [GuruTugasController::class, 'detailJawabanSiswa'])
            ->name('guru.tugas.detail-jawaban-siswa');

        Route::get('/guru/jadwal', [GuruJadwalController::class, 'index'])
            ->name('guru.jadwal');

        // Kelola Ujian Guru
        Route::get('/guru/ujian', [GuruUjianController::class, 'index'])->name('guru.ujian.index');
        Route::get('/guru/ujian/create', [GuruUjianController::class, 'create'])->name('guru.ujian.create');
        Route::post('/guru/ujian', [GuruUjianController::class, 'store'])->name('guru.ujian.store');
        Route::get('/guru/ujian/status-realtime', [GuruUjianController::class, 'statusRealtime'])->name('guru.ujian.status-realtime');
        Route::get('/guru/ujian/{ujian}', [GuruUjianController::class, 'show'])->name('guru.ujian.show');
        Route::get('/guru/ujian/{ujian}/edit', [GuruUjianController::class, 'edit'])->name('guru.ujian.edit');
        Route::put('/guru/ujian/{ujian}', [GuruUjianController::class, 'update'])->name('guru.ujian.update');
        Route::delete('/guru/ujian/{ujian}', [GuruUjianController::class, 'destroy'])->name('guru.ujian.destroy');

        // Aksi Status Ujian
        Route::post('/guru/ujian/{ujian}/publish', [GuruUjianController::class, 'publish'])->name('guru.ujian.publish');
        Route::post('/guru/ujian/{ujian}/schedule', [GuruUjianController::class, 'schedule'])->name('guru.ujian.schedule');
        Route::post('/guru/ujian/{ujian}/unpublish', [GuruUjianController::class, 'unpublish'])->name('guru.ujian.unpublish');
        Route::post('/guru/ujian/{ujian}/duplicate', [GuruUjianController::class, 'duplicate'])->name('guru.ujian.duplicate');

        // Monitoring Live & Sesi Token Ujian
        Route::get('/guru/ujian/{ujian}/monitoring', [GuruUjianController::class, 'monitoring'])->name('guru.ujian.monitoring');
        Route::get('/guru/ujian/{ujian}/monitoring/data', [GuruUjianController::class, 'monitoringData'])->name('guru.ujian.monitoring-data');
        Route::post('/guru/ujian/{ujian}/peserta/{seleksi}/unlock', [GuruUjianController::class, 'unlockPeserta'])->name('guru.ujian.monitoring.unlock');
        Route::post('/guru/ujian/{ujian}/peserta/{seleksi}/force-submit', [GuruUjianController::class, 'forceSubmit'])->name('guru.ujian.monitoring.force-submit');
        Route::post('/guru/ujian/{ujian}/reset-token', [GuruUjianController::class, 'resetToken'])->name('guru.ujian.reset-token');
        Route::post('/guru/ujian/{ujian}/atur-sesi', [GuruUjianController::class, 'aturSesiKelas'])->name('guru.ujian.atur-sesi');
        Route::post('/guru/ujian/{ujian}/peserta/{seleksi}/reopen', [GuruUjianController::class, 'reopenPeserta'])
            ->name('guru.ujian.monitoring.reopen');

        Route::post('/guru/ujian/{ujian}/refresh-unlock-code', [GuruUjianController::class, 'refreshUnlockCode'])
            ->name('guru.ujian.refresh-unlock-code');

        // Rekap Nilai, Koreksi Essay & Remidi/Susulan
        Route::get('/guru/ujian/{ujian}/rekap', [GuruUjianController::class, 'rekap'])
            ->name('guru.ujian.rekap');

        Route::get('/guru/ujian/{ujian}/koreksi-essay', [GuruUjianController::class, 'koreksiEssay'])
            ->name('guru.ujian.koreksi-essay');

        Route::post('/guru/ujian/{ujian}/simpan-nilai-essay', [GuruUjianController::class, 'simpanNilaiEssay'])
            ->name('guru.ujian.simpan-nilai-essay');

        Route::get('/guru/ujian/{ujian}/peserta/{siswa}/jawaban', [GuruUjianController::class, 'detailJawabanSiswa'])
            ->name('guru.ujian.peserta.jawaban');

        Route::post('/guru/ujian/{ujian}/buat-remidi-susulan', [GuruUjianController::class, 'buatRemidiSusulan'])
            ->name('guru.ujian.buat-remidi-susulan');

        // Laporan Leger Semester & Export PDF
        Route::get('/guru/ujian-laporan', [GuruUjianController::class, 'laporan'])
            ->name('guru.ujian.laporan');

        Route::get('/guru/ujian-laporan/pdf', [GuruUjianController::class, 'exportLaporanPdf'])
            ->name('guru.ujian.laporan.pdf');

        Route::post('/guru/ujian/{ujian}/toggle-archive', [GuruUjianController::class, 'toggleArchive'])
            ->name('guru.ujian.toggle-archive');

        // Kuis Guru
        Route::get('/guru/kuis', [GuruQuizController::class, 'index'])
            ->name('guru.kuis.index');
        Route::post('/guru/kuis', [GuruQuizController::class, 'store'])
            ->name('guru.kuis.store');
        Route::post('/guru/kuis/bulk-destroy', [GuruQuizController::class, 'bulkDestroy'])
            ->name('guru.kuis.bulk-destroy');
        Route::get('/guru/kuis/{quiz}', [GuruQuizController::class, 'show'])
            ->name('guru.kuis.show');
        Route::put('/guru/kuis/{quiz}', [GuruQuizController::class, 'update'])
            ->name('guru.kuis.update');
        Route::delete('/guru/kuis/{quiz}', [GuruQuizController::class, 'destroy'])
            ->name('guru.kuis.destroy');
        Route::patch('/guru/kuis/{quiz}/toggle-status', [GuruQuizController::class, 'toggleStatus'])
            ->name('guru.kuis.toggle-status');

        // Soal Kuis Guru
        Route::post('/guru/kuis/{quiz}/soal', [GuruQuizController::class, 'storeSoal'])
            ->name('guru.kuis.soal.store');
        Route::put('/guru/kuis/{quiz}/soal/{soal}', [GuruQuizController::class, 'updateSoal'])
            ->name('guru.kuis.soal.update');
        Route::delete('/guru/kuis/{quiz}/soal/{soal}', [GuruQuizController::class, 'destroySoal'])
            ->name('guru.kuis.soal.destroy');

        // Pusat Relokasi / Duplikasi Mapel & Kelas (Solusi Human Error Guru)
        Route::get('/guru/relokasi', [GuruRelokasiAktivitasController::class, 'index'])
            ->name('guru.relokasi.index');
        Route::post('/guru/relokasi', [GuruRelokasiAktivitasController::class, 'relocate'])
            ->name('guru.relokasi.store');

        // Perekapan Nilai (Khusus Mapel & Kelas yang Diampu Guru)
        Route::get('/guru/rekap-nilai', [GuruRekapNilaiController::class, 'index'])
            ->name('guru.rekap-nilai.index');
        Route::get('/guru/rekap-nilai/export-pdf', [GuruRekapNilaiController::class, 'exportPdf'])
            ->name('guru.rekap-nilai.export-pdf');
        Route::get('/guru/rekap-nilai/export-csv', [GuruRekapNilaiController::class, 'exportCsv'])
            ->name('guru.rekap-nilai.export-csv');
        Route::get('/guru/rekap-nilai/siswa/{siswa}', [GuruRekapNilaiController::class, 'showSiswa'])
            ->name('guru.rekap-nilai.siswa');
        Route::get('/guru/rekap-nilai/siswa/{siswa}/pdf', [GuruRekapNilaiController::class, 'exportSiswaPdf'])
            ->name('guru.rekap-nilai.siswa.pdf');
    });

    // ==========================================
    // Fitur Siswa
    // ==========================================
    Route::middleware(['role:siswa', 'period.unlocked'])->group(function () {
        Route::get('/siswa/dashboard', [DashboardController::class, 'siswaDashboard'])->name('siswa.dashboard');
        Route::get('/siswa/beranda', [DashboardController::class, 'siswaDashboard'])->name('siswa.beranda');
        Route::get('/siswa/mapel', [SiswaMapelController::class, 'index'])->name('siswa.mapel');
        Route::get('/siswa/mapel/{id}', [SiswaMapelController::class, 'show'])->name('siswa.mapel.show');
        Route::get('/siswa/tugas', [SiswaTugasController::class, 'index'])->name('siswa.tugas');
        Route::get('/siswa/tugas/{id}', [SiswaTugasController::class, 'show'])->name('siswa.tugas.show');
        Route::post('/siswa/tugas/{id}/kumpulkan', [SiswaTugasController::class, 'kumpulkanTugas'])->name('siswa.tugas.kumpulkan');
        Route::get('/siswa/jadwal', function () {
            return redirect()->route('siswa.dashboard', ['tab' => 'jadwal']);
        })->name('siswa.jadwal');

        // Kuis Petualangan Siswa
        Route::get('/siswa/kuis', [SiswaQuizController::class, 'index'])->name('siswa.kuis');
        Route::get('/siswa/kuis/leaderboard', [SiswaQuizController::class, 'leaderboard'])->name('siswa.kuis.leaderboard');
        Route::get('/siswa/kuis/panduan', [SiswaQuizController::class, 'panduan'])->name('siswa.kuis.panduan');
        Route::get('/siswa/kuis/{quiz}', [SiswaQuizController::class, 'show'])->name('siswa.kuis.show');
        Route::get('/siswa/kuis/{quiz}/kerjakan', [SiswaQuizController::class, 'kerjakan'])->name('siswa.kuis.kerjakan');
        Route::post('/siswa/kuis/{quiz}/simpan-draft', [SiswaQuizController::class, 'simpanDraft'])->name('siswa.kuis.simpan-draft');
        Route::post('/siswa/kuis/{quiz}/selesaikan', [SiswaQuizController::class, 'submit'])->name('siswa.kuis.submit');
        Route::get('/siswa/kuis/{quiz}/hasil', [SiswaQuizController::class, 'hasil'])->name('siswa.kuis.hasil');
        Route::get('/siswa/kuis/{quiz}/hasil-petualangan', [SiswaQuizController::class, 'hasilPetualangan'])->name('siswa.kuis.hasil-petualangan');

        // Sistem Power Kuis Petualangan Siswa
        Route::get('/siswa/kuis/{quiz}/powers', [SiswaPowerController::class, 'index'])->name('siswa.kuis.powers.index');
        Route::post('/siswa/kuis/{quiz}/powers/use', [SiswaPowerController::class, 'usePower'])->name('siswa.kuis.powers.use');
        Route::post('/siswa/kuis/{quiz}/powers/second-chance', [SiswaPowerController::class, 'verifySecondChance'])->name('siswa.kuis.powers.second-chance');

        // Sistem Gacha Power & Kustomisasi Banner Siswa
        Route::get('/siswa/gacha', [SiswaGachaBannerController::class, 'index'])->name('siswa.gacha');
        Route::get('/siswa/gacha/panduan', [SiswaGachaBannerController::class, 'panduan'])->name('siswa.gacha.panduan');
        Route::post('/siswa/gacha/pull', [SiswaGachaBannerController::class, 'pull'])->name('siswa.gacha.pull');
        Route::post('/siswa/banner/equip', [SiswaGachaBannerController::class, 'equipBanner'])->name('siswa.banner.equip');

        // Fitur Ujian Siswa
        Route::get('/siswa/ujian', [SiswaUjianController::class, 'index'])->name('siswa.ujian.index');
        Route::get('/siswa/ujian/{ujian}', [SiswaUjianController::class, 'show'])->name('siswa.ujian.show');
        Route::get('/siswa/ujian/{ujian}/konfirmasi', [SiswaUjianController::class, 'konfirmasi'])->name('siswa.ujian.konfirmasi');
        Route::post('/siswa/ujian/{ujian}/validasi-token', [SiswaUjianController::class, 'validasiToken'])->name('siswa.ujian.validasi-token');
        Route::get('/siswa/ujian/{ujian}/kerjakan', [SiswaUjianController::class, 'kerjakan'])->name('siswa.ujian.kerjakan');
        Route::post('/siswa/ujian/{ujian}/simpan-jawaban', [SiswaUjianController::class, 'simpanJawaban'])->name('siswa.ujian.simpan-jawaban');
        Route::post('/siswa/ujian/{ujian}/submit', [SiswaUjianController::class, 'submit'])->name('siswa.ujian.submit');
        Route::get('/siswa/ujian/{ujian}/hasil', [SiswaUjianController::class, 'hasil'])->name('siswa.ujian.hasil');
        Route::post('/siswa/ujian/{ujian}/pelanggaran', [SiswaUjianController::class, 'catatPelanggaran'])->name('siswa.ujian.pelanggaran');
        Route::get('/siswa/ujian/{ujian}/status-sesi', [SiswaUjianController::class, 'cekStatusSesi'])->name('siswa.ujian.status-sesi');
        Route::post('/siswa/ujian/{ujian}/buka-kunci-kode', [SiswaUjianController::class, 'bukaKunciDenganKode'])
            ->name('siswa.ujian.buka-kunci-kode');
    });

    // ==========================================
    // Fitur Admin / Operator
    // ==========================================
    Route::middleware(['role:operator,admin'])->group(function () {
        Route::get('/operator/dashboard', [DashboardController::class, 'operatorDashboard'])->name('operator.dashboard');
        Route::get('/admin/dashboard', [DashboardController::class, 'operatorDashboard'])->name('admin.dashboard');

        // Tahun Ajaran, Semester & Kenaikan Kelas
        Route::get('/tahun-ajaran', [AdminAcademicPeriodController::class, 'index'])->name('admin.tahun-ajaran.index');
        Route::post('/tahun-ajaran', [AdminAcademicPeriodController::class, 'store'])->name('admin.tahun-ajaran.store');
        Route::put('/tahun-ajaran/{academicPeriod}', [AdminAcademicPeriodController::class, 'update'])->name('admin.tahun-ajaran.update');
        Route::delete('/tahun-ajaran/{academicPeriod}', [AdminAcademicPeriodController::class, 'destroy'])->name('admin.tahun-ajaran.destroy');
        Route::patch('/tahun-ajaran/{academicPeriod}/activate', [AdminAcademicPeriodController::class, 'activate'])->name('admin.tahun-ajaran.activate');
        Route::patch('/tahun-ajaran/{academicPeriod}/toggle-lock', [AdminAcademicPeriodController::class, 'toggleLock'])->name('admin.tahun-ajaran.toggle-lock');
        Route::post('/tahun-ajaran/copy-semester', [AdminAcademicPeriodController::class, 'copySemester'])->name('admin.tahun-ajaran.copy-semester');
        Route::post('/tahun-ajaran/promote', [AdminAcademicPeriodController::class, 'promote'])->name('admin.tahun-ajaran.promote');

        // User Toggle Status
        Route::patch('/users/{user}/toggle-status', [AdminUserController::class, 'toggleStatus'])->name('users.toggle-status');
        Route::resource('users', AdminUserController::class)->except(['show']);

        // Guru CSV & Resource
        Route::get('/guru/template-csv', [AdminGuruController::class, 'downloadTemplateCsv'])->name('guru.template-csv');
        Route::post('/guru/import-csv', [AdminGuruController::class, 'importCsv'])->name('guru.import-csv');
        Route::patch('/guru/{guru}/toggle-status', [AdminGuruController::class, 'toggleStatus'])->name('guru.toggle-status');
        Route::resource('guru', AdminGuruController::class);

        // Siswa CSV & Resource
        Route::get('/siswa/template-csv', [AdminSiswaController::class, 'downloadTemplateCsv'])->name('siswa.template-csv');
        Route::post('/siswa/import-csv', [AdminSiswaController::class, 'importCsv'])->name('siswa.import-csv');
        Route::patch('/siswa/{siswa}/toggle-status', [AdminSiswaController::class, 'toggleStatus'])->name('siswa.toggle-status');
        Route::delete('/siswa/{siswa}/unlink-google-email', [AdminSiswaController::class, 'unlinkGoogleEmail'])->name('siswa.unlink-google-email');
        Route::resource('siswa', AdminSiswaController::class);

        Route::middleware(['period.unlocked'])->group(function () {
            Route::resource('kelas', AdminKelasController::class);
            Route::resource('mapel', AdminMapelController::class);

            // Guru Mapel Assignment
            Route::post('/guru-mapel', [AdminGuruMapelController::class, 'store'])->name('guru-mapel.store');
            Route::put('/guru-mapel/{guruMapel}/reassign', [AdminGuruMapelController::class, 'reassign'])->name('guru-mapel.reassign');
            Route::delete('/guru-mapel/{guruMapel}', [AdminGuruMapelController::class, 'destroy'])->name('guru-mapel.destroy');

            // Jadwal (Foto)
            Route::get('/kelola-jadwal', [AdminJadwalController::class, 'adminIndex'])->name('admin.jadwal.index');
            Route::post('/kelola-jadwal/kelas', [AdminJadwalController::class, 'uploadJadwalKelas'])->name('admin.jadwal.upload_kelas');
            Route::post('/kelola-jadwal/guru', [AdminJadwalController::class, 'uploadJadwalGuru'])->name('admin.jadwal.upload_guru');
            Route::delete('/kelola-jadwal/kelas/{kelas}', [AdminJadwalController::class, 'destroyJadwalKelas'])->name('admin.jadwal.destroy_kelas');
            Route::delete('/kelola-jadwal/guru/{guruMapel}', [AdminJadwalController::class, 'destroyJadwalGuru'])->name('admin.jadwal.destroy_guru');
        });

        // Perekapan Nilai Keseluruhan
        Route::get('/admin/rekap-nilai', [AdminRekapNilaiController::class, 'index'])->name('admin.rekap-nilai.index');
        Route::get('/admin/rekap-nilai/export-pdf', [AdminRekapNilaiController::class, 'exportPdf'])->name('admin.rekap-nilai.export-pdf');
        Route::get('/admin/rekap-nilai/export-csv', [AdminRekapNilaiController::class, 'exportCsv'])->name('admin.rekap-nilai.export-csv');
        Route::get('/admin/rekap-nilai/siswa/{siswa}', [AdminRekapNilaiController::class, 'showSiswa'])->name('admin.rekap-nilai.siswa');
        Route::get('/admin/rekap-nilai/siswa/{siswa}/pdf', [AdminRekapNilaiController::class, 'exportSiswaPdf'])->name('admin.rekap-nilai.siswa.pdf');

        // Perekapan & Monitoring Aktivitas Guru
        Route::get('/admin/monitoring-guru', [AdminMonitoringGuruController::class, 'index'])->name('admin.monitoring-guru.index');
        Route::get('/admin/monitoring-guru/export-pdf', [AdminMonitoringGuruController::class, 'exportPdf'])->name('admin.monitoring-guru.export-pdf');
        Route::get('/admin/monitoring-guru/export-csv', [AdminMonitoringGuruController::class, 'exportCsv'])->name('admin.monitoring-guru.export-csv');
        Route::get('/admin/monitoring-guru/{guru}', [AdminMonitoringGuruController::class, 'showGuru'])->name('admin.monitoring-guru.guru');
        Route::get('/admin/monitoring-guru/{guru}/pdf', [AdminMonitoringGuruController::class, 'exportGuruPdf'])->name('admin.monitoring-guru.guru.pdf');
    });

    // ==========================================
    // Fitur Kepala Sekolah
    // ==========================================
    Route::middleware(['role:kepala_sekolah'])->group(function () {

        // Dashboard Kepala Sekolah
        Route::get('/kepala-sekolah/dashboard', [DashboardController::class, 'kepalaSekolahDashboard'])
            ->name('kepala_sekolah.dashboard');

        // Monitoring Aktivitas Guru
        Route::prefix('kepala-sekolah/monitoring-guru')
            ->controller(MonitoringGuruController::class)
            ->group(function () {

                Route::get('/', 'index')
                    ->name('kepala_sekolah.monitoring-guru.index');

                Route::get('/export-csv', 'exportCsv')
                    ->name('kepala_sekolah.monitoring-guru.export-csv');

                Route::get('/export-pdf', 'exportPdf')
                    ->name('kepala_sekolah.monitoring-guru.export-pdf');

                Route::get('/guru/{guru}/pdf', 'exportGuruPdf')
                    ->name('kepala_sekolah.monitoring-guru.guru.pdf');

                Route::get('/guru/{guru}', 'showGuru')
                    ->name('kepala_sekolah.monitoring-guru.guru');
            });

        // Perekapan Nilai Keseluruhan Kepala Sekolah
        Route::prefix('kepala-sekolah/rekap-nilai')
            ->controller(RekapNilaiController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->name('kepala_sekolah.rekap-nilai.index');

                Route::get('/export-csv', 'exportCsv')
                    ->name('kepala_sekolah.rekap-nilai.export-csv');

                Route::get('/export-pdf', 'exportPdf')
                    ->name('kepala_sekolah.rekap-nilai.export-pdf');

                Route::get('/siswa/{siswa}/pdf', 'exportSiswaPdf')
                    ->name('kepala_sekolah.rekap-nilai.siswa.pdf');

                Route::get('/siswa/{siswa}', 'showSiswa')
                    ->name('kepala_sekolah.rekap-nilai.siswa');
            });
    });
});
