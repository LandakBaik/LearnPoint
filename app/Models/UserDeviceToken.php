<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserDeviceToken extends Model
{
    use HasFactory;

    protected $table = 'user_device_tokens';

    protected $fillable = [
        'user_id',
        'fcm_token',
        'platform',
        'device_name',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Daftarkan atau perbarui token FCM perangkat.
     * Jika token yang sama sebelumnya dipakai akun lain di HP yang sama,
     * kepemilikan otomatis berpindah ke user yang sedang login.
     */
    public static function registerForUser(
        int $userId,
        string $fcmToken,
        string $platform = 'android',
        ?string $deviceName = null
    ): self {
        return self::updateOrCreate(
            ['fcm_token' => trim($fcmToken)],
            [
                'user_id'      => $userId,
                'platform'     => strtolower(trim($platform)) ?: 'android',
                'device_name'  => $deviceName ? mb_substr(trim($deviceName), 0, 150) : null,
                'last_used_at' => now(),
            ]
        );
    }
}
