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
        $validator = Validator::make($request->all(), [
            'fcm_token'   => ['required', 'string', 'min:10', 'max:512'],
            'platform'    => ['nullable', 'string', 'in:android,ios,web'],
            'device_name' => ['nullable', 'string', 'max:150'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $user = $request->user();
        $deviceToken = UserDeviceToken::registerForUser(
            $user->id,
            $request->input('fcm_token'),
            $request->input('platform', 'android'),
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
