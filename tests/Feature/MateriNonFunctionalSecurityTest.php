<?php

namespace Tests\Feature;

use App\Models\AnggotaKelas;
use App\Models\Guru;
use App\Models\GuruMapel;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Materi;
use App\Models\PengampuKelas;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MateriNonFunctionalSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        Storage::fake('local');
        $kelas = Kelas::create(['nama_kelas' => '7-A', 'tingkatan' => 7]);
        $kelasLain = Kelas::create(['nama_kelas' => '7-B', 'tingkatan' => 7]);
        $mapel = Mapel::create(['nama_mapel' => 'Matematika', 'kkm' => 75]);
        $guru = Guru::create(['nama' => 'Guru Pemilik', 'nuptk' => '1000000000001', 'status' => 'aktif']);
        $guruLain = Guru::create(['nama' => 'Guru Lain', 'nuptk' => '1000000000002', 'status' => 'aktif']);
        $guruUser = User::factory()->create(['role' => 'guru', 'status' => 'aktif', 'guru_id' => $guru->id]);
        $guruLainUser = User::factory()->create(['role' => 'guru', 'status' => 'aktif', 'guru_id' => $guruLain->id]);
        $gm = GuruMapel::create(['guru_id' => $guru->id, 'mapel_id' => $mapel->id]);
        $pk = PengampuKelas::create(['guru_mapel_id' => $gm->id, 'kelas_id' => $kelas->id]);
        $siswa = Siswa::create([
            'nama_siswa' => 'Siswa Kelas', 'nis' => 'S-001', 'alamat' => 'Jl. Uji',
            'tanggal_lahir' => '2012-01-01', 'jenis_kelamin' => 'L', 'wali_murid' => 'Wali',
            'nohp_wali' => '081234567890', 'status' => 'aktif',
        ]);
        $siswaLain = Siswa::create([
            'nama_siswa' => 'Siswa Lain', 'nis' => 'S-002', 'alamat' => 'Jl. Uji',
            'tanggal_lahir' => '2012-01-01', 'jenis_kelamin' => 'P', 'wali_murid' => 'Wali',
            'nohp_wali' => '081234567891', 'status' => 'aktif',
        ]);
        AnggotaKelas::create(['siswa_id' => $siswa->id, 'kelas_id' => $kelas->id, 'tahun_ajaran' => '2026/2027', 'semester' => 'ganjil']);
        AnggotaKelas::create(['siswa_id' => $siswaLain->id, 'kelas_id' => $kelasLain->id, 'tahun_ajaran' => '2026/2027', 'semester' => 'ganjil']);
        $siswaUser = User::factory()->create(['role' => 'siswa', 'status' => 'aktif', 'siswa_id' => $siswa->id]);
        $siswaLainUser = User::factory()->create(['role' => 'siswa', 'status' => 'aktif', 'siswa_id' => $siswaLain->id]);
        $materi = Materi::create([
            'guru_id' => $guru->id, 'guru_mapel_id' => $gm->id, 'tingkatan' => 7,
            'judul' => 'Materi Privat', 'deskripsi' => 'Aman', 'file_materi' => 'materi_files/aman.pdf',
            'status' => 'published', 'published_at' => now(), 'notifikasi_terkirim' => true,
        ]);
        $materi->pengampuKelases()->attach($pk->id);
        Storage::disk('local')->put('materi_files/aman.pdf', 'PDF test content');
        return compact('kelas', 'mapel', 'guruUser', 'guruLainUser', 'pk', 'siswaUser', 'siswaLainUser', 'materi');
    }

    public function test_api_materi_requires_valid_authentication_and_guru_role(): void
    {
        $data = $this->fixture();
        $this->getJson('/api/guru/materi')->assertUnauthorized();
        $this->actingAs($data['siswaUser'], 'sanctum')->getJson('/api/guru/materi')->assertForbidden();
    }

    public function test_only_owner_can_read_or_modify_a_materi(): void
    {
        $data = $this->fixture();
        $this->actingAs($data['guruLainUser'], 'sanctum')
            ->getJson('/api/guru/materi/'.$data['materi']->id)->assertForbidden();
        $this->actingAs($data['guruLainUser'], 'sanctum')
            ->deleteJson('/api/guru/materi/'.$data['materi']->id)->assertForbidden();
        $this->assertDatabaseHas('materis', ['id' => $data['materi']->id]);
    }

    public function test_private_file_is_limited_to_owner_or_student_in_target_class(): void
    {
        $data = $this->fixture();
        $this->actingAs($data['siswaUser'], 'sanctum')->get('/api/file/materi/'.$data['materi']->id)->assertOk();
        $this->actingAs($data['siswaLainUser'], 'sanctum')->get('/api/file/materi/'.$data['materi']->id)->assertForbidden();
        $this->actingAs($data['guruLainUser'], 'sanctum')->get('/api/file/materi/'.$data['materi']->id)->assertForbidden();
    }

    public function test_upload_rejects_wrong_format_and_files_over_ten_megabytes(): void
    {
        $data = $this->fixture();
        $base = ['judul' => 'Upload baru', 'mapel_id' => $data['mapel']->id, 'tingkatan' => 7, 'pengampu_kelas_ids' => [$data['pk']->id]];
        $this->actingAs($data['guruUser'], 'sanctum')->post('/api/guru/materi', $base + [
            'file_materi' => UploadedFile::fake()->create('berbahaya.exe', 100, 'application/octet-stream'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('success', false);
        $this->actingAs($data['guruUser'], 'sanctum')->post('/api/guru/materi', $base + [
            'judul' => 'Terlalu besar', 'file_materi' => UploadedFile::fake()->create('besar.pdf', 10241, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_list_response_does_not_expose_internal_owner_or_storage_secrets(): void
    {
        $data = $this->fixture();
        $this->actingAs($data['guruUser'], 'sanctum')->getJson('/api/guru/materi')
            ->assertOk()->assertJsonPath('success', true)
            ->assertJsonMissingPath('data.0.guru_id')
            ->assertJsonMissingPath('data.0.guru_mapel_id');
    }
}
