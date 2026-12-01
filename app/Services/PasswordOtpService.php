<?php

namespace App\Services;

use App\Exceptions\OtpDeliveryException;
use App\Mail\EmailChangedNoticeMail;
use App\Mail\OtpVerificationMail;
use App\Models\PasswordOtp;
use App\Models\Siswa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PasswordOtpService
{
    public const EXPIRES_MINUTES = 10;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const CHANGE_COOLDOWN_DAYS = 14;

    public const MAX_ATTEMPTS = 5;

    /**
     * @param  string|array<int, string>  $purpose
     */
    public function activePending(Siswa $siswa, string|array $purpose = ['email_link', 'email_change']): ?PasswordOtp
    {
        $purposes = is_array($purpose) ? $purpose : [$purpose];

        return PasswordOtp::where('siswa_id', $siswa->id)
            ->whereIn('purpose', $purposes)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->latest('id')
            ->first();
    }

    /**
     * @param  string|array<int, string>  $purpose
     */
    public function clearPending(Siswa $siswa, string|array $purpose = ['email_link', 'email_change']): void
    {
        $purposes = is_array($purpose) ? $purpose : [$purpose];

        PasswordOtp::where('siswa_id', $siswa->id)
            ->whereIn('purpose', $purposes)
            ->whereNull('consumed_at')
            ->delete();
    }

    public function changeCooldownEndsAt(Siswa $siswa): ?Carbon
    {
        if (! $siswa->email_google_verified_at) {
            return null;
        }

        $lastChange = PasswordOtp::where('siswa_id', $siswa->id)
            ->where('purpose', 'email_change')
            ->whereNotNull('consumed_at')
            ->latest('consumed_at')
            ->first();

        if (! $lastChange?->consumed_at) {
            return null;
        }

        $availableAt = $lastChange->consumed_at->copy()->addDays(self::CHANGE_COOLDOWN_DAYS);

        return $availableAt->isFuture() ? $availableAt : null;
    }

    public function changeCooldownRemainingSeconds(Siswa $siswa): int
    {
        $endsAt = $this->changeCooldownEndsAt($siswa);
        if (! $endsAt) {
            return 0;
        }

        return max(0, (int) now()->diffInSeconds($endsAt, false));
    }

    public function formatCooldownRemaining(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0 menit';
        }

        $days = intdiv($seconds, 86400);
        $remainingAfterDays = $seconds % 86400;
        $hours = intdiv($remainingAfterDays, 3600);
        $minutes = (int) ceil(($remainingAfterDays % 3600) / 60);

        if ($minutes === 60) {
            $hours++;
            $minutes = 0;
        }
        if ($hours === 24) {
            $days++;
            $hours = 0;
        }

        if ($days > 0 && $hours > 0) {
            return "{$days} hari {$hours} jam";
        }
        if ($days > 0) {
            return "{$days} hari";
        }
        if ($hours > 0 && $minutes > 0) {
            return "{$hours} jam {$minutes} menit";
        }
        if ($hours > 0) {
            return "{$hours} jam";
        }

        return max(1, $minutes).' menit';
    }

    public function adminUnlinkGoogleEmail(Siswa $siswa): void
    {
        $siswa->update([
            'email_google' => null,
            'email_google_verified_at' => null,
        ]);

        PasswordOtp::where('siswa_id', $siswa->id)
            ->where(function ($query) {
                $query->whereNull('consumed_at')
                    ->orWhere('purpose', 'email_change');
            })
            ->delete();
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

        $cleanupPurposes = in_array($purpose, ['email_link', 'email_change'], true)
            ? ['email_link', 'email_change']
            : [$purpose];

        PasswordOtp::where('siswa_id', $siswa->id)
            ->whereIn('purpose', $cleanupPurposes)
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

    public function notifyOldEmailChanged(Siswa $siswa, string $oldEmail, string $newEmail): void
    {
        if (mb_strtolower(trim($oldEmail)) === mb_strtolower(trim($newEmail))) {
            return;
        }

        $recipientName = $siswa->nama_siswa ?: ($siswa->user?->name ?? 'Siswa');

        try {
            Mail::to($oldEmail)->send(new EmailChangedNoticeMail(
                recipientName: $recipientName,
                maskedNewEmail: $this->mask($newEmail),
                changedAtFormatted: now()->locale('id')->translatedFormat('d F Y, H:i').' WIB',
            ));
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim notifikasi perubahan email ke email lama.', [
                'siswa_id' => $siswa->id,
                'old_email' => $this->mask($oldEmail),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 2).str_repeat('*', max(2, mb_strlen($name) - 2)).'@'.$domain;
    }
}
