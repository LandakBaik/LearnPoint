<?php

namespace App\Services;

use App\Exceptions\OtpDeliveryException;
use App\Mail\OtpVerificationMail;
use App\Models\PasswordOtp;
use App\Models\Siswa;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PasswordOtpService
{
    public const EXPIRES_MINUTES = 10;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_ATTEMPTS = 5;

    public function activePending(Siswa $siswa, string $purpose = 'email_link'): ?PasswordOtp
    {
        return PasswordOtp::where('siswa_id', $siswa->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->latest('id')
            ->first();
    }

    public function clearPending(Siswa $siswa, string $purpose = 'email_link'): void
    {
        PasswordOtp::where('siswa_id', $siswa->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->delete();
    }

    public function resendCooldownRemaining(Siswa $siswa, string $purpose = 'email_link', int $cooldownSeconds = self::RESEND_COOLDOWN_SECONDS): int
    {
        $latest = PasswordOtp::where('siswa_id', $siswa->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $latest || ! $latest->created_at) {
            return 0;
        }

        $elapsed = (int) $latest->created_at->diffInSeconds(now(), false);

        return max(0, $cooldownSeconds - $elapsed);
    }

    public function issue(Siswa $siswa, string $purpose = 'password_reset', ?string $destination = null): PasswordOtp
    {
        $destination = $destination !== null ? mb_strtolower(trim($destination)) : $siswa->email_google;
        if (! $destination) {
            throw new \LogicException('Siswa belum memiliki email Google.');
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $recipientName = $siswa->nama_siswa ?: ($siswa->user?->name ?? 'Siswa');

        $otp = PasswordOtp::create([
            'siswa_id' => $siswa->id,
            'destination' => $destination,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::EXPIRES_MINUTES),
        ]);

        try {
            Mail::to($destination)->send(new OtpVerificationMail(
                code: $code,
                purpose: $purpose,
                recipientName: $recipientName,
                expiresInMinutes: self::EXPIRES_MINUTES,
            ));
        } catch (\Throwable $e) {
            $otp->delete();

            Log::error('Gagal mengirim email OTP LearnPoint.', [
                'siswa_id' => $siswa->id,
                'purpose' => $purpose,
                'destination' => $this->mask($destination),
                'mailer' => config('mail.default'),
                'error' => $e->getMessage(),
            ]);

            throw new OtpDeliveryException(
                'Gagal mengirim kode OTP ke email tujuan. Pastikan koneksi internet dan konfigurasi email server aktif, lalu coba lagi.',
                0,
                $e
            );
        }

        PasswordOtp::where('siswa_id', $siswa->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->where('id', '!=', $otp->id)
            ->delete();

        Log::info('Kode OTP LearnPoint berhasil dikirim.', [
            'siswa_id' => $siswa->id,
            'purpose' => $purpose,
            'destination' => $this->mask($destination),
            'mailer' => config('mail.default'),
        ]);

        return $otp;
    }

    public function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 2).str_repeat('*', max(2, mb_strlen($name) - 2)).'@'.$domain;
    }
}
