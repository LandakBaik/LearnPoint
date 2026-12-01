<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\OtpDeliveryException;
use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\PasswordOtp;
use App\Models\Siswa;
use App\Models\User;
use App\Services\PasswordOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

class PasswordResetController extends Controller
{
    public function showRequestForm(Request $request)
    {
        $tahunAjaran = Schema::hasTable('academic_periods')
            ? AcademicPeriod::where('is_active', true)->value('tahun_ajaran')
            : null;

        $resetNis = $request->session()->get('password_reset_nis');
        $resetDestination = $request->session()->get('password_reset_destination');
        $verifiedOtpId = $request->session()->get('password_reset_verified_otp_id');
        $resendCooldown = 0;
        $step = 1;

        if ($resetNis) {
            $step = 2;

            $cooldownKey = 'password-otp-cooldown:'.$resetNis;
            if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
                $resendCooldown = RateLimiter::availableIn($cooldownKey);
            }

            if ($verifiedOtpId) {
                $user = User::with('siswa')
                    ->where('username', $resetNis)
                    ->where('role', 'siswa')
                    ->first();

                $otp = $user?->siswa
                    ? PasswordOtp::where('id', $verifiedOtpId)
                        ->where('siswa_id', $user->siswa->id)
                        ->where('purpose', 'password_reset')
                        ->whereNull('consumed_at')
                        ->first()
                    : null;

                if ($otp && ! $otp->expires_at->isPast() && $otp->attempts < PasswordOtpService::MAX_ATTEMPTS) {
                    $step = 3;
                } else {
                    $request->session()->forget('password_reset_verified_otp_id');
                }
            }
        }

