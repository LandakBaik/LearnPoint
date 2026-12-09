<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\PengampuKelas;
use App\Models\Quiz;
use App\Models\Soal;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KuisInformatikaMahasiswaSeeder extends Seeder
{
    public const QUIZ_TITLE = 'Kuis Informatika Tingkat Mahasiswa';

    public function run(): void
    {
        $this->call(GuruTestingSeeder::class);

        $bankSoal = require database_path('seeders/data/kuis_informatika_mahasiswa.php');
        $activePeriodId = AcademicPeriod::currentId();

        // Gunakan pengampu_kelas milik Guru Testing agar seluruh siswa di semua kelas dapat mengakses kuis ini.
        $targetPengampu = PengampuKelas::with(['guruMapel.mapel', 'guruMapel.guru', 'kelas'])
            ->whereHas('guruMapel.guru', fn ($q) => $q->where('nip', GuruTestingSeeder::GURU_NIP))
            ->whereHas('guruMapel.mapel', fn ($q) => $q->where('nama_mapel', GuruTestingSeeder::MAPEL_NAMA))
            ->when($activePeriodId, fn ($q) => $q->where('academic_period_id', $activePeriodId))
            ->orderBy('id')
            ->get();

        if ($targetPengampu->isEmpty()) {
            $this->command?->error('Data pengampu_kelas untuk Guru Testing tidak ditemukan.');
            return;
        }

        $primaryPk = $targetPengampu->first();
        $targetPkIds = $targetPengampu->pluck('id')->map(fn ($id) => (int) $id)->all();
        $now = Carbon::now();

        $totalSoal = 0;
        $totalPilihan = 0;
        $quizId = null;

        DB::transaction(function () use (
            $bankSoal,
            $primaryPk,
            $targetPkIds,
            $now,
            &$totalSoal,
            &$totalPilihan,
            &$quizId
        ) {
            $existingQuiz = Quiz::where('judul', self::QUIZ_TITLE)->first();

            $quiz = Quiz::updateOrCreate(
                [
                    'judul' => self::QUIZ_TITLE,
                ],
                [
                    'pengampu_kelas_id' => $primaryPk->id,
                    'id_grup_kuis'      => $existingQuiz?->id_grup_kuis ?? (string) Str::uuid(),
                    'deskripsi'         => 'Kuis komprehensif Informatika tingkat perguruan tinggi mencakup 3 tingkat kesulitan (Mudah, Sedang, Sulit), 15 level, dan 75 soal.',
                    'status'            => 'published',
                    'asset'             => 0,
                    'kesulitan_aktif'   => Quiz::KESULITAN_LIST,
                    'waktu_mulai'       => $existingQuiz?->waktu_mulai ?? $now->copy()->subDay(),
                    'waktu_selesai'     => $existingQuiz?->waktu_selesai ?? $now->copy()->addMonths(3),
                    'acak_jawaban'      => false,
                    'level'             => 'Level 1',
                    'kesulitan'         => 'Mudah',
                ]
            );

            $quiz->pengampuKelases()->sync($targetPkIds);

            foreach (Quiz::KESULITAN_LIST as $kesulitan) {
                if (empty($bankSoal[$kesulitan])) {
                    continue;
                }

                foreach (Quiz::LEVEL_LIST as $level) {
                    $daftarSoal = $bankSoal[$kesulitan][$level] ?? [];

                    foreach ($daftarSoal as $index => $item) {
                        $urutan = $index + 1;
                        $pilihan = array_map(
                            static fn ($val) => trim((string) $val),
                            $item['pilihan']
                        );
                        $kunci = strtolower(trim((string) $item['kunci_jawaban']));

                        Soal::updateOrCreate(
                            [
                                'quiz_id'   => $quiz->id,
                                'kesulitan' => $kesulitan,
                                'level'     => $level,
                                'urutan'    => $urutan,
                            ],
                            [
                                'pertanyaan'    => trim((string) $item['pertanyaan']),
                                'tipe_soal'     => 'single_choice',
                                'pilihan'       => $pilihan,
                                'kunci_jawaban' => $kunci,
                                'gambar'        => null,
                                'bobot'         => 1,
                                'tugas_id'      => null,
                                'ujian_id'      => null,
                            ]
                        );

                        $totalSoal++;
                        $totalPilihan += count($pilihan);
                    }
                }
            }

            $quiz->sinkronisasiBobotSoal();
            $quizId = $quiz->id;
        });

        $this->command?->info(sprintf(
            'KuisInformatikaMahasiswaSeeder selesai (Quiz ID: %d): 3 tingkat kesulitan, 15 level, %d soal, %d pilihan jawaban (terhubung ke %d pengampu kelas).',
            $quizId,
            $totalSoal,
            $totalPilihan,
            count($targetPkIds)
        ));
    }
}
