<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GuruNipAndProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_pegawai_tetap_guru_with_18_digit_nip(): void
    {
        $admin = User::factory()->create([
            'role'   => 'operator',
            'status' => 'aktif',
        ]);

        $response = $this->actingAs($admin)->post(route('guru.store'), [
            'nama'               => 'Siti Aminah, M.Pd.',
            'status_kepegawaian' => 'pegawai_tetap',
            'nip'                => '198501012010012005',
        ]);

        $response->assertRedirect(route('guru.index'));

        $this->assertDatabaseHas('gurus', [
            'nama'               => 'Siti Aminah, M.Pd.',
            'nip'                => '198501012010012005',
            'status_kepegawaian' => 'pegawai_tetap',
            'nomor_telepon'      => null,
            'jenis_kelamin'      => null,
        ]);

        $this->assertDatabaseHas('users', [
            'username' => '198501012010012005',
            'email'    => '198501012010012005@guru.learnpoint.sch.id',
            'role'     => 'guru',
        ]);
    }

    public function test_pegawai_tetap_nip_is_required_and_must_be_18_digits(): void
    {
        $admin = User::factory()->create([
            'role'   => 'operator',
            'status' => 'aktif',
        ]);

        // Kosong -> ditolak untuk Pegawai Tetap
        $response = $this->actingAs($admin)->post(route('guru.store'), [
            'nama'               => 'Guru Pegawai Tanpa NIP',
            'status_kepegawaian' => 'pegawai_tetap',
            'nip'                => '',
        ]);
        $response->assertSessionHasErrors(['nip']);

        // 16 digit -> ditolak
        $response = $this->actingAs($admin)->post(route('guru.store'), [
            'nama'               => 'Guru Salah',
            'status_kepegawaian' => 'pegawai_tetap',
            'nip'                => '1234567890123456',
        ]);
        $response->assertSessionHasErrors(['nip']);

        // 17 digit -> ditolak
        $response = $this->actingAs($admin)->post(route('guru.store'), [
            'nama'               => 'Guru Salah',
            'status_kepegawaian' => 'pegawai_tetap',
            'nip'                => '19850101201001100',
        ]);
        $response->assertSessionHasErrors(['nip']);
    }

    public function test_admin_can_create_honorer_guru_with_null_nip_and_auto_generated_username(): void
    {
        $admin = User::factory()->create([
            'role'   => 'operator',
            'status' => 'aktif',
        ]);

        // Guru honorer pertama
        $response1 = $this->actingAs($admin)->post(route('guru.store'), [
            'nama'               => 'Ahmad Fauzi, S.Pd.',
            'status_kepegawaian' => 'honorer',
            'nip'                => '',
        ]);

        $response1->assertRedirect(route('guru.index'));

        $this->assertDatabaseHas('gurus', [
            'nama'               => 'Ahmad Fauzi, S.Pd.',
            'nip'                => null,
            'status_kepegawaian' => 'honorer',
        ]);

        $user1 = User::where('username', 'ahmad.fauzi')->first();
        $this->assertNotNull($user1);
        $this->assertEquals('ahmad.fauzi@guru.learnpoint.sch.id', $user1->email);
        $this->assertTrue(Hash::check('guru1234', $user1->password));

        // Guru honorer kedua dengan nama persis sama -> username ahmad.fauzi1 dan NIP tetap boleh NULL
        $response2 = $this->actingAs($admin)->post(route('guru.store'), [
            'nama'               => 'Ahmad Fauzi',
            'status_kepegawaian' => 'honorer',
            'nip'                => null,
        ]);

        $response2->assertRedirect(route('guru.index'));

        $user2 = User::where('username', 'ahmad.fauzi1')->first();
        $this->assertNotNull($user2);
        $this->assertEquals('ahmad.fauzi1@guru.learnpoint.sch.id', $user2->email);
        $this->assertTrue(Hash::check('guru1234', $user2->password));
        $this->assertEquals(2, Guru::whereNull('nip')->count());
    }

    public function test_import_csv_supports_status_kepegawaian_and_fallback_without_status_column(): void
    {
        $admin = User::factory()->create([
            'role'   => 'operator',
            'status' => 'aktif',
        ]);

        // 1. Format utama: nama,status_kepegawaian,nip
        $csvContent1 = implode("\n", [
            'nama,status_kepegawaian,nip',
            'Dra. Siti Nurhaliza,pegawai_tetap,198501012010012001',
            'Ahmad Fauzi,honorer,',
            'Ahmad Fauzi,honorer,',
        ]);

        $file1 = UploadedFile::fake()->createWithContent('guru1.csv', $csvContent1);
        $res1 = $this->actingAs($admin)->post(route('guru.import-csv'), [
            'csv_file' => $file1,
        ]);
        $res1->assertRedirect(route('guru.index'));
        $res1->assertSessionHas('success');

        $this->assertDatabaseHas('gurus', [
            'nama'               => 'Dra. Siti Nurhaliza',
            'status_kepegawaian' => 'pegawai_tetap',
            'nip'                => '198501012010012001',
        ]);
        $this->assertDatabaseHas('users', ['username' => '198501012010012001']);
        $this->assertDatabaseHas('users', ['username' => 'ahmad.fauzi']);
        $this->assertDatabaseHas('users', ['username' => 'ahmad.fauzi1']);

        // 2. Format fallback tanpa kolom status_kepegawaian: nama,nip
        $csvContent2 = implode("\n", [
            'nama,nip',
            'Budi Santoso,198703152012011002',
            'Dewi Lestari,',
        ]);

        $file2 = UploadedFile::fake()->createWithContent('guru2.csv', $csvContent2);
        $res2 = $this->actingAs($admin)->post(route('guru.import-csv'), [
            'csv_file' => $file2,
        ]);
        $res2->assertRedirect(route('guru.index'));
        $res2->assertSessionHas('success');

        $this->assertDatabaseHas('gurus', [
            'nama'               => 'Budi Santoso',
            'status_kepegawaian' => 'pegawai_tetap',
            'nip'                => '198703152012011002',
        ]);
        $this->assertDatabaseHas('gurus', [
            'nama'               => 'Dewi Lestari',
            'status_kepegawaian' => 'honorer',
            'nip'                => null,
        ]);
        $this->assertDatabaseHas('users', ['username' => 'dewi.lestari']);
    }

    public function test_guru_can_update_nomor_telepon_and_jenis_kelamin_on_profile_but_not_name_or_email(): void
    {
        $guru = Guru::create([
            'nama'               => 'Budi Santoso, S.Pd.',
            'nip'                => '198501012010011009',
            'status_kepegawaian' => 'pegawai_tetap',
            'status'             => 'aktif',
            'nomor_telepon'      => null,
            'jenis_kelamin'      => null,
        ]);

        $userGuru = User::factory()->create([
            'name'     => 'Budi Santoso, S.Pd.',
            'email'    => 'budi@guru.learnpoint.sch.id',
            'username' => '198501012010011009',
            'role'     => 'guru',
            'status'   => 'aktif',
            'guru_id'  => $guru->id,
        ]);

        $response = $this->actingAs($userGuru)->put(route('profile.update'), [
            'name'          => 'Nama Baru Mencoba Ubah',
            'email'         => 'emailbaru@guru.learnpoint.sch.id',
            'nomor_telepon' => '081234567890',
            'jenis_kelamin' => 'Laki-laki',
        ]);

        $response->assertRedirect(route('profile.show'));
        $response->assertSessionHas('success');

        // Nama dan email tidak boleh berubah
        $this->assertEquals('Budi Santoso, S.Pd.', $userGuru->fresh()->name);
        $this->assertEquals('budi@guru.learnpoint.sch.id', $userGuru->fresh()->email);
        $this->assertEquals('Budi Santoso, S.Pd.', $guru->fresh()->nama);

        // Nomor telepon dan jenis kelamin berhasil diperbarui
        $this->assertEquals('198501012010011009', $userGuru->fresh()->nip);
        $this->assertEquals('Laki-laki', $userGuru->fresh()->jenis_kelamin);
        $this->assertEquals('081234567890', $userGuru->fresh()->nomor_telepon);
        $this->assertNull($userGuru->fresh()->tanggal_lahir);
    }

    public function test_admin_cannot_update_name_or_email_only_password(): void
    {
        $operator = User::factory()->create([
            'name'     => 'Admin Operator',
            'email'    => 'admin@learnpoint.sch.id',
            'role'     => 'operator',
            'status'   => 'aktif',
            'guru_id'  => null,
            'password' => bcrypt('passwordlama123'),
        ]);

        $response = $this->actingAs($operator)->put(route('profile.update'), [
            'name'                  => 'Admin Operator Diubah',
            'email'                 => 'adminbaru@learnpoint.sch.id',
            'current_password'      => 'passwordlama123',
            'password'              => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ]);

        $response->assertRedirect(route('profile.show'));
        $response->assertSessionHas('success');

        // Nama dan email tetap sama (tidak berubah)
        $this->assertEquals('Admin Operator', $operator->fresh()->name);
        $this->assertEquals('admin@learnpoint.sch.id', $operator->fresh()->email);

        // Password berhasil diubah
        $this->assertTrue(Hash::check('passwordbaru123', $operator->fresh()->password));
    }

    public function test_siswa_cannot_update_name_or_email_only_password(): void
    {
        $siswaUser = User::factory()->create([
            'name'     => 'Siswa Belajar',
            'email'    => 'siswa@learnpoint.sch.id',
            'role'     => 'siswa',
            'status'   => 'aktif',
            'password' => bcrypt('passwordlama123'),
        ]);

        $response = $this->actingAs($siswaUser)->put(route('profile.update'), [
            'name'                  => 'Nama Siswa Palsu',
            'email'                 => 'siswabaru@learnpoint.sch.id',
            'current_password'      => 'passwordlama123',
            'password'              => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ]);

        $response->assertRedirect(route('profile.show'));
        $response->assertSessionHas('success');

        // Nama dan email tetap sama (tidak berubah)
        $this->assertEquals('Siswa Belajar', $siswaUser->fresh()->name);
        $this->assertEquals('siswa@learnpoint.sch.id', $siswaUser->fresh()->email);

        // Password berhasil diubah
        $this->assertTrue(Hash::check('passwordbaru123', $siswaUser->fresh()->password));
    }

    public function test_guru_nomor_telepon_must_be_10_to_13_digits_and_numbers_only(): void
    {
        $guru = Guru::create([
            'nama'               => 'Budi Santoso, S.Pd.',
            'nip'                => '198501012010011009',
            'status_kepegawaian' => 'pegawai_tetap',
            'status'             => 'aktif',
            'nomor_telepon'      => null,
            'jenis_kelamin'      => null,
        ]);

        $userGuru = User::factory()->create([
            'name'     => 'Budi Santoso, S.Pd.',
            'email'    => 'budi@guru.learnpoint.sch.id',
            'username' => '198501012010011009',
            'role'     => 'guru',
            'status'   => 'aktif',
            'guru_id'  => $guru->id,
        ]);

        // Kurang dari 10 digit (9 digit)
        $response = $this->actingAs($userGuru)->put(route('profile.update'), [
            'nomor_telepon' => '081234567',
        ]);
        $response->assertSessionHasErrors(['nomor_telepon']);

        // Lebih dari 13 digit (14 digit)
        $response = $this->actingAs($userGuru)->put(route('profile.update'), [
            'nomor_telepon' => '08123456789012',
        ]);
        $response->assertSessionHasErrors(['nomor_telepon']);

        // Mengandung karakter non-angka (tanda plus, minus, huruf)
        $response = $this->actingAs($userGuru)->put(route('profile.update'), [
            'nomor_telepon' => '+62812345678',
        ]);
        $response->assertSessionHasErrors(['nomor_telepon']);

        $response = $this->actingAs($userGuru)->put(route('profile.update'), [
            'nomor_telepon' => '0812-3456-789',
        ]);
        $response->assertSessionHasErrors(['nomor_telepon']);

        // Tepat 10 digit angka -> Berhasil
        $response = $this->actingAs($userGuru)->put(route('profile.update'), [
            'nomor_telepon' => '0812345678',
        ]);
        $response->assertSessionHasNoErrors();
        $this->assertEquals('0812345678', $guru->fresh()->nomor_telepon);

        // Tepat 13 digit angka -> Berhasil
        $response = $this->actingAs($userGuru)->put(route('profile.update'), [
            'nomor_telepon' => '0812345678901',
        ]);
        $response->assertSessionHasNoErrors();
        $this->assertEquals('0812345678901', $guru->fresh()->nomor_telepon);
    }

    public function test_smpn14_jember_seeder_populates_complete_and_idempotent_school_data(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        // Jalankan kedua kalinya untuk memastikan seluruh seeder idempotent (tidak error / duplikat)
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $this->assertEquals(1, User::where('role', 'operator')->where('username', 'admin')->count());
        $this->assertEquals(1, User::where('role', 'kepala_sekolah')->where('username', '197606011999122002')->count());
        $this->assertEquals(23, Guru::count());
        $this->assertEquals(19, Guru::where('status_kepegawaian', Guru::STATUS_PEGAWAI_TETAP)->whereNotNull('nip')->count());
        $this->assertEquals(4, Guru::where('status_kepegawaian', Guru::STATUS_HONORER)->whereNull('nip')->count());
        $this->assertEquals(23, User::where('role', 'guru')->count());
        $this->assertEquals(13, \App\Models\Mapel::count());
        $this->assertEquals(15, \App\Models\Kelas::whereNotNull('guru_id')->count());
        $this->assertEquals(195, \App\Models\PengampuKelas::count());
        $this->assertEquals(434, \App\Models\Siswa::count());
        $this->assertEquals(0, \App\Models\Siswa::whereNull('wali_murid_id')->count());
        $expectedWaliCount = 434 - count(\Database\Seeders\WaliMuridSeeder::SIBLING_PRIMARY_NIS);
        $this->assertEquals($expectedWaliCount, \App\Models\WaliMurid::count());
        $this->assertEquals($expectedWaliCount, User::where('role', 'wali_murid')->count());
        $this->assertEquals(434, User::where('role', 'siswa')->count());

        // Pastikan 434 siswa resmi terdistribusi ke seluruh 15 kelas
        $perKelasCounts = \App\Models\AnggotaKelas::selectRaw('kelas_id, COUNT(*) as total')
            ->groupBy('kelas_id')
            ->pluck('total');
        $this->assertCount(15, $perKelasCounts);
        $this->assertGreaterThanOrEqual(26, $perKelasCounts->min());
        $this->assertLessThanOrEqual(32, $perKelasCounts->max());
        $this->assertGreaterThanOrEqual(10, \App\Models\Materi::count());
        $this->assertGreaterThanOrEqual(20, \App\Models\Tugas::count());
        $this->assertGreaterThanOrEqual(10, \App\Models\Ujian::count());
        $this->assertGreaterThanOrEqual(30, \App\Models\Soal::count());

        // Pastikan guru dummy lama tidak lagi ada
        $this->assertDatabaseMissing('gurus', ['nama' => 'Amba']);
        $this->assertDatabaseMissing('kelases', ['nama_kelas' => 'VII IPA 1']);

        // Cek username otomatis guru honorer & password format <role>1234
        $this->assertDatabaseHas('users', ['username' => 'achmad.effendi', 'role' => 'guru']);
        $this->assertDatabaseHas('users', ['username' => 'naufal.teguh.wijaya', 'role' => 'guru']);
        $this->assertDatabaseHas('users', ['username' => 'puja.septi.pradani', 'role' => 'guru']);
        $this->assertDatabaseHas('users', ['username' => 'dwi.putri.hastutiningsih', 'role' => 'guru']);

        $this->assertTrue(Hash::check('operator1234', User::where('username', 'admin')->first()->password));
        $this->assertTrue(Hash::check('kepala_sekolah1234', User::where('username', '197606011999122002')->first()->password));
        $this->assertTrue(Hash::check('guru1234', User::where('username', 'achmad.effendi')->first()->password));
        $this->assertTrue(Hash::check('siswa1234', User::where('username', '2734')->where('role', 'siswa')->first()->password));
    }
}
