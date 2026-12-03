<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\User;
use App\Models\WaliMurid;
use Database\Seeders\WaliMuridSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WaliMuridMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private function createOperatorAndPeriod(): array
    {
        $period = AcademicPeriod::current();

        $operator = User::factory()->create([
            'role'   => 'operator',
            'status' => 'aktif',
        ]);

        $kelas7A = Kelas::create(['nama_kelas' => '7-A', 'tingkatan' => 7]);
        $kelas8B = Kelas::create(['nama_kelas' => '8-B', 'tingkatan' => 8]);

        return compact('period', 'operator', 'kelas7A', 'kelas8B');
    }

    public function test_create_siswa_requires_new_wali_fields_when_existing_wali_not_selected(): void
    {
        $ctx = $this->createOperatorAndPeriod();

        $response = $this->actingAs($ctx['operator'])->post(route('siswa.store'), [
            'nama_siswa'    => 'Andi Pratama',
            'nis'           => '260001',
            'angkatan'      => 2026,
            'jenis_kelamin' => 'L',
            'kelas_id'      => $ctx['kelas7A']->id,
            'status'        => 'aktif',
        ]);

        $response->assertSessionHasErrors(['wali_murid_id', 'wali_baru_nama', 'wali_baru_nomor_hp']);
        $this->assertDatabaseCount('siswas', 0);
        $this->assertDatabaseCount('wali_murids', 0);
    }

    public function test_auto_creates_wali_murid_account_with_guru_honorer_username_format_and_multi_child_support(): void
    {
        $ctx = $this->createOperatorAndPeriod();

        // Anak 1: Tambah siswa dengan Wali Murid baru -> akun wali_murid dibuat otomatis dengan format username seperti Guru Honorer
        $res1 = $this->actingAs($ctx['operator'])->post(route('siswa.store'), [
            'nama_siswa'         => 'Budi Santoso',
            'nis'                => '260101',
            'angkatan'           => 2026,
            'jenis_kelamin'      => 'L',
            'kelas_id'           => $ctx['kelas7A']->id,
            'wali_baru_nama'     => 'H. Hendra Santoso, S.E.',
            'wali_baru_nomor_hp' => '081234567890',
            'status'             => 'aktif',
        ]);

        $res1->assertRedirect(route('siswa.index'));
        $res1->assertSessionHas('success');

        $wali = WaliMurid::where('nomor_hp', '081234567890')->firstOrFail();
        $waliUser = User::where('wali_murid_id', $wali->id)->first();
        $this->assertNotNull($waliUser);
        $this->assertSame('wali_murid', $waliUser->role);
        $this->assertSame('hendra.santoso', $waliUser->username);
        $this->assertSame('hendra.santoso@wali.learnpoint.sch.id', $waliUser->email);
        $this->assertTrue(Hash::check(User::defaultPasswordForRole('wali_murid'), $waliUser->password));

        // Anak 2: Pilih wali yang sudah ada (Opsi B: multi-anak) -> tidak buat akun wali duplikat
        $res2 = $this->actingAs($ctx['operator'])->post(route('siswa.store'), [
            'nama_siswa'    => 'Citra Santoso',
            'nis'           => '260102',
            'angkatan'      => 2025,
            'jenis_kelamin' => 'P',
            'kelas_id'      => $ctx['kelas8B']->id,
            'wali_murid_id' => $wali->id,
            'status'        => 'aktif',
        ]);

        $res2->assertRedirect(route('siswa.index'));
        $this->assertSame(1, User::where('role', 'wali_murid')->count());
        $this->assertSame(2, $wali->siswas()->count());
    }

    public function test_wali_murid_seeder_creates_user_accounts_automatically(): void
    {
        $wali = WaliMuridSeeder::resolveWaliForSiswa('2768', 'AZHANTI AYUDIAN FATATI');
        $waliSibling = WaliMuridSeeder::resolveWaliForSiswa('2795', 'AZAFHA AYUDIAN FATATI');

        $this->assertSame($wali->id, $waliSibling->id);
        $this->assertNotNull($wali->user);
        $this->assertSame('wali_murid', $wali->user->role);
        $this->assertStringEndsWith('@wali.learnpoint.sch.id', $wali->user->email);
        $this->assertTrue(Hash::check(User::defaultPasswordForRole('wali_murid'), $wali->user->password));
    }

    public function test_wali_murid_blocked_on_web_but_can_login_and_monitor_multiple_children_on_mobile_api(): void
    {
        $ctx = $this->createOperatorAndPeriod();

        $wali = WaliMurid::create(['nama' => 'Pak Hendra', 'nomor_hp' => '081299998888']);
        $waliUser = $wali->ensureUserAccount();

        $anak1 = Siswa::create([
            'nama_siswa' => 'Anak Pertama', 'nis' => '260201', 'angkatan' => 2026,
            'jenis_kelamin' => 'L', 'wali_murid_id' => $wali->id, 'status' => 'aktif',
        ]);
        $anak2 = Siswa::create([
            'nama_siswa' => 'Anak Kedua', 'nis' => '260202', 'angkatan' => 2025,
            'jenis_kelamin' => 'P', 'wali_murid_id' => $wali->id, 'status' => 'aktif',
        ]);
        AnggotaKelas::create([
            'siswa_id' => $anak1->id, 'kelas_id' => $ctx['kelas7A']->id,
            'academic_period_id' => $ctx['period']->id,
        ]);
        AnggotaKelas::create([
            'siswa_id' => $anak2->id, 'kelas_id' => $ctx['kelas8B']->id,
            'academic_period_id' => $ctx['period']->id,
        ]);

        // Siswa milik wali lain (untuk uji otorisasi 403)
        $waliLain = WaliMurid::create(['nama' => 'Wali Lain', 'nomor_hp' => '081300001111']);
        $siswaLain = Siswa::create([
            'nama_siswa' => 'Siswa Orang Lain', 'nis' => '260999', 'angkatan' => 2026,
            'jenis_kelamin' => 'L', 'wali_murid_id' => $waliLain->id, 'status' => 'aktif',
        ]);

        // 1. Web login ditolak untuk wali_murid
        $this->post(route('login'), [
            'login'    => $waliUser->username,
            'password' => User::defaultPasswordForRole('wali_murid'),
        ])->assertSessionHasErrors(['login']);
        $this->assertGuest();

        // 2. Mobile API login berhasil & mengembalikan daftar 2 anak
        $loginRes = $this->postJson('/api/login', [
            'login'       => $waliUser->username,
            'password'    => User::defaultPasswordForRole('wali_murid'),
            'device_name' => 'Android Parent',
        ]);

        $loginRes->assertOk()
            ->assertJsonPath('data.user.role', 'wali_murid')
            ->assertJsonPath('data.user.wali_murid.siswas_count', 2)
            ->assertJsonCount(2, 'data.user.wali_murid.anak');

        $token = $loginRes->json('data.token');

        // 3. GET /api/wali-murid/anak
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/wali-murid/anak')
            ->assertOk()
            ->assertJsonCount(2, 'data.anak');

        // 4. GET /api/wali-murid/dashboard & statistik & nilai untuk anak ke-2
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/wali-murid/dashboard?siswa_id=' . $anak2->id)
            ->assertOk()
            ->assertJsonPath('data.siswa.id', $anak2->id)
            ->assertJsonCount(2, 'data.anak_list');

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/wali-murid/statistik?siswa_id=' . $anak2->id)
            ->assertOk()
            ->assertJsonPath('data.siswa.id', $anak2->id);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/wali-murid/nilai?siswa_id=' . $anak2->id)
            ->assertOk()
            ->assertJsonPath('success', true);

        // 5. Akses siswa milik wali lain HARUS ditolak 403
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/wali-murid/dashboard?siswa_id=' . $siswaLain->id)
            ->assertForbidden();
    }
}
