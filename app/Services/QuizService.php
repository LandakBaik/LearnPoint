<?php

namespace App\Services;

use App\Models\Kelas;
use App\Models\Menjawab;
use App\Models\Nilai;
use App\Models\Notifikasi;
use App\Models\PengampuKelas;
use App\Models\Quiz;
use App\Models\Siswa;
use App\Models\Soal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class QuizService
{
    /**
     * Memastikan kuis dimiliki oleh guru yang sedang login.
     */
    public function isGuruOwner(Quiz $quiz, ?int $guruId): bool
    {
        if (!$guruId) {
            return false;
        }

        $isTargeted = $quiz->pengampuKelases()
            ->whereHas('guruMapel', fn (Builder $q) => $q->where('guru_id', $guruId))
            ->exists();

        // Data lama yang belum dimigrasikan ke pivot tetap dapat diakses.
        return $isTargeted || PengampuKelas::where('id', $quiz->pengampu_kelas_id)
            ->whereHas('guruMapel', fn (Builder $q) => $q->where('guru_id', $guruId))
            ->exists();
    }

    /**
     * Mengambil daftar ID PengampuKelas yang sah milik guru dari input yang diberikan.
     */
    public function getValidPengampuIdsForGuru(array|int $pengampuIds, int $guruId): array
    {
        $ids = (array) $pengampuIds;
        if (empty($ids)) {
            return [];
        }

        return PengampuKelas::currentPeriod()
            ->whereIn('id', $ids)
            ->whereHas('guruMapel', fn (Builder $q) => $q->where('guru_id', $guruId))
            ->pluck('id')
            ->all();
    }

    /**
     * Query dasar daftar kuis milik guru beserta filter pencarian, status, kelas, dan kesulitan.
     */
    public function buildGuruQuizzesQuery(int $guruId, Request $request, array $withRelations = []): Builder
    {
        $defaultRelations = [
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'pengampuKelases.guruMapel.mapel',
            'pengampuKelases.kelas',
        ];

        $query = Quiz::with(array_unique(array_merge($defaultRelations, $withRelations)))
            ->withCount('soals')
            ->where(function (Builder $outer) use ($guruId) {
                $outer->whereHas('pengampuKelases', function (Builder $q) use ($guruId) {
                    $q->currentPeriod()
                        ->whereHas('guruMapel', fn (Builder $gq) => $gq->where('guru_id', $guruId));
                })->orWhereHas('pengampuKelas', function (Builder $q) use ($guruId) {
                    $q->currentPeriod()
                        ->whereHas('guruMapel', fn (Builder $gq) => $gq->where('guru_id', $guruId));
                });
            });

        if ($request->filled('search')) {
            $query->where('judul', 'like', '%' . $request->search . '%');
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('kelas_id')) {
            $query->where(function (Builder $outer) use ($request) {
                $outer->whereHas('pengampuKelases', fn (Builder $q) => $q->currentPeriod()->where('kelas_id', $request->kelas_id))
                    ->orWhereHas('pengampuKelas', fn (Builder $q) => $q->currentPeriod()->where('kelas_id', $request->kelas_id));
            });
        }

        if ($request->filled('kesulitan')) {
            $query->whereJsonContains('kesulitan_aktif', $request->kesulitan);
        }

        return $query;
    }

    /**
     * Menghitung statistik ringkasan kuis milik guru (total kuis, draf, terbit, dan soal).
     */
    public function getGuruQuizStatistics(int $guruId): array
    {
        $guruScope = function (Builder $outer) use ($guruId) {
            $outer->whereHas('pengampuKelases', function (Builder $q) use ($guruId) {
                $q->currentPeriod()
                    ->whereHas('guruMapel', fn (Builder $gq) => $gq->where('guru_id', $guruId));
            })->orWhereHas('pengampuKelas', function (Builder $q) use ($guruId) {
                $q->currentPeriod()
                    ->whereHas('guruMapel', fn (Builder $gq) => $gq->where('guru_id', $guruId));
            });
        };

        $baseGuruQuery = Quiz::where($guruScope);

        $totalKuis = (clone $baseGuruQuery)->count();
        $totalDraft = (clone $baseGuruQuery)->where(function (Builder $q) {
            $q->where('status', 'draft')->orWhereNull('status');
        })->count();
        $totalPublished = (clone $baseGuruQuery)->where('status', 'published')->count();
        $totalSoal = Soal::whereHas('quiz', $guruScope)->count();

        return [
            'total_kuis'      => $totalKuis,
            'total_draft'     => $totalDraft,
            'total_published' => $totalPublished,
            'total_soal'      => $totalSoal,
        ];
    }

    /**
     * Mengurutkan dan memfilter daftar tingkat kesulitan aktif sesuai urutan standar (Mudah, Sedang, Sulit).
     */
    public function normalizeActiveDifficulties(array $difficulties): array
    {
        return array_values(array_intersect(Quiz::KESULITAN_LIST, $difficulties));
    }

    /**
     * Menstandarkan input level menjadi format 'Level X' (1..5) dan mengembalikan nomor levelnya.
     */
    public function parseLevelNumber(string|int|null $levelInput): int
    {
        return (int) preg_replace('/[^0-9]/', '', (string) $levelInput);
    }

    /**
     * Menghitung jumlah butir soal untuk setiap Arc aktif dan Level (Level 1 s/d Level 5).
     */
    public function calculateLevelCounts(Quiz $quiz, array $activeDifficulties): array
    {
        $soals = $quiz->relationLoaded('soals') ? $quiz->soals : $quiz->soals()->get();
        $levelCounts = [];

        foreach ($activeDifficulties as $arc) {
            $levelCounts[$arc] = [];
            foreach (Quiz::LEVEL_LIST as $lvl) {
                $levelCounts[$arc][$lvl] = $soals
                    ->where('kesulitan', $arc)
                    ->where('level', $lvl)
                    ->count();
            }
        }

        return $levelCounts;
    }

    /**
     * Memvalidasi apakah kuis memenuhi syarat untuk diterbitkan (published).
     * Mengembalikan pesan error jika belum valid, atau null jika siap diterbitkan.
     */
    public function validateQuizBeforePublish(Quiz $quiz, string $emptyQuestionLabel = 'soal', ?array $difficultiesOverride = null): ?string
    {
        $activeDifficulties = $difficultiesOverride !== null
            ? $this->normalizeActiveDifficulties($difficultiesOverride)
            : $quiz->kesulitan_aktif_array;

        if (empty($activeDifficulties)) {
            return 'Aktifkan minimal satu tingkat kesulitan sebelum menerbitkan kuis.';
        }

        foreach ($activeDifficulties as $difficulty) {
            $hasQuestions = $quiz->soals()->where('kesulitan', $difficulty)->exists();
            if (!$hasQuestions) {
                return "Tingkat kesulitan {$difficulty} belum memiliki {$emptyQuestionLabel}. Tambahkan minimal satu soal terlebih dahulu.";
            }
        }

        return null;
    }

    /**
     * Mengambil seluruh kuis dalam grup multi-kelas yang sama (jika memiliki id_grup_kuis).
     */
    public function getGroupQuizzes(Quiz $quiz): EloquentCollection
    {
        if (!$quiz->id_grup_kuis) {
            return new EloquentCollection([$quiz]);
        }

        $quiz->loadMissing('pengampuKelas.guruMapel');
        $ownerGuruId = $quiz->pengampuKelas?->guruMapel?->guru_id;

        $group = Quiz::where('id_grup_kuis', $quiz->id_grup_kuis)
            ->when($ownerGuruId, function (Builder $q) use ($ownerGuruId) {
                $q->whereHas('pengampuKelas.guruMapel', fn (Builder $gm) => $gm->where('guru_id', $ownerGuruId));
            })
            ->get();

        return $group->isNotEmpty() ? $group : new EloquentCollection([$quiz]);
    }

    /**
     * Menghapus berkas gambar soal dari storage publik jika tidak digunakan oleh soal lain.
     */
    public function deleteSoalImage(?string $gambarPath, ?int $excludeSoalId = null): void
    {
        if (!$gambarPath) {
            return;
        }

        $stillUsed = Soal::where('gambar', $gambarPath)
            ->when($excludeSoalId, fn (Builder $q) => $q->where('id', '!=', $excludeSoalId))
            ->exists();

        if (!$stillUsed && Storage::disk('public')->exists($gambarPath)) {
            Storage::disk('public')->delete($gambarPath);
        }
    }

    /**
     * Menyimpan berkas gambar soal baru dan menghapus gambar lama jika tidak dipakai soal lain.
     */
    public function handleSoalImageUpload(Request $request, ?string $existingPath = null, ?int $excludeSoalId = null): ?string
    {
        if (!$request->hasFile('gambar')) {
            return $existingPath;
        }

        $this->deleteSoalImage($existingPath, $excludeSoalId);

        return $request->file('gambar')->store('soals', 'public');
    }

    /**
     * Menghapus satu kuis beserta seluruh berkas gambar soalnya (jika tidak dipakai kelas lain).
     */
    public function deleteQuizWithAssets(Quiz $quiz): void
    {
        $soals = $quiz->relationLoaded('soals') ? $quiz->soals : $quiz->soals()->get();
        foreach ($soals as $soal) {
            $this->deleteSoalImage($soal->gambar, $soal->id);
        }

        $quizId = $quiz->id;
        $quiz->delete();

        Notifikasi::hapusByReferensi(['kuis_baru', 'kuis_selesai', 'pengingat_ujian'], $quizId);
    }

    /**
     * Menghapus beberapa kuis milik guru sekaligus dalam satu transaksi database.
     */
    public function bulkDeleteGuruQuizzes(int $guruId, array $quizIds): int
    {
        $quizzes = Quiz::whereIn('id', $quizIds)
            ->where(function (Builder $outer) use ($guruId) {
                $outer->whereHas('pengampuKelases.guruMapel', fn (Builder $q) => $q->where('guru_id', $guruId))
                    ->orWhereHas('pengampuKelas.guruMapel', fn (Builder $q) => $q->where('guru_id', $guruId));
            })
            ->with('soals')
            ->get();

        $count = $quizzes->count();
        if ($count === 0) {
            return 0;
        }

        DB::transaction(function () use ($quizzes) {
            foreach ($quizzes as $quiz) {
                $this->deleteQuizWithAssets($quiz);
            }
        });

        return $count;
    }

    /**
     * Mengambil kelas utama siswa pada periode akademik aktif.
     */
    public function getSiswaPrimaryKelas(?Siswa $siswa): ?Kelas
    {
        if (!$siswa) {
            return null;
        }

        return $siswa->kelas;
    }

    /**
     * Mengambil seluruh ID kelas yang diikuti oleh siswa pada periode akademik aktif.
     */
    public function getSiswaKelasIds(?Siswa $siswa): array
    {
        if (!$siswa) {
            return [];
        }

        $activePeriodId = \App\Models\AcademicPeriod::currentId();
        $kelasIds = $siswa->anggotaKelases()
            ->where('academic_period_id', $activePeriodId)
            ->pluck('kelas_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($siswa->kelas?->id) {
            $kelasIds[] = $siswa->kelas->id;
        }

        return array_values(array_unique($kelasIds));
    }

    /**
     * Mengambil seluruh entitas PengampuKelas sasaran kuis (gabungan tabel pivot & FK utama).
     */
    public function getQuizTargetPengampus(Quiz $quiz): Collection
    {
        $quiz->loadMissing([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.guruMapel.guru',
            'pengampuKelas.kelas',
            'pengampuKelases.guruMapel.mapel',
            'pengampuKelases.guruMapel.guru',
            'pengampuKelases.kelas',
        ]);

        $targets = collect($quiz->pengampuKelases);
        if ($quiz->pengampuKelas) {
            $targets->push($quiz->pengampuKelas);
        }

        return $targets->filter()->unique('id')->values();
    }

    /**
     * Memeriksa apakah siswa berhak mengakses kuis berdasarkan kelasnya.
     */
    public function isSiswaAuthorizedForQuiz(Quiz $quiz, ?Siswa $siswa): bool
    {
        if (!$siswa) {
            return false;
        }

        $siswaKelasIds = $this->getSiswaKelasIds($siswa);
        if (empty($siswaKelasIds)) {
            return false;
        }

        $targetPengampus = $this->getQuizTargetPengampus($quiz);
        if ($targetPengampus->isEmpty()) {
            return false;
        }

        foreach ($targetPengampus as $pk) {
            if (!$pk->kelas_id || !in_array((int) $pk->kelas_id, array_map('intval', $siswaKelasIds), true)) {
                continue;
            }

            $mapel = $pk->guruMapel?->mapel;
            if ($mapel && method_exists($mapel, 'isAccessibleBySiswa') && !$mapel->isAccessibleBySiswa($siswa)) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Mengacak urutan kunci pilihan jawaban soal apabila fitur acak_jawaban diaktifkan pada kuis.
     */
    public function getShuffledOptionsForSoal(Quiz $quiz, Soal $soal): mixed
    {
        $pilihan = $soal->pilihan;
        if ($quiz->acak_jawaban && is_array($pilihan) && count($pilihan) > 1) {
            $keys = array_keys($pilihan);
            shuffle($keys);
            $shuffled = [];
            foreach ($keys as $k) {
                $shuffled[$k] = $pilihan[$k];
            }
            return $shuffled;
        }

        return $pilihan;
    }

    /**
     * Memeriksa apakah jawaban yang dipilih siswa sesuai dengan kunci jawaban soal.
     */
    public function isAnswerCorrect(Soal $soal, mixed $jawabanUser): bool
    {
        if ($jawabanUser === null || $jawabanUser === '' || $jawabanUser === '-') {
            return false;
        }

        $cleanUser = strtolower(trim((string) $jawabanUser));
        $kunci = $soal->kunci_jawaban;

        if (is_array($kunci)) {
            $cleanKunci = array_map(fn ($k) => strtolower(trim((string) $k)), $kunci);
            return in_array($cleanUser, $cleanKunci, true);
        }

        $decodedKunci = json_decode((string) $kunci, true);
        if (is_array($decodedKunci)) {
            $cleanKunci = array_map(fn ($k) => strtolower(trim((string) $k)), $decodedKunci);
            return in_array($cleanUser, $cleanKunci, true);
        }

        return $cleanUser === strtolower(trim((string) $kunci));
    }

    /**
     * Mengonversi input durasi (angka detik atau string "MM:SS" / "HH:MM:SS") menjadi integer detik.
     */
    public function parseDurationToSeconds(mixed $rawDurasi): int
    {
        if (is_numeric($rawDurasi)) {
            return (int) $rawDurasi;
        }

        if (is_string($rawDurasi) && str_contains($rawDurasi, ':')) {
            $parts = explode(':', trim($rawDurasi));
            if (count($parts) === 2) {
                return ((int) $parts[0] * 60) + (int) $parts[1];
            }
            if (count($parts) === 3) {
                return ((int) $parts[0] * 3600) + ((int) $parts[1] * 60) + (int) $parts[2];
            }
        }

        return 0;
    }

    /**
     * Mengirim notifikasi ke seluruh siswa di kelas sasaran saat kuis diterbitkan.
     */
    public function notifyKelasQuizPublished(Quiz $quiz): void
    {
        $targetPengampus = $this->getQuizTargetPengampus($quiz);
        if ($targetPengampus->isEmpty()) {
            return;
        }

        $jadwalInfo = $quiz->waktu_selesai
            ? ' Batas pengerjaan: ' . $quiz->waktu_selesai->locale('id')->translatedFormat('d M Y, H:i') . ' WIB.'
            : ' Kuis ini dapat dikerjakan sesuai petualangan yang tersedia.';

        foreach ($targetPengampus->unique('kelas_id') as $pk) {
            $kelasId = $pk->kelas_id;
            if (!$kelasId) {
                continue;
            }

            $mapel = $pk->guruMapel?->mapel;
            $mapelNama = $mapel?->nama_mapel ?? 'Mata Pelajaran';

            Notifikasi::kirimKeKelas(
                $kelasId,
                "Kuis Petualangan Baru: {$quiz->judul}",
                "Guru telah menerbitkan kuis petualangan untuk mata pelajaran {$mapelNama}.{$jadwalInfo}",
                'kuis_baru',
                route('siswa.kuis.show', $quiz->id),
                $quiz->id,
                [
                    'resource_type' => 'quiz',
                    'resource_id'   => $quiz->id,
                    'quiz_id'       => $quiz->id,
                    'mapel_id'      => $mapel?->id,
                    'kelas_id'      => $kelasId,
                ],
                $mapel?->target_agama
            );
        }
    }

    /**
     * Mengambil progres seluruh siswa di kelas sasaran pada kuis ini (Selesai, Sedang Mengerjakan, Belum Mulai).
     */
    public function getClassStudentProgress(Quiz $quiz): Collection
    {
        $quiz->loadMissing(['soals', 'nilais.siswa']);
        $targetPengampus = $this->getQuizTargetPengampus($quiz);
        $totalSoal = $quiz->soals->count();
        $soalIds = $quiz->soals->pluck('id');

        $kelases = $targetPengampus->pluck('kelas')->filter()->unique('id')->values();
        if ($kelases->isEmpty()) {
            return $quiz->nilais->map(function (Nilai $n) use ($totalSoal) {
                return [
                    'siswa_id'       => $n->siswa_id,
                    'nama'           => $n->siswa?->nama_siswa ?? 'Siswa',
                    'nis'            => $n->siswa?->nis ?? '-',
                    'status'         => 'selesai',
                    'answered_count' => $totalSoal,
                    'total_soal'     => $totalSoal,
                    'nilai'          => (float) $n->nilai,
                    'durasi'         => $n->durasi_formatted ?? '-',
                    'waktu_selesai'  => $n->created_at?->format('d/m/Y H:i') ?? '-',
                ];
            });
        }

        $primaryPk = $targetPengampus->first();
        $mapel = $primaryPk?->guruMapel?->mapel;
        $periodId = $primaryPk?->academic_period_id;

        $nilaiBySiswa = $quiz->nilais->keyBy('siswa_id');
        $siswaIdsWithNilai = $nilaiBySiswa->keys()->map(fn ($id) => (int) $id)->all();

        $activePeriodId = \App\Models\AcademicPeriod::currentId();
        $isHistoricalPeriod = $periodId !== null && (
            $activePeriodId !== null
                ? (int) $periodId !== (int) $activePeriodId
                : !\App\Models\AcademicPeriod::where('id', $periodId)->value('is_active')
        );

        $excludedStatuses = $isHistoricalPeriod
            ? ['nonaktif', 'pindah']
            : ['nonaktif', 'lulus', 'pindah'];

        $siswas = collect();
        foreach ($kelases as $kls) {
            $siswasQuery = $kls->siswas();
            if ($periodId !== null) {
                $siswasQuery->wherePivot('academic_period_id', $periodId);
            }

            $kelasSiswas = $siswasQuery
                ->when($mapel, fn ($q) => $q->forMapel($mapel))
                ->where(function ($q) use ($excludedStatuses, $isHistoricalPeriod, $siswaIdsWithNilai) {
                    $q->whereNull('siswas.status')
                        ->orWhereNotIn('siswas.status', $excludedStatuses);

                    if ($isHistoricalPeriod && !empty($siswaIdsWithNilai)) {
                        $q->orWhereIn('siswas.id', $siswaIdsWithNilai);
                    }
                })
                ->orderBy('siswas.nama_siswa')
                ->get();

            $siswas = $siswas->concat($kelasSiswas);
        }

        $siswas = $siswas->unique('id')->sortBy('nama_siswa')->values();

        $answeredBySiswa = collect();
        if ($soalIds->isNotEmpty()) {
            $answeredBySiswa = Menjawab::whereIn('soal_id', $soalIds)
                ->whereNotNull('jawaban_dipilih')
                ->where('jawaban_dipilih', '!=', '')
                ->select('siswa_id', DB::raw('COUNT(DISTINCT soal_id) as total_terjawab'))
                ->groupBy('siswa_id')
                ->pluck('total_terjawab', 'siswa_id');
        }

        return $siswas->map(function (Siswa $siswa) use ($nilaiBySiswa, $answeredBySiswa, $totalSoal) {
            $nilai = $nilaiBySiswa->get($siswa->id);
            $answeredCount = (int) ($answeredBySiswa->get($siswa->id) ?? 0);

            if ($nilai && ($nilai->status === 'selesai' || $nilai->nilai !== null)) {
                $status = 'selesai';
            } elseif ($answeredCount > 0) {
                $status = 'sedang_mengerjakan';
            } else {
                $status = 'belum_mulai';
            }

            return [
                'siswa_id'       => $siswa->id,
                'nama'           => $siswa->nama_siswa,
                'nis'            => $siswa->nis ?? '-',
                'status'         => $status,
                'answered_count' => $status === 'selesai' ? max($answeredCount, $totalSoal) : $answeredCount,
                'total_soal'     => $totalSoal,
                'nilai'          => $nilai ? (float) $nilai->nilai : null,
                'durasi'         => $nilai?->durasi_formatted ?? '-',
                'waktu_selesai'  => $nilai?->created_at?->format('d/m/Y H:i') ?? '-',
            ];
        })->values();
    }

    /**
     * Mengirim notifikasi ke guru pengampu ketika siswa menyelesaikan kuis untuk pertama kalinya.
     */
    public function notifyGuruQuizCompleted(Quiz $quiz, Siswa $siswa, ?string $fallbackName = null, array $extraPayload = []): void
    {
        $targetPengampus = $this->getQuizTargetPengampus($quiz);
        $siswaKelasIds = $this->getSiswaKelasIds($siswa);
        $matchedPk = $targetPengampus->first(
            fn ($pk) => $pk->kelas_id && in_array((int) $pk->kelas_id, array_map('intval', $siswaKelasIds), true)
        ) ?? $targetPengampus->first();

        $guruUser = $matchedPk?->guruMapel?->guru?->user ?? $quiz->pengampuKelas?->guruMapel?->guru?->user;
        if (!$guruUser) {
            return;
        }

        $namaSiswa = $siswa->nama_siswa ?? $fallbackName ?? 'Siswa';
        $namaKelas = $matchedPk?->kelas?->nama_kelas ?? $quiz->pengampuKelas?->kelas?->nama_kelas ?? 'Kelas';
        $message = isset($extraPayload['nilai'])
            ? "Siswa {$namaSiswa} ({$namaKelas}) telah menyelesaikan kuis petualangan '{$quiz->judul}' dengan nilai {$extraPayload['nilai']}."
            : "Siswa {$namaSiswa} ({$namaKelas}) telah menyelesaikan seluruh level kuis '{$quiz->judul}'.";

        Notifikasi::kirimAtauRollupKeGuru(
            $guruUser->id,
            "Kuis Selesai Dikerjakan: {$quiz->judul}",
            $message,
            'kuis_selesai',
            route('guru.kuis.show', $quiz->id),
            $quiz->id,
            $namaSiswa,
            $quiz->judul,
            'Menyelesaikan Kuis',
            array_merge([
                'resource_type' => 'quiz',
                'resource_id'   => $quiz->id,
                'siswa_id'      => $siswa->id,
                'quiz_id'       => $quiz->id,
            ], $extraPayload)
        );
    }
}

