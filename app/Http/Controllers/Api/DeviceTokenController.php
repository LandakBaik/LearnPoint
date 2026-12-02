<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserDeviceToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class DeviceTokenController extends Controller
{
    /**
     * Simpan atau perbarui FCM token perangkat untuk pengguna yang sedang login.
     */
    public function store(Request $request)
    {
        $fcmToken = trim((string) $request->input('fcm_token', ''));

        $validator = Validator::make([
            'fcm_token'   => $fcmToken,
            'platform'    => $request->input('platform'),
            'device_name' => $request->input('device_name'),
        ], [
            'fcm_token'   => ['required', 'string', 'min:10', 'max:512'],
            'platform'    => ['nullable', 'string', 'in:android,ios,web'],
            'device_name' => ['nullable', 'string', 'max:150'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $user = $request->user();

        // Hapus token FCM lama milik user lain selain token aktif terbaru agar tidak menumpuk saat rotasi token
        $user->deviceTokens()->where('fcm_token', '!=', $fcmToken)->delete();

        $deviceToken = UserDeviceToken::registerForUser(
            $user->id,
            $fcmToken,
            (string) $request->input('platform', 'android'),
            $request->input('device_name')
        );

        return $this->successResponse([
            'id'           => $deviceToken->id,
            'platform'     => $deviceToken->platform,
            'device_name'  => $deviceToken->device_name,
            'last_used_at' => $deviceToken->last_used_at,
        ], 'Token perangkat berhasil didaftarkan.');
    }

    /**
     * Hapus FCM token perangkat saat pengguna logout atau menonaktifkan notifikasi.
     */
    public function destroy(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'fcm_token' => ['nullable', 'string', 'max:512'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $user = $request->user();
        $token = trim((string) $request->input('fcm_token', ''));

        if ($token !== '') {
            $deleted = UserDeviceToken::query()
                ->where('user_id', $user->id)
                ->where('fcm_token', $token)
                ->delete();
        } else {
            $deleted = $user->deviceTokens()->delete();
        }

        return $this->successResponse([
            'deleted_count' => $deleted,
        ], 'Token perangkat berhasil dihapus.');
    }
}
