<?php

namespace App\Http\Controllers;

use App\Exceptions\OtpDeliveryException;
use App\Models\PasswordOtp;
use App\Models\Siswa;
use App\Models\User;
use App\Services\PasswordOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class ProfileController extends Controller
{
    /**
     * Halaman Lihat Profil User (Read-only).
     */
    public function show()
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user && $user->isGuru() && $user->guru) {
            $user->guru->load(['guruMapels.mapel', 'kelas']);
        }
        if ($user && $user->isSiswa() && $user->siswa) {
            $user->siswa->load(['anggotaKelases.kelas']);
        }

        return view('profile.index', compact('user'));
    }

    /**
     * Halaman Edit Profil User.
     */
    public function edit()
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user && $user->isGuru() && $user->guru) {
            $user->guru->load(['guruMapels.mapel', 'kelas']);
        }
        if ($user && $user->isSiswa() && $user->siswa) {
            $user->siswa->load(['anggotaKelases.kelas']);
        }

        return view('profile.edit', compact('user'));
    }

    /**
     * Simpan Perubahan Profil User.
     *
     * Aturan Edit Profil:
     * 1. Admin/Operator/Kepala Sekolah: Hanya bisa ganti password saja. Edit nama dan email tidak diperbolehkan.
     * 2. Guru: Nama dan email tidak diperbolehkan diubah. Selain itu (nomor telepon, jenis kelamin, password) boleh diubah.
     * 3. Siswa: Hanya bisa ganti password saja. Edit nama dan email tidak diperbolehkan.
     */
    public function update(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->isGuru()) {
            // Guru: Boleh ubah nomor telepon (10-13 digit angka), jenis kelamin, dan password (opsional)
            $rules = [
                'nomor_telepon' => 'nullable|string|regex:/^[0-9]{10,13}$/',
                'jenis_kelamin' => 'nullable|in:Laki-laki,Perempuan,L,P',
                'current_password' => 'required_with:password|nullable|string|current_password',
                'password' => 'nullable|string|min:8|confirmed',
            ];

            $messages = [
                'nomor_telepon.regex' => 'Nomor telepon harus berupa angka dan berisikan 10 hingga 13 digit.',
                'jenis_kelamin.in' => 'Pilihan jenis kelamin tidak valid.',
                'current_password.required_with' => 'Kata sandi saat ini wajib diisi untuk mengganti kata sandi.',
                'current_password.current_password' => 'Kata sandi saat ini yang Anda masukkan salah.',
                'password.min' => 'Kata sandi baru minimal harus 8 karakter.',
                'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
            ];
        } else {
            // Admin (operator / kepala_sekolah) & Siswa: Hanya bisa ubah password
            $rules = [
                'current_password' => 'required|string|current_password',
                'password' => 'required|string|min:8|confirmed',
            ];

            $messages = [
                'current_password.required' => 'Kata sandi saat ini wajib diisi.',
                'current_password.current_password' => 'Kata sandi saat ini yang Anda masukkan salah.',
                'password.required' => 'Kata sandi baru wajib diisi.',
                'password.min' => 'Kata sandi baru minimal harus 8 karakter.',
                'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
            ];
        }

        $validated = $request->validate($rules, $messages);

        // Update password jika diisi
        if (! empty($validated['password'])) {
            $user->update([
                'password' => Hash::make($validated['password']),
            ]);
        }

        // Khusus Guru: update nomor_telepon & jenis_kelamin (nama & email TIDAK diubah)
        if ($user->isGuru() && $user->guru) {
            $guruData = [];
            if ($request->has('nomor_telepon')) {
                $guruData['nomor_telepon'] = $validated['nomor_telepon'] ?? null;
            }
            if ($request->has('jenis_kelamin')) {
                $guruData['jenis_kelamin'] = $validated['jenis_kelamin'] ?? null;
            }
            if (! empty($guruData)) {
                $user->guru->update($guruData);
            }
        }

        $successMessage = $user->isGuru()
            ? 'Profil Anda berhasil diperbarui.'
            : 'Kata sandi Anda berhasil diperbarui.';

        return redirect()->route('profile.show')->with('success', $successMessage);
    }

    public function editGoogleEmail(PasswordOtpService $otpService)
    {
        $user = Auth::user();
        abort_unless($user?->isSiswa() && $user->siswa, 403);

        $pendingOtp = $otpService->activePending($user->siswa, ['email_link', 'email_change']);

        $cooldownKey = 'email-link-cooldown:'.$user->siswa->id;
        $resendCooldown = RateLimiter::tooManyAttempts($cooldownKey, 1)
            ? RateLimiter::availableIn($cooldownKey)
            : 0;

        $changeCooldownEndsAt = $otpService->changeCooldownEndsAt($user->siswa);
        $changeCooldownSeconds = $otpService->changeCooldownRemainingSeconds($user->siswa);
        $changeCooldownLabel = $changeCooldownSeconds > 0
            ? $otpService->formatCooldownRemaining($changeCooldownSeconds)
            : null;

        return view('profile.google-email', compact(
            'user',
            'pendingOtp',
            'resendCooldown',
            'changeCooldownEndsAt',
            'changeCooldownSeconds',
            'changeCooldownLabel'
        ));
    }

    public function requestGoogleEmail(Request $request, PasswordOtpService $otpService)
    {
        $user = Auth::user();
        abort_unless($user?->isSiswa() && $user->siswa, 403);

        $isChanging = (bool) ($user->siswa->email_google_verified_at && $user->siswa->email_google);
        $purpose = $isChanging ? 'email_change' : 'email_link';

        $normalizedEmail = mb_strtolower(trim((string) $request->input('email_google', '')));
        $request->merge(['email_google' => $normalizedEmail]);

        if ($isChanging) {
            $remainingChangeSeconds = $otpService->changeCooldownRemainingSeconds($user->siswa);
            if ($remainingChangeSeconds > 0) {
                $waitLabel = $otpService->formatCooldownRemaining($remainingChangeSeconds);

                return redirect()->route('profile.google-email.edit')
                    ->with('warning', "Anda baru saja mengganti email Google. Perubahan berikutnya dapat dilakukan dalam {$waitLabel}.");
            }
        }

        $activePending = $otpService->activePending($user->siswa, ['email_link', 'email_change']);
        $isResendingSamePendingChange = $isChanging
            && $activePending
            && $activePending->purpose === 'email_change'
            && $activePending->destination === $normalizedEmail;

        $rules = [
            'email_google' => [
                'required',
                'string',
                'email:rfc',
                'regex:/^[^@\s]+@[^@\s]+\.[^@\s]+$/',
                'max:255',
                'unique:siswas,email_google,'.$user->siswa->id,
            ],
        ];

        if ($isChanging && ! $isResendingSamePendingChange) {
            $rules['current_password'] = ['required', 'string'];
        }

        $validated = $request->validate($rules, [
            'current_password.required' => 'Kata sandi saat ini wajib diisi untuk mengganti email Google.',
            'email_google.required' => 'Alamat email Google wajib diisi.',
            'email_google.email' => 'Format alamat email tidak valid.',
            'email_google.regex' => 'Format email harus valid dan menyertakan nama domain (contoh: nama@gmail.com).',
            'email_google.max' => 'Alamat email maksimal 255 karakter.',
            'email_google.unique' => 'Alamat email ini sudah ditautkan ke akun siswa lain.',
        ]);

        $emailGoogle = $validated['email_google'];

        if ($isChanging) {
            if ($emailGoogle === mb_strtolower((string) $user->siswa->email_google)) {
                return redirect()->route('profile.google-email.edit')
                    ->withInput()
                    ->withErrors(['email_google' => 'Alamat email baru harus berbeda dari email Google saat ini.']);
            }

            if (! $isResendingSamePendingChange && ! Hash::check((string) ($validated['current_password'] ?? ''), $user->password)) {
                return redirect()->route('profile.google-email.edit')
                    ->withInput($request->except('current_password'))
                    ->withErrors(['current_password' => 'Kata sandi saat ini yang Anda masukkan salah.']);
            }
        }

        $cooldownKey = 'email-link-cooldown:'.$user->siswa->id;
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);

            return redirect()->route('profile.google-email.edit')
                ->withInput($request->except('current_password'))
                ->with('warning', "Mohon tunggu {$seconds} detik sebelum mengirim ulang kode OTP.");
        }

        try {
            $otpService->issue($user->siswa, $purpose, $emailGoogle);
        } catch (OtpDeliveryException $e) {
            return redirect()->route('profile.google-email.edit')
                ->withInput($request->except('current_password'))
                ->with('error', $e->getMessage());
        }

        RateLimiter::hit($cooldownKey, PasswordOtpService::RESEND_COOLDOWN_SECONDS);

        return redirect()->route('profile.google-email.edit')
            ->with('email_link_sent', true)
            ->with('email_link_address', $emailGoogle)
            ->with('success', "Kode verifikasi 6 digit telah dikirim ke {$emailGoogle}. Cek kotak masuk atau folder Spam Anda.");
    }

    public function cancelGoogleEmail(PasswordOtpService $otpService)
    {
        $user = Auth::user();
        abort_unless($user?->isSiswa() && $user->siswa, 403);

        $otpService->clearPending($user->siswa, ['email_link', 'email_change']);

        return redirect()->route('profile.google-email.edit');
    }

    public function verifyGoogleEmail(Request $request, PasswordOtpService $otpService)
    {
        $user = Auth::user();
        abort_unless($user?->isSiswa() && $user->siswa, 403);

        $request->merge([
            'otp' => trim((string) $request->input('otp', '')),
        ]);

        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ], [
            'otp.required' => 'Kode OTP wajib diisi.',
            'otp.digits' => 'Kode OTP harus terdiri dari 6 digit angka.',
        ]);

        $otp = PasswordOtp::where('siswa_id', $user->siswa->id)
            ->whereIn('purpose', ['email_link', 'email_change'])
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $otp || $otp->expires_at->isPast() || $otp->attempts >= PasswordOtpService::MAX_ATTEMPTS || ! Hash::check($validated['otp'], $otp->code_hash)) {
            if ($otp) {
                $otp->increment('attempts');
            }

            return redirect()->route('profile.google-email.edit')
                ->withErrors(['otp' => 'Kode OTP tidak valid atau sudah kedaluwarsa.']);
        }

        $isChange = $otp->purpose === 'email_change';

        if ($isChange) {
            $remainingChangeSeconds = $otpService->changeCooldownRemainingSeconds($user->siswa);
            if ($remainingChangeSeconds > 0) {
                $waitLabel = $otpService->formatCooldownRemaining($remainingChangeSeconds);

                return redirect()->route('profile.google-email.edit')
                    ->with('warning', "Anda baru saja mengganti email Google. Perubahan berikutnya dapat dilakukan dalam {$waitLabel}.");
            }
        }

        $alreadyUsed = Siswa::where('email_google', $otp->destination)
            ->where('id', '!=', $user->siswa->id)
            ->exists();

        if ($alreadyUsed) {
            $otp->delete();

            return redirect()->route('profile.google-email.edit')
                ->withErrors(['email_google' => 'Alamat email ini sudah ditautkan ke akun siswa lain.']);
        }

        $oldEmail = $user->siswa->email_google;

        $otp->update(['consumed_at' => now()]);
        $user->siswa->update([
            'email_google' => $otp->destination,
            'email_google_verified_at' => now(),
        ]);

        RateLimiter::clear('email-link-cooldown:'.$user->siswa->id);

        if ($isChange && $oldEmail) {
            $otpService->notifyOldEmailChanged($user->siswa, $oldEmail, $otp->destination);
        }

        $successMessage = $isChange
            ? 'Email Google pemulihan berhasil diganti dan diverifikasi.'
            : 'Email Google berhasil ditautkan dan diverifikasi.';

        return redirect()->route('profile.show')->with('success', $successMessage);
    }
}
