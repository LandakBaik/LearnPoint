<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SiswaCrudImportTest extends TestCase
{
    use RefreshDatabase;

    protected function operator(): User
    {
        return User::factory()->create([
            'role' => 'operator',
            'status' => 'aktif',
        ]);
    }

    protected function kelas(string $nama): Kelas
    {
        return Kelas::create([
            'nama_kelas' => $nama,
            'tingkatan' => 7,
        ]);
    }

    protected function siswaPayload(string $nis): array
    {
        return [
            'nama_siswa' => 'Siswa Uji Pertama',
            'nis' => $nis,
            'alamat' => 'Jl. Pengujian No. 1',
            'tanggal_lahir' => '2012-05-14',
            'jenis_kelamin' => 'L',
            'wali_murid' => 'Wali Uji',
            'nohp_wali' => '081234567890',
        ];
    }

    public function test_siswa_crud_uses_class_membership_pivot(): void
    {
        $operator = $this->operator();
        $kelasAwal = $this->kelas('7-A');
        $kelasBaru = $this->kelas('7-B');

        $response = $this->actingAs($operator)->post(route('siswa.store'), array_merge(
            $this->siswaPayload('20241001'),
            ['kelas_id' => $kelasAwal->id]
        ));

        $response->assertRedirect(route('siswa.index'));
        $siswa = Siswa::where('nis', '20241001')->firstOrFail();
        $periodId = \App\Models\AcademicPeriod::currentId();
        $this->assertDatabaseHas('anggota_kelases', [
            'siswa_id' => $siswa->id,
            'kelas_id' => $kelasAwal->id,
            'academic_period_id' => $periodId,
        ]);
        $this->assertDatabaseHas('users', ['siswa_id' => $siswa->id, 'role' => 'siswa']);

        $response = $this->actingAs($operator)->put(route('siswa.update', $siswa), array_merge(
            $this->siswaPayload('20241001'),
            ['nama_siswa' => 'Siswa Diperbarui', 'kelas_id' => $kelasBaru->id]
        ));

        $response->assertRedirect(route('siswa.index'));
        $this->assertDatabaseMissing('anggota_kelases', [
            'siswa_id' => $siswa->id,
            'kelas_id' => $kelasAwal->id,
            'academic_period_id' => $periodId,
        ]);
        $this->assertDatabaseHas('anggota_kelases', [
            'siswa_id' => $siswa->id,
            'kelas_id' => $kelasBaru->id,
            'academic_period_id' => $periodId,
        ]);

        $response = $this->actingAs($operator)->patch(route('siswa.toggle-status', $siswa));

        $response->assertRedirect(route('siswa.index'));
        $this->assertDatabaseHas('siswas', ['id' => $siswa->id, 'status' => 'nonaktif']);
        $this->assertDatabaseHas('users', ['siswa_id' => $siswa->id, 'status' => 'nonaktif']);
    }

    public function test_siswa_csv_import_creates_students_accounts_and_class_memberships(): void
    {
        $operator = $this->operator();
        $kelas = $this->kelas('7-A');
        $csv = implode("\n", [
            'nama_siswa,nis,alamat,tanggal_lahir,jenis_kelamin,wali_murid,nohp_wali,kelas',
            'Siswa CSV,20241002,Jl. CSV No. 2,2012-08-20,L,Wali CSV,081234567891,7-A',
        ]);

        $response = $this->actingAs($operator)->post(route('siswa.import-csv'), [
            'csv_file' => UploadedFile::fake()->createWithContent('siswa.csv', $csv),
        ]);

        $response->assertRedirect(route('siswa.index'));
        $siswa = Siswa::where('nis', '20241002')->firstOrFail();
        $this->assertSame('Siswa CSV', $siswa->nama_siswa);
        $this->assertDatabaseHas('anggota_kelases', [
            'siswa_id' => $siswa->id,
            'kelas_id' => $kelas->id,
            'academic_period_id' => \App\Models\AcademicPeriod::currentId(),
        ]);
        $this->assertDatabaseHas('users', [
            'username' => '20241002',
            'siswa_id' => $siswa->id,
        ]);
    }

    public function test_siswa_csv_import_leaves_class_null_when_class_column_is_empty(): void
    {
        $operator = $this->operator();
        $csv = implode("\n", [
            'nama_siswa,nis,alamat,tanggal_lahir,jenis_kelamin,wali_murid,nohp_wali,kelas',
            'Siswa Tanpa Kelas,20241003,Jl. CSV No. 3,2012-09-20,P,Wali Tanpa Kelas,081234567892,',
        ]);

        $response = $this->actingAs($operator)->post(route('siswa.import-csv'), [
            'csv_file' => UploadedFile::fake()->createWithContent('siswa-tanpa-kelas.csv', $csv),
        ]);

        $response->assertRedirect(route('siswa.index'));
        $siswa = Siswa::where('nis', '20241003')->firstOrFail();

        $this->assertDatabaseMissing('anggota_kelases', ['siswa_id' => $siswa->id]);
        $this->assertNull($siswa->kelas()->first());
    }

    public function test_siswa_csv_template_matches_import_format_and_leaves_class_empty(): void
    {
        $response = $this->actingAs($this->operator())->get(route('siswa.template-csv'));

        $response->assertOk();
        $content = $response->streamedContent();
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', trim($content))));

        $this->assertSame(
            'nama_siswa,nis,angkatan,alamat,tanggal_lahir,jenis_kelamin,agama,wali_murid,nohp_wali,kelas',
            $lines[0]
        );
        $this->assertStringEndsWith(',', $lines[1]);
        $this->assertStringEndsWith(',', $lines[2]);
        $this->assertStringEndsWith(',', $lines[3]);
    }

    public function test_siswa_alumni_and_older_batch_students_can_be_created_and_updated(): void
    {
        $operator = $this->operator();

        // Alumni lulus (usia sekarang > 20 thn, tapi usia saat masuk 2018 - 2005 = 13 thn)
        $response = $this->actingAs($operator)->post(route('siswa.store'), array_merge(
            $this->siswaPayload('20180001'),
            [
                'nama_siswa' => 'Alumni Lulus',
                'angkatan' => 2018,
                'tanggal_lahir' => '2005-06-15',
                'status' => 'lulus',
            ]
        ));

        $response->assertRedirect(route('siswa.index'));
        $alumni = Siswa::where('nis', '20180001')->firstOrFail();
        $this->assertSame(2018, $alumni->angkatan);
        $this->assertSame('lulus', $alumni->status);
        $this->assertDatabaseHas('users', ['siswa_id' => $alumni->id, 'status' => 'nonaktif']);

        // Edit data alumni tetap berhasil tanpa ditolak validasi usia terhadap hari ini
        $updateResponse = $this->actingAs($operator)->put(route('siswa.update', $alumni), array_merge(
            $this->siswaPayload('20180001'),
            [
                'nama_siswa' => 'Alumni Lulus Diperbarui',
                'angkatan' => 2018,
                'tanggal_lahir' => '2005-06-15',
                'status' => 'lulus',
            ]
        ));
        $updateResponse->assertRedirect(route('siswa.index'));
        $this->assertDatabaseHas('siswas', ['id' => $alumni->id, 'nama_siswa' => 'Alumni Lulus Diperbarui']);

        // Angkatan lama yang masih aktif / belum lulus (2020 - 2007 = 13 thn)
        $olderActiveResponse = $this->actingAs($operator)->post(route('siswa.store'), array_merge(
            $this->siswaPayload('20200001'),
            [
                'nama_siswa' => 'Siswa Angkatan Lama',
                'angkatan' => 2020,
                'tanggal_lahir' => '2007-03-10',
                'status' => 'aktif',
            ]
        ));
        $olderActiveResponse->assertRedirect(route('siswa.index'));
        $olderActive = Siswa::where('nis', '20200001')->firstOrFail();
        $this->assertSame('aktif', $olderActive->status);
        $this->assertDatabaseHas('users', ['siswa_id' => $olderActive->id, 'status' => 'aktif']);
    }

    public function test_siswa_rejects_mismatched_birth_date_and_out_of_range_angkatan(): void
    {
        $operator = $this->operator();

        // Lahir setelah tahun angkatan (mustahil)
        $response = $this->actingAs($operator)->post(route('siswa.store'), array_merge(
            $this->siswaPayload('20120001'),
            [
                'angkatan' => 2012,
                'tanggal_lahir' => '2016-05-01',
            ]
        ));
        $response->assertSessionHasErrors('tanggal_lahir');

        // Angkatan terlalu jauh di masa depan
        $futureResponse = $this->actingAs($operator)->post(route('siswa.store'), array_merge(
            $this->siswaPayload('20350001'),
            [
                'angkatan' => Siswa::maxAngkatan() + 1,
                'tanggal_lahir' => '2012-05-01',
            ]
        ));
        $futureResponse->assertSessionHasErrors('angkatan');
    }

    public function test_siswa_csv_import_supports_alumni_and_rejects_invalid_entry_age(): void
    {
        $operator = $this->operator();

        $validAlumniCsv = implode("\n", [
            'nama_siswa,nis,angkatan,alamat,tanggal_lahir,jenis_kelamin,wali_murid,nohp_wali,status',
            'Alumni CSV,20181001,2018,Jl. Alumni No. 1,2005-05-10,L,Wali Alumni,081234567899,lulus',
        ]);

        $response = $this->actingAs($operator)->post(route('siswa.import-csv'), [
            'csv_file' => UploadedFile::fake()->createWithContent('alumni.csv', $validAlumniCsv),
        ]);

        $response->assertRedirect(route('siswa.index'));
        $alumni = Siswa::where('nis', '20181001')->firstOrFail();
        $this->assertSame(2018, $alumni->angkatan);
        $this->assertSame('lulus', $alumni->status);
        $this->assertDatabaseHas('users', ['siswa_id' => $alumni->id, 'status' => 'nonaktif']);

        $invalidCsv = implode("\n", [
            'nama_siswa,nis,angkatan,alamat,tanggal_lahir,jenis_kelamin,wali_murid,nohp_wali',
            'Siswa Salah,20181002,2018,Jl. Salah No. 2,2015-05-10,L,Wali Salah,081234567898',
        ]);

        $invalidResponse = $this->actingAs($operator)->post(route('siswa.import-csv'), [
            'csv_file' => UploadedFile::fake()->createWithContent('invalid.csv', $invalidCsv),
        ]);

        $invalidResponse->assertSessionHas('csv_errors');
        $this->assertDatabaseMissing('siswas', ['nis' => '20181002']);
    }

    public function test_angkatan_and_guardian_phone_are_required_and_not_null(): void
    {
        $operator = $this->operator();

        // 1. Import CSV tanpa nomor HP wali wajib ditolak
        $csv = implode("\n", [
            'nama_siswa,nis,alamat,tanggal_lahir,jenis_kelamin,wali_murid,nohp_wali,kelas',
            'Siswa Satu,20249001,Jl. A,2012-05-10,L,Bapak Satu,,',
        ]);

        $response = $this->actingAs($operator)->post(route('siswa.import-csv'), [
            'csv_file' => UploadedFile::fake()->createWithContent('tanpa-nohp.csv', $csv),
        ]);

        $response->assertSessionHas('csv_errors');
        $this->assertDatabaseMissing('siswas', ['nis' => '20249001']);

        // 2. Form tambah siswa menolak angkatan kosong maupun nomor HP wali baru kosong
        $storeInvalid = $this->actingAs($operator)->post(route('siswa.store'), [
            'nama_siswa' => 'Siswa Tanpa Angkatan Dan HP',
            'nis' => '20249002',
            'angkatan' => '',
            'jenis_kelamin' => 'L',
            'wali_baru_nama' => 'Bapak Dua',
            'wali_baru_nomor_hp' => '',
        ]);

        $storeInvalid->assertSessionHasErrors(['angkatan', 'wali_baru_nomor_hp']);
        $this->assertDatabaseMissing('siswas', ['nis' => '20249002']);
    }

    public function test_existing_wali_murid_can_be_linked_to_multiple_students_and_new_wali_requires_fields(): void
    {
        $operator = $this->operator();

        // 1. Halaman create merender selector wali murid searchable
        $createPage = $this->actingAs($operator)->get(route('siswa.create'));
        $createPage->assertOk();
        $createPage->assertSee('Tambah Wali Murid Baru');
        $createPage->assertSee('Cari nama atau nomor HP wali murid');

        // 2. Opsi wali baru (wali_murid_id kosong) wajib mengisi nama & nomor HP wali baru
        $emptyNewWali = $this->actingAs($operator)->post(route('siswa.store'), [
            'nama_siswa' => 'Siswa Wali Kosong',
            'nis' => '20249100',
            'angkatan' => 2026,
            'jenis_kelamin' => 'L',
            'wali_murid_id' => '',
            'wali_baru_nama' => '',
            'wali_baru_nomor_hp' => '',
        ]);
        $emptyNewWali->assertSessionHasErrors(['wali_baru_nama', 'wali_baru_nomor_hp']);

        // 3. Membuat siswa pertama dengan wali murid baru langsung membuat & menautkan wali
        $createFirst = $this->actingAs($operator)->post(route('siswa.store'), [
            'nama_siswa' => 'Anak Pertama',
            'nis' => '20249101',
            'angkatan' => 2026,
            'jenis_kelamin' => 'L',
            'wali_murid_id' => '',
            'wali_baru_nama' => 'Bambang Wijaya',
            'wali_baru_nomor_hp' => '081299887766',
        ]);
        $createFirst->assertRedirect(route('siswa.index'));

        $wali = \App\Models\WaliMurid::where('nomor_hp', '081299887766')->firstOrFail();
        $this->assertSame('Bambang Wijaya', $wali->nama);
        $anakPertama = Siswa::where('nis', '20249101')->firstOrFail();
        $this->assertSame($wali->id, $anakPertama->wali_murid_id);

        // 4. Membuat siswa kedua dengan memilih wali yang sudah ada (tanpa mengisi form wali baru)
        $createSecond = $this->actingAs($operator)->post(route('siswa.store'), [
            'nama_siswa' => 'Anak Kedua',
            'nis' => '20249102',
            'angkatan' => 2026,
            'jenis_kelamin' => 'P',
            'wali_murid_id' => $wali->id,
        ]);
        $createSecond->assertRedirect(route('siswa.index'));

        $anakKedua = Siswa::where('nis', '20249102')->firstOrFail();
        $this->assertSame($wali->id, $anakKedua->wali_murid_id);
        $this->assertSame(2, $wali->siswas()->count());
    }

    public function test_wali_murid_seeder_generates_unique_names_and_supports_multiple_children(): void
    {
        $this->seed(\Database\Seeders\WaliMuridSeeder::class);
        $this->seed(\Database\Seeders\SiswaSeeder::class);

        $totalWali = \App\Models\WaliMurid::count();
        $distinctNames = \App\Models\WaliMurid::distinct('nama')->count('nama');

        $this->assertGreaterThan(0, $totalWali);
        $this->assertSame($totalWali, $distinctNames, 'Tidak boleh ada nama wali murid yang duplikat dari seeder.');

        $multiChildWaliCount = \App\Models\WaliMurid::has('siswas', '>=', 2)->count();
        $this->assertGreaterThan(0, $multiChildWaliCount, 'Seeder harus memiliki contoh wali murid dengan lebih dari 1 anak.');
    }
}
