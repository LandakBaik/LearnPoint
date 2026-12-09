<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\Guru;
use App\Models\GuruMapel;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\PengampuKelas;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class GuruTestingSeeder extends Seeder
{
    public const GURU_NIP = '999999999999999999';
    public const GURU_USERNAME = 'gurutesting';
    public const GURU_EMAIL = 'gurutesting@guru.learnpoint.sch.id';
    public const GURU_PASSWORD = 'guru1234';
    public const MAPEL_NAMA = 'Teknik Informatika';

    public function run(): void
    {
        $activePeriodId = AcademicPeriod::currentId();
        $kelases = Kelas::orderBy('id')->get();

        if ($kelases->isEmpty()) {
            $this->command?->error('Data kelas tidak ditemukan. Jalankan seeder master terlebih dahulu.');
            return;
        }

        $totalPengampu = 0;

        DB::transaction(function () use ($activePeriodId, $kelases, &$totalPengampu) {
            $guru = Guru::updateOrCreate(
                ['nip' => self::GURU_NIP],
                [
                    'nama'               => 'Guru Testing',
                    'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP,
                    'nomor_telepon'      => '081200000000',
                    'jenis_kelamin'      => 'Laki-laki',
                    'status'             => 'aktif',
                ]
            );

            User::updateOrCreate(
                ['email' => self::GURU_EMAIL],
                [
                    'name'     => $guru->nama,
                    'username' => self::GURU_USERNAME,
                    'password' => Hash::make(self::GURU_PASSWORD),
                    'role'     => 'guru',
                    'guru_id'  => $guru->id,
                    'status'   => 'aktif',
                ]
            );

            $mapel = Mapel::updateOrCreate(
                ['nama_mapel' => self::MAPEL_NAMA],
                [
                    'kkm'        => 75,
                    'tipe_mapel' => 'teori_dan_praktik',
                    'asset'      => 0,
                ]
            );

            $guruMapel = GuruMapel::firstOrCreate([
                'guru_id'  => $guru->id,
                'mapel_id' => $mapel->id,
            ]);

            foreach ($kelases as $kelas) {
                PengampuKelas::firstOrCreate([
                    'guru_mapel_id'      => $guruMapel->id,
                    'kelas_id'           => $kelas->id,
                    'academic_period_id' => $activePeriodId,
                ]);
                $totalPengampu++;
            }
        });

        $this->command?->info(sprintf(
            'GuruTestingSeeder selesai: akun %s (%s / %s) mengajar %s di %d kelas.',
            self::GURU_USERNAME,
            self::GURU_EMAIL,
            self::GURU_PASSWORD,
            self::MAPEL_NAMA,
            $totalPengampu
        ));
    }
}
