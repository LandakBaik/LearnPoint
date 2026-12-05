<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\GuruMapel;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Materi;
use App\Models\PengampuKelas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MateriCrudGuruTest extends TestCase
{
    use RefreshDatabase;

    private function createGuruWithClasses()
    {
        $guru = Guru::create([
            'nama' => 'Guru Test',
            'nip' => '198501012010011001',
            'status' => 'aktif',
        ]);

        $user = User::factory()->create([
            'role' => 'guru',
            'status' => 'aktif',
            'guru_id' => $guru->id,
        ]);

        $mapel = Mapel::create(['nama_mapel' => 'Matematika', 'kkm' => 75]);
        $guruMapel = GuruMapel::create(['guru_id' => $guru->id, 'mapel_id' => $mapel->id]);

        $kelasA = Kelas::create(['nama_kelas' => '7-A', 'tingkatan' => 7]);
        $kelasB = Kelas::create(['nama_kelas' => '7-B', 'tingkatan' => 7]);

        $pkA = PengampuKelas::create(['guru_mapel_id' => $guruMapel->id, 'kelas_id' => $kelasA->id]);
        $pkB = PengampuKelas::create(['guru_mapel_id' => $guruMapel->id, 'kelas_id' => $kelasB->id]);

        return compact('guru', 'user', 'mapel', 'guruMapel', 'kelasA', 'kelasB', 'pkA', 'pkB');
    }

    public function test_guru_can_create_materi_for_multiple_classes(): void
    {
        Storage::fake('local');
        $data = $this->createGuruWithClasses();

        $file = UploadedFile::fake()->create('materi1.pdf', 1000, 'application/pdf');

        $response = $this->actingAs($data['user'])->post(route('guru.materi.store'), [
            'judul' => 'Sistem Persamaan Linear',
            'deskripsi' => 'Petunjuk belajar bab 1',
            'mapel_id' => $data['mapel']->id,
            'tingkatan' => 7,
            'pengampu_kelas_ids' => [$data['pkA']->id, $data['pkB']->id],
            'file_materi' => $file,
            'url_youtube' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);

        $response->assertRedirect(route('guru.materi'));
        $response->assertSessionHas('success');

        $this->assertDatabaseCount('materis', 1);
        $this->assertDatabaseCount('materi_pengampu_kelas', 2);

        $materi = Materi::first();
        $this->assertNotNull($materi);
        $this->assertEquals('Sistem Persamaan Linear', $materi->judul);
        $this->assertDatabaseHas('materi_pengampu_kelas', [
            'materi_id' => $materi->id,
            'pengampu_kelas_id' => $data['pkA']->id,
        ]);
        $this->assertDatabaseHas('materi_pengampu_kelas', [
            'materi_id' => $materi->id,
            'pengampu_kelas_id' => $data['pkB']->id,
        ]);

        Storage::disk('local')->assertExists($materi->file_materi);
    }

    public function test_guru_cannot_create_materi_with_invalid_file_or_missing_fields(): void
    {
        Storage::fake('public');
        $data = $this->createGuruWithClasses();

        $invalidFile = UploadedFile::fake()->create('script.exe', 500, 'application/x-msdownload');

        $response = $this->actingAs($data['user'])->post(route('guru.materi.store'), [
            'judul' => '', // Required
            'mapel_id' => $data['mapel']->id,
            'tingkatan' => 7,
            'pengampu_kelas_ids' => [$data['pkA']->id],
            'file_materi' => $invalidFile,
        ]);

        $response->assertSessionHasErrors(['judul', 'file_materi']);
        $this->assertDatabaseCount('materis', 0);
    }

    public function test_guru_can_update_materi_and_sync_classes(): void
    {
        Storage::fake('local');
        $data = $this->createGuruWithClasses();

        $fileOld = UploadedFile::fake()->create('materi_lama.pdf', 500, 'application/pdf');

        $materi = Materi::create([
            'guru_id' => $data['guru']->id,
            'guru_mapel_id' => $data['guruMapel']->id,
            'tingkatan' => 7,
            'judul' => 'Judul Lama',
            'deskripsi' => 'Deskripsi Lama',
            'file_materi' => $fileOld->store('materi_files', 'local'),
            'status' => 'published',
            'published_at' => now(),
        ]);
        $materi->pengampuKelases()->sync([$data['pkA']->id]);

        // Edit page
        $editResponse = $this->actingAs($data['user'])->get(route('guru.materi.edit', $materi->id));
        $editResponse->assertOk();
        $editResponse->assertSee('Judul Lama');

        // Update: Ubah judul dan tambah kelas B
        $updateResponse = $this->actingAs($data['user'])->put(route('guru.materi.update', $materi->id), [
            'judul' => 'Judul Baru',
            'deskripsi' => 'Deskripsi Baru',
            'mapel_id' => $data['mapel']->id,
            'tingkatan' => 7,
            'pengampu_kelas_ids' => [$data['pkA']->id, $data['pkB']->id],
        ]);

        $updateResponse->assertRedirect(route('guru.materi'));

        $this->assertDatabaseCount('materis', 1);
        $this->assertDatabaseHas('materis', [
            'id' => $materi->id,
            'judul' => 'Judul Baru',
        ]);
        $this->assertDatabaseHas('materi_pengampu_kelas', [
            'materi_id' => $materi->id,
            'pengampu_kelas_id' => $data['pkB']->id,
        ]);
    }

    public function test_guru_can_delete_materi_group_and_its_file(): void
    {
        Storage::fake('local');
        $data = $this->createGuruWithClasses();

        $file = UploadedFile::fake()->create('materi_hapus.pdf', 500, 'application/pdf');
        $path = $file->store('materi_files', 'local');

        $materi = Materi::create([
            'guru_id' => $data['guru']->id,
            'guru_mapel_id' => $data['guruMapel']->id,
            'tingkatan' => 7,
            'judul' => 'Materi Dihapus',
            'file_materi' => $path,
            'status' => 'published',
            'published_at' => now(),
        ]);
        $materi->pengampuKelases()->sync([$data['pkA']->id, $data['pkB']->id]);

        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseCount('materis', 1);
        $this->assertDatabaseCount('materi_pengampu_kelas', 2);

        $deleteResponse = $this->actingAs($data['user'])->delete(route('guru.materi.destroy', $materi->id));

        $deleteResponse->assertRedirect(route('guru.materi'));
        $deleteResponse->assertSessionHas('success');

        $this->assertDatabaseCount('materis', 0);
        $this->assertDatabaseCount('materi_pengampu_kelas', 0);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_guru_can_unassign_classes_and_requires_at_least_one_class_when_published(): void
    {
        Storage::fake('local');
        $data = $this->createGuruWithClasses();

        $file = UploadedFile::fake()->create('materi_sync.pdf', 500, 'application/pdf');
        $path = $file->store('materi_files', 'local');

        $materi = Materi::create([
            'guru_id' => $data['guru']->id,
            'guru_mapel_id' => $data['guruMapel']->id,
            'tingkatan' => 7,
            'judul' => 'Materi Multi Kelas',
            'file_materi' => $path,
            'status' => 'published',
            'published_at' => now(),
        ]);
        $materi->pengampuKelases()->sync([$data['pkA']->id, $data['pkB']->id]);

        // 1. Lepas kelas B (sisa 1 kelas: kelas A)
        $response1 = $this->actingAs($data['user'])->put(route('guru.materi.update', $materi->id), [
            'judul' => 'Materi Multi Kelas',
            'mapel_id' => $data['mapel']->id,
            'tingkatan' => 7,
            'pengampu_kelas_ids' => [$data['pkA']->id],
        ]);
        $response1->assertRedirect(route('guru.materi'));
        $this->assertDatabaseCount('materis', 1);
        $this->assertDatabaseCount('materi_pengampu_kelas', 1);
        $this->assertDatabaseHas('materi_pengampu_kelas', [
            'materi_id' => $materi->id,
            'pengampu_kelas_id' => $data['pkA']->id,
        ]);

        // 2. Materi berstatus published menolak 0 kelas sasaran (harus memakai tombol Hapus)
        $response2 = $this->actingAs($data['user'])->put(route('guru.materi.update', $materi->id), [
            'judul' => 'Materi Multi Kelas',
            'mapel_id' => $data['mapel']->id,
            'tingkatan' => 7,
            'pengampu_kelas_ids' => [],
        ]);
        $response2->assertSessionHasErrors('pengampu_kelas_ids');
        $this->assertDatabaseCount('materis', 1);
    }

    public function test_guru_materi_index_renders_mapel_filter_cards_with_counts(): void
    {
        $data = $this->createGuruWithClasses();

        $mapelIpa = Mapel::create(['nama_mapel' => 'IPA', 'kkm' => 75]);
        $gmIpa = GuruMapel::create(['guru_id' => $data['guru']->id, 'mapel_id' => $mapelIpa->id]);
        $pkIpa = PengampuKelas::create(['guru_mapel_id' => $gmIpa->id, 'kelas_id' => $data['kelasA']->id]);

        $materiMtk = Materi::create([
            'guru_id' => $data['guru']->id,
            'guru_mapel_id' => $data['guruMapel']->id,
            'tingkatan' => 7,
            'judul' => 'Aljabar Bab 1',
            'file_materi' => 'materi_files/aljabar.pdf',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $materiMtk->pengampuKelases()->sync([$data['pkA']->id]);

        $materiIpa = Materi::create([
            'guru_id' => $data['guru']->id,
            'guru_mapel_id' => $gmIpa->id,
            'tingkatan' => 7,
            'judul' => 'Ekosistem Bab 1',
            'file_materi' => 'materi_files/ekosistem.pdf',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $materiIpa->pengampuKelases()->sync([$pkIpa->id]);

        $responseAll = $this->actingAs($data['user'])->get(route('guru.materi'));
        $responseAll->assertOk()
            ->assertSee('Pilih Mata Pelajaran')
            ->assertSee('2 Mapel Diampu')
            ->assertSee('Semua Mapel')
            ->assertSee('2 materi')
            ->assertSee('1 materi')
            ->assertSee("setMateriMapelFilter('{$data['mapel']->id}')", false)
            ->assertSee("setMateriMapelFilter('{$mapelIpa->id}')", false)
            ->assertSee('Aljabar Bab 1')
            ->assertSee('Ekosistem Bab 1');

        $responseFiltered = $this->actingAs($data['user'])->get(route('guru.materi', ['mapel_id' => $data['mapel']->id]));
        $responseFiltered->assertOk()
            ->assertSee('Aljabar Bab 1')
            ->assertDontSee('Ekosistem Bab 1')
            ->assertSee('2 materi');
    }
}
