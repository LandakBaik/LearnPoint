<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Guru;
use App\Models\GuruMapel;
use App\Models\Inventory;
use App\Models\Item;
use App\Models\Kelas;
use App\Models\KelasPeriod;
use App\Models\Mapel;
use App\Models\PengampuKelas;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AcademicPeriodAndPromotionTest extends TestCase
{
    use RefreshDatabase;

    protected function operator(): User
    {
        return User::factory()->create([
            'role'   => 'operator',
            'status' => 'aktif',
        ]);
    }

    public function test_siswa_stores_permanent_angkatan_and_follows_active_academic_period(): void
    {
        $operator = $this->operator();
        $kelas7A = Kelas::create(['nama_kelas' => '7-A', 'tingkatan' => 7]);
        $kelas8A = Kelas::create(['nama_kelas' => '8-A', 'tingkatan' => 8]);
        $kelas9A = Kelas::create(['nama_kelas' => '9-A', 'tingkatan' => 9]);

        // 1. Tambah siswa baru pada periode aktif default (2026/2027 ganjil)
        $this->actingAs($operator)->post(route('siswa.store'), [
            'nama_siswa'    => 'Siswa Naik Kelas',
            'nis'           => '20260001',
            'angkatan'      => 2026,
            'alamat'        => 'Jl. Merdeka 1',
            'tanggal_lahir' => '2013-04-10',
            'jenis_kelamin' => 'L',
            'wali_murid'    => 'Wali Satu',
            'nohp_wali'     => '081234567890',
            'kelas_id'      => $kelas7A->id,
        ])->assertRedirect(route('siswa.index'));

        $this->actingAs($operator)->post(route('siswa.store'), [
            'nama_siswa'    => 'Siswa Kelas Sembilan',
            'nis'           => '20240009',
            'angkatan'      => 2024,
            'alamat'        => 'Jl. Merdeka 9',
            'tanggal_lahir' => '2011-05-11',
            'jenis_kelamin' => 'P',
            'wali_murid'    => 'Wali Sembilan',
            'nohp_wali'     => '081234567899',
            'kelas_id'      => $kelas9A->id,
        ])->assertRedirect(route('siswa.index'));

        $siswa7 = Siswa::where('nis', '20260001')->firstOrFail();
        $siswa9 = Siswa::where('nis', '20240009')->firstOrFail();

        $this->assertSame(2026, $siswa7->angkatan);
        $this->assertSame($kelas7A->id, $siswa7->kelas->id);

        // 2. Pergantian semester: 2026/2027 ganjil -> 2026/2027 genap
        $ganjil = AcademicPeriod::current();
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.copy-semester'), [
            'source_period_id' => $ganjil->id,
            'tahun_ajaran'     => '2026/2027',
            'semester'         => 'genap',
            'copy_pengampu'    => '1',
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        $genap = AcademicPeriod::current();
        $this->assertSame('2026/2027', $genap->tahun_ajaran);
        $this->assertSame('genap', $genap->semester);
        $this->assertDatabaseHas('anggota_kelases', [
            'siswa_id'           => $siswa7->id,
            'kelas_id'           => $kelas7A->id,
            'academic_period_id' => $genap->id,
        ]);

        // 3. Kenaikan kelas: 2026/2027 genap -> 2027/2028 ganjil
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.promote'), [
            'source_period_id' => $genap->id,
            'tahun_ajaran'     => '2027/2028',
            'semester'         => 'ganjil',
            'mapping'          => [
                $kelas7A->id => $kelas8A->id,
                $kelas9A->id => 'lulus',
            ],
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        $siswa7->refresh();
        $siswa9->refresh();

        // Angkatan tetap 2026, kelas aktif otomatis berubah ke 8-A, histori 7-A tetap utuh
        $this->assertSame(2026, $siswa7->angkatan);
        $this->assertSame($kelas8A->id, $siswa7->kelas->id);
        $this->assertSame(3, AnggotaKelas::where('siswa_id', $siswa7->id)->count());

        // Siswa kelas 9 menjadi lulus
        $this->assertSame('lulus', $siswa9->status);
    }

    public function test_stay_student_in_graduating_class_is_not_graduated_and_lulus_cannot_login(): void
    {
        $operator = $this->operator();
        $kelas9A = Kelas::create(['nama_kelas' => '9-A', 'tingkatan' => 9]);
        $ganjil = AcademicPeriod::current();
        $ganjil->update(['is_active' => false]);
        $period = AcademicPeriod::create([
            'tahun_ajaran'    => '2026/2027',
            'semester'        => 'genap',
            'tanggal_mulai'   => '2027-01-01',
            'tanggal_selesai' => '2027-06-30',
            'is_active'       => true,
        ]);

        $siswaLulus = Siswa::create([
            'nama_siswa'    => 'Siswa Lulus',
            'nis'           => '20240010',
            'angkatan'      => 2024,
            'alamat'        => 'Jl. Alumni 10',
            'tanggal_lahir' => '2011-05-10',
            'jenis_kelamin' => 'L',
            'wali_murid'    => 'Wali Lulus',
            'nohp_wali'     => '081234560010',
            'status'        => 'aktif',
        ]);
        $siswaTinggal = Siswa::create([
            'nama_siswa'    => 'Siswa Tinggal Kelas 9',
            'nis'           => '20240011',
            'angkatan'      => 2024,
            'alamat'        => 'Jl. Tinggal 11',
            'tanggal_lahir' => '2011-06-11',
            'jenis_kelamin' => 'P',
            'wali_murid'    => 'Wali Tinggal',
            'nohp_wali'     => '081234560011',
            'status'        => 'aktif',
        ]);

        AnggotaKelas::create([
            'kelas_id'           => $kelas9A->id,
            'siswa_id'           => $siswaLulus->id,
            'academic_period_id' => $period->id,
        ]);
        AnggotaKelas::create([
            'kelas_id'           => $kelas9A->id,
            'siswa_id'           => $siswaTinggal->id,
            'academic_period_id' => $period->id,
        ]);

        User::factory()->create([
            'username' => 'alumni9a',
            'email'    => 'alumni9a@example.com',
            'password' => Hash::make('password123'),
            'role'     => 'siswa',
            'status'   => 'aktif',
            'siswa_id' => $siswaLulus->id,
        ]);

        $this->actingAs($operator)->post(route('admin.tahun-ajaran.promote'), [
            'source_period_id' => $period->id,
            'tahun_ajaran'     => '2027/2028',
            'semester'         => 'ganjil',
            'mapping'          => [
                $kelas9A->id => 'lulus',
            ],
            'stay_student_ids' => [$siswaTinggal->id],
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        $siswaLulus->refresh();
        $siswaTinggal->refresh();
        $newPeriod = AcademicPeriod::current();

        $this->assertSame('lulus', $siswaLulus->status);
        $this->assertSame('aktif', $siswaTinggal->status);
        $this->assertDatabaseHas('anggota_kelases', [
            'siswa_id'           => $siswaTinggal->id,
            'kelas_id'           => $kelas9A->id,
            'academic_period_id' => $newPeriod->id,
        ]);

        // Siswa yang sudah lulus tidak dapat login ke sistem pembelajaran aktif
        $this->post(route('logout'));
        $this->post(route('login'), [
            'login'    => 'alumni9a',
            'password' => 'password123',
        ])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_copy_semester_respects_unchecked_copy_pengampu_and_optional_gamification_reset(): void
    {
        $operator = $this->operator();
        $kelas7A = Kelas::create(['nama_kelas' => '7-A', 'tingkatan' => 7]);
        $guru = Guru::create([
            'nip'    => '198001012005011001',
            'nama'   => 'Pak Budi',
            'status' => 'aktif',
        ]);
        $mapel = Mapel::create(['nama_mapel' => 'Matematika', 'kkm' => 75]);
        $gm = GuruMapel::create(['guru_id' => $guru->id, 'mapel_id' => $mapel->id]);

        $ganjil = AcademicPeriod::current();
        PengampuKelas::create([
            'guru_mapel_id'      => $gm->id,
            'kelas_id'           => $kelas7A->id,
            'academic_period_id' => $ganjil->id,
        ]);

        $siswa = Siswa::create([
            'nama_siswa'       => 'Siswa Gamifikasi',
            'nis'              => '20260050',
            'angkatan'         => 2026,
            'alamat'           => 'Jl. Gamifikasi 50',
            'tanggal_lahir'    => '2013-02-20',
            'jenis_kelamin'    => 'L',
            'wali_murid'       => 'Wali Gamifikasi',
            'nohp_wali'        => '081234560050',
            'status'           => 'aktif',
            'koin'             => 750,
            'pity_gacha'       => 8,
            'unlocked_banners' => ['default', 'space_hero'],
            'equipped_banner'  => 'space_hero',
        ]);
        AnggotaKelas::create([
            'kelas_id'           => $kelas7A->id,
            'siswa_id'           => $siswa->id,
            'academic_period_id' => $ganjil->id,
        ]);

        Inventory::initializeDefaultInventory($siswa);
        $powerItem = Item::powers()->where('is_active', true)->firstOrFail();
        $expectedDefaultStock = max(0, (int) $powerItem->stok_awal);
        Inventory::where('siswa_id', $siswa->id)
            ->where('item_id', $powerItem->id)
            ->update(['jumlah' => $expectedDefaultStock + 10]);

        // Uncheck copy_pengampu (tidak dikirim di request) & aktifkan reset_gamification
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.copy-semester'), [
            'source_period_id'   => $ganjil->id,
            'tahun_ajaran'       => '2026/2027',
            'semester'           => 'genap',
            'reset_gamification' => '1',
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        $genap = AcademicPeriod::current();
        $this->assertSame(0, PengampuKelas::where('academic_period_id', $genap->id)->count());

        $siswa->refresh();
        $this->assertSame(0, $siswa->koin);
        $this->assertSame(0, $siswa->pity_gacha);
        $this->assertSame(['default', 'space_hero'], $siswa->unlocked_banners);
        $this->assertSame('space_hero', $siswa->equipped_banner);

        $powerInv = Inventory::where('siswa_id', $siswa->id)->where('item_id', $powerItem->id)->firstOrFail();
        $this->assertSame($expectedDefaultStock, $powerInv->jumlah);
    }

    public function test_validation_blocks_invalid_year_sequence_duplicate_and_backward_transition(): void
    {
        $operator = $this->operator();
        $ganjil = AcademicPeriod::current(); // 2026/2027 ganjil

        // Tahun ajaran tidak berurutan (2026/2025)
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.store'), [
            'tahun_ajaran' => '2026/2025',
            'semester'     => 'ganjil',
        ])->assertSessionHasErrors('tahun_ajaran');

        // Duplikat periode yang sudah ada
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.store'), [
            'tahun_ajaran' => '2026/2027',
            'semester'     => 'ganjil',
        ])->assertSessionHasErrors('semester');

        // Transisi mundur (dari 2026/2027 ganjil ke 2025/2026 genap)
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.copy-semester'), [
            'source_period_id' => $ganjil->id,
            'tahun_ajaran'     => '2025/2026',
            'semester'         => 'genap',
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('academic_periods', [
            'tahun_ajaran' => '2025/2026',
            'semester'     => 'genap',
        ]);

        // Halaman index Tahun Ajaran dirender tanpa error
        $this->actingAs($operator)
            ->get(route('admin.tahun-ajaran.index'))
            ->assertOk()
            ->assertSee('Reset Gamifikasi Periode Baru');
    }

    public function test_wali_kelas_and_jadwal_are_isolated_per_academic_period(): void
    {
        $operator = $this->operator();
        $guruA = Guru::create(['nip' => '198101012005011001', 'nama' => 'Wali Kelas A', 'status' => 'aktif']);
        $guruB = Guru::create(['nip' => '198201012005011002', 'nama' => 'Wali Kelas B', 'status' => 'aktif']);

        $period1 = AcademicPeriod::current(); // 2026/2027 ganjil
        $kelas7A = Kelas::create([
            'nama_kelas' => '7-A',
            'tingkatan'  => 7,
            'guru_id'    => $guruA->id,
            'jadwal'     => 'jadwal/kelas/7a-ganjil.jpg',
        ]);

        // Otomatis tersimpan di kelas_periods untuk periode 1
        $this->assertDatabaseHas('kelas_periods', [
            'kelas_id'           => $kelas7A->id,
            'academic_period_id' => $period1->id,
            'guru_id'            => $guruA->id,
            'jadwal'             => 'jadwal/kelas/7a-ganjil.jpg',
        ]);

        // Buat & aktifkan periode baru (2027/2028 ganjil) tanpa menyalin wali kelas
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.store'), [
            'tahun_ajaran' => '2027/2028',
            'semester'     => 'ganjil',
            'activate'     => '1',
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        $period2 = AcademicPeriod::current();
        $kelas7A->refresh();
        $this->assertNull($kelas7A->guru_id);
        $this->assertNull($kelas7A->jadwal);

        // Tetapkan Wali Kelas B & jadwal baru di periode 2
        $kelas7A->update([
            'guru_id' => $guruB->id,
            'jadwal'  => 'jadwal/kelas/7a-baru.jpg',
        ]);

        $this->assertDatabaseHas('kelas_periods', [
            'kelas_id'           => $kelas7A->id,
            'academic_period_id' => $period2->id,
            'guru_id'            => $guruB->id,
            'jadwal'             => 'jadwal/kelas/7a-baru.jpg',
        ]);

        // Kembali aktifkan periode 1 -> wali kelas & jadwal periode 1 otomatis dipulihkan tanpa hilang
        $this->actingAs($operator)->patch(route('admin.tahun-ajaran.activate', $period1))
            ->assertRedirect(route('admin.tahun-ajaran.index'));

        $kelas7A->refresh();
        $this->assertSame($guruA->id, $kelas7A->guru_id);
        $this->assertSame('jadwal/kelas/7a-ganjil.jpg', $kelas7A->jadwal);
    }

    public function test_locked_period_blocks_mutations_while_allowing_read_access(): void
    {
        $operator = $this->operator();
        $period = AcademicPeriod::current();

        // Kunci periode aktif
        $this->actingAs($operator)->patch(route('admin.tahun-ajaran.toggle-lock', $period))
            ->assertRedirect(route('admin.tahun-ajaran.index'));

        $period->refresh();
        $this->assertTrue($period->is_locked);

        // Edit periode yang terkunci ditolak
        $this->actingAs($operator)->put(route('admin.tahun-ajaran.update', $period), [
            'tahun_ajaran' => '2026/2027',
            'semester'     => 'ganjil',
        ])->assertSessionHas('error');

        // Operasi tulis pada Kelas diblokir oleh middleware period.unlocked
        $this->actingAs($operator)->post(route('kelas.store'), [
            'nama_kelas' => '7-Z',
            'tingkatan'  => 7,
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('kelases', ['nama_kelas' => '7-Z']);

        // Operasi baca (GET) tetap diizinkan
        $this->actingAs($operator)->get(route('kelas.index'))->assertOk();

        // Buka kunci kembali -> operasi tulis kembali diizinkan
        $this->actingAs($operator)->patch(route('admin.tahun-ajaran.toggle-lock', $period))
            ->assertRedirect(route('admin.tahun-ajaran.index'));

        $period->refresh();
        $this->assertFalse($period->is_locked);

        $this->actingAs($operator)->post(route('kelas.store'), [
            'nama_kelas' => '7-Z',
            'tingkatan'  => 7,
        ])->assertRedirect(route('kelas.index'));

        $this->assertDatabaseHas('kelases', ['nama_kelas' => '7-Z']);
    }

    public function test_kepala_sekolah_rekap_nilai_is_forbidden_for_siswa_and_graduated_api_access_is_revoked(): void
    {
        $siswaModel = Siswa::create([
            'nama_siswa'    => 'Siswa Biasa',
            'nis'           => '20268888',
            'angkatan'      => 2026,
            'alamat'        => 'Jl. Siswa 88',
            'tanggal_lahir' => '2013-03-03',
            'jenis_kelamin' => 'L',
            'wali_murid'    => 'Wali 88',
            'nohp_wali'     => '081288888888',
            'status'        => 'aktif',
        ]);
        $siswaUser = User::factory()->create([
            'role'     => 'siswa',
            'status'   => 'aktif',
            'siswa_id' => $siswaModel->id,
        ]);

        // Siswa tidak boleh mengakses route rekap nilai Kepala Sekolah
        $this->actingAs($siswaUser)
            ->get(route('kepala_sekolah.rekap-nilai.index'))
            ->assertRedirect(route('siswa.dashboard'));

        // Saat status siswa menjadi lulus, middleware 'active' memblokir endpoint umum API (/api/profile)
        $siswaModel->update(['status' => 'lulus']);
        $token = $siswaUser->createToken('Mobile App')->plainTextToken;
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/profile')
            ->assertStatus(403);
    }

    public function test_copy_wali_kelas_avoids_duplicate_guru_id_collision_and_preserves_inactive_source_snapshot(): void
    {
        $operator = $this->operator();
        $guruSame = Guru::create(['nip' => '198301012005011003', 'nama' => 'Pak Rangkap', 'status' => 'aktif']);
        $guruOther = Guru::create(['nip' => '198401012005011004', 'nama' => 'Bu Baru', 'status' => 'aktif']);

        $period1 = AcademicPeriod::current(); // 2026/2027 ganjil
        $kelas7A = Kelas::create(['nama_kelas' => '7-A', 'tingkatan' => 7, 'guru_id' => $guruSame->id]);
        $kelas8A = Kelas::create(['nama_kelas' => '8-A', 'tingkatan' => 8]);

        // Buat periode target (2026/2027 genap) lebih dulu dan isi kelas 8-A dengan guruSame
        $period2 = AcademicPeriod::create([
            'tahun_ajaran' => '2026/2027',
            'semester'     => 'genap',
            'is_active'    => true,
        ]);
        $period1->update(['is_active' => false]);

        KelasPeriod::create([
            'kelas_id'           => $kelas8A->id,
            'academic_period_id' => $period2->id,
            'guru_id'            => $guruSame->id,
        ]);
        // Simulasikan kelases saat ini (periode 2 aktif) memiliki guruOther di 8-A agar menguji tidak bocor ke period1
        Kelas::$skipPeriodSync = true;
        $kelas7A->update(['guru_id' => null]);
        $kelas8A->update(['guru_id' => $guruOther->id]);
        Kelas::$skipPeriodSync = false;

        // Salin semester dari period1 (non-aktif) ke period2 tanpa memicu error unique(guru_id)
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.copy-semester'), [
            'source_period_id' => $period1->id,
            'tahun_ajaran'     => '2026/2027',
            'semester'         => 'genap',
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        // Histori period1 untuk 8-A tidak boleh tercemar oleh guruOther dari tabel kelases aktif
        $this->assertDatabaseMissing('kelas_periods', [
            'kelas_id'           => $kelas8A->id,
            'academic_period_id' => $period1->id,
            'guru_id'            => $guruOther->id,
        ]);

        // Kelas 8-A tetap memegang guruSame di period2 dan kelas 7-A dikosongkan agar tidak bentrok unique
        $kelas7A->refresh();
        $kelas8A->refresh();
        $this->assertSame($guruSame->id, $kelas8A->guru_id);
        $this->assertNull($kelas7A->guru_id);
    }

    public function test_promote_requires_genap_creates_bundled_year_and_blocks_cross_year_copy_semester(): void
    {
        $operator = $this->operator();
        $kelas7A = Kelas::create(['nama_kelas' => '7-A', 'tingkatan' => 7]);
        $kelas8A = Kelas::create(['nama_kelas' => '8-A', 'tingkatan' => 8]);
        $ganjil = AcademicPeriod::current(); // 2026/2027 ganjil

        // 1. Dilarang naik kelas langsung dari Semester Ganjil
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.promote'), [
            'source_period_id'       => $ganjil->id,
            'tahun_ajaran'           => '2027/2028',
            'tanggal_mulai_ganjil'   => '2027-07-12',
            'tanggal_selesai_ganjil' => '2027-12-18',
            'tanggal_mulai_genap'    => '2028-01-03',
            'tanggal_selesai_genap'  => '2028-06-20',
            'mapping'                => [$kelas7A->id => $kelas8A->id],
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('academic_periods', ['tahun_ajaran' => '2027/2028']);

        // 2. Pindah dulu ke Semester Genap di TA yang sama
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.copy-semester'), [
            'source_period_id' => $ganjil->id,
            'tanggal_mulai'    => '2027-01-04',
            'tanggal_selesai'  => '2027-06-19',
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        $genap = AcademicPeriod::current();
        $this->assertSame('genap', $genap->semester);
        $this->assertSame('2027-01-04', $genap->tanggal_mulai->format('Y-m-d'));

        // 3. Dilarang melompat Tahun Ajaran lewat menu Pergantian Semester
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.copy-semester'), [
            'source_period_id' => $genap->id,
            'tahun_ajaran'     => '2027/2028',
            'semester'         => 'ganjil',
        ])->assertSessionHas('error');

        // 4. Kenaikan kelas dari Genap otomatis membuat SEPAKET 2027/2028 (Ganjil + Genap) beserta keempat tanggalnya
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.promote'), [
            'source_period_id'       => $genap->id,
            'tahun_ajaran'           => '2027/2028',
            'tanggal_mulai_ganjil'   => '2027-07-12',
            'tanggal_selesai_ganjil' => '2027-12-18',
            'tanggal_mulai_genap'    => '2028-01-03',
            'tanggal_selesai_genap'  => '2028-06-20',
            'mapping'                => [$kelas7A->id => $kelas8A->id],
            'lock_source'            => '1',
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        $this->assertTrue($genap->fresh()->is_locked);

        $newGanjil = AcademicPeriod::where('tahun_ajaran', '2027/2028')->where('semester', 'ganjil')->firstOrFail();
        $newGenap = AcademicPeriod::where('tahun_ajaran', '2027/2028')->where('semester', 'genap')->firstOrFail();

        $this->assertTrue($newGanjil->is_active);
        $this->assertFalse($newGenap->is_active);
        $this->assertSame('2027-07-12', $newGanjil->tanggal_mulai->format('Y-m-d'));
        $this->assertSame('2028-06-20', $newGenap->tanggal_selesai->format('Y-m-d'));
    }

    public function test_staging_promotion_defers_graduation_overwrite_fixes_mapping_and_restore_recovers_alumni(): void
    {
        $operator = $this->operator();
        $kelas7A = Kelas::create(['nama_kelas' => '7-A', 'tingkatan' => 7]);
        $kelas8A = Kelas::create(['nama_kelas' => '8-A', 'tingkatan' => 8]);
        $kelas8B = Kelas::create(['nama_kelas' => '8-B', 'tingkatan' => 8]);
        $kelas9A = Kelas::create(['nama_kelas' => '9-A', 'tingkatan' => 9]);

        $ganjil = AcademicPeriod::current();
        $ganjil->update(['is_active' => false]);
        $genap = AcademicPeriod::create([
            'tahun_ajaran'    => '2026/2027',
            'semester'        => 'genap',
            'tanggal_mulai'   => '2027-01-01',
            'tanggal_selesai' => '2027-06-30',
            'is_active'       => true,
        ]);

        $siswa7 = Siswa::create([
            'nama_siswa'    => 'Siswa Salah Mapping',
            'nis'           => '20267771',
            'angkatan'      => 2026,
            'jenis_kelamin' => 'L',
            'wali_murid'    => 'Wali Mapping',
            'nohp_wali'     => '081277717771',
            'status'        => 'aktif',
        ]);
        $siswa9 = Siswa::create([
            'nama_siswa'    => 'Siswa Calon Alumni',
            'nis'           => '20249991',
            'angkatan'      => 2024,
            'jenis_kelamin' => 'P',
            'wali_murid'    => 'Wali Calon Alumni',
            'nohp_wali'     => '081299919991',
            'status'        => 'aktif',
        ]);
        $user9 = User::factory()->create([
            'role'     => 'siswa',
            'status'   => 'aktif',
            'siswa_id' => $siswa9->id,
        ]);

        AnggotaKelas::create(['siswa_id' => $siswa7->id, 'kelas_id' => $kelas7A->id, 'academic_period_id' => $genap->id]);
        AnggotaKelas::create(['siswa_id' => $siswa9->id, 'kelas_id' => $kelas9A->id, 'academic_period_id' => $genap->id]);

        // 1. Mode Persiapan (activate_target = 0) dengan salah mapping 7A -> 8B
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.promote'), [
            'source_period_id'       => $genap->id,
            'tahun_ajaran'           => '2027/2028',
            'tanggal_mulai_ganjil'   => '2027-07-01',
            'tanggal_selesai_ganjil' => '2027-12-31',
            'tanggal_mulai_genap'    => '2028-01-01',
            'tanggal_selesai_genap'  => '2028-06-30',
            'activate_target'        => '0',
            'mapping'                => [
                $kelas7A->id => $kelas8B->id,
                $kelas9A->id => 'lulus',
            ],
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        // Periode aktif masih Genap 2026/2027, dan siswa kelas 9 belum dinonaktifkan akunnya
        $this->assertSame($genap->id, AcademicPeriod::current()->id);
        $this->assertSame('aktif', $siswa9->fresh()->status);
        $this->assertSame('aktif', $user9->fresh()->status);

        $newGanjil = AcademicPeriod::where('tahun_ajaran', '2027/2028')->where('semester', 'ganjil')->firstOrFail();
        $this->assertDatabaseHas('anggota_kelases', [
            'siswa_id'           => $siswa7->id,
            'kelas_id'           => $kelas8B->id,
            'academic_period_id' => $newGanjil->id,
        ]);

        // 2. Koreksi salah mapping (7A -> 8A) menggunakan overwrite_memberships + langsung aktifkan
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.promote'), [
            'source_period_id'       => $genap->id,
            'tahun_ajaran'           => '2027/2028',
            'tanggal_mulai_ganjil'   => '2027-07-01',
            'tanggal_selesai_ganjil' => '2027-12-31',
            'tanggal_mulai_genap'    => '2028-01-01',
            'tanggal_selesai_genap'  => '2028-06-30',
            'activate_target'        => '1',
            'overwrite_memberships'  => '1',
            'mapping'                => [
                $kelas7A->id => $kelas8A->id,
                $kelas9A->id => 'lulus',
            ],
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        $this->assertDatabaseHas('anggota_kelases', [
            'siswa_id'           => $siswa7->id,
            'kelas_id'           => $kelas8A->id,
            'academic_period_id' => $newGanjil->id,
        ]);
        $this->assertSame('lulus', $siswa9->fresh()->status);
        $this->assertSame('nonaktif', $user9->fresh()->status);

        // 3. Pulihkan kembali ke Genap 2026/2027 beserta opsi restore_graduated = 1
        $this->actingAs($operator)->patch(route('admin.tahun-ajaran.activate', $genap), [
            'restore_graduated' => '1',
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        $this->assertSame($genap->id, AcademicPeriod::current()->id);
        $this->assertSame('aktif', $siswa9->fresh()->status);
        $this->assertSame('aktif', $user9->fresh()->status);
    }

    public function test_guru_mapel_jadwal_is_isolated_per_academic_period(): void
    {
        $operator = $this->operator();
        $guru = Guru::create(['nip' => '198901012015011009', 'nama' => 'Pak Jadwal', 'status' => 'aktif']);
        $mapel = Mapel::create(['nama_mapel' => 'IPA', 'kkm' => 75]);

        $period1 = AcademicPeriod::current();
        $gm = GuruMapel::create([
            'guru_id'  => $guru->id,
            'mapel_id' => $mapel->id,
            'jadwal'   => 'jadwal/guru/ipa-ganjil.jpg',
        ]);

        $this->assertDatabaseHas('guru_mapel_periods', [
            'guru_mapel_id'      => $gm->id,
            'academic_period_id' => $period1->id,
            'jadwal'             => 'jadwal/guru/ipa-ganjil.jpg',
        ]);

        // Pindah ke periode baru tanpa menyalin jadwal
        $this->actingAs($operator)->post(route('admin.tahun-ajaran.copy-semester'), [
            'source_period_id' => $period1->id,
            'copy_jadwal'      => '0',
        ])->assertRedirect(route('admin.tahun-ajaran.index'));

        $period2 = AcademicPeriod::current();
        $this->assertNull($gm->fresh()->jadwal);

        // Pasang jadwal baru di periode 2
        $gm->update(['jadwal' => 'jadwal/guru/ipa-genap.jpg']);
        $this->assertSame('jadwal/guru/ipa-genap.jpg', $gm->fresh()->jadwal);

        // Kembali ke periode 1 -> jadwal lama pulih
        $this->actingAs($operator)->patch(route('admin.tahun-ajaran.activate', $period1))
            ->assertRedirect(route('admin.tahun-ajaran.index'));

        $this->assertSame('jadwal/guru/ipa-ganjil.jpg', $gm->fresh()->jadwal);
    }
}
