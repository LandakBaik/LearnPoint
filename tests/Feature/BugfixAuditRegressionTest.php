<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Guru;
use App\Models\GuruMapel;
use App\Models\Kelas;
use App\Models\KelasPeriod;
use App\Models\Mapel;
use App\Models\Materi;
use App\Models\Menjawab;
use App\Models\Nilai;
use App\Models\PengampuKelas;
use App\Models\SeleksiUjian;
use App\Models\Siswa;
use App\Models\Soal;
use App\Models\Tugas;
use App\Models\Ujian;
use App\Models\User;
use App\Services\AcademicPeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BugfixAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function createPeriod(string $ta, string $semester, bool $active = true): AcademicPeriod
    {
        if ($active) {
            AcademicPeriod::query()->update(['is_active' => false]);
        }

        $period = AcademicPeriod::updateOrCreate(
            ['tahun_ajaran' => $ta, 'semester' => $semester],
            ['is_active' => $active, 'is_locked' => false]
        );

        return $period;
    }

    private function createOperatorUser(): User
    {
        return User::create([
            'name'     => 'Admin Operator',
            'username' => 'admin_op_' . uniqid(),
            'email'    => 'admin_' . uniqid() . '@learnpoint.sch.id',
            'password' => Hash::make('password123'),
            'role'     => 'operator',
            'status'   => 'aktif',
        ]);
    }

    private function createGuruWithUser(string $nip = '198501012010011001', string $nama = 'Guru Uji'): array
    {
        $guru = Guru::create([
            'nip'    => $nip,
            'nama'   => $nama,
            'status' => 'aktif',
        ]);

        $user = User::create([
            'name'     => $nama,
            'username' => $nip,
            'email'    => $nip . '@guru.learnpoint.sch.id',
            'password' => Hash::make('password123'),
            'role'     => 'guru',
            'status'   => 'aktif',
            'guru_id'  => $guru->id,
        ]);

        return [$guru, $user];
    }

    private function createSiswaWithUser(string $nis, string $nama, string $status = 'aktif'): array
    {
        $siswa = Siswa::create([
            'nis'           => $nis,
            'nama_siswa'    => $nama,
            'alamat'        => 'Jl. Merdeka',
            'tanggal_lahir' => '2012-05-10',
            'jenis_kelamin' => 'L',
            'wali_murid'    => 'Wali ' . $nama,
            'nohp_wali'     => '081234567890',
            'status'        => $status,
        ]);

        $user = User::create([
            'name'     => $nama,
            'username' => $nis,
            'email'    => $nis . '@siswa.learnpoint.sch.id',
            'password' => Hash::make('password123'),
            'role'     => 'siswa',
            'status'   => $status === 'aktif' ? 'aktif' : 'nonaktif',
            'siswa_id' => $siswa->id,
        ]);

        return [$siswa, $user];
    }

    public function test_tugas_store_saves_uploaded_attachment_and_export_pdf_data_contract_is_complete(): void
    {
        Storage::fake('local');
        $period = $this->createPeriod('2026/2027', 'ganjil', true);
        [$guru, $guruUser] = $this->createGuruWithUser();
        $mapel = Mapel::create(['nama_mapel' => 'Matematika', 'kkm' => 75]);
        $kelas = Kelas::create(['nama_kelas' => '7A', 'tingkatan' => 7]);
        $gm = GuruMapel::create(['guru_id' => $guru->id, 'mapel_id' => $mapel->id]);
        $pk = PengampuKelas::create([
            'guru_mapel_id'      => $gm->id,
            'kelas_id'           => $kelas->id,
            'academic_period_id' => $period->id,
        ]);

        [$siswaAktif] = $this->createSiswaWithUser('70001', 'Budi Aktif', 'aktif');
        [$siswaNonaktif] = $this->createSiswaWithUser('70002', 'Andi Nonaktif', 'nonaktif');

        AnggotaKelas::create(['siswa_id' => $siswaAktif->id, 'kelas_id' => $kelas->id, 'academic_period_id' => $period->id]);
        AnggotaKelas::create(['siswa_id' => $siswaNonaktif->id, 'kelas_id' => $kelas->id, 'academic_period_id' => $period->id]);

        $file = UploadedFile::fake()->create('modul_tugas.pdf', 120, 'application/pdf');

        $response = $this->actingAs($guruUser)->post(route('guru.tugas.store'), [
            'judul'             => 'Tugas Lampiran PDF',
            'deskripsi'         => 'Kerjakan soal di lampiran.',
            'tipe'              => 'upload',
            'pengampu_kelas_id' => [$pk->id],
            'waktu_mulai'       => now()->format('Y-m-d\TH:i'),
            'deadline'          => now()->addDays(2)->format('Y-m-d\TH:i'),
            'file_tugas_input'  => $file,
        ]);

        $response->assertRedirect(route('guru.tugas'));

        $tugas = Tugas::where('judul', 'Tugas Lampiran PDF')->firstOrFail();
        $this->assertNotNull($tugas->file_lampiran);
        Storage::disk('local')->assertExists($tugas->file_lampiran);

        // Siswa aktif mengumpulkan tugas
        $nilai = Nilai::create([
            'siswa_id' => $siswaAktif->id,
            'tugas_id' => $tugas->id,
            'nilai'    => 88,
            'status'   => 'selesai',
        ]);

        // Verifikasi kontrak data export PDF melalui refleksi method private dataExportPengumpulan
        $controller = app(\App\Http\Controllers\Guru\TugasController::class);
        $method = new \ReflectionMethod($controller, 'dataExportPengumpulan');
        $method->setAccessible(true);

        $req = \Illuminate\Http\Request::create('/guru/tugas/' . $tugas->id . '/export-pdf', 'GET');
        $req->setUserResolver(fn () => $guruUser);
        $exportData = $method->invoke($controller, $req, (string) $tugas->id);
        $daftarSiswa = $exportData['daftarSiswa'];

        // Hanya siswa aktif yang muncul (siswa nonaktif tanpa pengumpulan dikecualikan)
        $this->assertCount(1, $daftarSiswa);
        $row = $daftarSiswa->first();
        $this->assertEquals($nilai->id, $row['pengumpulan_id']);
        $this->assertNotEquals('-', $row['waktu_raw']);
        $this->assertEquals('Sudah Dinilai', $row['status_penilaian']);
        $this->assertEquals(88, $row['nilai']);
    }

    public function test_ujian_allows_anulir_kesulitan_zero_and_force_submit_syncs_essay_and_remidi(): void
    {
        $period = $this->createPeriod('2026/2027', 'ganjil', true);
        [$guru, $guruUser] = $this->createGuruWithUser('2234567890123456', 'Guru Ujian');
        $mapel = Mapel::create(['nama_mapel' => 'IPA', 'kkm' => 75]);
        $kelas = Kelas::create(['nama_kelas' => '8A', 'tingkatan' => 8]);
        $gm = GuruMapel::create(['guru_id' => $guru->id, 'mapel_id' => $mapel->id]);
        $pk = PengampuKelas::create([
            'guru_mapel_id'      => $gm->id,
            'kelas_id'           => $kelas->id,
            'academic_period_id' => $period->id,
        ]);

        [$siswa] = $this->createSiswaWithUser('80001', 'Citra Siswa', 'aktif');
        AnggotaKelas::create(['siswa_id' => $siswa->id, 'kelas_id' => $kelas->id, 'academic_period_id' => $period->id]);

        // 1. Uji Cabang 1 (hanyaBisaEditBobot / status completed) mengizinkan kesulitan = 0
        $ujianCompleted = Ujian::create([
            'judul'             => 'UTS IPA',
            'pengampu_kelas_id' => $pk->id,
            'durasi_menit'      => 60,
            'kkm'               => 75,
            'status'            => 'completed',
            'jenis_ujian'       => 'reguler',
        ]);
        $soal1 = Soal::create([
            'ujian_id'      => $ujianCompleted->id,
            'pertanyaan'    => 'Soal 1',
            'tipe_soal'     => 'single_choice',
            'pilihan'       => ['a' => 'A', 'b' => 'B'],
            'kunci_jawaban' => 'a',
            'kesulitan'     => 1,
            'bobot'         => 50,
            'urutan'        => 1,
        ]);
        $soal2 = Soal::create([
            'ujian_id'      => $ujianCompleted->id,
            'pertanyaan'    => 'Soal 2 Dianulir',
            'tipe_soal'     => 'single_choice',
            'pilihan'       => ['a' => 'A', 'b' => 'B'],
            'kunci_jawaban' => 'b',
            'kesulitan'     => 1,
            'bobot'         => 50,
            'urutan'        => 2,
        ]);

        $resEditBobot = $this->actingAs($guruUser)->put(route('guru.ujian.update', $ujianCompleted), [
            'soals' => [
                ['kesulitan' => 1, 'bobot' => 100, 'urutan' => 1],
                ['kesulitan' => 0, 'bobot' => 0, 'urutan' => 2],
            ],
        ]);
        $resEditBobot->assertSessionHasNoErrors();
        $this->assertEquals(0, (int) $soal2->fresh()->kesulitan);
        $this->assertEquals(0.0, (float) $soal2->fresh()->bobot);

        // 2. Uji forceSubmit() pada ujian remidi: inisialisasi essay + hitung skor + sinkron ke ujian induk
        $sesiInduk = SeleksiUjian::create([
            'ujian_id'      => $ujianCompleted->id,
            'siswa_id'      => $siswa->id,
            'status'        => 'selesai',
            'nilai_awal'    => 50,
            'nilai_akhir'   => 50,
            'jumlah_remidi' => 0,
            'waktu_selesai' => now()->subHour(),
        ]);

        $ujianRemidi = Ujian::create([
            'judul'             => 'Remidi UTS IPA',
            'pengampu_kelas_id' => $pk->id,
            'parent_ujian_id'   => $ujianCompleted->id,
            'jenis_ujian'       => 'remidi',
            'kebijakan_remidi'  => 'terbaik',
            'durasi_menit'      => 60,
            'kkm'               => 75,
            'status'            => 'published',
        ]);
        $soalPg = Soal::create([
            'ujian_id'      => $ujianRemidi->id,
            'pertanyaan'    => 'PG Remidi',
            'tipe_soal'     => 'single_choice',
            'pilihan'       => ['a' => 'A', 'b' => 'B'],
            'kunci_jawaban' => 'a',
            'kesulitan'     => 1,
            'bobot'         => 60,
            'urutan'        => 1,
        ]);
        $soalEssay = Soal::create([
            'ujian_id'      => $ujianRemidi->id,
            'pertanyaan'    => 'Essay Remidi',
            'tipe_soal'     => 'essay',
            'pilihan'       => [],
            'kunci_jawaban' => '',
            'kesulitan'     => 2,
            'bobot'         => 40,
            'urutan'        => 2,
        ]);

        $sesiRemidi = SeleksiUjian::create([
            'ujian_id'    => $ujianRemidi->id,
            'siswa_id'    => $siswa->id,
            'status'      => 'sedang_mengerjakan',
            'waktu_mulai' => now()->subMinutes(10),
        ]);

        Menjawab::create([
            'siswa_id'        => $siswa->id,
            'soal_id'         => $soalPg->id,
            'jawaban_dipilih' => 'a',
            'benar'           => true,
        ]);

        $forceRes = $this->actingAs($guruUser)->postJson(
            route('guru.ujian.monitoring.force-submit', ['ujian' => $ujianRemidi->id, 'seleksi' => $sesiRemidi->id])
        );
        $forceRes->assertOk();

        // Essay Menjawab row otomatis terinisialisasi (skor_essay = null)
        $this->assertDatabaseHas('menjawabs', [
            'siswa_id'   => $siswa->id,
            'soal_id'    => $soalEssay->id,
            'skor_essay' => null,
        ]);

        // Nilai remidi = 60, tersinkron ke ujian induk (kebijakan 'terbaik': max(50, 60) = 60)
        $this->assertEquals(60.0, (float) $sesiRemidi->fresh()->nilai_akhir);
        $this->assertEquals(60.0, (float) $sesiInduk->fresh()->nilai_akhir);
        $this->assertEquals(1, (int) $sesiInduk->fresh()->jumlah_remidi);
    }

    public function test_graduating_students_deactivates_user_account_and_user_update_preserves_alumni_status(): void
    {
        $from = $this->createPeriod('2025/2026', 'genap', true);
        $to = $this->createPeriod('2026/2027', 'ganjil', false);
        $kelas9A = Kelas::create(['nama_kelas' => '9A', 'tingkatan' => 9]);
        [$siswa, $siswaUser] = $this->createSiswaWithUser('90001', 'Alumni Siswa', 'aktif');
        AnggotaKelas::create(['siswa_id' => $siswa->id, 'kelas_id' => $kelas9A->id, 'academic_period_id' => $from->id]);

        app(AcademicPeriodService::class)->promoteStudents(
            $from,
            $to,
            [$kelas9A->id => 'lulus'],
            [],
            [],
            false,
            false,
            false,
            true
        );

        $this->assertEquals('lulus', $siswa->fresh()->status);
        $this->assertEquals('nonaktif', $siswaUser->fresh()->status);

        // Edit akun user alumni lewat UserController tidak boleh menimpa status 'lulus'
        $admin = $this->createOperatorUser();
        $res = $this->actingAs($admin)->put(route('users.update', $siswaUser), [
            'name'     => 'Alumni Siswa Update',
            'username' => $siswaUser->username,
            'email'    => $siswaUser->email,
            'role'     => 'siswa',
            'status'   => 'aktif',
            'siswa_id' => $siswa->id,
        ]);
        $res->assertRedirect(route('users.index'));
        $this->assertEquals('lulus', $siswa->fresh()->status);
        $this->assertEquals('nonaktif', $siswaUser->fresh()->status);
    }

    public function test_relokasi_materi_multikelas_only_detaches_source_class(): void
    {
        $period = $this->createPeriod('2026/2027', 'ganjil', true);
        [$guru, $guruUser] = $this->createGuruWithUser('3234567890123456', 'Guru Materi');
        $mapel = Mapel::create(['nama_mapel' => 'Bahasa Indonesia', 'kkm' => 75]);
        $kelas7A = Kelas::create(['nama_kelas' => '7A', 'tingkatan' => 7]);
        $kelas7B = Kelas::create(['nama_kelas' => '7B', 'tingkatan' => 7]);
        $kelas7C = Kelas::create(['nama_kelas' => '7C', 'tingkatan' => 7]);

        $gm = GuruMapel::create(['guru_id' => $guru->id, 'mapel_id' => $mapel->id]);
        $pk7A = PengampuKelas::create(['guru_mapel_id' => $gm->id, 'kelas_id' => $kelas7A->id, 'academic_period_id' => $period->id]);
        $pk7B = PengampuKelas::create(['guru_mapel_id' => $gm->id, 'kelas_id' => $kelas7B->id, 'academic_period_id' => $period->id]);
        $pk7C = PengampuKelas::create(['guru_mapel_id' => $gm->id, 'kelas_id' => $kelas7C->id, 'academic_period_id' => $period->id]);

        $materi = Materi::create([
            'judul'         => 'Teks Deskripsi',
            'guru_id'       => $guru->id,
            'guru_mapel_id' => $gm->id,
            'tingkatan'     => 7,
            'status'        => 'published',
        ]);
        $materi->pengampuKelases()->sync([$pk7A->id, $pk7B->id]);

        // Pindahkan materi dari 7A ke 7C -> 7B harus tetap terpasang, 7A dilepas, 7C terpasang
        $res = $this->actingAs($guruUser)->post(route('guru.relokasi.store'), [
            'jenis'                    => 'materi',
            'aktivitas_id'             => $materi->id,
            'source_pengampu_kelas_id' => $pk7A->id,
            'target_pengampu_kelas_id' => $pk7C->id,
            'aksi'                     => 'pindah_reset',
        ]);
        $res->assertSessionHas('success');

        $attachedIds = $materi->fresh()->pengampuKelases()->pluck('pengampu_kelas.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertEquals([$pk7B->id, $pk7C->id], $attachedIds);
    }

    public function test_academic_period_isolation_in_admin_kelas_mapel_and_empty_kelas_periods_count(): void
    {
        $oldPeriod = $this->createPeriod('2025/2026', 'ganjil', false);
        $newPeriod = $this->createPeriod('2026/2027', 'ganjil', true);

        $admin = $this->createOperatorUser();
        [$guru] = $this->createGuruWithUser('4234567890123456', 'Guru Isolasi');
        $mapel = Mapel::create(['nama_mapel' => 'PKN', 'kkm' => 75]);
        $kelas = Kelas::create(['nama_kelas' => '7A', 'tingkatan' => 7]);
        $gm = GuruMapel::create(['guru_id' => $guru->id, 'mapel_id' => $mapel->id]);

        // Pengampu hanya ada di periode lama
        PengampuKelas::create([
            'guru_mapel_id'      => $gm->id,
            'kelas_id'           => $kelas->id,
            'academic_period_id' => $oldPeriod->id,
        ]);

        // Siswa hanya terdaftar di periode lama
        [$siswaLama] = $this->createSiswaWithUser('71001', 'Siswa Lama', 'aktif');
        AnggotaKelas::create(['siswa_id' => $siswaLama->id, 'kelas_id' => $kelas->id, 'academic_period_id' => $oldPeriod->id]);

        // Kelas index di periode baru tidak boleh menghitung siswa/pengampu dari periode lama
        $kelasRes = $this->actingAs($admin)->get(route('kelas.index'));
        $kelasRes->assertOk();
        $kelasViewItem = $kelasRes->viewData('kelases')->first();
        $this->assertEquals(0, $kelasViewItem->siswas->count());
        $this->assertEquals(0, (int) $kelasViewItem->pengampu_kelases_count);

        // Mapel index di periode baru tidak boleh menghitung alokasi dari periode lama
        $mapelRes = $this->actingAs($admin)->get(route('mapel.index'));
        $mapelRes->assertOk();
        $this->assertEquals(0, (int) $mapelRes->viewData('totalAlokasi'));

        // Empty kelas_periods row (guru_id = null, jadwal = null) tidak boleh dihitung sebagai riwayat
        $emptyPeriod = $this->createPeriod('2027/2028', 'ganjil', false);
        KelasPeriod::create([
            'kelas_id'           => $kelas->id,
            'academic_period_id' => $emptyPeriod->id,
            'guru_id'            => null,
            'jadwal'             => null,
        ]);

        $taRes = $this->actingAs($admin)->get(route('admin.tahun-ajaran.index'));
        $taRes->assertOk();
        $targetPeriodRow = $taRes->viewData('periods')->firstWhere('id', $emptyPeriod->id);
        $this->assertEquals(0, (int) $targetPeriodRow->kelas_periods_count);
    }
}