        return view('auth.forgot-password', [
            'tahunAjaran' => $tahunAjaran ?: '2025/2026',
            'step' => $step,
            'resetNis' => $resetNis,
            'resetDestination' => $resetDestination,
            'resendCooldown' => $resendCooldown,
        ]);
    }

    public function requestOtp(Request $request, PasswordOtpService $otpService)
    {
        $identifier = trim((string) $request->input('identifier', ''));
        $request->merge(['identifier' => $identifier]);

        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
        ], [
            'identifier.required' => 'NIS siswa atau email Google tertaut wajib diisi.',
            'identifier.max' => 'Input maksimal 255 karakter.',
        ]);

        $identifier = $validated['identifier'];

        $ipKey = 'password-otp-web:'.$request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 10)) {
            $seconds = RateLimiter::availableIn($ipKey);

            return redirect()->route('password.request')
                ->withInput()
                ->with('error', "Terlalu banyak permintaan reset kata sandi. Silakan coba lagi dalam {$seconds} detik.");
        }

        $user = $this->findSiswaUser($identifier);

        if (! $user || ! $user->siswa) {
            RateLimiter::hit($ipKey, 600);

            return redirect()->route('password.request')
                ->withInput()
                ->withErrors([
                    'identifier' => 'Akun siswa dengan NIS atau email Google tersebut tidak ditemukan.',
                ]);
        }

        if ($user->status !== 'aktif' || $user->siswa->status !== 'aktif') {
            return redirect()->route('password.request')
                ->withInput()
                ->withErrors([
                    'identifier' => 'Akun siswa ini sedang tidak aktif. Silakan hubungi Administrator / Tata Usaha sekolah.',
                ]);
        }

        if (! $user->siswa->email_google_verified_at || ! $user->siswa->email_google) {
            return redirect()->route('password.request')
                ->withInput()
                ->withErrors([
                    'identifier' => 'Akun belum memiliki email Google terverifikasi. Silakan hubungi Administrator / Tata Usaha sekolah untuk reset kata sandi.',
                ]);
        }

        $cooldownKey = 'password-otp-cooldown:'.$user->username;
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);

            return redirect()->route('password.request')
                ->with('warning', "Mohon tunggu {$seconds} detik sebelum mengirim ulang kode OTP.");
        }

        try {
            $otp = $otpService->issue($user->siswa, 'password_reset');
        } catch (OtpDeliveryException $e) {
            return redirect()->route('password.request')
                ->withInput()
                ->with('error', $e->getMessage());
        }

        RateLimiter::hit($ipKey, 600);
        RateLimiter::hit($cooldownKey, PasswordOtpService::RESEND_COOLDOWN_SECONDS);

        $masked = $otpService->mask($otp->destination);
        $request->session()->put('password_reset_nis', $user->username);
        $request->session()->put('password_reset_destination', $masked);
        $request->session()->forget('password_reset_verified_otp_id');

        return redirect()->route('password.request')
            ->with('status', "Kode OTP 6 digit telah dikirim ke {$masked}. Cek kotak masuk atau folder Spam Anda.");
    }

    public function verifyOtp(Request $request)
    {
        $nis = trim((string) $request->session()->get('password_reset_nis', ''));
        if ($nis === '') {
            return redirect()->route('password.request')
                ->with('error', 'Sesi reset kata sandi tidak ditemukan. Silakan masukkan NIS terlebih dahulu.');
        }

        $otpInput = trim((string) $request->input('otp', ''));
        $request->merge(['otp' => $otpInput]);

        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ], [
            'otp.required' => 'Kode OTP 6 digit wajib diisi.',
            'otp.digits' => 'Kode OTP harus berupa 6 digit angka.',
        ]);

        $user = User::with('siswa')
            ->where('username', $nis)
            ->where('role', 'siswa')
            ->first();

        $otp = $user?->siswa
            ? PasswordOtp::where('siswa_id', $user->siswa->id)
                ->where('purpose', 'password_reset')
                ->whereNull('consumed_at')
                ->latest('id')
                ->first()
            : null;

        if (! $otp || $otp->expires_at->isPast() || $otp->attempts >= PasswordOtpService::MAX_ATTEMPTS || ! Hash::check($validated['otp'], $otp->code_hash)) {
            if ($otp) {
                $otp->increment('attempts');
            }

            return redirect()->route('password.request')
                ->withErrors(['otp' => 'Kode OTP tidak valid atau sudah kedaluwarsa.']);
        }

        $request->session()->put('password_reset_verified_otp_id', $otp->id);

        return redirect()->route('password.request')
            ->with('status', 'Kode OTP valid. Silakan buat kata sandi baru Anda.');
    }

    public function cancel(Request $request)
    {
        $request->session()->forget([
            'password_reset_nis',
            'password_reset_destination',
            'password_reset_verified_otp_id',
        ]);

        return redirect()->route('password.request');
    }

    public function reset(Request $request)
    {
        $nis = trim((string) $request->session()->get('password_reset_nis', ''));
        $verifiedOtpId = $request->session()->get('password_reset_verified_otp_id');

        if ($nis === '' || ! $verifiedOtpId) {
            return redirect()->route('password.request')
                ->with('error', 'Silakan verifikasi kode OTP terlebih dahulu sebelum mengganti kata sandi.');
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal terdiri dari 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $user = User::with('siswa')
            ->where('username', $nis)
            ->where('role', 'siswa')
            ->first();

        $otp = $user?->siswa
            ? PasswordOtp::where('id', $verifiedOtpId)
                ->where('siswa_id', $user->siswa->id)
                ->where('purpose', 'password_reset')
                ->whereNull('consumed_at')
                ->first()
            : null;

        if (! $otp || $otp->expires_at->isPast() || $otp->attempts >= PasswordOtpService::MAX_ATTEMPTS) {
            $request->session()->forget('password_reset_verified_otp_id');

            return redirect()->route('password.request')
                ->with('error', 'Sesi verifikasi OTP sudah kedaluwarsa. Silakan kirim ulang kode OTP.');
        }

        $otp->update(['consumed_at' => now()]);
        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'current_session_id' => null,
        ])->save();
        $user->tokens()->delete();

        RateLimiter::clear('password-otp-cooldown:'.$user->username);
        $request->session()->forget([
            'password_reset_nis',
            'password_reset_destination',
            'password_reset_verified_otp_id',
        ]);

        return redirect()->route('login')
            ->with('status', 'Kata sandi berhasil diatur ulang. Silakan masuk menggunakan kata sandi baru Anda.');
    }

    private function findSiswaUser(string $identifier): ?User
    {
        if (str_contains($identifier, '@')) {
            $normalizedEmail = mb_strtolower($identifier);
            $siswa = Siswa::where('email_google', $normalizedEmail)
                ->whereNotNull('email_google_verified_at')
                ->first();

            if ($siswa) {
                return User::with('siswa')
                    ->where('siswa_id', $siswa->id)
                    ->where('role', 'siswa')
                    ->first();
            }

            return User::with('siswa')
                ->where('email', $normalizedEmail)
                ->where('role', 'siswa')
                ->first();
        }

        return User::with('siswa')
            ->where('username', $identifier)
            ->where('role', 'siswa')
            ->first();
    }
}
