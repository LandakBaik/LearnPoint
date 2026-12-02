<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Mapel;
use App\Models\Menjawab;
use App\Models\Nilai;
use App\Models\PengampuKelas;
use App\Models\Quiz;
use App\Models\Siswa;
use App\Models\SiswaPower;
use App\Models\Soal;
use App\Services\QuizAdventureService;
use App\Services\QuizService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class QuizController extends Controller
{
    public function __construct(
        protected QuizService $quizService,
        protected QuizAdventureService $adventureService
    ) {}

    /**
     * SISWA: Menampilkan daftar kuis terpublikasi untuk kelas siswa beserta data Planet.
     */
    public function siswaIndex(Request $request)
    {
        $siswa = $request->user()?->siswa;
        $kelas = $this->quizService->getSiswaPrimaryKelas($siswa);
        $kelasId = $kelas?->id;

        if (!$kelasId) {
            return $this->notFoundResponse('Data kelas siswa tidak ditemukan.');
        }

        $query = Quiz::where(function ($outer) use ($kelasId, $siswa) {
                $outer->whereHas('pengampuKelases', fn ($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
                    ->orWhereHas('pengampuKelas', fn ($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa));
            })
            ->where('status', 'published')
            ->with([
                'pengampuKelas.guruMapel.mapel',
                'pengampuKelas.guruMapel.guru',
                'pengampuKelases.guruMapel.mapel',
                'pengampuKelases.guruMapel.guru',
                'nilais' => function ($q) use ($siswa) {
                    if ($siswa) {
                        $q->where('siswa_id', $siswa->id);
                    }
                },
                'soals',
            ])
            ->withCount('soals');

        if ($request->filled('mapel_id')) {
            $query->where(function ($outer) use ($request) {
                $outer->whereHas('pengampuKelases.guruMapel', fn ($q) => $q->where('mapel_id', $request->mapel_id))
                    ->orWhereHas('pengampuKelas.guruMapel', fn ($q) => $q->where('mapel_id', $request->mapel_id));
            });
        }

        $allQuizzes = $query->latest()->get();

        $quizzes = $allQuizzes->map(function ($quiz) {
            $nilai = $quiz->nilais->first();

            return [
                'id'              => $quiz->id,
                'judul'           => $quiz->judul,
                'deskripsi'       => $quiz->deskripsi,
                'asset'           => (int) ($quiz->asset ?? 0),
                'kesulitan_aktif' => $quiz->kesulitan_aktif_array,
                'mapel_id'        => $quiz->pengampuKelas?->guruMapel?->mapel_id,
                'mapel'           => $quiz->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                'mapel_asset'     => (int) ($quiz->pengampuKelas?->guruMapel?->mapel?->asset ?? 0),
                'guru'            => $quiz->pengampuKelas?->guruMapel?->guru?->nama,
                'total_soal'      => $quiz->soals_count,
                'waktu_mulai'     => $quiz->waktu_mulai?->format('Y-m-d H:i:s'),
                'waktu_selesai'   => $quiz->waktu_selesai?->format('Y-m-d H:i:s'),
                'is_completed'    => $nilai !== null && $nilai->status === 'selesai',
                'result'          => $nilai ? [
                    'id'           => $nilai->id,
                    'nilai'        => $nilai->nilai,
                    'bintang'      => Quiz::hitungBintang((float) $nilai->nilai),
                    'status'       => $nilai->status,
                    'durasi'       => $nilai->durasi,
                    'completed_at' => $nilai->created_at,
                ] : null,
            ];
        });

        // Jika klien meminta mode petualangan (with_planets=1), sertakan planets (+ zonas/mission jika planet/mapel dipilih)
        if ($request->boolean('with_planets')) {
            $dbMapels = Mapel::forSiswa($siswa)
                ->whereHas('pengampuKelases', fn ($q) => $q->currentPeriod()->where('kelas_id', $kelasId))
                ->get();
            $planets = $this->adventureService->buildPlanetsCollection($allQuizzes, $dbMapels);

            $payload = [
                'quizzes' => $quizzes,
                'planets' => $planets,
            ];

            $selectedPlanetSlug = $request->input('planet');
            $selectedMapelId = $request->input('mapel_id');
            if ($selectedPlanetSlug || $selectedMapelId) {
                $selectedPlanet = $selectedPlanetSlug
                    ? $planets->firstWhere('slug', $selectedPlanetSlug)
                    : $planets->first(fn ($p) => (int) ($p->mapel_id ?? 0) === (int) $selectedMapelId);

                if ($selectedPlanet) {
                    $planetQuizzes = $allQuizzes->filter(function ($q) use ($selectedPlanet) {
                        $mapelId = $q->pengampuKelas?->guruMapel?->mapel_id
                            ?? $q->pengampuKelases->first()?->guruMapel?->mapel_id;
                        return (int) $mapelId === (int) ($selectedPlanet->mapel_id ?? 0);
                    })->values();

                    $zonas = $this->adventureService->buildPlanetZonas($planetQuizzes, $siswa);
                    $completedCount = $zonas->where('status', 'selesai')->count();
                    $progresSektor = $zonas->isNotEmpty()
                        ? (int) round(($completedCount / $zonas->count()) * 100)
                        : 0;

                    $energi = (int) SiswaPower::where('siswa_id', $siswa->id)
                        ->whereHas('power', fn ($q) => $q->where('is_active', true))
                        ->sum('jumlah');

                    $totalXpSiswa = (int) round((float) Nilai::where('siswa_id', $siswa->id)
                        ->whereNotNull('quiz_id')
                        ->where('status', 'selesai')
                        ->sum('nilai'));

                    $payload['selected_planet'] = $selectedPlanet;
                    $payload['zonas'] = $zonas;
                    $payload['progres_sektor'] = $progresSektor;
                    $payload['energi'] = $energi;
                    $payload['xp'] = $totalXpSiswa;
                    $payload['xp_formatted'] = number_format($totalXpSiswa, 0, ',', '.');
                    $payload['tips'] = $selectedPlanet->tips ?? null;
                }
            }

            return $this->successResponse($payload);
        }

        return $this->successResponse($quizzes);
    }

    /**
     * SISWA: Menampilkan Leaderboard Kuis untuk satu tingkatan pada periode akademik aktif.
     */
    public function siswaLeaderboard(Request $request)
    {
        $siswa = $request->user()?->siswa;
        if (!$siswa) {
            return $this->notFoundResponse('Profil siswa tidak ditemukan.');
        }

        $mapelId = $request->filled('mapel_id') ? (int) $request->input('mapel_id') : null;
        $data = $this->adventureService->getTingkatanLeaderboard($siswa, $mapelId);

        return $this->successResponse([
            'tingkatan'      => $data['tingkatan'],
            'periode_label'  => $data['periode_label'],
            'selected_mapel' => $data['selected_mapel'] ? [
                'id'         => $data['selected_mapel']->id,
                'nama_mapel' => $data['selected_mapel']->nama_mapel,
            ] : null,
            'filter_mapels'  => $data['mapels']->map(fn ($m) => [
                'id'         => $m->id,
                'nama_mapel' => $m->nama_mapel,
            ])->values(),
            'my_rank'        => $data['my_rank'],
            'top_three'      => $data['top_three'],
            'leaderboard'    => $data['leaderboard'],
        ]);
    }

    /**
     * SISWA: Panduan sistem Kuis Petualangan & katalog Power aktif.
     */
    public function siswaPanduan(Request $request)
    {
        $siswa = $request->user()?->siswa;
        if (!$siswa) {
            return $this->notFoundResponse('Profil siswa tidak ditemukan.');
        }

        Item::ensureDefaultCatalog();
        $powers = Item::powers()->where('is_active', true)->orderBy('id')->get()->map(fn (Item $p) => [
            'id'          => $p->id,
            'kode'        => $p->kode,
            'nama'        => $p->nama,
            'tagline'     => $p->tagline,
            'deskripsi'   => $p->deskripsi,
            'detail_efek' => $p->detail_efek,
            'tipe_efek'   => $p->tipe_efek,
            'rarity'      => $p->rarity,
            'icon'        => $p->icon,
            'tema_warna'  => $p->tema_warna,
        ]);

        return $this->successResponse([
            'powers' => $powers,
        ]);
    }

    /**
     * SISWA: Detail kuis petualangan (Ringkasan Arc, Peta Petualangan Bertingkat & Status Pengerjaan).
     */
    public function siswaShow(Request $request, Quiz $quiz)
    {
        $siswa = $request->user()?->siswa;
        if (!$this->quizService->isSiswaAuthorizedForQuiz($quiz, $siswa)) {
            return $this->forbiddenResponse('Kuis tidak ditemukan untuk kelas Anda.');
        }

        if ($quiz->status !== 'published') {
            return $this->forbiddenResponse('Kuis belum dipublikasikan oleh guru.');
        }

        if ($siswa && !app()->runningUnitTests()) {
            SiswaPower::initializeDefaultInventory($siswa);
        }

        $quiz->load(['pengampuKelas.guruMapel.mapel', 'pengampuKelas.guruMapel.guru', 'soals']);

        $soalCountsByArc = [];
        foreach ($quiz->kesulitan_aktif_array as $arc) {
            $soalCountsByArc[$arc] = $quiz->soals->where('kesulitan', $arc)->count();
        }

        $soalIds = $quiz->soals->pluck('id');
        $answeredSoalIds = $siswa
            ? Menjawab::where('siswa_id', $siswa->id)
                ->whereIn('soal_id', $soalIds)
                ->whereNotNull('jawaban_dipilih')
                ->where('jawaban_dipilih', '!=', '')
                ->pluck('soal_id')
                ->toArray()
            : [];

        $levelsInfo = [];
        foreach (Quiz::LEVEL_LIST as $index => $lvl) {
            $soalsInLevel = $quiz->soals->where('level', $lvl);
            $count = $soalsInLevel->count();
            $answeredCount = $soalsInLevel->whereIn('id', $answeredSoalIds)->count();
            $levelsInfo[] = [
                'level_number'  => $index + 1,
                'level'         => $lvl,
                'total_soal'    => $count,
                'answered_soal' => $answeredCount,
                'is_completed'  => $count > 0 && $answeredCount >= $count,
                'is_unlocked'   => $count > 0,
            ];
        }

        $journey = $this->adventureService->buildQuizAdventureJourney($quiz, $siswa);
        $riwayatNilai = $journey['nilai'];

        // Bersihkan koleksi model `soals` dari `journey['levels']` agar payload ringkas
        $adventureLevels = collect($journey['levels'])->map(function ($lvl) {
            $copy = $lvl;
            unset($copy['soals']);
            return $copy;
        })->values();

        return $this->successResponse([
            'id'                 => $quiz->id,
            'judul'              => $quiz->judul,
            'deskripsi'          => $quiz->deskripsi,
            'asset'              => (int) ($quiz->asset ?? 0),
            'kesulitan_aktif'    => $quiz->kesulitan_aktif_array,
            'waktu_mulai'        => $quiz->waktu_mulai?->format('Y-m-d H:i:s'),
            'waktu_selesai'      => $quiz->waktu_selesai?->format('Y-m-d H:i:s'),
            'acak_jawaban'       => (bool) $quiz->acak_jawaban,
            'mapel'              => $quiz->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
            'mapel_asset'        => (int) ($quiz->pengampuKelas?->guruMapel?->mapel?->asset ?? 0),
            'guru'               => $quiz->pengampuKelas?->guruMapel?->guru?->nama,
            'soal_counts_by_arc' => $soalCountsByArc,
            'levels'             => $levelsInfo,
            'adventure'          => [
                'levels'                => $adventureLevels,
                'arc_summaries'         => $journey['arc_summaries'],
                'total_levels'          => $journey['total_levels'],
                'completed_levels'      => $journey['completed_levels'],
                'remaining_levels'      => $journey['remaining_levels'],
                'percentage'            => $journey['percentage'],
                'total_bintang'         => $journey['total_bintang'],
                'max_bintang'           => $journey['max_bintang'],
                'active_step'           => $journey['active_step'],
                'default_selected_step' => $journey['default_selected_step'],
                'current_arc'           => $journey['current_arc'],
                'is_all_completed'      => $journey['is_all_completed'],
            ],
            'is_completed'       => ($riwayatNilai !== null && $riwayatNilai->status === 'selesai') || $journey['is_all_completed'],
            'result'             => $riwayatNilai ? [
                'id'           => $riwayatNilai->id,
                'nilai'        => $riwayatNilai->nilai,
                'bintang'      => Quiz::hitungBintang((float) $riwayatNilai->nilai),
                'status'       => $riwayatNilai->status,
                'durasi'       => $riwayatNilai->durasi,
                'completed_at' => $riwayatNilai->created_at,
            ] : null,
        ]);
    }

    /**
     * SISWA: Ambil daftar butir soal kuis untuk dikerjakan.
     */
    public function siswaKerjakan(Request $request, Quiz $quiz)
    {
        $siswa = $request->user()?->siswa;
        if (!$this->quizService->isSiswaAuthorizedForQuiz($quiz, $siswa)) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        if ($quiz->status !== 'published') {
            return $this->forbiddenResponse('Kuis belum dipublikasikan.');
        }

        if ($siswa && !app()->runningUnitTests()) {
            SiswaPower::initializeDefaultInventory($siswa);
        }

        $existing = Nilai::where('siswa_id', $siswa->id)->where('quiz_id', $quiz->id)->first();
        if ($existing && $existing->status === 'selesai') {
            return $this->errorResponse('Anda telah menyelesaikan kuis ini sebelumnya.', 400, [
                'nilai'        => $existing->nilai,
                'completed_at' => $existing->created_at,
            ]);
        }

        if ($quiz->waktu_mulai && now()->lessThan($quiz->waktu_mulai)) {
            return $this->forbiddenResponse('Kuis belum dimulai. Jadwal mulai pada: ' . $quiz->waktu_mulai->format('d M Y, H:i') . ' WIB.');
        }

        if ($quiz->waktu_selesai && now()->greaterThan($quiz->waktu_selesai)) {
            return $this->forbiddenResponse('Waktu pengerjaan kuis telah berakhir.');
        }

        $quiz->loadMissing('soals');
        $journey = $this->adventureService->buildQuizAdventureJourney($quiz, $siswa);

        if ($journey['is_all_completed']) {
            return $this->errorResponse('Anda telah menyelesaikan seluruh level pada kuis ini.', 400);
        }

        $targetLevel = $this->adventureService->resolveTargetLevel(
            collect($journey['levels']),
            $request->query('arc'),
            $this->quizService->parseLevelNumber($request->query('level', '0')),
            (int) $request->query('step', 0),
            true
        );

        if (!$targetLevel) {
            return $this->notFoundResponse('Level kuis tidak ditemukan.');
        }

        if ($targetLevel['status'] === 'terkunci') {
            return $this->forbiddenResponse("Selesaikan level sebelumnya terlebih dahulu untuk membuka {$targetLevel['full_nama']}.");
        }

        if ($targetLevel['status'] === 'selesai') {
            return $this->errorResponse("{$targetLevel['full_nama']} sudah selesai dikerjakan dan tidak dapat dikerjakan ulang.", 400);
        }

        $soalsRaw = $quiz->soals()
            ->whereIn('id', $targetLevel['soal_ids'])
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();

        $savedAnswers = Menjawab::where('siswa_id', $siswa->id)
            ->whereIn('soal_id', $soalsRaw->pluck('id'))
            ->pluck('jawaban_dipilih', 'soal_id')
            ->toArray();

        $soals = $soalsRaw->map(function ($s) use ($quiz, $savedAnswers) {
            $pilihan = $this->quizService->getShuffledOptionsForSoal($quiz, $s);

            return [
                'id'            => $s->id,
                'urutan'        => $s->urutan,
                'kesulitan'     => $s->kesulitan,
                'level'         => $s->level,
                'tipe_soal'     => $s->tipe_soal,
                'pertanyaan'    => $s->pertanyaan,
                'pilihan'       => $pilihan,
                'saved_answer'  => $savedAnswers[$s->id] ?? null,
                'gambar_url'    => $s->gambar ? asset('storage/' . $s->gambar) : null,
                'bobot'         => $s->bobot,
            ];
        });

        $remainingSeconds = $quiz->waktu_selesai
            ? max(0, now()->diffInSeconds($quiz->waktu_selesai, false))
            : null;

        return $this->successResponse([
            'quiz' => [
                'id'                => $quiz->id,
                'judul'             => $quiz->judul,
                'waktu_selesai'     => $quiz->waktu_selesai?->format('Y-m-d H:i:s'),
                'remaining_seconds' => $remainingSeconds,
            ],
            'soals'         => $soals,
            'saved_answers' => (object) $savedAnswers,
        ]);
    }

    /**
     * SISWA: Menyimpan progres jawaban kuis sementara (draft).
     */
    public function siswaSimpanDraft(Request $request, Quiz $quiz)
    {
        $siswa = $request->user()?->siswa;
        if (!$this->quizService->isSiswaAuthorizedForQuiz($quiz, $siswa)) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        if ($quiz->status !== 'published') {
            return $this->forbiddenResponse('Kuis belum dipublikasikan.');
        }

        $alreadyCompleted = Nilai::where('siswa_id', $siswa->id)
            ->where('quiz_id', $quiz->id)
            ->where('status', 'selesai')
            ->exists();

        if ($alreadyCompleted) {
            return $this->forbiddenResponse('Kuis ini sudah selesai dikerjakan dan tidak dapat diubah lagi.');
        }

        if ($quiz->waktu_mulai && now()->lessThan($quiz->waktu_mulai)) {
            return $this->forbiddenResponse('Kuis belum dimulai.');
        }

        if ($quiz->waktu_selesai && now()->greaterThan($quiz->waktu_selesai->copy()->addMinutes(2))) {
            return $this->errorResponse('Waktu pengerjaan kuis telah kedaluwarsa.', 400);
        }

        $quiz->load('soals');
        $journey = $this->adventureService->buildQuizAdventureJourney($quiz, $siswa);
        $activeLevel = collect($journey['levels'])->firstWhere('status', 'aktif');
        $soals = $activeLevel ? collect($activeLevel['soals']) : collect();
        $jawabanInputs = $request->input('jawaban', []);

        DB::transaction(function () use ($soals, $jawabanInputs, $siswa) {
            foreach ($soals as $soal) {
                $jawabanUser = $jawabanInputs[$soal->id] ?? $jawabanInputs[(string) $soal->id] ?? null;
                if ($jawabanUser !== null && $jawabanUser !== '') {
                    $existing = Menjawab::where('soal_id', $soal->id)
                        ->where('siswa_id', $siswa->id)
                        ->lockForUpdate()
                        ->first();

                    if ($existing && $existing->koin_diklaim) {
                        continue;
                    }

                    $isBenar = $this->quizService->isAnswerCorrect($soal, $jawabanUser);

                    Menjawab::updateOrCreate(
                        [
                            'soal_id'  => $soal->id,
                            'siswa_id' => $siswa->id,
                        ],
                        [
                            'jawaban_dipilih' => is_array($jawabanUser) ? json_encode($jawabanUser) : (string) $jawabanUser,
                            'benar'           => $isBenar,
                        ]
                    );
                }
            }
        });

        return $this->successResponse(null, 'Progres jawaban level berhasil disimpan!');
    }

    /**
     * SISWA: Submit jawaban kuis (per level maupun keseluruhan), koreksi otomatis, dan rekam riwayat pengerjaan.
     */
    public function siswaSubmit(Request $request, Quiz $quiz)
    {
        $user = $request->user();
        $siswa = $user->siswa;

        if (!$this->quizService->isSiswaAuthorizedForQuiz($quiz, $siswa)) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        if ($quiz->status !== 'published') {
            return $this->forbiddenResponse('Kuis belum dipublikasikan.');
        }

        $existing = Nilai::where('siswa_id', $siswa->id)->where('quiz_id', $quiz->id)->first();
        if ($existing && $existing->status === 'selesai') {
            return $this->errorResponse('Jawaban kuis Anda sebelumnya sudah tersimpan.', 400, [
                'nilai'  => $existing->nilai,
                'durasi' => $existing->durasi,
            ]);
        }

        if ($quiz->waktu_mulai && now()->lessThan($quiz->waktu_mulai)) {
            return $this->forbiddenResponse('Kuis belum dimulai.');
        }

        if ($quiz->waktu_selesai && now()->greaterThan($quiz->waktu_selesai->copy()->addMinutes(2))) {
            return $this->forbiddenResponse('Waktu pengumpulan kuis telah kedaluwarsa.');
        }

        $validator = Validator::make($request->all(), [
            'jawaban' => ['nullable', 'array'],
            'durasi'  => ['nullable'],
            'arc'     => ['nullable', 'string'],
            'level'   => ['nullable'],
            'step'    => ['nullable', 'integer'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $quiz->load('soals');
        $allQuizSoals = $quiz->soals;
        $journeyBefore = $this->adventureService->buildQuizAdventureJourney($quiz, $siswa);

        if ($journeyBefore['is_all_completed']) {
            return $this->errorResponse('Kuis ini sudah selesai dikerjakan dan tidak dapat dikerjakan ulang.', 400);
        }

        $targetLevel = $this->adventureService->resolveTargetLevel(
            collect($journeyBefore['levels']),
            $request->input('arc'),
            $this->quizService->parseLevelNumber($request->input('level', '0')),
            (int) $request->input('step', 0),
            true
        );

        if (!$targetLevel || empty($targetLevel['soals'])) {
            return $this->notFoundResponse('Level kuis tidak ditemukan.');
        }

        if ($targetLevel['status'] === 'terkunci') {
            return $this->forbiddenResponse("Selesaikan level sebelumnya terlebih dahulu untuk membuka {$targetLevel['full_nama']}.");
        }

        if ($targetLevel['status'] === 'selesai') {
            return $this->errorResponse("{$targetLevel['full_nama']} sudah selesai dikerjakan dan tidak dapat dikerjakan ulang.", 400);
        }

        $soalsToProcess = $targetLevel['soals'];

        $jumlahBenar = 0;
        $jumlahSalah = 0;
        $koinBaruDidapat = 0;

        DB::transaction(function () use ($soalsToProcess, $request, $siswa, &$jumlahBenar, &$jumlahSalah, &$koinBaruDidapat) {
            // Lock baris siswa untuk mencegah race condition / duplikasi koin pada submit paralel
            \App\Models\Siswa::whereKey($siswa->id)->lockForUpdate()->first();

            $submittedAnswers = $request->input('jawaban', []);
            foreach ($soalsToProcess as $soal) {
                $existingAns = Menjawab::with('power')
                    ->where('soal_id', $soal->id)
                    ->where('siswa_id', $siswa->id)
                    ->lockForUpdate()
                    ->first();

                if ($existingAns && $existingAns->koin_diklaim) {
                    if ($existingAns->benar) {
                        $jumlahBenar++;
                    } else {
                        $jumlahSalah++;
                    }
                    continue;
                }

                $jawabanUser = $submittedAnswers[$soal->id] ?? $submittedAnswers[(string) $soal->id] ?? null;

                if ($jawabanUser === null || $jawabanUser === '') {
                    if ($existingAns && $existingAns->jawaban_dipilih !== null && $existingAns->jawaban_dipilih !== '') {
                        $jawabanUser = $existingAns->jawaban_dipilih;
                    }
                }

                if ($jawabanUser !== null && $jawabanUser !== '') {
                    $isBenar = $this->quizService->isAnswerCorrect($soal, $jawabanUser);
                    $power = $existingAns?->power;
                    $powerId = $existingAns?->power_id;
                    $bobotSoal = (float) ($soal->bobot ?: 10);
                    $poinDiperoleh = Menjawab::hitungPoin($bobotSoal, $isBenar, $power);

                    if ($poinDiperoleh > 0) {
                        $koinBaruDidapat += (int) round($poinDiperoleh);
                    }

                    if ($isBenar) {
                        $jumlahBenar++;
                    } else {
                        $jumlahSalah++;
                    }

                    Menjawab::updateOrCreate(
                        [
                            'soal_id'  => $soal->id,
                            'siswa_id' => $siswa->id,
                        ],
                        [
                            'jawaban_dipilih' => is_array($jawabanUser) ? json_encode($jawabanUser) : (string) $jawabanUser,
                            'benar'           => $isBenar,
                            'power_id'        => $powerId,
                            'poin_diperoleh'  => $poinDiperoleh,
                            'koin_diklaim'    => true,
                        ]
                    );
                } else {
                    $jumlahSalah++;
                    $power = $existingAns?->power;
                    $bobotSoal = (float) ($soal->bobot ?: 10);
                    $poinDiperoleh = Menjawab::hitungPoin($bobotSoal, false, $power);

                    Menjawab::updateOrCreate(
                        [
                            'soal_id'  => $soal->id,
                            'siswa_id' => $siswa->id,
                        ],
                        [
                            'jawaban_dipilih' => '-',
                            'benar'           => false,
                            'power_id'        => $existingAns?->power_id,
                            'poin_diperoleh'  => $poinDiperoleh,
                            'koin_diklaim'    => true,
                        ]
                    );
                }
            }

            if ($koinBaruDidapat > 0) {
                $siswa->increment('koin', $koinBaruDidapat);
            }
        });

        $durasiCacheKey = "quiz_durasi:{$quiz->id}:{$siswa->id}";
        $durasiDetik = $this->quizService->parseDurationToSeconds($request->input('durasi', 0));
        $prevDurasi = max((int) ($existing?->durasi ?? 0), (int) Cache::get($durasiCacheKey, 0));
        $totalDurasi = $prevDurasi + $durasiDetik;

        $journeyAfter = $this->adventureService->buildQuizAdventureJourney($quiz, $siswa);
        $totalAllSoal = $allQuizSoals->count();
        $answeredCount = Menjawab::where('siswa_id', $siswa->id)
            ->whereIn('soal_id', $allQuizSoals->pluck('id'))
            ->where('koin_diklaim', true)
            ->whereNotNull('jawaban_dipilih')
            ->where('jawaban_dipilih', '!=', '')
            ->count();

        // Jika tidak mengirim parameter level spesifik atau seluruh soal sudah dijawab, selesaikan kuis penuh
        $isFullQuizSubmit = !$targetLevel || ($totalAllSoal > 0 && $answeredCount >= $totalAllSoal) || $journeyAfter['is_all_completed'];

        $allQuizSoalIds = $allQuizSoals->pluck('id')->toArray();
        $totalBobot = (float) ($allQuizSoals->sum('bobot') ?: 100);
        $skorDidapatRaw = 0.0;

        $menjawabSemua = Menjawab::with('power')
            ->where('siswa_id', $siswa->id)
            ->whereIn('soal_id', $allQuizSoalIds)
            ->get()
            ->keyBy('soal_id');

        foreach ($allQuizSoals as $soal) {
            $bobot = (float) ($soal->bobot ?: 10);
            $ans = $menjawabSemua->get($soal->id);
            if ($ans) {
                if ($ans->power_id !== null || (float) $ans->poin_diperoleh != 0.0 || !$ans->benar) {
                    $skorDidapatRaw += (float) $ans->poin_diperoleh;
                } else {
                    $skorDidapatRaw += $bobot;
                }
            }
        }

        $totalPoinSiswa = max(0.0, $skorDidapatRaw);
        $nilaiAkhir = $totalBobot > 0 ? min(100, round(($totalPoinSiswa / $totalBobot) * 100, 2)) : 100;

        // Hitung skor khusus level yang baru diselesaikan (untuk respons intermediate level)
        $levelBobot = (float) $soalsToProcess->sum(fn ($s) => (float) ($s->bobot ?: 10));
        $levelSkorRaw = 0.0;
        foreach ($soalsToProcess as $soal) {
            $bobot = (float) ($soal->bobot ?: 10);
            $ans = $menjawabSemua->get($soal->id);
            if ($ans) {
                if ($ans->power_id !== null || (float) $ans->poin_diperoleh != 0.0 || !$ans->benar) {
                    $levelSkorRaw += (float) $ans->poin_diperoleh;
                } else {
                    $levelSkorRaw += $bobot;
                }
            }
        }
        $nilaiLevel = $levelBobot > 0 ? min(100, round((max(0.0, $levelSkorRaw) / $levelBobot) * 100, 2)) : 100;

        $nilaiRecord = null;
        if ($isFullQuizSubmit) {
            $nilaiRecord = Nilai::updateOrCreate(
                [
                    'siswa_id' => $siswa->id,
                    'quiz_id'  => $quiz->id,
                ],
                [
                    'nilai'  => $nilaiAkhir,
                    'durasi' => $totalDurasi,
                    'status' => 'selesai',
                ]
            );
            Cache::forget($durasiCacheKey);

            if (!$existing || $existing->status !== 'selesai') {
                $this->quizService->notifyGuruQuizCompleted($quiz, $siswa, $user->name, [
                    'nilai' => $nilaiRecord->nilai,
                ]);
            }
        } else {
            Cache::put($durasiCacheKey, $totalDurasi, now()->addDays(7));
        }

        $nilaiResponse = $isFullQuizSubmit
            ? ($nilaiRecord ? $nilaiRecord->nilai : $nilaiAkhir)
            : $nilaiLevel;

        return $this->successResponse([
            'is_quiz_completed' => $isFullQuizSubmit,
            'nilai'             => $nilaiResponse,
            'nilai_kumulatif'   => $nilaiAkhir,
            'bintang'           => Quiz::hitungBintang((float) $nilaiResponse),
            'total_soal'        => $soalsToProcess->count(),
            'jumlah_benar'      => $jumlahBenar,
            'jumlah_salah'      => $jumlahSalah,
            'durasi_detik'      => $totalDurasi,
            'koin_didapat'      => $koinBaruDidapat,
            'total_koin_siswa'  => (int) $siswa->fresh()->koin,
        ], $isFullQuizSubmit
            ? 'Selamat! Kuis petualangan berhasil Anda selesaikan.'
            : "Level {$targetLevel['level_num']} pada Arc {$targetLevel['arc']} berhasil diselesaikan!");
    }

    /**
     * SISWA: Hasil evaluasi pengerjaan kuis siswa (mendukung filter per level maupun rekap keseluruhan).
     */
    public function siswaHasil(Request $request, Quiz $quiz)
    {
        $siswa = $request->user()?->siswa;
        if (!$this->quizService->isSiswaAuthorizedForQuiz($quiz, $siswa)) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        if ($quiz->status !== 'published') {
            return $this->forbiddenResponse('Kuis belum dipublikasikan.');
        }

        $quiz->load(['pengampuKelas.guruMapel.mapel', 'pengampuKelas.guruMapel.guru', 'soals']);
        $journey = $this->adventureService->buildQuizAdventureJourney($quiz, $siswa);
        $nilai = $journey['nilai'];
        $isQuizCompleted = $journey['is_all_completed'] || ($nilai && $nilai->status === 'selesai');

        $reqArc = $request->query('arc');
        $reqLevelNum = $this->quizService->parseLevelNumber($request->query('level', '0'));
        $reqStep = (int) $request->query('step', 0);

        $currentLevel = null;
        if ($reqArc || $reqLevelNum > 0 || $reqStep > 0) {
            $currentLevel = $this->adventureService->resolveTargetLevel(
                collect($journey['levels']),
                $reqArc,
                $reqLevelNum,
                $reqStep,
                false
            );
        }

        if ($currentLevel && $currentLevel['status'] !== 'selesai' && !$isQuizCompleted) {
            return $this->forbiddenResponse('Anda belum menyelesaikan level tersebut.');
        }

        if (!$currentLevel && !$isQuizCompleted) {
            $currentLevel = collect($journey['levels'])->where('status', 'selesai')->last();
            if (!$currentLevel) {
                return $this->notFoundResponse('Anda belum menyelesaikan kuis ini.');
            }
        }

        $soalsQuery = $quiz->soals()->with(['menjawabs' => fn ($q) => $q->with('power')->where('siswa_id', $siswa->id)]);
        if ($currentLevel && !empty($currentLevel['soal_ids'])) {
            $soalsQuery->whereIn('id', $currentLevel['soal_ids']);
        }

        $soals = $soalsQuery->orderBy('urutan')->orderBy('id')->get();

        $totalSoal  = $soals->count();
        $totalBenar = $soals->filter(fn ($s) => $s->menjawabs->first()?->benar)->count();
        $totalSalah = max(0, $totalSoal - $totalBenar);

        $detailSoal = $soals->map(function ($s) {
            $menjawab = $s->menjawabs->first();

            return [
                'id'              => $s->id,
                'pertanyaan'      => $s->pertanyaan,
                'tipe_soal'       => $s->tipe_soal,
                'kesulitan'       => $s->kesulitan,
                'level'           => $s->level,
                'pilihan'         => $s->pilihan,
                'kunci_jawaban'   => $s->kunci_jawaban,
                'jawaban_dipilih' => $menjawab?->jawaban_dipilih,
                'is_benar'        => (bool) $menjawab?->benar,
                'bobot'           => $s->bobot,
                'poin_diperoleh'  => $menjawab?->poin_diperoleh,
                'power'           => $menjawab?->power ? [
                    'id'   => $menjawab->power->id,
                    'kode' => $menjawab->power->kode,
                    'nama' => $menjawab->power->nama,
                ] : null,
            ];
        });

        $skorDitampilkan = $currentLevel
            ? $currentLevel['skor_level']
            : ($nilai ? (float) $nilai->nilai : ($totalSoal > 0 ? round(($totalBenar / $totalSoal) * 100, 2) : 0));

        return $this->successResponse([
            'quiz' => [
                'id'    => $quiz->id,
                'judul' => $quiz->judul,
                'mapel' => $quiz->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                'guru'  => $quiz->pengampuKelas?->guruMapel?->guru?->nama,
            ],
            'summary' => [
                'nilai'        => $skorDitampilkan,
                'bintang'      => Quiz::hitungBintang((float) $skorDitampilkan),
                'durasi_detik' => $nilai?->durasi ?? 0,
                'total_soal'   => $totalSoal,
                'total_benar'  => $totalBenar,
                'total_salah'  => $totalSalah,
                'completed_at' => $nilai?->created_at,
            ],
            'detail_soals' => $detailSoal,
        ]);
    }

    /**
     * SISWA: Hasil Petualangan Lengkap (rekap nilai akhir gabungan, bintang, statistik Power, dan seluruh soal).
     */
    public function siswaHasilPetualangan(Request $request, Quiz $quiz)
    {
        $siswa = $request->user()?->siswa;
        if (!$this->quizService->isSiswaAuthorizedForQuiz($quiz, $siswa)) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        if ($quiz->status !== 'published') {
            return $this->forbiddenResponse('Kuis belum dipublikasikan.');
        }

        $quiz->load([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.guruMapel.guru',
            'pengampuKelas.kelas',
            'soals',
        ]);

        $journey = $this->adventureService->buildQuizAdventureJourney($quiz, $siswa);
        $nilai = $journey['nilai'];

        if (!$journey['is_all_completed'] && (!$nilai || $nilai->status !== 'selesai')) {
            return $this->forbiddenResponse('Selesaikan seluruh level kuis terlebih dahulu untuk melihat hasil petualangan lengkap.');
        }

        $allSoalsRaw = $quiz->soals()
            ->with(['menjawabs' => fn ($q) => $q->with('power')->where('siswa_id', $siswa->id)])
            ->get();

        $allSoals = $this->adventureService->sortSoalsByAdventureOrder($allSoalsRaw);

        $totalSoal = $allSoals->count();
        $totalBenar = $allSoals->filter(fn ($s) => $s->menjawabs->first()?->benar)->count();
        $totalSalah = max(0, $totalSoal - $totalBenar);

        $totalPoinDidapat = 0.0;
        $totalBobotSemuaSoal = 0.0;
        $usedPowersCount = 0;
        $bonusPowerPoints = 0.0;
        $penaltyPowerPoints = 0.0;

        foreach ($allSoals as $sItem) {
            $bobotDasar = (float) ($sItem->bobot ?: 10);
            $totalBobotSemuaSoal += $bobotDasar;
            $jwb = $sItem->menjawabs->first();

            if ($jwb) {
                $poin = (float) $jwb->poin_diperoleh;
                if ($jwb->power_id !== null || $poin != 0.0 || !$jwb->benar) {
                    $totalPoinDidapat += $poin;
                } else {
                    $totalPoinDidapat += $bobotDasar;
                }

                if ($jwb->power_id && $jwb->power) {
                    $usedPowersCount++;
                    if ($jwb->benar && $poin > $bobotDasar) {
                        $bonusPowerPoints += ($poin - $bobotDasar);
                    } elseif (!$jwb->benar && $poin < 0) {
                        $penaltyPowerPoints += abs($poin);
                    }
                }
            }
        }

        $totalPoinDidapat = max(0.0, $totalPoinDidapat);
        $totalBobotKuis = $totalBobotSemuaSoal > 0 ? $totalBobotSemuaSoal : 100.0;

        $nilaiGabungan = $nilai && $nilai->status === 'selesai'
            ? (float) $nilai->nilai
            : min(100.0, round(($totalPoinDidapat / $totalBobotKuis) * 100, 2));

        $bintangAkhir = Quiz::hitungBintang($nilaiGabungan);

        $durasiDetik = (int) ($nilai?->durasi ?? 0);
        $menit = floor($durasiDetik / 60);
        $detik = $durasiDetik % 60;
        $durasiFormatted = sprintf('%02d Menit %02d Detik', $menit, $detik);

        $detailSoals = $allSoals->map(function ($s) {
            $jwb = $s->menjawabs->first();
            return [
                'id'              => $s->id,
                'pertanyaan'      => $s->pertanyaan,
                'tipe_soal'       => $s->tipe_soal,
                'kesulitan'       => $s->kesulitan,
                'level'           => $s->level,
                'pilihan'         => $s->pilihan,
                'kunci_jawaban'   => $s->kunci_jawaban,
                'jawaban_dipilih' => $jwb?->jawaban_dipilih,
                'is_benar'        => (bool) $jwb?->benar,
                'bobot'           => $s->bobot,
                'poin_diperoleh'  => $jwb?->poin_diperoleh,
                'power'           => $jwb?->power ? [
                    'id'   => $jwb->power->id,
                    'kode' => $jwb->power->kode,
                    'nama' => $jwb->power->nama,
                ] : null,
            ];
        });

        return $this->successResponse([
            'quiz' => [
                'id'    => $quiz->id,
                'judul' => $quiz->judul,
                'mapel' => $quiz->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                'guru'  => $quiz->pengampuKelas?->guruMapel?->guru?->nama,
            ],
            'summary' => [
                'nilai_gabungan'       => $nilaiGabungan,
                'bintang_akhir'        => $bintangAkhir,
                'total_bintang_level'  => $journey['total_bintang'],
                'max_bintang_level'    => $journey['max_bintang'],
                'total_poin_didapat'   => round($totalPoinDidapat, 2),
                'total_bobot_kuis'     => round($totalBobotKuis, 2),
                'total_soal'           => $totalSoal,
                'total_benar'          => $totalBenar,
                'total_salah'          => $totalSalah,
                'durasi_detik'         => $durasiDetik,
                'durasi_formatted'     => $durasiFormatted,
                'used_powers_count'    => $usedPowersCount,
                'bonus_power_points'   => round($bonusPowerPoints, 2),
                'penalty_power_points' => round($penaltyPowerPoints, 2),
                'completed_at'         => $nilai?->created_at,
            ],
            'detail_soals' => $detailSoals,
        ]);
    }
}
