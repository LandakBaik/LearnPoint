<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\OtpDeliveryException;
use App\Http\Controllers\Controller;
use App\Models\PasswordOtp;
use App\Models\User;
use App\Services\PasswordOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

class PasswordResetController extends Controller
{
    public function requestOtp(Request $request, PasswordOtpService $otpService)
    {
        $nis = trim((string) $request->input('nis', ''));

        $validator = Validator::make(['nis' => $nis], [
            'nis' => ['required', 'string', 'max:30'],
        ], [
            'nis.required' => 'NIS siswa wajib diisi.',
            'nis.max' => 'NIS maksimal 30 karakter.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $ipKey = 'password-otp-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 10)) {
            $seconds = RateLimiter::availableIn($ipKey);

            return $this->errorResponse("Terlalu banyak permintaan. Coba lagi dalam {$seconds} detik.", 429);
        }

        $user = User::with('siswa')
            ->where('username', $nis)
            ->where('role', 'siswa')
            ->first();

        if (! $user || ! $user->siswa) {
            RateLimiter::hit($ipKey, 600);

            return response()->json([
                'success' => false,
                'message' => 'Akun siswa dengan NIS tersebut tidak ditemukan. Silakan hubungi admin sekolah untuk bantuan.',
                'data' => [
                    'contact_admin' => true,
                    'reason' => 'not_found',
                ],
            ], 422);
        }

        if ($user->status !== 'aktif' || $user->siswa->status !== 'aktif') {
            return response()->json([
                'success' => false,
                'message' => 'Akun siswa ini sedang tidak aktif. Silakan hubungi admin sekolah untuk bantuan.',
                'data' => [
                    'contact_admin' => true,
                    'reason' => 'inactive',
                ],
            ], 422);
        }

        if (! $user->siswa->email_google_verified_at || ! $user->siswa->email_google) {
            return response()->json([
                'success' => false,
                'message' => 'Akun dengan NIS ini belum menautkan email Google terverifikasi. Silakan hubungi admin sekolah untuk bantuan reset password.',
                'data' => [
                    'contact_admin' => true,
                    'reason' => 'email_not_linked',
                ],
            ], 422);
        }

        $cooldownKey = 'password-otp-cooldown:'.$user->username;
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);

            return $this->errorResponse("Mohon tunggu {$seconds} detik sebelum mengirim ulang kode OTP.", 429);
        }

        try {
            $otp = $otpService->issue($user->siswa, 'password_reset');
        } catch (OtpDeliveryException $e) {
            return $this->errorResponse($e->getMessage(), 502);
        }

        RateLimiter::hit($ipKey, 600);
        RateLimiter::hit($cooldownKey, PasswordOtpService::RESEND_COOLDOWN_SECONDS);

        $masked = $otpService->mask($otp->destination);

        return $this->successResponse([
            'nis' => $user->username,
            'destination' => $masked,
            'expires_in_seconds' => PasswordOtpService::EXPIRES_MINUTES * 60,
            'resend_after_seconds' => PasswordOtpService::RESEND_COOLDOWN_SECONDS,
        ], "Kode OTP 6 digit telah dikirim ke {$masked}. Cek kotak masuk atau folder Spam Anda.");
    }

    public function verifyOtp(Request $request)
    {
        $nis = trim((string) $request->input('nis', ''));
        $otpInput = trim((string) $request->input('otp', ''));

        $validator = Validator::make(['nis' => $nis, 'otp' => $otpInput], [
            'nis' => ['required', 'string', 'max:30'],
            'otp' => ['required', 'digits:6'],
        ], [
            'nis.required' => 'NIS siswa wajib diisi.',
            'otp.required' => 'Kode OTP wajib diisi.',
            'otp.digits' => 'Kode OTP harus terdiri dari 6 digit angka.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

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

        if (! $otp || $otp->expires_at->isPast() || $otp->attempts >= PasswordOtpService::MAX_ATTEMPTS || ! Hash::check($otpInput, $otp->code_hash)) {
            if ($otp) {
                $otp->increment('attempts');
            }

            return $this->validationErrorResponse([
                'otp' => ['Kode OTP tidak valid atau sudah kedaluwarsa.'],
            ], 'Kode OTP tidak valid atau sudah kedaluwarsa.');
        }

        return $this->successResponse([
            'nis' => $user->username,
            'verified' => true,
        ], 'Kode OTP valid. Silakan buat kata sandi baru Anda.');
    }

    public function reset(Request $request)
    {
        $nis = trim((string) $request->input('nis', ''));
        $otpInput = trim((string) $request->input('otp', ''));

        $validator = Validator::make([
            'nis' => $nis,
            'otp' => $otpInput,
            'password' => $request->input('password'),
            'password_confirmation' => $request->input('password_confirmation'),
        ], [
            'nis' => ['required', 'string', 'max:30'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'nis.required' => 'NIS siswa wajib diisi.',
            'otp.required' => 'Kode OTP wajib diisi.',
            'otp.digits' => 'Kode OTP harus terdiri dari 6 digit angka.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal harus terdiri dari 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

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

        if (! $otp || $otp->expires_at->isPast() || $otp->attempts >= PasswordOtpService::MAX_ATTEMPTS || ! Hash::check($otpInput, $otp->code_hash)) {
            if ($otp) {
                $otp->increment('attempts');
            }

            return $this->validationErrorResponse([
                'otp' => ['Kode OTP tidak valid atau sudah kedaluwarsa.'],
            ], 'Kode OTP tidak valid atau sudah kedaluwarsa.');
        }

        $otp->update(['consumed_at' => now()]);
        $user->forceFill([
            'password' => Hash::make($request->input('password')),
            'current_session_id' => null,
        ])->save();
        $user->tokens()->delete();

        RateLimiter::clear('password-otp-cooldown:'.$user->username);

        return $this->successResponse(null, 'Kata sandi berhasil diubah. Silakan masuk kembali menggunakan kata sandi baru.');
    }
}
