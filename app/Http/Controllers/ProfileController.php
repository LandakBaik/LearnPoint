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

        $pendingOtp = $user->siswa->email_google_verified_at
            ? null
            : $otpService->activePending($user->siswa, 'email_link');

        $cooldownKey = 'email-link-cooldown:'.$user->siswa->id;
        $resendCooldown = RateLimiter::tooManyAttempts($cooldownKey, 1)
            ? RateLimiter::availableIn($cooldownKey)
            : 0;

        return view('profile.google-email', compact('user', 'pendingOtp', 'resendCooldown'));
    }

    public function requestGoogleEmail(Request $request, PasswordOtpService $otpService)
    {
        $user = Auth::user();
        abort_unless($user?->isSiswa() && $user->siswa, 403);

        if ($user->siswa->email_google_verified_at) {
            return redirect()->route('profile.google-email.edit')
                ->with('success', 'Email Google akun Anda sudah tertaut dan terverifikasi.');
        }

        $request->merge([
            'email_google' => mb_strtolower(trim((string) $request->input('email_google', ''))),
        ]);

        $validated = $request->validate([
            'email_google' => [
                'required',
                'string',
                'email:rfc',
                'regex:/^[^@\s]+@[^@\s]+\.[^@\s]+$/',
                'max:255',
                'unique:siswas,email_google,'.$user->siswa->id,
            ],
        ], [
            'email_google.required' => 'Alamat email Google wajib diisi.',
            'email_google.email' => 'Format alamat email tidak valid.',
            'email_google.regex' => 'Format email harus valid dan menyertakan nama domain (contoh: nama@gmail.com).',
            'email_google.max' => 'Alamat email maksimal 255 karakter.',
            'email_google.unique' => 'Alamat email ini sudah ditautkan ke akun siswa lain.',
        ]);

        $cooldownKey = 'email-link-cooldown:'.$user->siswa->id;
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);

            return redirect()->route('profile.google-email.edit')
                ->withInput()
                ->with('warning', "Mohon tunggu {$seconds} detik sebelum mengirim ulang kode OTP.");
        }

        $emailGoogle = $validated['email_google'];

        try {
            $otpService->issue($user->siswa, 'email_link', $emailGoogle);
        } catch (OtpDeliveryException $e) {
            return redirect()->route('profile.google-email.edit')
                ->withInput()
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

        $otpService->clearPending($user->siswa, 'email_link');

        return redirect()->route('profile.google-email.edit');
    }

    public function verifyGoogleEmail(Request $request)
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
            ->where('purpose', 'email_link')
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

        $alreadyUsed = Siswa::where('email_google', $otp->destination)
            ->where('id', '!=', $user->siswa->id)
            ->exists();

        if ($alreadyUsed) {
            $otp->delete();

            return redirect()->route('profile.google-email.edit')
                ->withErrors(['email_google' => 'Alamat email ini sudah ditautkan ke akun siswa lain.']);
        }

        $otp->update(['consumed_at' => now()]);
        $user->siswa->update([
            'email_google' => $otp->destination,
            'email_google_verified_at' => now(),
        ]);

        RateLimiter::clear('email-link-cooldown:'.$user->siswa->id);

        return redirect()->route('profile.show')->with('success', 'Email Google berhasil ditautkan dan diverifikasi.');
    }
}
