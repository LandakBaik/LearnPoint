<?php

namespace Database\Seeders;

use App\Models\Guru;
use App\Models\GuruMapel;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Materi;
use App\Models\PengampuKelas;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MateriPerformanceSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(str_ends_with((string) config('database.connections.sqlite.database'), 'learnpoint_performance.sqlite'), 1, 'Seeder performance hanya boleh memakai database SQLite terpisah.');
        $guru = Guru::create(['nama' => 'Guru Performance', 'nuptk' => '9000000000001', 'status' => 'aktif']);
        User::factory()->create(['name' => 'Guru Performance', 'email' => 'perf.guru@local.test', 'password' => Hash::make('LocalPerfOnly!123'), 'role' => 'guru', 'status' => 'aktif', 'guru_id' => $guru->id]);
        $mapel = Mapel::create(['nama_mapel' => 'Matematika Performance', 'kkm' => 75]);
        $kelas = Kelas::create(['nama_kelas' => '7-PERF', 'tingkatan' => 7]);
        $gm = GuruMapel::create(['guru_id' => $guru->id, 'mapel_id' => $mapel->id]);
        $pk = PengampuKelas::create(['guru_mapel_id' => $gm->id, 'kelas_id' => $kelas->id]);
        $now = now();
        $materis = [];
        for ($i = 1; $i <= 1000; $i++) {
            $materis[] = ['guru_id' => $guru->id, 'guru_mapel_id' => $gm->id, 'tingkatan' => 7, 'judul' => sprintf('Materi Performance %04d', $i), 'deskripsi' => 'Dummy lokal untuk pengukuran.', 'file_materi' => null, 'status' => 'published', 'published_at' => $now, 'notifikasi_terkirim' => true, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($materis, 250) as $chunk) Materi::insert($chunk);
        Materi::query()->select('id')->orderBy('id')->get()->each(fn (Materi $materi) => $materi->pengampuKelases()->attach($pk->id));
    }
}
