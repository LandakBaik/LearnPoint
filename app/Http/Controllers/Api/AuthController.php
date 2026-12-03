<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    /**
     * Mobile login endpoint.
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'login'       => ['required', 'string'],
            'password'    => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:150'],
            'fcm_token'   => ['nullable', 'string', 'min:10', 'max:512'],
            'platform'    => ['nullable', 'string', 'in:android,ios,web'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $login = $request->login;
        $fieldType = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $user = User::with(['siswa.kelas', 'siswa.waliMurid'])->where($fieldType, $login)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return $this->unauthorizedResponse('Username/Email atau kata sandi yang Anda masukkan salah.');
        }

        if (!$user->isSiswa()) {
            return $this->forbiddenResponse('Aplikasi mobile hanya diperuntukkan bagi akun Siswa. Silakan gunakan versi web.');
        }

        if ($blockMessage = $user->getAccessBlockMessage()) {
            return $this->forbiddenResponse($blockMessage);
        }

        $deviceName = $request->input('device_name', 'Mobile App');

        // Hapus token sebelumnya agar hanya satu sesi mobile yang aktif per akun
        $revokedTokensCount = $user->tokens()->delete();

        // Bersihkan FCM token perangkat lama milik user agar tidak salah kirim notifikasi
        $user->deviceTokens()->delete();

        if ($request->filled('fcm_token')) {
            UserDeviceToken::registerForUser(
                $user->id,
                (string) $request->input('fcm_token'),
                (string) $request->input('platform', 'android'),
                $deviceName
            );
        }

        $token = $user->createToken($deviceName)->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'token_type' => 'Bearer',
            'device_name' => $deviceName,
            'previous_session_revoked' => $revokedTokensCount > 0,
            'user'  => [
                'id'       => $user->id,
                'name'     => $user->name,
                'username' => $user->username,
                'email'    => $user->email,
                'role'     => $user->role,
                'status'   => $user->status,
                'siswa'    => $user->siswa,
            ],
        ], 'Login berhasil.');
    }

    /**
     * Get authenticated user profile & verify active session.
     */
    public function me(Request $request)
    {
        $user = $request->user()->load(['siswa.kelas', 'siswa.waliMurid']);

        if (!$user->isSiswa()) {
            $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }

            return $this->forbiddenResponse('Aplikasi mobile hanya diperuntukkan bagi akun Siswa. Silakan gunakan versi web.');
        }

        if ($blockMessage = $user->getAccessBlockMessage()) {
            $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }

            return $this->forbiddenResponse($blockMessage);
        }

        $currentToken = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
        $deviceName = $currentToken instanceof \Laravel\Sanctum\PersonalAccessToken ? $currentToken->name : null;

        return $this->successResponse([
            'authenticated' => true,
            'device_name'   => $deviceName,
            'user' => [
                'id'       => $user->id,
                'name'     => $user->name,
                'username' => $user->username,
                'email'    => $user->email,
                'role'     => $user->role,
                'status'   => $user->status,
                'siswa'    => $user->siswa,
            ],
        ]);
    }

    /**
     * Logout and revoke token.
     */
    public function logout(Request $request)
    {
        $user = $request->user();
        $fcmToken = trim((string) $request->input('fcm_token', ''));

        if ($user) {
            if ($fcmToken !== '') {
                UserDeviceToken::query()
                    ->where('user_id', $user->id)
                    ->where('fcm_token', $fcmToken)
                    ->delete();
            } else {
                $user->deviceTokens()->delete();
            }
        }

        $token = $user?->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return $this->successResponse(null, 'Berhasil keluar (logout).');
    }
}
