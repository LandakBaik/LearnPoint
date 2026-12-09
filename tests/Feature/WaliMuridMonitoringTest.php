<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Guru;
use App\Models\GuruMapel;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Nilai;
use App\Models\PengampuKelas;
use App\Models\SeleksiUjian;
use App\Models\Siswa;
use App\Models\Ujian;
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

    public function test_inactive_children_are_hidden_from_wali_murid_monitoring_when_sibling_is_active(): void
    {
        $ctx = $this->createOperatorAndPeriod();

        $wali = WaliMurid::create(['nama' => 'Ibu Sari', 'nomor_hp' => '081277776666']);
        $waliUser = $wali->ensureUserAccount();

        $anakAktif = Siswa::create([
            'nama_siswa' => 'Anak Aktif', 'nis' => '260301', 'angkatan' => 2026,
            'jenis_kelamin' => 'L', 'wali_murid_id' => $wali->id, 'status' => 'aktif',
        ]);
        $anakLulus = Siswa::create([
            'nama_siswa' => 'Anak Lulus', 'nis' => '260302', 'angkatan' => 2023,
            'jenis_kelamin' => 'P', 'wali_murid_id' => $wali->id, 'status' => 'lulus',
        ]);
        $anakPindah = Siswa::create([
            'nama_siswa' => 'Anak Pindah', 'nis' => '260303', 'angkatan' => 2025,
            'jenis_kelamin' => 'L', 'wali_murid_id' => $wali->id, 'status' => 'pindah',
        ]);

        AnggotaKelas::create([
            'siswa_id' => $anakAktif->id, 'kelas_id' => $ctx['kelas7A']->id,
            'academic_period_id' => $ctx['period']->id,
        ]);

        $waliUser->refresh();
        $this->assertSame('aktif', $waliUser->status);

        $loginRes = $this->postJson('/api/login', [
            'login'       => $waliUser->username,
            'password'    => User::defaultPasswordForRole('wali_murid'),
            'device_name' => 'Android Parent',
        ]);

        $loginRes->assertOk()
            ->assertJsonPath('data.user.wali_murid.siswas_count', 1)
            ->assertJsonCount(1, 'data.user.wali_murid.anak')
            ->assertJsonPath('data.user.wali_murid.anak.0.id', $anakAktif->id);

        $token = $loginRes->json('data.token');

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/wali-murid/anak')
            ->assertOk()
            ->assertJsonCount(1, 'data.anak')
            ->assertJsonPath('data.anak.0.id', $anakAktif->id);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/wali-murid/dashboard')
            ->assertOk()
            ->assertJsonCount(1, 'data.anak_list')
            ->assertJsonPath('data.siswa.id', $anakAktif->id);

        // Anak yang sudah lulus atau pindah tidak bisa dipilih via ?siswa_id=
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/wali-murid/dashboard?siswa_id=' . $anakLulus->id)
            ->assertForbidden();

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/wali-murid/statistik?siswa_id=' . $anakPindah->id)
            ->assertForbidden();
    }

    public function test_wali_murid_account_deactivates_when_all_children_inactive_and_reactivates_on_active_child(): void
    {
        $this->createOperatorAndPeriod();

        $wali = WaliMurid::create(['nama' => 'Pak Budi', 'nomor_hp' => '081255554444']);
        $waliUser = $wali->ensureUserAccount();

        $anak1 = Siswa::create([
            'nama_siswa' => 'Anak Sulung', 'nis' => '260401', 'angkatan' => 2024,
            'jenis_kelamin' => 'L', 'wali_murid_id' => $wali->id, 'status' => 'aktif',
        ]);
        $anak2 = Siswa::create([
            'nama_siswa' => 'Anak Bungsu', 'nis' => '260402', 'angkatan' => 2025,
            'jenis_kelamin' => 'P', 'wali_murid_id' => $wali->id, 'status' => 'aktif',
        ]);

        // Login awal berhasil & dapat token
        $loginRes = $this->postJson('/api/login', [
            'login'       => $waliUser->username,
            'password'    => User::defaultPasswordForRole('wali_murid'),
            'device_name' => 'Android Parent',
        ]);
        $loginRes->assertOk();
        $token = $loginRes->json('data.token');

        // Anak pertama lulus -> anak kedua masih aktif, jadi wali tetap aktif
        $anak1->update(['status' => 'lulus']);
        $this->assertSame('aktif', $waliUser->fresh()->status);

        // Anak kedua pindah -> semua anak tidak aktif, akun wali otomatis nonaktif & token dicabut
        $anak2->update(['status' => 'pindah']);
        $this->assertSame('nonaktif', $waliUser->fresh()->status);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->postJson('/api/login', [
            'login'       => $waliUser->username,
            'password'    => User::defaultPasswordForRole('wali_murid'),
            'device_name' => 'Android Parent',
        ])->assertForbidden();

        // /api/me dengan token lama juga ditolak (401 karena token sudah dicabut)
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/me')
            ->assertUnauthorized();

        // Kasus A: Anak diaktifkan kembali -> akun wali otomatis aktif lagi
        $anak2->update(['status' => 'aktif']);
        $this->assertSame('aktif', $waliUser->fresh()->status);

        $this->postJson('/api/login', [
            'login'       => $waliUser->username,
            'password'    => User::defaultPasswordForRole('wali_murid'),
            'device_name' => 'Android Parent',
        ])->assertOk();

        // Nonaktifkan lagi semua anak, lalu Kasus B: Siswa aktif baru dikaitkan ke wali tersebut
        $anak2->update(['status' => 'nonaktif']);
        $this->assertSame('nonaktif', $waliUser->fresh()->status);

        Siswa::create([
            'nama_siswa' => 'Adik Baru', 'nis' => '260403', 'angkatan' => 2026,
            'jenis_kelamin' => 'L', 'wali_murid_id' => $wali->id, 'status' => 'aktif',
        ]);

        $this->assertSame('aktif', $waliUser->fresh()->status);

        $reloginRes = $this->postJson('/api/login', [
            'login'       => $waliUser->username,
            'password'    => User::defaultPasswordForRole('wali_murid'),
            'device_name' => 'Android Parent',
        ]);
        $reloginRes->assertOk()
            ->assertJsonCount(1, 'data.user.wali_murid.anak')
            ->assertJsonPath('data.user.wali_murid.anak.0.nama_siswa', 'Adik Baru');
    }

    public function test_wali_murid_dashboard_loads_nilai_ujian_via_seleksi_ujian_relation(): void
    {
        $ctx = $this->createOperatorAndPeriod();

        $wali = WaliMurid::create(['nama' => 'Ibu Sari', 'nomor_hp' => '081277776666']);
        $waliUser = $wali->ensureUserAccount();

        $siswa = Siswa::create([
            'nama_siswa'    => 'Rafi Pratama',
            'nis'           => '260501',
            'angkatan'      => 2026,
            'jenis_kelamin' => 'L',
            'wali_murid_id' => $wali->id,
            'status'        => 'aktif',
        ]);

        AnggotaKelas::create([
            'siswa_id'           => $siswa->id,
            'kelas_id'           => $ctx['kelas7A']->id,
            'academic_period_id' => $ctx['period']->id,
        ]);

        $guru = Guru::create([
            'nama'   => 'Pak Agus',
            'nip'    => '198501012010011099',
            'status' => 'aktif',
        ]);
        $mapel = Mapel::create([
            'nama_mapel' => 'Matematika',
            'kkm'        => 75,
            'tipe_mapel' => 'teori',
        ]);
        $guruMapel = GuruMapel::create([
            'guru_id'  => $guru->id,
            'mapel_id' => $mapel->id,
        ]);
        $pengampu = PengampuKelas::create([
            'guru_mapel_id'      => $guruMapel->id,
            'kelas_id'           => $ctx['kelas7A']->id,
            'academic_period_id' => $ctx['period']->id,
        ]);

        $ujian = Ujian::create([
            'judul'             => 'UTS Matematika',
            'status'            => 'completed',
            'jenis_ujian'       => 'reguler',
            'durasi_menit'      => 60,
            'waktu_mulai'       => now()->subDays(2),
            'deadline'          => now()->subDay(),
            'pengampu_kelas_id' => $pengampu->id,
        ]);

        $seleksi = SeleksiUjian::create([
            'ujian_id'      => $ujian->id,
            'siswa_id'      => $siswa->id,
            'nilai_awal'    => 88,
            'nilai_akhir'   => 88,
            'jumlah_remidi' => 0,
            'waktu_mulai'   => now()->subDays(2),
            'waktu_selesai' => now()->subDays(2)->addMinutes(40),
            'status'        => 'selesai',
        ]);

        Nilai::create([
            'siswa_id'         => $siswa->id,
            'seleksi_ujian_id' => $seleksi->id,
            'nilai'            => 88,
            'status'           => 'selesai',
        ]);

        $loginRes = $this->postJson('/api/login', [
            'login'       => $waliUser->username,
            'password'    => User::defaultPasswordForRole('wali_murid'),
            'device_name' => 'Android Parent',
        ])->assertOk();

        $token = $loginRes->json('data.token');

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/wali-murid/dashboard')
            ->assertOk()
            ->assertJsonPath('data.nilai_terbaru.0.jenis', 'ujian')
            ->assertJsonPath('data.nilai_terbaru.0.judul', 'UTS Matematika')
            ->assertJsonPath('data.nilai_terbaru.0.mapel', 'Matematika')
            ->assertJsonPath('data.nilai_terbaru.0.nilai', 88);
    }
}
