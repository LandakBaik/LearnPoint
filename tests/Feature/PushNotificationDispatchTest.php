<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotificationJob;
use App\Models\Notifikasi;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\FcmPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PushNotificationDispatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_siswa_notification_dispatches_push_job(): void
    {
        Queue::fake();

        $siswa = User::factory()->create(['role' => 'siswa', 'status' => 'aktif']);

        Notifikasi::kirim(
            $siswa->id,
            'Tugas Baru: Matematika',
            'Kerjakan latihan bab 3 sebelum Jumat.',
            'tugas_baru',
            '/siswa/tugas/12',
            12,
            ['resource_type' => 'tugas', 'resource_id' => 12]
        );

        Queue::assertPushed(SendPushNotificationJob::class, function (SendPushNotificationJob $job) use ($siswa) {
            return $job->userIds === [$siswa->id]
                && $job->title === 'Tugas Baru: Matematika'
                && ($job->data['tipe'] ?? null) === 'tugas_baru'
                && ($job->data['id_referensi'] ?? null) === 12;
        });
    }

    public function test_guru_only_notification_does_not_dispatch_push_job(): void
    {
        Queue::fake();

        $guru = User::factory()->create(['role' => 'guru', 'status' => 'aktif']);

        Notifikasi::kirim(
            $guru->id,
            'Siswa Mengumpulkan Tugas',
            'Budi telah mengumpulkan tugas.',
            'tugas_dikumpulkan',
            '/guru/tugas/12',
            12
        );

        Queue::assertNotPushed(SendPushNotificationJob::class);
    }

    public function test_bulk_insert_dispatches_single_batch_push_job(): void
    {
        Queue::fake();

        $siswa1 = User::factory()->create(['role' => 'siswa', 'status' => 'aktif']);
        $siswa2 = User::factory()->create(['role' => 'siswa', 'status' => 'aktif']);

        Notifikasi::bulkInsertForUserIds(
            [$siswa1->id, $siswa2->id],
            'Ujian Baru: IPA',
            'Ujian akan dimulai pukul 08:00 WIB.',
            'ujian_baru',
            '/siswa/ujian/7',
            7,
            ['resource_type' => 'ujian', 'ujian_id' => 7]
        );

        Queue::assertPushed(SendPushNotificationJob::class, function (SendPushNotificationJob $job) use ($siswa1, $siswa2) {
            return count($job->userIds) === 2
                && in_array($siswa1->id, $job->userIds, true)
                && in_array($siswa2->id, $job->userIds, true)
                && ($job->data['tipe'] ?? null) === 'ujian_baru';
        });
    }

    public function test_fcm_push_service_sends_only_to_siswa_and_prunes_unregistered_tokens(): void
    {
        $siswa = User::factory()->create(['role' => 'siswa', 'status' => 'aktif']);
        $guru = User::factory()->create(['role' => 'guru', 'status' => 'aktif']);

        $validToken = str_repeat('v', 40);
        $staleToken = str_repeat('x', 40);
        $guruToken = str_repeat('g', 40);

        UserDeviceToken::registerForUser($siswa->id, $validToken, 'android');
        UserDeviceToken::registerForUser($siswa->id, $staleToken, 'ios');
        UserDeviceToken::registerForUser($guru->id, $guruToken, 'android');

        // Gunakan service account dummy + pre-cached OAuth token untuk pengujian HTTP fake
        $clientEmail = 'firebase-adminsdk@learnpoint-test.iam.gserviceaccount.com';
        $projectId = 'learnpoint-test';
        config(['firebase.credentials' => json_encode([
            'project_id'   => $projectId,
            'client_email' => $clientEmail,
            'private_key'  => 'dummy-private-key-for-unit-test',
            'token_uri'    => 'https://oauth2.googleapis.com/token',
        ])]);
        Cache::flush();
        Cache::put('fcm_oauth_token_' . md5($clientEmail . '|' . $projectId), 'fake-oauth-access-token', 3600);

        Http::fake([
            'https://fcm.googleapis.com/v1/projects/learnpoint-test/messages:send' => function ($request) use ($staleToken) {
                $token = data_get($request->data(), 'message.token');
                if ($token === $staleToken) {
                    return Http::response([
                        'error' => [
                            'code'    => 404,
                            'status'  => 'NOT_FOUND',
                            'details' => [
                                ['errorCode' => 'UNREGISTERED'],
                            ],
                        ],
                    ], 404);
                }

                return Http::response(['name' => 'projects/learnpoint-test/messages/123'], 200);
            },
        ]);

        $service = app(FcmPushService::class);
        $result = $service->sendToUserIds(
            [$siswa->id, $guru->id],
            'Pengingat Ujian',
            'Ujian dimulai 30 menit lagi.',
            ['tipe' => 'pengingat_ujian', 'id_referensi' => 9]
        );

        $this->assertFalse($result['skipped']);
        $this->assertSame(1, $result['sent']);
        $this->assertSame(1, $result['failed']);
        $this->assertSame(1, $result['pruned']);

        // Token stale harus terhapus, token valid siswa tetap ada, token guru tidak tersentuh
        $this->assertDatabaseHas('user_device_tokens', ['fcm_token' => $validToken]);
        $this->assertDatabaseMissing('user_device_tokens', ['fcm_token' => $staleToken]);
        $this->assertDatabaseHas('user_device_tokens', ['fcm_token' => $guruToken]);
    }
}
