<?php

namespace App\Services;

use App\Models\UserDeviceToken;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FcmPushService
{
    /**
     * Role default yang diizinkan menerima push notification mobile.
     * Tambahkan 'guru' di config/firebase.php ketika aplikasi mobile guru siap.
     */
    public const PUSH_ENABLED_ROLES = ['siswa'];

    protected const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /**
     * Kirim push notification FCM HTTP v1 ke sekumpulan user_id.
     *
     * @param  array<int>  $userIds
     * @param  array<string, mixed>  $data
     * @return array{sent: int, failed: int, pruned: int, skipped: bool}
     */
    public function sendToUserIds(array $userIds, string $title, string $body, array $data = []): array
    {
        $cleanUserIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (empty($cleanUserIds)) {
            return ['sent' => 0, 'failed' => 0, 'pruned' => 0, 'skipped' => true];
        }

        $serviceAccount = $this->loadServiceAccount();
        if (!$serviceAccount) {
            Log::warning('FCM push dilewati: kredensial Firebase (FIREBASE_CREDENTIALS) belum tersedia atau tidak valid.');
            return ['sent' => 0, 'failed' => 0, 'pruned' => 0, 'skipped' => true];
        }

        $enabledRoles = config('firebase.push_enabled_roles', self::PUSH_ENABLED_ROLES);

        $tokens = UserDeviceToken::query()
            ->whereIn('user_id', $cleanUserIds)
            ->whereHas('user', function ($q) use ($enabledRoles) {
                $q->where('status', '!=', 'nonaktif')
                    ->whereIn('role', $enabledRoles);
            })
            ->pluck('fcm_token')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($tokens)) {
            return ['sent' => 0, 'failed' => 0, 'pruned' => 0, 'skipped' => true];
        }

        $accessToken = $this->getAccessToken($serviceAccount);
        if (!$accessToken) {
            return ['sent' => 0, 'failed' => count($tokens), 'pruned' => 0, 'skipped' => false];
        }

        $projectId = $serviceAccount['project_id'];
        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $stringData = $this->stringifyData($data);

        $sent = 0;
        $failed = 0;
        $invalidTokens = [];

        // Kirim paralel dalam batch 25 token agar cepat dan tidak membebani koneksi
        foreach (array_chunk($tokens, 25) as $tokenChunk) {
            $responses = Http::pool(function (Pool $pool) use ($tokenChunk, $endpoint, $accessToken, $title, $body, $stringData) {
                foreach ($tokenChunk as $index => $token) {
                    $pool->as((string) $index)
                        ->withToken($accessToken)
                        ->acceptJson()
                        ->timeout(10)
                        ->post($endpoint, [
                            'message' => [
                                'token'        => $token,
                                'notification' => [
                                    'title' => $title,
                                    'body'  => $body,
                                ],
                                'data'    => $stringData,
                                'android' => [
                                    'priority'     => 'HIGH',
                                    'notification' => [
                                        'channel_id' => 'learnpoint_default',
                                        'sound'      => 'default',
                                    ],
                                ],
                                'apns' => [
                                    'headers' => [
                                        'apns-priority' => '10',
                                    ],
                                    'payload' => [
                                        'aps' => [
                                            'sound'             => 'default',
                                            'content-available' => 1,
                                        ],
                                    ],
                                ],
                            ],
                        ]);
                }
            });

            foreach ($tokenChunk as $index => $token) {
                $response = $responses[(string) $index] ?? null;
                if ($response instanceof Throwable) {
                    $failed++;
                    Log::error('Gagal mengirim FCM push notification (exception).', [
                        'error' => $response->getMessage(),
                    ]);
                    continue;
                }

                if ($response && $response->successful()) {
                    $sent++;
                    continue;
                }

                $failed++;
                $errorBody = $response ? $response->json() : [];
                $errorCode = $this->extractFcmErrorCode($errorBody);

                if (in_array($errorCode, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
                    $invalidTokens[] = $token;
                } else {
                    Log::warning('FCM HTTP v1 menolak pengiriman push notification.', [
                        'status'     => $response?->status(),
                        'error_code' => $errorCode,
                        'body'       => $errorBody,
                    ]);
                }
            }
        }

        $pruned = 0;
        $invalidTokens = array_values(array_unique(array_filter($invalidTokens)));
        if (!empty($invalidTokens)) {
            $pruned = UserDeviceToken::query()
                ->whereIn('fcm_token', $invalidTokens)
                ->delete();
        }

        return [
            'sent'    => $sent,
            'failed'  => $failed,
            'pruned'  => $pruned,
            'skipped' => false,
        ];
    }

    /**
     * Periksa apakah file kredensial Firebase tersedia dan valid.
     */
    public function isConfigured(): bool
    {
        return $this->loadServiceAccount() !== null;
    }

    /**
     * Muat JSON Service Account dari path konfigurasi.
     *
     * @return array{project_id: string, client_email: string, private_key: string, token_uri: string}|null
     */
    protected function loadServiceAccount(): ?array
    {
        $configuredPath = config('firebase.credentials');
        if (!is_string($configuredPath) || trim($configuredPath) === '') {
            return null;
        }

        $trimmed = trim($configuredPath);
        $rawJson = null;

        if (str_starts_with($trimmed, '{')) {
            $rawJson = $trimmed;
        } else {
            $resolvedPath = is_file($trimmed) ? $trimmed : base_path($trimmed);
            if (!is_file($resolvedPath) || !is_readable($resolvedPath)) {
                return null;
            }
            $rawJson = file_get_contents($resolvedPath);
        }

        if (!is_string($rawJson) || $rawJson === '') {
            return null;
        }

        $decoded = json_decode($rawJson, true);
        if (
            !is_array($decoded)
            || empty($decoded['project_id'])
            || empty($decoded['client_email'])
            || empty($decoded['private_key'])
        ) {
            return null;
        }

        return [
            'project_id'   => (string) $decoded['project_id'],
            'client_email' => (string) $decoded['client_email'],
            'private_key'  => (string) $decoded['private_key'],
            'token_uri'    => (string) ($decoded['token_uri'] ?? 'https://oauth2.googleapis.com/token'),
        ];
    }

    /**
     * Ambil OAuth2 Bearer access token dari Google (di-cache 50 menit).
     *
     * @param  array{project_id: string, client_email: string, private_key: string, token_uri: string}  $serviceAccount
     */
    protected function getAccessToken(array $serviceAccount): ?string
    {
        $cacheKey = 'fcm_oauth_token_' . md5($serviceAccount['client_email'] . '|' . $serviceAccount['project_id']);

        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($serviceAccount) {
            try {
                $jwt = $this->createSignedJwt($serviceAccount);
                if (!$jwt) {
                    return null;
                }

                $response = Http::asForm()
                    ->timeout(10)
                    ->post($serviceAccount['token_uri'], [
                        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                        'assertion'  => $jwt,
                    ]);

                if (!$response->successful()) {
                    Log::error('Gagal menukar JWT menjadi Google OAuth2 access token untuk FCM.', [
                        'status' => $response->status(),
                        'body'   => $response->body(),
                    ]);
                    return null;
                }

                return $response->json('access_token');
            } catch (Throwable $e) {
                Log::error('Exception saat mengambil OAuth2 access token FCM.', [
                    'error' => $e->getMessage(),
                ]);
                return null;
            }
        });
    }

    /**
     * Buat JWT bertanda tangan RS256 menggunakan private key Service Account.
     *
     * @param  array{project_id: string, client_email: string, private_key: string, token_uri: string}  $serviceAccount
     */
    protected function createSignedJwt(array $serviceAccount): ?string
    {
        $now = time();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']) ?: '');
        $claims = $this->base64UrlEncode(json_encode([
            'iss'   => $serviceAccount['client_email'],
            'scope' => self::FCM_SCOPE,
            'aud'   => $serviceAccount['token_uri'],
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]) ?: '');

        $signingInput = "{$header}.{$claims}";
        $signature = '';
        $ok = openssl_sign($signingInput, $signature, $serviceAccount['private_key'], OPENSSL_ALGO_SHA256);

        if (!$ok) {
            Log::error('openssl_sign gagal menandatangani JWT Service Account Firebase.');
            return null;
        }

        return $signingInput . '.' . $this->base64UrlEncode($signature);
    }

    protected function base64UrlEncode(string $input): string
    {
        return rtrim(strtr(base64_encode($input), '+/', '-_'), '=');
    }

    /**
     * Ekstrak error code FCM dari response JSON error Google.
     *
     * @param  mixed  $errorBody
     */
    protected function extractFcmErrorCode(mixed $errorBody): ?string
    {
        if (!is_array($errorBody)) {
            return null;
        }

        $details = $errorBody['error']['details'] ?? [];
        if (is_array($details)) {
            foreach ($details as $detail) {
                if (is_array($detail) && !empty($detail['errorCode'])) {
                    return (string) $detail['errorCode'];
                }
            }
        }

        return isset($errorBody['error']['status']) ? (string) $errorBody['error']['status'] : null;
    }

    /**
     * FCM mewajibkan seluruh nilai di payload `data` bertipe string.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    protected function stringifyData(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            $strKey = (string) $key;
            if (is_bool($value)) {
                $result[$strKey] = $value ? 'true' : 'false';
            } elseif (is_array($value) || is_object($value)) {
                $encoded = json_encode($value);
                if ($encoded !== false) {
                    $result[$strKey] = $encoded;
                }
            } else {
                $result[$strKey] = (string) $value;
            }
        }

        return $result;
    }
}
