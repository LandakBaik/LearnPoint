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
        $validator = Validator::make($request->all(), ['nis' => ['required', 'string', 'max:30']]);
        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $key = 'password-otp:'.$request->ip().':'.$request->input('nis');
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return $this->errorResponse('Terlalu banyak permintaan. Coba lagi beberapa menit.', 429);
        }
        RateLimiter::hit($key, 600);

        $user = User::with('siswa')->where('username', $request->input('nis'))->where('role', 'siswa')->first();
        if ($user?->siswa && ! $user->siswa->email_google_verified_at) {
            return $this->errorResponse('Akun belum memiliki email Google terverifikasi. Silakan hubungi admin sekolah untuk bantuan reset password.', 422);
        }
        if ($user?->siswa && $user->status === 'aktif' && $user->siswa->status === 'aktif') {
            try {
                $otp = $otpService->issue($user->siswa);
            } catch (OtpDeliveryException $e) {
                return $this->errorResponse($e->getMessage(), 502);
            }

            return $this->successResponse(['destination' => $otpService->mask($otp->destination)], 'Jika data sesuai, kode OTP telah dikirim.');
        }

        return $this->successResponse(null, 'Jika data sesuai, kode OTP telah dikirim.');
    }

    public function reset(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nis' => ['required', 'string', 'max:30'], 'otp' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $user = User::with('siswa')->where('username', $request->input('nis'))->where('role', 'siswa')->first();
        $otp = $user?->siswa ? PasswordOtp::where('siswa_id', $user->siswa->id)->where('purpose', 'password_reset')->whereNull('consumed_at')->latest()->first() : null;
        if (! $otp || $otp->expires_at->isPast() || $otp->attempts >= 5 || ! Hash::check($request->input('otp'), $otp->code_hash)) {
            if ($otp) {
                $otp->increment('attempts');
            }

            return $this->validationErrorResponse(['otp' => ['Kode OTP tidak valid atau sudah kedaluwarsa.']]);
        }
        $otp->update(['consumed_at' => now()]);
        $user->update(['password' => Hash::make($request->input('password'))]);
        $user->tokens()->delete();

        return $this->successResponse(null, 'Kata sandi berhasil diubah. Silakan masuk kembali.');
    }
}
