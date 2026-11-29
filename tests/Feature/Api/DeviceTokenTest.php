<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeviceTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_siswa_can_register_and_update_fcm_token(): void
    {
        $siswa = User::factory()->create([
            'role'   => 'siswa',
            'status' => 'aktif',
        ]);

        Sanctum::actingAs($siswa);

        $token = str_repeat('a', 40);

        $response = $this->postJson('/api/device-tokens', [
            'fcm_token'   => $token,
            'platform'    => 'android',
            'device_name' => 'Pixel 8',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.platform', 'android');

        $this->assertDatabaseHas('user_device_tokens', [
            'user_id'     => $siswa->id,
            'fcm_token'   => $token,
            'platform'    => 'android',
            'device_name' => 'Pixel 8',
        ]);
    }

    public function test_same_device_token_transfers_ownership_when_another_user_logs_in(): void
    {
        $siswaA = User::factory()->create(['role' => 'siswa', 'status' => 'aktif']);
        $siswaB = User::factory()->create(['role' => 'siswa', 'status' => 'aktif']);
        $sharedToken = str_repeat('b', 40);

        UserDeviceToken::registerForUser($siswaA->id, $sharedToken, 'android', 'HP Bersama');

        Sanctum::actingAs($siswaB);
        $this->postJson('/api/device-tokens', [
            'fcm_token' => $sharedToken,
            'platform'  => 'android',
        ])->assertOk();

        $this->assertDatabaseCount('user_device_tokens', 1);
        $this->assertDatabaseHas('user_device_tokens', [
            'user_id'   => $siswaB->id,
            'fcm_token' => $sharedToken,
        ]);
    }

    public function test_siswa_can_delete_fcm_token_and_logout_clears_tokens(): void
    {
        $siswa = User::factory()->create(['role' => 'siswa', 'status' => 'aktif']);
        $token = str_repeat('c', 40);

        UserDeviceToken::registerForUser($siswa->id, $token, 'ios', 'iPhone 15');

        Sanctum::actingAs($siswa);

        $this->deleteJson('/api/device-tokens', [
            'fcm_token' => $token,
        ])->assertOk()
            ->assertJsonPath('data.deleted_count', 1);

        $this->assertDatabaseMissing('user_device_tokens', [
            'fcm_token' => $token,
        ]);

        // Daftarkan lagi lalu uji logout membersihkan token
        UserDeviceToken::registerForUser($siswa->id, $token, 'android');
        $this->postJson('/api/logout')->assertOk();

        $this->assertDatabaseCount('user_device_tokens', 0);
    }
}
