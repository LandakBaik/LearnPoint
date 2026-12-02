<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\OtpDeliveryException;
use App\Http\Controllers\Controller;
use App\Models\PasswordOtp;
use App\Models\Siswa;
use App\Models\User;
use App\Services\PasswordOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

class ProfileController extends Controller
{
    /**
     * Ambil data profil lengkap pengguna yang sedang login.
     */
    public function show(Request $request, PasswordOtpService $otpService)
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isGuru() && $user->guru) {
            $user->guru->load(['guruMapels.mapel', 'kelas']);
        }

        $googleEmailPolicy = null;
        if ($user->isSiswa() && $user->siswa) {
            $user->siswa->load(['anggotaKelases.kelas', 'kelas.guru']);
            $cooldownEndsAt = $otpService->changeCooldownEndsAt($user->siswa);
            $cooldownSeconds = $otpService->changeCooldownRemainingSeconds($user->siswa);
            $pendingOtp = $otpService->activePending($user->siswa, ['email_link', 'email_change']);
            $resendCooldownKey = 'email-link-cooldown:'.$user->siswa->id;
            $resendCooldownSeconds = RateLimiter::tooManyAttempts($resendCooldownKey, 1)
                ? RateLimiter::availableIn($resendCooldownKey)
                : 0;

            $googleEmailPolicy = [
                'can_change' => $cooldownSeconds === 0,
                'change_cooldown_seconds' => $cooldownSeconds,
                'change_available_at' => $cooldownEndsAt?->toIso8601String(),
                'change_cooldown_label' => $cooldownSeconds > 0
                    ? $otpService->formatCooldownRemaining($cooldownSeconds)
                    : null,
                'resend_cooldown_seconds' => $resendCooldownSeconds,
                'pending_otp' => $pendingOtp ? [
                    'purpose' => $pendingOtp->purpose,
                    'is_change' => $pendingOtp->purpose === 'email_change',
                    'destination' => $otpService->mask($pendingOtp->destination),
                    'destination_email' => $pendingOtp->destination,
                    'expires_at' => $pendingOtp->expires_at?->toIso8601String(),
                ] : null,
            ];
        }

        return $this->successResponse([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role,
                'status' => $user->status,
            ],
            'detail' => $user->isGuru() ? $user->guru : ($user->isSiswa() ? $user->siswa : null),
            'google_email_policy' => $googleEmailPolicy,
        ]);
    }

    /**
     * Perbarui data profil (Hanya diperbolehkan untuk guru memperbarui kontak/biodata; Nama dan Email tidak dapat diubah).
     */
    public function update(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isSiswa()) {
            return $this->errorResponse('Siswa hanya dapat memperbarui kata sandi melalui menu Ubah Kata Sandi atau menautkan email Google melalui menu Tautkan Email.', 403);
        }

        if (! $user->isGuru()) {
            return $this->errorResponse('Nama dan email tidak diperbolehkan untuk diubah. Peran Anda hanya dapat memperbarui kata sandi akun.', 403);
        }

        $rules = [
            'nomor_telepon' => ['nullable', 'string', 'regex:/^[0-9]{10,13}$/'],
            'jenis_kelamin' => ['nullable', 'in:Laki-laki,Perempuan,L,P'],
            'current_password' => ['required_with:password', 'nullable', 'string'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ];

        $validator = Validator::make($request->all(), $rules, [
            'nomor_telepon.regex' => 'Nomor telepon harus berupa angka dan berisikan 10 hingga 13 digit.',
            'jenis_kelamin.in' => 'Pilihan jenis kelamin tidak valid.',
            'current_password.required_with' => 'Kata sandi saat ini wajib diisi untuk mengganti kata sandi.',
            'password.min' => 'Kata sandi baru minimal harus 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $validated = $validator->validated();

        if (! empty($validated['password'])) {
            if (! Hash::check($validated['current_password'] ?? '', $user->password)) {
                return $this->validationErrorResponse([
                    'current_password' => ['Kata sandi saat ini salah.'],
                ], 'Kata sandi saat ini yang Anda masukkan salah.');
            }

            $user->update([
                'password' => Hash::make($validated['password']),
            ]);
        }

        if ($user->guru) {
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

        return $this->successResponse([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role,
                'status' => $user->status,
            ],
            'detail' => $user->guru,
        ], 'Profil guru berhasil diperbarui.');
    }

    /**
     * Perbarui kata sandi akun.
     */
    public function updatePassword(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
            'password.min' => 'Kata sandi baru minimal harus terdiri dari 8 karakter.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        if (! Hash::check($request->current_password, $user->password)) {
            return $this->validationErrorResponse([
                'current_password' => ['Kata sandi saat ini salah.'],
            ], 'Kata sandi saat ini yang Anda masukkan salah.');
        }

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        return $this->successResponse(null, 'Kata sandi berhasil diperbarui.');
    }

    public function requestGoogleEmailVerification(Request $request, PasswordOtpService $otpService)
    {
        $user = $request->user();
        if (! $user->isSiswa() || ! $user->siswa) {
            return $this->forbiddenResponse();
        }

        $isChanging = (bool) ($user->siswa->email_google_verified_at && $user->siswa->email_google);
        $purpose = $isChanging ? 'email_change' : 'email_link';

        if ($isChanging) {
            $remainingChangeSeconds = $otpService->changeCooldownRemainingSeconds($user->siswa);
            if ($remainingChangeSeconds > 0) {
                $waitLabel = $otpService->formatCooldownRemaining($remainingChangeSeconds);

                return response()->json([
                    'success' => false,
                    'message' => "Anda baru saja mengganti email Google. Perubahan berikutnya dapat dilakukan dalam {$waitLabel}.",
                    'data' => [
                        'change_cooldown_seconds' => $remainingChangeSeconds,
                        'change_available_at' => $otpService->changeCooldownEndsAt($user->siswa)?->toIso8601String(),
                    ],
                ], 429);
            }
        }

        $emailInput = mb_strtolower(trim((string) $request->input('email_google', '')));
        $activePending = $otpService->activePending($user->siswa, ['email_link', 'email_change']);
        $isResendingSamePendingChange = $isChanging
            && $activePending
            && $activePending->purpose === 'email_change'
            && $activePending->destination === $emailInput;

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

        $payload = ['email_google' => $emailInput];
        if ($isChanging && ! $isResendingSamePendingChange) {
            $rules['current_password'] = ['required', 'string'];
            $payload['current_password'] = $request->input('current_password');
        }

        $validator = Validator::make($payload, $rules, [
            'current_password.required' => 'Kata sandi saat ini wajib diisi untuk mengganti email Google.',
            'email_google.required' => 'Alamat email Google wajib diisi.',
            'email_google.email' => 'Format alamat email tidak valid.',
            'email_google.regex' => 'Format email harus valid dan menyertakan nama domain (contoh: nama@gmail.com).',
            'email_google.max' => 'Alamat email maksimal 255 karakter.',
            'email_google.unique' => 'Alamat email ini sudah ditautkan ke akun siswa lain.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $email = $validator->validated()['email_google'];

        if ($isChanging) {
            if ($email === mb_strtolower((string) $user->siswa->email_google)) {
                return $this->validationErrorResponse([
                    'email_google' => ['Alamat email baru harus berbeda dari email Google saat ini.'],
                ], 'Alamat email baru harus berbeda dari email Google saat ini.');
            }

            if (! $isResendingSamePendingChange && ! Hash::check((string) ($payload['current_password'] ?? ''), $user->password)) {
                return $this->validationErrorResponse([
                    'current_password' => ['Kata sandi saat ini salah.'],
                ], 'Kata sandi saat ini yang Anda masukkan salah.');
            }
        }

        $cooldownKey = 'email-link-cooldown:'.$user->siswa->id;
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);

            return $this->errorResponse("Mohon tunggu {$seconds} detik sebelum mengirim ulang kode OTP.", 429);
        }

        try {
            $otp = $otpService->issue($user->siswa, $purpose, $email);
        } catch (OtpDeliveryException $e) {
            return $this->errorResponse($e->getMessage(), 502);
        }

        RateLimiter::hit($cooldownKey, PasswordOtpService::RESEND_COOLDOWN_SECONDS);

        return $this->successResponse([
            'is_change' => $isChanging,
            'destination' => $otpService->mask($otp->destination),
            'destination_email' => $otp->destination,
            'expires_in_seconds' => PasswordOtpService::EXPIRES_MINUTES * 60,
            'resend_after_seconds' => PasswordOtpService::RESEND_COOLDOWN_SECONDS,
        ], "Kode verifikasi 6 digit telah dikirim ke {$otp->destination}. Cek kotak masuk atau folder Spam Anda.");
    }

    public function cancelGoogleEmailVerification(Request $request, PasswordOtpService $otpService)
    {
        $user = $request->user();
        if (! $user->isSiswa() || ! $user->siswa) {
            return $this->forbiddenResponse();
        }

        $otpService->clearPending($user->siswa, ['email_link', 'email_change']);

        return $this->successResponse(null, 'Permintaan verifikasi email dibatalkan.');
    }

    public function verifyGoogleEmail(Request $request, PasswordOtpService $otpService)
    {
        $user = $request->user();
        if (! $user->isSiswa() || ! $user->siswa) {
            return $this->forbiddenResponse();
        }

        $otpInput = trim((string) $request->input('otp', ''));

        $validator = Validator::make(['otp' => $otpInput], [
            'otp' => ['required', 'digits:6'],
        ], [
            'otp.required' => 'Kode OTP wajib diisi.',
            'otp.digits' => 'Kode OTP harus terdiri dari 6 digit angka.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $otp = PasswordOtp::where('siswa_id', $user->siswa->id)
            ->whereIn('purpose', ['email_link', 'email_change'])
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $otp || $otp->expires_at->isPast() || $otp->attempts >= PasswordOtpService::MAX_ATTEMPTS || ! Hash::check($otpInput, $otp->code_hash)) {
            if ($otp) {
                $otp->increment('attempts');
            }

            return $this->validationErrorResponse(['otp' => ['Kode OTP tidak valid atau sudah kedaluwarsa.']]);
        }

        $isChange = $otp->purpose === 'email_change';

        if ($isChange) {
            $remainingChangeSeconds = $otpService->changeCooldownRemainingSeconds($user->siswa);
            if ($remainingChangeSeconds > 0) {
                $waitLabel = $otpService->formatCooldownRemaining($remainingChangeSeconds);

                return $this->errorResponse("Anda baru saja mengganti email Google. Perubahan berikutnya dapat dilakukan dalam {$waitLabel}.", 429);
            }
        }

        $alreadyUsed = Siswa::where('email_google', $otp->destination)
            ->where('id', '!=', $user->siswa->id)
            ->exists();

        if ($alreadyUsed) {
            $otp->delete();

            return $this->validationErrorResponse(['email_google' => ['Alamat email ini sudah ditautkan ke akun siswa lain.']]);
        }

        $oldEmail = $user->siswa->email_google;

        $otp->update(['consumed_at' => now()]);
        $user->siswa->update(['email_google' => $otp->destination, 'email_google_verified_at' => now()]);
        RateLimiter::clear('email-link-cooldown:'.$user->siswa->id);

        if ($isChange && $oldEmail) {
            $otpService->notifyOldEmailChanged($user->siswa, $oldEmail, $otp->destination);
        }

        $message = $isChange
            ? 'Email Google pemulihan berhasil diganti dan diverifikasi.'
            : 'Email Google berhasil ditautkan dan diverifikasi.';

        return $this->successResponse(['detail' => $user->siswa->fresh()], $message);
    }
}
