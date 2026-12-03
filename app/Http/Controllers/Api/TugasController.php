<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\Menjawab;
use App\Models\Nilai;
use App\Models\Notifikasi;
use App\Models\PengampuKelas;
use App\Models\Soal;
use App\Models\Tugas;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class TugasController extends Controller
{
    /**
     * GURU: Menampilkan daftar tugas & statistik.
     */
    public function guruIndex(Request $request)
    {
        $guruId = $request->user()?->guru?->id;

        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $query = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'soals'
        ])
            ->whereHas('pengampuKelas.guruMapel', function ($q) use ($guruId) {
                $q->where('guru_id', $guruId);
            })
            ->withCount([
                'soals',
                'nilais as pengumpulans_count',
                'nilais as pengumpulans_dinilai_count' => function ($q) {
                    $q->whereNotNull('nilai');
                },
            ]);

        if ($request->filled('search')) {
            $query->where('judul', 'like', '%' . $request->search . '%');
        }

        if ($request->filled('kelas_id')) {
            $query->whereHas('pengampuKelas', function ($q) use ($request) {
                $q->where('kelas_id', $request->kelas_id);
            });
        }

        if ($request->filled('mapel_id')) {
            $query->whereHas('pengampuKelas.guruMapel', function ($q) use ($request) {
                $q->where('mapel_id', $request->mapel_id);
            });
        }

        if ($request->filled('tipe')) {
            $query->where('tipe', $request->tipe);
        }

        $tugases = $query->latest()->get()->map(function ($item) {
            $deadlineCarbon = $item->deadline
                ? Carbon::parse($item->deadline)
                : null;

            return [
                'id'                         => $item->id,
                'judul'                      => $item->judul,
                'deskripsi'                  => $item->deskripsi,
                'deadline'                   => $item->deadline,
                'tipe'                       => $item->tipe,
                'file_lampiran'              => $item->file_lampiran,
                'file_url'                   => $item->file_lampiran
                    ? url("/api/file/tugas/{$item->id}")
                    : null,
                'is_deadline_passed'         => $deadlineCarbon
                    ? $deadlineCarbon->isPast()
                    : false,
                'is_deadline_near'           => $deadlineCarbon
                    ? ($deadlineCarbon->isFuture() && $deadlineCarbon->lessThanOrEqualTo(now()->addHours(24)))
                    : false,
                'pengampu_kelas_id'          => $item->pengampu_kelas_id,
                'mapel_id'                   => $item->pengampuKelas?->guruMapel?->mapel_id,
                'mapel'                      => $item->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                'kelas_id'                   => $item->pengampuKelas?->kelas_id,
                'kelas'                      => $item->pengampuKelas?->kelas?->nama_kelas,
                'tingkatan'                  => $item->pengampuKelas?->kelas?->tingkatan,
                'soals_count'                => $item->soals_count,
                'pengumpulans_count'         => $item->pengumpulans_count,
                'pengumpulans_dinilai_count' => $item->pengumpulans_dinilai_count,
                'created_at'                 => $item->created_at,
            ];
        });

        $totalTugas = $tugases->count();
        $totalAktif = $tugases->where('is_deadline_passed', false)->count();
        $totalSelesai = $totalTugas - $totalAktif;
        $deadlineTerdekat = $tugases->where('is_deadline_near', true)->count();

        $perluDinilai = Nilai::whereNull('nilai')
            ->whereHas('tugas.pengampuKelas.guruMapel', function ($q) use ($guruId) {
                $q->where('guru_id', $guruId);
            })
            ->count();

        return $this->successResponse([
            'statistics' => [
                'total_tugas'       => $totalTugas,
                'total_aktif'       => $totalAktif,
                'total_selesai'     => $totalSelesai,
                'perlu_dinilai'     => $perluDinilai,
                'deadline_terdekat' => $deadlineTerdekat,
            ],
            'tugases' => $tugases,
        ]);
    }

    /**
     * GURU: Opsi kelas/mapel untuk form tugas.
     */
    public function guruOptions(Request $request)
    {
        $guruId = $request->user()?->guru?->id;

        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $pengampuKelases = PengampuKelas::with([
            'guruMapel.mapel',
            'kelas'
        ])
            ->whereHas('guruMapel', function ($q) use ($guruId) {
                $q->where('guru_id', $guruId);
            })
            ->get()
            ->map(function ($pk) {
                return [
                    'pengampu_kelas_id' => $pk->id,
                    'kelas_id'          => $pk->kelas?->id,
                    'nama_kelas'        => $pk->kelas?->nama_kelas,
                    'tingkatan'         => $pk->kelas?->tingkatan,
                    'mapel_id'          => $pk->guruMapel?->mapel?->id,
                    'nama_mapel'        => $pk->guruMapel?->mapel?->nama_mapel,
                ];
            });

        return $this->successResponse($pengampuKelases);
    }

    /**
     * GURU: Detail tugas dan daftar pengumpulan siswa.
     */
    public function guruShow(Request $request, string $id)
    {
        $guruId = $request->user()?->guru?->id;

        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'soals',
            'nilais.siswa',
        ])->find($id);

        if (!$tugas) {
            return $this->notFoundResponse('Tugas tidak ditemukan.');
        }

        if ($tugas->pengampuKelas?->guruMapel?->guru_id !== $guruId) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        $kelas = $tugas->pengampuKelas?->kelas;
        $periodId = $tugas->pengampuKelas?->academic_period_id ?? AcademicPeriod::currentId();
        $mapel = $tugas->pengampuKelas?->guruMapel?->mapel;
        $targetAgama = $mapel?->target_agama;

        $siswas = $kelas
            ? $kelas->siswas()
            ->wherePivot('academic_period_id', $periodId)
            ->when(
                filled($targetAgama),
                fn($q) => $q->where('siswas.agama', $targetAgama)
            )
            ->orderBy('siswas.nama_siswa')
            ->get()
            : collect();

        $pengumpulansRaw = Nilai::with('siswa')
            ->where('tugas_id', $tugas->id)
            ->orderByDesc('id')
            ->get();

        $pengumpulanBySiswa = $pengumpulansRaw
            ->unique('siswa_id')
            ->keyBy('siswa_id');

        $deadline = $tugas->deadline
            ? Carbon::parse($tugas->deadline)
            : null;

        $daftarSiswa = $siswas->map(function ($siswa) use ($pengumpulanBySiswa, $deadline) {
            $pengumpulan = $pengumpulanBySiswa->get($siswa->id);

            $waktuKumpul = $pengumpulan?->created_at
                ? Carbon::parse($pengumpulan->created_at)
                : null;

            $terlambat = $waktuKumpul && $deadline
                ? $waktuKumpul->greaterThan($deadline)
                : false;

            if (!$pengumpulan) {
                $statusFilter = 'belum_kumpul';
            } elseif ($pengumpulan->nilai !== null) {
                $statusFilter = 'sudah_dinilai';
            } else {
                $statusFilter = 'perlu_diperiksa';
            }

            return [
                'siswa_id'         => $siswa->id,
                'nama'             => $siswa->nama_siswa,
                'nis'              => $siswa->nis,
                'pengumpulan_id'   => $pengumpulan?->id,
                'waktu'            => $waktuKumpul
                    ? $waktuKumpul->locale('id')->translatedFormat('d M Y, H:i')
                    : null,
                'submitted_at'     => $pengumpulan?->created_at,
                'terlambat'        => (bool) $terlambat,
                'file_jawaban'     => $pengumpulan?->file_jawaban,
                'file_jawaban_url' => $pengumpulan && $pengumpulan->file_jawaban
                    ? url("/api/file/jawaban/{$pengumpulan->id}")
                    : null,
                'nilai'            => $pengumpulan?->nilai,
                'status'           => $pengumpulan?->status,
                'status_filter'    => $statusFilter,
            ];
        })->values();

        $pengumpulans = $tugas->nilais->map(function ($item) {
            return [
                'id'               => $item->id,
                'siswa'            => [
                    'id'   => $item->siswa?->id,
                    'nama' => $item->siswa?->nama_siswa,
                    'nis'  => $item->siswa?->nis,
                ],
                'file_jawaban'     => $item->file_jawaban,
                'file_jawaban_url' => $item->file_jawaban
                    ? url("/api/file/jawaban/{$item->id}")
                    : null,
                'nilai'            => $item->nilai,
                'status'           => $item->status,
                'submitted_at'     => $item->created_at,
            ];
        });

        $soals = $tugas->soals
            ->sortBy('urutan')
            ->values()
            ->map(function ($s) {
                return [
                    'id'            => $s->id,
                    'urutan'        => $s->urutan,
                    'pertanyaan'    => $s->pertanyaan,
                    'tipe_soal'     => $s->tipe_soal,
                    'pilihan'       => $s->pilihan,
                    'kunci_jawaban' => $s->kunci_jawaban,
                    'bobot'         => $s->bobot,
                    'gambar'        => $s->gambar,
                    'gambar_url'    => $s->gambar
                        ? asset('storage/' . $s->gambar)
                        : null,
                ];
            });

        return $this->successResponse([
            'id'                => $tugas->id,
            'judul'             => $tugas->judul,
            'deskripsi'         => $tugas->deskripsi,
            'deadline'          => $tugas->deadline,
            'tipe'              => $tugas->tipe,
            'file_lampiran'     => $tugas->file_lampiran,
            'file_url'          => $tugas->file_lampiran
                ? url("/api/file/tugas/{$tugas->id}")
                : null,
            'mapel'             => $mapel?->nama_mapel,
            'kelas'             => $kelas?->nama_kelas,
            'pengampu_kelas_id' => $tugas->pengampu_kelas_id,
            'soals'             => $soals,
            'pengumpulans'      => $pengumpulans,
            'daftar_siswa'      => $daftarSiswa,
        ]);
    }

    /**
     * GURU: Kunci jawaban tugas pilihan ganda.
     */
    public function guruKunciJawaban(Request $request, string $id)
    {
        $guruId = $request->user()?->guru?->id;

        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'soals',
        ])->find($id);

        if (!$tugas) {
            return $this->notFoundResponse('Tugas tidak ditemukan.');
        }

        if ($tugas->pengampuKelas?->guruMapel?->guru_id !== $guruId) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        if ($tugas->tipe !== 'pilihan_ganda') {
            return $this->errorResponse('Tugas ini bukan tugas pilihan ganda.', 422);
        }

        $soals = $tugas->soals
            ->sortBy('urutan')
            ->values()
            ->map(fn($s) => [
                'id'            => $s->id,
                'urutan'        => $s->urutan,
                'pertanyaan'    => $s->pertanyaan,
                'tipe_soal'     => $s->tipe_soal,
                'pilihan'       => $s->pilihan,
                'kunci_jawaban' => $s->kunci_jawaban,
                'bobot'         => $s->bobot,
                'gambar'        => $s->gambar,
                'gambar_url'    => $s->gambar
                    ? asset('storage/' . $s->gambar)
                    : null,
            ]);

        return $this->successResponse([
            'tugas' => [
                'id'    => $tugas->id,
                'judul' => $tugas->judul,
                'mapel' => $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                'kelas' => $tugas->pengampuKelas?->kelas?->nama_kelas,
            ],
            'soals' => $soals,
        ]);
    }

    /**
     * GURU: Detail jawaban siswa.
     */
    public function guruDetailJawabanSiswa(
        Request $request,
        string $id,
        string $pengumpulanId
    ) {
        $guruId = $request->user()?->guru?->id;

        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'soals',
        ])->find($id);

        if (!$tugas) {
            return $this->notFoundResponse('Tugas tidak ditemukan.');
        }

        if ($tugas->pengampuKelas?->guruMapel?->guru_id !== $guruId) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        if ($tugas->tipe !== 'pilihan_ganda') {
            return $this->errorResponse('Tugas ini bukan tugas pilihan ganda.', 422);
        }

        $pengumpulan = Nilai::with(['siswa', 'tugas'])
            ->where('tugas_id', $tugas->id)
            ->find($pengumpulanId);

        if (!$pengumpulan) {
            return $this->notFoundResponse('Data pengumpulan tidak ditemukan.');
        }

        $soals = $tugas->soals->sortBy('urutan')->values();

        $jawabans = Menjawab::where('siswa_id', $pengumpulan->siswa_id)
            ->whereIn('soal_id', $soals->pluck('id'))
            ->get()
            ->keyBy('soal_id');

        $detailSoals = $soals->map(function ($s) use ($jawabans) {
            $jwb = $jawabans->get($s->id);

            $jawabanDipilih = $jwb?->jawaban_dipilih;

            // Multiple choice dan matching disimpan dalam bentuk JSON.
            $jawabanDecoded = $this->decodeJawaban($jawabanDipilih);

            return [
                'id'                => $s->id,
                'urutan'            => $s->urutan,
                'pertanyaan'        => $s->pertanyaan,
                'tipe_soal'         => $s->tipe_soal,
                'pilihan'           => $s->pilihan,
                'kunci_jawaban'     => $s->kunci_jawaban,
                'bobot'             => $s->bobot,
                'gambar_url'        => $s->gambar
                    ? asset('storage/' . $s->gambar)
                    : null,
                'jawaban_dipilih'   => $jawabanDipilih,
                'jawaban_decoded'   => $jawabanDecoded,
                'benar'             => (bool) $jwb?->benar,
                'poin_diperoleh'    => $jwb?->poin_diperoleh,
                'skor_essay'        => $jwb?->skor_essay,
            ];
        });

        return $this->successResponse([
            'tugas' => [
                'id'    => $tugas->id,
                'judul' => $tugas->judul,
                'mapel' => $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                'kelas' => $tugas->pengampuKelas?->kelas?->nama_kelas,
            ],
            'siswa' => [
                'id'   => $pengumpulan->siswa?->id,
                'nama' => $pengumpulan->siswa?->nama_siswa,
                'nis'  => $pengumpulan->siswa?->nis,
            ],
            'pengumpulan' => [
                'id'           => $pengumpulan->id,
                'nilai'        => $pengumpulan->nilai,
                'status'       => $pengumpulan->status,
                'submitted_at' => $pengumpulan->created_at,
            ],
            'detail_soals' => $detailSoals,
        ]);
    }

    /**
     * Helper: Decode jawaban JSON.
     */
    private function decodeJawaban($jawaban)
    {
        if (!is_string($jawaban) || $jawaban === '') {
            return $jawaban;
        }

        $decoded = json_decode($jawaban, true);

        return json_last_error() === JSON_ERROR_NONE
            ? $decoded
            : $jawaban;
    }

    /**
     * Helper validasi tugas dan soal.
     */
    private function buildTugasValidator(Request $request, bool $isUpdate = false)
    {
        $rules = [
            'judul'              => ['required', 'string', 'max:200'],
            'deskripsi'          => ['nullable', 'string'],
            'waktu_mulai'        => ['nullable', 'date'], // PERUBAHAN
            'deadline'           => ['required', 'date'],
            'tipe'               => ['required', 'in:upload,pilihan_ganda'],
            'pengampu_kelas_id'  => ['nullable'],
            'pengampu_kelas_ids' => ['nullable', 'array', 'min:1'],
            'file_tugas_input'   => [
                'nullable',
                'file',
                'mimes:pdf,docx,jpg,jpeg,png',
                'max:10240'
            ],
            'soal'               => ['required_if:tipe,pilihan_ganda', 'array', 'min:1'],
            'soal.*.id'          => ['nullable', 'integer'],
            'soal.*.pertanyaan'  => ['required_if:tipe,pilihan_ganda', 'string'],
            'soal.*.tipe_soal'   => [
                'nullable',
                'in:single_choice,multiple_choice,matching'
            ],
            'soal.*.gambar'      => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png',
                'max:2048'
            ],
        ];

        $validator = Validator::make($request->all(), $rules, [
            'judul.required'                => 'Judul tugas wajib diisi.',
            'deadline.required'             => 'Deadline tugas wajib diisi.',
            'tipe.required'                 => 'Jenis tugas wajib dipilih.',
            'soal.required_if'              => 'Minimal harus ada satu soal pilihan ganda.',
            'soal.*.pertanyaan.required_if' => 'Pertanyaan wajib diisi.',
            'soal.*.tipe_soal.in'           => 'Jenis soal tidak valid.',
        ]);

        $validator->after(function ($validator) use ($request) {
            if ($request->input('tipe') !== 'pilihan_ganda') {
                return;
            }

            $daftarSoal = $request->input('soal', []);

            if (!is_array($daftarSoal)) {
                return;
            }

            foreach ($daftarSoal as $index => $item) {
                if (!is_array($item)) {
                    continue;
                }

                $jenis = $item['tipe_soal'] ?? 'single_choice';
                $pilihan = $item['pilihan'] ?? [];
                $kunci = $item['kunci_jawaban'] ?? null;

                if (!in_array($jenis, [
                    'single_choice',
                    'multiple_choice',
                    'matching'
                ], true)) {
                    $validator->errors()->add(
                        "soal.$index.tipe_soal",
                        'Jenis soal tidak valid.'
                    );
                    continue;
                }

                if ($jenis === 'single_choice' || $jenis === 'multiple_choice') {
                    if (!is_array($pilihan)) {
                        $validator->errors()->add(
                            "soal.$index.pilihan",
                            'Pilihan jawaban harus berupa daftar pilihan.'
                        );
                        continue;
                    }

                    $pilihanTerisi = [];

                    foreach (['a', 'b', 'c', 'd', 'e'] as $huruf) {
                        $isi = $pilihan[$huruf] ?? null;

                        if (is_string($isi) && trim($isi) !== '') {
                            $pilihanTerisi[] = $huruf;
                        }
                    }

                    if (count($pilihanTerisi) < 2) {
                        $validator->errors()->add(
                            "soal.$index.pilihan",
                            'Minimal harus mengisi 2 pilihan jawaban.'
                        );
                    }

                    if ($jenis === 'single_choice') {
                        $kunciSingle = is_string($kunci)
                            ? strtolower(trim($kunci))
                            : '';

                        if (!in_array($kunciSingle, $pilihanTerisi, true)) {
                            $validator->errors()->add(
                                "soal.$index.kunci_jawaban",
                                'Pilih satu kunci jawaban yang tersedia.'
                            );
                        }
                    } else {
                        if (!is_array($kunci) || empty($kunci)) {
                            $validator->errors()->add(
                                "soal.$index.kunci_jawaban",
                                'Pilih minimal satu kunci jawaban.'
                            );
                        } else {
                            $kunciUnik = array_values(array_unique(array_map(
                                fn($value) => strtolower(trim((string) $value)),
                                $kunci
                            )));

                            foreach ($kunciUnik as $jawabanBenar) {
                                if (!in_array($jawabanBenar, $pilihanTerisi, true)) {
                                    $validator->errors()->add(
                                        "soal.$index.kunci_jawaban",
                                        'Kunci jawaban harus sesuai dengan pilihan yang sudah diisi.'
                                    );
                                    break;
                                }
                            }
                        }
                    }
                }

                if ($jenis === 'matching') {
                    $pertanyaan = $pilihan['pertanyaan'] ?? [];
                    $jawaban = $pilihan['jawaban'] ?? [];

                    if (
                        !is_array($pertanyaan) ||
                        !is_array($jawaban) ||
                        count($pertanyaan) < 2 ||
                        count($jawaban) < 2
                    ) {
                        $validator->errors()->add(
                            "soal.$index.pilihan",
                            'Soal menjodohkan minimal harus memiliki dua pertanyaan dan dua jawaban.'
                        );
                        continue;
                    }

                    $idPertanyaan = [];
                    $idJawaban = [];

                    foreach ($pertanyaan as $pasangan) {
                        if (
                            !is_array($pasangan) ||
                            empty($pasangan['id']) ||
                            trim((string) ($pasangan['teks'] ?? '')) === ''
                        ) {
                            $validator->errors()->add(
                                "soal.$index.pilihan.pertanyaan",
                                'Setiap pertanyaan menjodohkan harus memiliki ID dan teks.'
                            );
                            break;
                        }

                        $idPertanyaan[] = (string) $pasangan['id'];
                    }

                    foreach ($jawaban as $pasangan) {
                        if (
                            !is_array($pasangan) ||
                            empty($pasangan['id']) ||
                            trim((string) ($pasangan['teks'] ?? '')) === ''
                        ) {
                            $validator->errors()->add(
                                "soal.$index.pilihan.jawaban",
                                'Setiap jawaban menjodohkan harus memiliki ID dan teks.'
                            );
                            break;
                        }

                        $idJawaban[] = (string) $pasangan['id'];
                    }

                    if (
                        count($idPertanyaan) !== count(array_unique($idPertanyaan)) ||
                        count($idJawaban) !== count(array_unique($idJawaban))
                    ) {
                        $validator->errors()->add(
                            "soal.$index.pilihan",
                            'ID pasangan menjodohkan tidak boleh duplikat.'
                        );
                    }

                    if (!is_array($kunci) || empty($kunci)) {
                        $validator->errors()->add(
                            "soal.$index.kunci_jawaban",
                            'Kunci pasangan menjodohkan wajib diisi.'
                        );
                    } else {
                        if (count($kunci) !== count($idPertanyaan)) {
                            $validator->errors()->add(
                                "soal.$index.kunci_jawaban",
                                'Semua pertanyaan harus memiliki pasangan jawaban.'
                            );
                        }

                        foreach ($kunci as $pertanyaanId => $jawabanId) {
                            if (
                                !in_array((string) $pertanyaanId, $idPertanyaan, true) ||
                                !in_array((string) $jawabanId, $idJawaban, true)
                            ) {
                                $validator->errors()->add(
                                    "soal.$index.kunci_jawaban",
                                    'Kunci pasangan tidak sesuai dengan daftar pertanyaan dan jawaban.'
                                );
                                break;
                            }
                        }

                        $nilaiKunci = array_map('strval', array_values($kunci));

                        if (count($nilaiKunci) !== count(array_unique($nilaiKunci))) {
                            $validator->errors()->add(
                                "soal.$index.kunci_jawaban",
                                'Setiap jawaban hanya boleh dipasangkan satu kali.'
                            );
                        }
                    }
                }
            }
        });

        return $validator;
    }

    /**
     * PERUBAHAN: Validasi waktu mulai dan deadline dari request.
     */
    private function validasiWaktuTugas(Request $request, bool $isDraft, bool $bolehEditWaktuMulai)
    {
        $errors = [];

        $waktuMulai = $request->filled('waktu_mulai')
            ? Carbon::parse($request->waktu_mulai)->startOfMinute()
            : null;

        $deadline = $request->filled('deadline')
            ? Carbon::parse($request->deadline)->startOfMinute()
            : null;

        $waktuSekarang = now()->startOfMinute();

        if ($bolehEditWaktuMulai && !$isDraft && !$waktuMulai) {
            $errors['waktu_mulai'] = ['Waktu mulai wajib diisi saat mempublikasikan tugas.'];
        }

        if ($bolehEditWaktuMulai && $waktuMulai && $waktuMulai->lt($waktuSekarang)) {
            $errors['waktu_mulai'] = ['Waktu mulai tidak boleh lebih awal dari waktu sekarang.'];
        }

        if ($deadline && $deadline->lt($waktuSekarang)) {
            $errors['deadline'] = ['Deadline tidak boleh lebih awal dari waktu sekarang.'];
        }

        if ($waktuMulai && $deadline && $deadline->lte($waktuMulai)) {
            $errors['deadline'] = ['Deadline harus setelah waktu mulai.'];
        }

        return [$waktuMulai, $deadline, $errors];
    }

    /**
     * Helper menyimpan butir soal pilihan ganda.
     * Format disamakan dengan Guru\TugasController.
     */
    private function simpanSoal(Tugas $tugas, Request $request): void
    {
        if ($tugas->tipe !== 'pilihan_ganda') {
            $soalsLama = Soal::where('tugas_id', $tugas->id)->get();

            foreach ($soalsLama as $soalLama) {
                if (
                    $soalLama->gambar &&
                    Storage::disk('public')->exists($soalLama->gambar)
                ) {
                    Storage::disk('public')->delete($soalLama->gambar);
                }
            }

            Soal::where('tugas_id', $tugas->id)->delete();

            return;
        }

        $daftarSoal = $request->input('soal', []);

        if (empty($daftarSoal)) {
            return;
        }

        $soalIdsDipertahankan = [];

        $existingSoalsByUrutan = Soal::where('tugas_id', $tugas->id)
            ->orderBy('urutan')
            ->get()
            ->keyBy('urutan');

        $totalSoal = count($daftarSoal);
        $bobotPerSoal = $totalSoal > 0 ? 100 / $totalSoal : 0;

        $urutan = 0;

        foreach ($daftarSoal as $originalKey => $item) {
            $urutan++;

            $jenisSoal = $item['tipe_soal'] ?? 'single_choice';
            $pilihanInput = $item['pilihan'] ?? [];
            $dataPilihan = [];
            $kunciInput = $item['kunci_jawaban'] ?? [];

            if (in_array($jenisSoal, ['single_choice', 'multiple_choice'], true)) {
                foreach (['a', 'b', 'c', 'd', 'e'] as $huruf) {
                    $jawaban = $pilihanInput[$huruf] ?? null;

                    $dataPilihan[$huruf] = is_string($jawaban) &&
                        trim($jawaban) !== ''
                        ? trim($jawaban)
                        : null;
                }

                if ($jenisSoal === 'single_choice') {
                    $kunciJawaban = is_string($kunciInput) &&
                        trim($kunciInput) !== ''
                        ? [strtolower(trim($kunciInput))]
                        : [];
                } else {
                    $kunciJawaban = is_array($kunciInput)
                        ? array_values(array_unique(array_filter(
                            array_map(
                                fn($value) => strtolower(trim((string) $value)),
                                $kunciInput
                            ),
                            fn($value) => in_array($value, ['a', 'b', 'c', 'd', 'e'], true)
                        )))
                        : [];
                }
            } elseif ($jenisSoal === 'matching') {
                $pertanyaanPasangan = $pilihanInput['pertanyaan'] ?? [];
                $jawabanPasangan = $pilihanInput['jawaban'] ?? [];

                $dataPilihan = [
                    'pertanyaan' => [],
                    'jawaban' => [],
                ];

                foreach ($pertanyaanPasangan as $pasangan) {
                    $dataPilihan['pertanyaan'][] = [
                        'id' => (string) ($pasangan['id'] ?? ''),
                        'teks' => trim((string) ($pasangan['teks'] ?? '')),
                    ];
                }

                foreach ($jawabanPasangan as $pasangan) {
                    $dataPilihan['jawaban'][] = [
                        'id' => (string) ($pasangan['id'] ?? ''),
                        'teks' => trim((string) ($pasangan['teks'] ?? '')),
                    ];
                }

                $kunciJawaban = [];

                if (is_array($kunciInput)) {
                    foreach ($kunciInput as $pertanyaanId => $jawabanId) {
                        $kunciJawaban[(string) $pertanyaanId] = (string) $jawabanId;
                    }
                }
            } else {
                $dataPilihan = [];
                $kunciJawaban = [];
            }

            $soalId = !empty($item['id'])
                ? (int) $item['id']
                : null;

            $soal = $soalId
                ? Soal::where('tugas_id', $tugas->id)
                ->where('id', $soalId)
                ->first()
                : null;

            if (!$soal) {
                $soal = $existingSoalsByUrutan->get($urutan);
            }

            $gambarPath = $soal?->gambar;
            $gambarBaru = $request->file("soal.$originalKey.gambar");

            if ($gambarBaru) {
                $gambarPath = $gambarBaru->store('gambar_soal', 'public');
            }

            $payload = [
                'pertanyaan'    => trim((string) ($item['pertanyaan'] ?? '')),
                'tipe_soal'     => $jenisSoal,
                'pilihan'       => $dataPilihan,
                'kunci_jawaban' => $kunciJawaban,
                'gambar'        => $gambarPath,
                'bobot'         => $bobotPerSoal,
                'urutan'        => $urutan,
                'quiz_id'       => null,
                'tugas_id'      => $tugas->id,
                'ujian_id'      => null,
            ];

            if ($soal) {
                $gambarLama = $soal->gambar;
                $soal->update($payload);

                if (
                    $gambarBaru &&
                    $gambarLama &&
                    $gambarLama !== $gambarPath &&
                    Storage::disk('public')->exists($gambarLama)
                ) {
                    Storage::disk('public')->delete($gambarLama);
                }
            } else {
                $soal = Soal::create($payload);
            }

            $soalIdsDipertahankan[] = $soal->id;
        }

        $soalYangDihapus = Soal::where('tugas_id', $tugas->id)
            ->whereNotIn('id', $soalIdsDipertahankan)
            ->get();

        foreach ($soalYangDihapus as $soal) {
            if (
                $soal->gambar &&
                Storage::disk('public')->exists($soal->gambar)
            ) {
                Storage::disk('public')->delete($soal->gambar);
            }

            $soal->delete();
        }
    }

    /**
     * GURU: Buat tugas baru.
     */
    public function guruStore(Request $request)
    {
        $guruId = $request->user()?->guru?->id;

        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $validator = $this->buildTugasValidator($request, false);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        // PERUBAHAN: dukungan aksi draft/publish.
        $aksi = $request->input('aksi', 'publish');

        if (!in_array($aksi, ['draft', 'publish'], true)) {
            return $this->validationErrorResponse([
                'aksi' => ['Aksi tugas tidak valid.'],
            ]);
        }

        $isDraft = $aksi === 'draft';

        // PERUBAHAN: validasi waktu mulai dan deadline.
        [$waktuMulai, $deadlineCarbon, $errorWaktu] = $this->validasiWaktuTugas(
            $request,
            $isDraft,
            true
        );

        if (!empty($errorWaktu)) {
            return $this->validationErrorResponse($errorWaktu);
        }

        $rawPengampu = $request->input('pengampu_kelas_ids')
            ?? $request->input('pengampu_kelas_id');

        if (empty($rawPengampu)) {
            return $this->validationErrorResponse([
                'pengampu_kelas_id' => ['Mata pelajaran dan kelas wajib dipilih.'],
            ]);
        }

        $pengampuIds = array_values(array_unique(array_map(
            'intval',
            (array) $rawPengampu
        )));

        $pengampus = PengampuKelas::with('guruMapel.mapel')
            ->whereIn('id', $pengampuIds)
            ->whereHas('guruMapel', function ($q) use ($guruId) {
                $q->where('guru_id', $guruId);
            })
            ->get();

        if ($pengampus->count() !== count($pengampuIds)) {
            return $this->forbiddenResponse(
                'Kelas/Mapel tidak valid atau bukan wewenang Anda.'
            );
        }

        if ($pengampus->pluck('guru_mapel_id')->unique()->count() > 1) {
            return $this->validationErrorResponse([
                'pengampu_kelas_id' => [
                    'Pilih kelas untuk mata pelajaran yang sama.'
                ],
            ]);
        }

        $filePath = null;

        if (
            $request->input('tipe') === 'upload' &&
            $request->hasFile('file_tugas_input')
        ) {
            $filePath = $request->file('file_tugas_input')
                ->store('lampiran_tugas', 'local');
        }

        try {
            $hasilTugas = DB::transaction(function () use (
                $request,
                $filePath,
                $pengampus,
                $waktuMulai,
                $deadlineCarbon,
                $isDraft
            ) {
                $hasil = collect();

                foreach ($pengampus as $pengampu) {
                    $tugas = Tugas::create([
                        'judul'             => $request->judul,
                        'deskripsi'         => $request->deskripsi,
                        'waktu_mulai'       => $waktuMulai,   // PERUBAHAN
                        'deadline'          => $deadlineCarbon,
                        'tipe'              => $request->tipe,
                        'status'            => $isDraft ? 'draft' : 'published', // PERUBAHAN
                        'file_lampiran'     => $filePath,
                        'pengampu_kelas_id' => $pengampu->id,
                    ]);

                    $this->simpanSoal($tugas, $request);

                    $hasil->push([
                        'tugas'    => $tugas->load('soals'),
                        'pengampu' => $pengampu,
                    ]);
                }

                return $hasil;
            });
        } catch (\Throwable $e) {
            if (
                $filePath &&
                Storage::disk('local')->exists($filePath)
            ) {
                Storage::disk('local')->delete($filePath);
            }

            throw $e;
        }

        // PERUBAHAN: notifikasi hanya untuk tugas yang dipublikasikan.
        if (!$isDraft) {
            $deadlineFormatted = $deadlineCarbon
                ->locale('id')
                ->isoFormat('D MMMM Y, HH:mm');

            foreach ($hasilTugas as $item) {
                $tugas = $item['tugas'];
                $pengampu = $item['pengampu'];

                $mapel = $pengampu->guruMapel?->mapel;
                $mapelNama = $mapel?->nama_mapel ?? 'Mata Pelajaran';

                Notifikasi::kirimKeKelas(
                    $pengampu->kelas_id,
                    "Tugas Baru: {$tugas->judul}",
                    "Guru telah menerbitkan tugas baru untuk mata pelajaran {$mapelNama}. Batas pengumpulan: {$deadlineFormatted} WIB.",
                    'tugas_baru',
                    route('siswa.tugas.show', $tugas->id),
                    $tugas->id,
                    [
                        'resource_type' => 'tugas',
                        'resource_id'   => $tugas->id,
                        'tugas_id'      => $tugas->id,
                        'mapel_id'      => $mapel?->id,
                        'kelas_id'      => $pengampu->kelas_id,
                    ],
                    $mapel?->target_agama
                );
            }
        }

        $firstTugas = $hasilTugas->first()['tugas'] ?? null;

        return $this->createdResponse(
            $hasilTugas->count() === 1
                ? $firstTugas
                : $hasilTugas->pluck('tugas'),
            ($isDraft ? 'Draft tugas' : 'Tugas') . ' berhasil dibuat untuk ' . $hasilTugas->count() . ' kelas.'
        );
    }

    /**
     * GURU: Perbarui tugas.
     */
    public function guruUpdate(Request $request, string $id)
    {
        $guruId = $request->user()?->guru?->id;

        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $tugas = Tugas::with('pengampuKelas.guruMapel')->find($id);

        if (!$tugas) {
            return $this->notFoundResponse('Tugas tidak ditemukan.');
        }

        if ($tugas->pengampuKelas?->guruMapel?->guru_id !== $guruId) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        $validator = $this->buildTugasValidator($request, true);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        // PERUBAHAN: aksi mengikuti status tugas bila tidak dikirim.
        $aksi = $request->input(
            'aksi',
            ($tugas->status ?? 'published') === 'draft' ? 'draft' : 'publish'
        );

        if (!in_array($aksi, ['draft', 'publish'], true)) {
            return $this->validationErrorResponse([
                'aksi' => ['Aksi tugas tidak valid.'],
            ]);
        }

        $isDraft = $aksi === 'draft';

        // PERUBAHAN: waktu mulai hanya boleh diubah sebelum tugas dimulai.
        $bolehEditWaktuMulai = !$tugas->waktu_mulai ||
            now()->lt(Carbon::parse($tugas->waktu_mulai));

        [$waktuMulaiBaru, $deadlineCarbon, $errorWaktu] = $this->validasiWaktuTugas(
            $request,
            $isDraft,
            $bolehEditWaktuMulai
        );

        if (!empty($errorWaktu)) {
            return $this->validationErrorResponse($errorWaktu);
        }

        $waktuMulai = $bolehEditWaktuMulai
            ? $waktuMulaiBaru
            : $tugas->waktu_mulai;

        $pengampuKelasId = (int) (
            $request->input('pengampu_kelas_id')
            ?? $tugas->pengampu_kelas_id
        );

        $pengampu = PengampuKelas::where('id', $pengampuKelasId)
            ->whereHas('guruMapel', fn($q) => $q->where('guru_id', $guruId))
            ->first();

        if (!$pengampu) {
            return $this->forbiddenResponse(
                'Kelas atau mata pelajaran bukan wewenang Anda.'
            );
        }

        $fileLama = $tugas->file_lampiran;
        $fileBaru = null;

        if (
            $request->input('tipe') === 'upload' &&
            $request->hasFile('file_tugas_input')
        ) {
            $fileBaru = $request->file('file_tugas_input')
                ->store('lampiran_tugas', 'local');
        }

        $filePath = $fileBaru
            ?? ($request->input('tipe') === 'upload' ? $fileLama : null);

        try {
            DB::transaction(function () use (
                $request,
                $tugas,
                $filePath,
                $pengampuKelasId,
                $waktuMulai,
                $deadlineCarbon,
                $isDraft
            ) {
                $tugas->update([
                    'judul'             => $request->judul,
                    'deskripsi'         => $request->deskripsi,
                    'waktu_mulai'       => $waktuMulai,    // PERUBAHAN
                    'deadline'          => $deadlineCarbon,
                    'tipe'              => $request->tipe,
                    'status'            => $isDraft ? 'draft' : 'published', // PERUBAHAN
                    'file_lampiran'     => $filePath,
                    'pengampu_kelas_id' => $pengampuKelasId,
                ]);

                $this->simpanSoal($tugas, $request);
            });
        } catch (\Throwable $e) {
            if (
                $fileBaru &&
                Storage::disk('local')->exists($fileBaru)
            ) {
                Storage::disk('local')->delete($fileBaru);
            }

            throw $e;
        }

        if (
            $fileLama &&
            $fileLama !== $filePath &&
            !Tugas::where('file_lampiran', $fileLama)->exists()
        ) {
            Storage::disk('local')->delete($fileLama);
            Storage::disk('public')->delete($fileLama);
        }

        return $this->successResponse(
            $tugas->fresh('soals'),
            'Tugas berhasil diperbarui.'
        );
    }

    /**
     * GURU: Hapus tugas.
     */
    public function guruDestroy(Request $request, string $id)
    {
        $guruId = $request->user()?->guru?->id;

        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel',
            'soals'
        ])->find($id);

        if (!$tugas) {
            return $this->notFoundResponse('Tugas tidak ditemukan.');
        }

        if ($tugas->pengampuKelas?->guruMapel?->guru_id !== $guruId) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        $fileLama = $tugas->file_lampiran;
        $gambarSoals = $tugas->soals->pluck('gambar')->filter()->all();
        $tugasId = $tugas->id;

        DB::transaction(function () use ($tugas) {
            Soal::where('tugas_id', $tugas->id)->delete();
            $tugas->delete();
        });

        Notifikasi::hapusByReferensi(
            [
                'tugas_baru',
                'tugas_dikumpulkan',
                'tugas_terlambat',
                'nilai_tugas',
                'pengingat_deadline'
            ],
            $tugasId
        );

        foreach ($gambarSoals as $g) {
            if (
                !Soal::where('gambar', $g)->exists() &&
                Storage::disk('public')->exists($g)
            ) {
                Storage::disk('public')->delete($g);
            }
        }

        if (
            $fileLama &&
            !Tugas::where('file_lampiran', $fileLama)->exists()
        ) {
            Storage::disk('local')->delete($fileLama);
            Storage::disk('public')->delete($fileLama);
        }

        return $this->successResponse(null, 'Tugas berhasil dihapus.');
    }

    /**
     * GURU: Berikan / perbarui nilai tugas siswa.
     */
    public function guruBerikanNilai(Request $request, string $id)
    {
        $guruId = $request->user()?->guru?->id;

        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $validator = Validator::make($request->all(), [
            'nilai' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $pengumpulan = Nilai::with([
            'tugas.pengampuKelas.guruMapel',
            'siswa.user'
        ])->find($id);

        if (!$pengumpulan) {
            return $this->notFoundResponse('Data pengumpulan tidak ditemukan.');
        }

        if (
            $pengumpulan->tugas?->pengampuKelas?->guruMapel?->guru_id
            !== $guruId
        ) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        $pengumpulan->update([
            'nilai'  => $request->nilai,
            'status' => $pengumpulan->status === 'telat'
                ? 'telat'
                : 'selesai',
        ]);

        if ($pengumpulan->siswa?->user) {
            $tugasJudul = $pengumpulan->tugas?->judul ?? 'Tugas';

            Notifikasi::kirim(
                $pengumpulan->siswa->user->id,
                "Nilai Tugas: {$tugasJudul}",
                "Guru telah memberikan nilai {$request->nilai} untuk tugas '{$tugasJudul}'. Silakan cek detail evaluasi Anda.",
                'nilai_tugas',
                route('siswa.tugas.show', $pengumpulan->tugas_id),
                $pengumpulan->tugas_id,
                [
                    'resource_type' => 'tugas',
                    'resource_id'   => $pengumpulan->tugas_id,
                    'tugas_id'      => $pengumpulan->tugas_id,
                    'mapel_id'      => $pengumpulan->tugas?->pengampuKelas?->guruMapel?->mapel_id,
                    'nilai'         => $request->nilai,
                ]
            );
        }

        return $this->successResponse(
            $pengumpulan,
            'Nilai siswa berhasil disimpan.'
        );
    }

    /**
     * SISWA: Menampilkan daftar tugas.
     */
    public function siswaIndex(Request $request)
    {
        $siswa = $request->user()?->siswa;
        $kelas = $siswa?->kelas;
        $kelasId = $kelas?->id;

        if (!$kelasId) {
            return $this->notFoundResponse('Data kelas siswa tidak ditemukan.');
        }

        $daftarTugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.guruMapel.guru',
            'nilais' => function ($query) use ($siswa) {
                $query->where('siswa_id', $siswa->id);
            },
        ])
            ->withCount('soals')
            ->whereHas('pengampuKelas', function ($query) use ($kelasId, $siswa) {
                $query->where('kelas_id', $kelasId)
                    ->currentPeriod()
                    ->forSiswa($siswa);
            })

            // PERUBAHAN: draft tidak ditampilkan ke siswa.
            ->where(function ($query) {
                $query->whereNull('status')
                    ->orWhere('status', '!=', 'draft');
            })

            // Tugas hanya muncul jika waktu mulai sudah tiba.
            ->whereNotNull('waktu_mulai')
            ->where('waktu_mulai', '<=', now())

            ->latest()
            ->get()
            ->map(function ($tugas) {
                $pengumpulan = $tugas->nilais->first();

                return [
                    'id'                 => $tugas->id,
                    'judul'              => $tugas->judul,
                    'deskripsi'          => $tugas->deskripsi,
                    'deadline'           => $tugas->deadline,
                    'is_deadline_passed' => $tugas->deadline
                        ? Carbon::parse($tugas->deadline)->isPast()
                        : false,
                    'tipe'               => $tugas->tipe,
                    'soals_count'        => $tugas->soals_count,
                    'file_lampiran'      => $tugas->file_lampiran,
                    'file_url'           => $tugas->file_lampiran
                        ? url("/api/file/tugas/{$tugas->id}")
                        : null,
                    'mapel'              => $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                    'guru'               => $tugas->pengampuKelas?->guruMapel?->guru?->nama_guru
                        ?? $tugas->pengampuKelas?->guruMapel?->guru?->nama,
                    'is_submitted'       => $pengumpulan !== null,
                    'submission'         => $pengumpulan ? [
                        'id'               => $pengumpulan->id,
                        'file_jawaban_url' => $pengumpulan->file_jawaban
                            ? url("/api/file/jawaban/{$pengumpulan->id}")
                            : null,
                        'nilai'            => $pengumpulan->nilai,
                        'status'           => $pengumpulan->status,
                        'submitted_at'     => $pengumpulan->created_at,
                    ] : null,
                ];
            });

        return $this->successResponse(
            $daftarTugas,
            'Berhasil mengambil data tugas'
        );
    }

    /**
     * SISWA: Detail tugas dan soal.
     */
    public function siswaShow(Request $request, string $id)
    {
        $siswa = $request->user()?->siswa;
        $kelas = $siswa?->kelas;
        $kelasId = $kelas?->id;

        if (!$siswa || !$kelasId) {
            return $this->notFoundResponse('Data kelas siswa tidak ditemukan.');
        }

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.guruMapel.guru',
            'soals',
            'nilais' => function ($query) use ($siswa) {
                $query->where('siswa_id', $siswa->id);
            },
        ])
            ->whereHas('pengampuKelas', function ($query) use ($kelasId, $siswa) {
                $query->where('kelas_id', $kelasId)
                    ->currentPeriod()
                    ->forSiswa($siswa);
            })
            ->where(function ($query) {
                $query->whereNull('status')
                    ->orWhere('status', '!=', 'draft');
            })
            ->find($id);

        if (!$tugas) {
            return $this->notFoundResponse(
                'Tugas tidak ditemukan atau bukan untuk kelas Anda.'
            );
        }

        $mapel = $tugas->pengampuKelas?->guruMapel?->mapel;

        if (
            $mapel &&
            method_exists($mapel, 'isAccessibleBySiswa') &&
            !$mapel->isAccessibleBySiswa($siswa)
        ) {
            return $this->forbiddenResponse(
                'Mata pelajaran ini tidak sesuai dengan agama Anda.'
            );
        }

        $pengumpulan = $tugas->nilais->first();

        // Tugas belum bisa diakses sebelum waktu mulai.
        // Siswa yang sudah mengumpulkan tetap bisa melihat detail tugas.
        if (
            (!$tugas->waktu_mulai || now()->lt($tugas->waktu_mulai)) &&
            !$pengumpulan
        ) {
            return $this->forbiddenResponse(
                'Tugas belum dimulai. Silakan akses kembali sesuai jadwal.'
            );
        }

        $soalsOrdered = $tugas->soals->sortBy('urutan')->values();

        $jawabanSiswa = collect();

        if ($tugas->tipe === 'pilihan_ganda' && $pengumpulan) {
            $jawabanSiswa = Menjawab::where('siswa_id', $siswa->id)
                ->whereIn('soal_id', $soalsOrdered->pluck('id'))
                ->get()
                ->keyBy('soal_id');
        }

        $soalsPayload = $soalsOrdered->map(function ($s) use (
            $pengumpulan,
            $jawabanSiswa
        ) {
            $jwb = $jawabanSiswa->get($s->id);

            $item = [
                'id'         => $s->id,
                'urutan'     => $s->urutan,
                'pertanyaan' => $s->pertanyaan,
                'tipe_soal'  => $s->tipe_soal ?? 'single_choice',
                'pilihan'    => $s->pilihan,
                'bobot'      => $s->bobot,
                'gambar'     => $s->gambar,
                'gambar_url' => $s->gambar
                    ? asset('storage/' . $s->gambar)
                    : null,
            ];

            // Kunci jawaban hanya dikirim setelah siswa mengumpulkan tugas.
            if ($pengumpulan) {
                $item['kunci_jawaban'] = $s->kunci_jawaban;
                $item['jawaban_dipilih'] = $jwb?->jawaban_dipilih;
                $item['jawaban_decoded'] = $this->decodeJawaban(
                    $jwb?->jawaban_dipilih
                );
                $item['benar'] = (bool) $jwb?->benar;
                $item['poin_diperoleh'] = $jwb?->poin_diperoleh;
            }

            return $item;
        });

        return $this->successResponse([
            'id'                 => $tugas->id,
            'judul'              => $tugas->judul,
            'deskripsi'          => $tugas->deskripsi,
            'deadline'           => $tugas->deadline,
            'tipe'               => $tugas->tipe,
            'file_lampiran'      => $tugas->file_lampiran,
            'file_url'           => $tugas->file_lampiran
                ? url("/api/file/tugas/{$tugas->id}")
                : null,
            'mapel'              => $mapel?->nama_mapel,
            'guru'               => $tugas->pengampuKelas?->guruMapel?->guru?->nama_guru
                ?? $tugas->pengampuKelas?->guruMapel?->guru?->nama,
            'is_deadline_passed' => $tugas->deadline
                ? Carbon::parse($tugas->deadline)->isPast()
                : false,
            'soals'              => $soalsPayload,
            'jawaban_siswa'      => $pengumpulan
                ? $jawabanSiswa->map(function ($jawaban) {
                    return [
                        'soal_id'          => $jawaban->soal_id,
                        'jawaban_dipilih'  => $jawaban->jawaban_dipilih,
                        'jawaban_decoded'  => $this->decodeJawaban(
                            $jawaban->jawaban_dipilih
                        ),
                        'benar'            => (bool) $jawaban->benar,
                        'poin_diperoleh'   => $jawaban->poin_diperoleh,
                    ];
                })->values()
                : [],
            'submission'         => $pengumpulan ? [
                'id'               => $pengumpulan->id,
                'file_jawaban_url' => $pengumpulan->file_jawaban
                    ? url("/api/file/jawaban/{$pengumpulan->id}")
                    : null,
                'nilai'            => $pengumpulan->nilai,
                'status'           => $pengumpulan->status,
                'submitted_at'     => $pengumpulan->created_at,
            ] : null,
        ]);
    }

    /**
     * SISWA: Mengumpulkan jawaban tugas.
     * Mendukung single_choice, multiple_choice, matching, dan upload.
     */
    public function siswaKumpulkan(Request $request, string $id)
    {
        $siswa = $request->user()?->siswa;
        $kelas = $siswa?->kelas;
        $kelasId = $kelas?->id;

        if (!$siswa || !$kelasId) {
            return $this->notFoundResponse('Data kelas siswa tidak ditemukan.');
        }

        $tugas = Tugas::with([
            'soals',
            'pengampuKelas.guruMapel.guru.user',
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
        ])
            ->whereHas('pengampuKelas', function ($query) use ($kelasId, $siswa) {
                $query->where('kelas_id', $kelasId)
                    ->currentPeriod()
                    ->forSiswa($siswa);
            })
            ->where(function ($query) {
                $query->whereNull('status')
                    ->orWhere('status', '!=', 'draft');
            })
            ->find($id);

        if (!$tugas) {
            return $this->notFoundResponse('Tugas tidak ditemukan.');
        }

        // PERUBAHAN: siswa tidak boleh mengumpulkan sebelum waktu mulai.
        if (!$tugas->waktu_mulai || now()->lt($tugas->waktu_mulai)) {
            return $this->forbiddenResponse(
                'Tugas belum dimulai. Kamu belum bisa mengumpulkan jawaban.'
            );
        }

        $mapel = $tugas->pengampuKelas?->guruMapel?->mapel;

        if (
            $mapel &&
            method_exists($mapel, 'isAccessibleBySiswa') &&
            !$mapel->isAccessibleBySiswa($siswa)
        ) {
            return $this->forbiddenResponse(
                'Mata pelajaran ini tidak sesuai dengan agama Anda.'
            );
        }

        $isLate = $tugas->deadline && now()->gt($tugas->deadline);
        $status = $isLate ? 'telat' : 'selesai';

        /*
         * CABANG 1: TUGAS PILIHAN GANDA
         */
        if ($tugas->tipe === 'pilihan_ganda') {
            $sudahMengumpulkan = Nilai::where('siswa_id', $siswa->id)
                ->where('tugas_id', $tugas->id)
                ->exists();

            if ($sudahMengumpulkan) {
                return $this->errorResponse(
                    'Kamu sudah mengumpulkan tugas ini dan tidak dapat mengubah jawaban.',
                    422
                );
            }

            $soals = $tugas->soals()
                ->orderBy('urutan')
                ->get();

            if ($soals->isEmpty()) {
                return $this->errorResponse(
                    'Soal tugas belum tersedia.',
                    422
                );
            }

            $jawaban = $request->input('jawaban');

            if (!is_array($jawaban)) {
                return $this->validationErrorResponse([
                    'jawaban' => ['Jawaban wajib diisi.'],
                ]);
            }

            // Pastikan semua soal dijawab dan tidak ada ID soal tambahan.
            $idSoal = $soals->pluck('id')
                ->map(fn($sid) => (string) $sid)
                ->sort()
                ->values()
                ->all();

            $idJawaban = collect(array_keys($jawaban))
                ->map(fn($sid) => (string) $sid)
                ->sort()
                ->values()
                ->all();

            if ($idSoal !== $idJawaban) {
                return $this->validationErrorResponse([
                    'jawaban' => ['Pastikan semua soal sudah dijawab.'],
                ]);
            }

            $jawabanTersimpan = [];
            $totalBobot = 0;
            $totalPoin = 0;
            $jumlahBenar = 0;
            $jumlahSalah = 0;

            $totalSoal = $soals->count();
            $bobotPerSoal = 100 / $totalSoal;

            /*
             * VALIDASI DAN PERHITUNGAN NILAI
             */
            foreach ($soals as $soal) {
                $jenis = $soal->tipe_soal ?? 'single_choice';
                $inputJawaban = $jawaban[$soal->id] ?? null;
                $kunci = $soal->kunci_jawaban ?? [];
                $pilihan = $soal->pilihan ?? [];

                $jawabanSimpan = '';
                $benar = false;
                $poin = 0;

                /*
                 * SINGLE CHOICE
                 */
                if ($jenis === 'single_choice') {
                    if (
                        !is_string($inputJawaban) ||
                        !in_array(
                            strtolower($inputJawaban),
                            ['a', 'b', 'c', 'd', 'e'],
                            true
                        )
                    ) {
                        return $this->validationErrorResponse([
                            "jawaban.{$soal->id}" => [
                                'Pilih satu jawaban yang tersedia.'
                            ],
                        ]);
                    }

                    $jawabanSimpan = strtolower(trim($inputJawaban));

                    $kunciBenar = is_array($kunci)
                        ? strtolower((string) ($kunci[0] ?? ''))
                        : strtolower((string) $kunci);

                    $benar = $jawabanSimpan === $kunciBenar;

                    $bobotMaksimal = $bobotPerSoal;
                    $poin = $benar ? $bobotMaksimal : 0;

                    $totalBobot += $bobotMaksimal;
                    $totalPoin += $poin;
                }

                /*
                 * MULTIPLE CHOICE
                 */ elseif ($jenis === 'multiple_choice') {
                    if (!is_array($inputJawaban) || empty($inputJawaban)) {
                        return $this->validationErrorResponse([
                            "jawaban.{$soal->id}" => [
                                'Pilih minimal satu jawaban.'
                            ],
                        ]);
                    }

                    // 1. Validasi jawaban yang dipilih
                    $jawabanDipilih = [];

                    foreach ($inputJawaban as $itemJawaban) {
                        if (!is_string($itemJawaban)) {
                            return $this->validationErrorResponse([
                                "jawaban.{$soal->id}" => [
                                    'Pilihan jawaban tidak valid.'
                                ],
                            ]);
                        }

                        $jawabanDipilih[] = strtolower(trim($itemJawaban));
                    }

                    $jawabanDipilih = array_values(array_unique($jawabanDipilih));

                    // 2. Pastikan pilihan jawaban tersedia
                    foreach ($jawabanDipilih as $pilihanDipilih) {
                        if (
                            !in_array(
                                $pilihanDipilih,
                                ['a', 'b', 'c', 'd', 'e'],
                                true
                            ) ||
                            !isset($pilihan[$pilihanDipilih]) ||
                            $pilihan[$pilihanDipilih] === null ||
                            $pilihan[$pilihanDipilih] === ''
                        ) {
                            return $this->validationErrorResponse([
                                "jawaban.{$soal->id}" => [
                                    'Pilihan jawaban tidak valid.'
                                ],
                            ]);
                        }
                    }

                    // 3. Ambil dan validasi kunci jawaban
                    $kunciBenar = is_array($kunci)
                        ? array_values(array_unique(array_map(
                            fn($value) => strtolower(trim((string) $value)),
                            $kunci
                        )))
                        : [];

                    if (empty($kunciBenar)) {
                        return $this->errorResponse(
                            'Kunci jawaban soal belum tersedia.',
                            422
                        );
                    }

                    foreach ($kunciBenar as $kunciPilihan) {
                        if (
                            !in_array(
                                $kunciPilihan,
                                ['a', 'b', 'c', 'd', 'e'],
                                true
                            ) ||
                            !isset($pilihan[$kunciPilihan]) ||
                            $pilihan[$kunciPilihan] === null ||
                            $pilihan[$kunciPilihan] === ''
                        ) {
                            return $this->errorResponse(
                                'Kunci jawaban soal tidak valid.',
                                422
                            );
                        }
                    }

                    // 4. Hitung poin berdasarkan setiap komponen pilihan
                    $bobotMaksimal = $bobotPerSoal;
                    $totalKomponen = count(array_filter(
                        $pilihan,
                        fn($value, $key) =>
                        in_array($key, ['a', 'b', 'c', 'd', 'e'], true) &&
                            $value !== null &&
                            $value !== '',
                        ARRAY_FILTER_USE_BOTH
                    ));

                    if ($totalKomponen <= 0) {
                        return $this->errorResponse(
                            'Komponen pilihan jawaban tidak tersedia.',
                            422
                        );
                    }

                    $poinPerKomponen = $bobotMaksimal / $totalKomponen;

                    $jumlahBenarDipilih = count(array_intersect(
                        $jawabanDipilih,
                        $kunciBenar
                    ));

                    $jumlahSalahDipilih = count(array_diff(
                        $jawabanDipilih,
                        $kunciBenar
                    ));

                    $poinBenar = $jumlahBenarDipilih * $poinPerKomponen;

                    $pengurangan = $jumlahSalahDipilih * ($poinPerKomponen / 2);
                    $poin = max(0, $poinBenar - $pengurangan);
                    $poin = min($bobotMaksimal, $poin);

                    $benar = count($jawabanDipilih) === count($kunciBenar)
                        && empty(array_diff($jawabanDipilih, $kunciBenar))
                        && empty(array_diff($kunciBenar, $jawabanDipilih));
                    $jawabanSimpan = json_encode(
                        $jawabanDipilih,
                        JSON_UNESCAPED_UNICODE
                    );

                    $totalBobot += $bobotMaksimal;
                    $totalPoin += $poin;
                }

                /*
                 * MATCHING
                 */ elseif ($jenis === 'matching') {
                    if (!is_array($inputJawaban) || empty($inputJawaban)) {
                        return $this->validationErrorResponse([
                            "jawaban.{$soal->id}" => [
                                'Lengkapi semua pasangan jawaban.'
                            ],
                        ]);
                    }
                    $daftarPertanyaan = $pilihan['pertanyaan'] ?? [];
                    $daftarJawaban = $pilihan['jawaban'] ?? [];
                    $kunciMatching = is_array($kunci) ? $kunci : [];

                    $idPertanyaan = collect($daftarPertanyaan)
                        ->pluck('id')
                        ->map(fn($value) => (string) $value)
                        ->all();

                    $idJawabanValid = collect($daftarJawaban)
                        ->pluck('id')
                        ->map(fn($value) => (string) $value)
                        ->all();

                    $jawabanMatching = [];
                    foreach ($inputJawaban as $pertanyaanId => $jawabanId) {
                        $pertanyaanId = (string) $pertanyaanId;

                        if (
                            !is_string($jawabanId) &&
                            !is_numeric($jawabanId)
                        ) {
                            return $this->validationErrorResponse([
                                "jawaban.{$soal->id}" => [
                                    'Pasangan jawaban tidak valid.'
                                ],
                            ]);
                        }

                        $jawabanId = (string) $jawabanId;

                        if (
                            !in_array($pertanyaanId, $idPertanyaan, true) ||
                            !in_array($jawabanId, $idJawabanValid, true)
                        ) {
                            return $this->validationErrorResponse([
                                "jawaban.{$soal->id}" => [
                                    'Pasangan jawaban tidak valid.'
                                ],
                            ]);
                        }

                        $jawabanMatching[$pertanyaanId] = $jawabanId;
                    }
                    if (
                        count($jawabanMatching) !== count($idPertanyaan) ||
                        count(array_unique(array_values($jawabanMatching))) !== count($idJawabanValid)
                    ) {
                        return $this->validationErrorResponse([
                            "jawaban.{$soal->id}" => [
                                'Pastikan semua pasangan sudah dicocokkan.'
                            ],
                        ]);
                    }
                    $jumlahPasanganBenar = 0;

                    foreach ($kunciMatching as $pertanyaanId => $jawabanBenar) {
                        if (
                            isset($jawabanMatching[$pertanyaanId]) &&
                            $jawabanMatching[$pertanyaanId] === (string) $jawabanBenar
                        ) {
                            $jumlahPasanganBenar++;
                        }
                    }
                    $jumlahPasangan = count($kunciMatching);

                    $bobotMaksimal = $bobotPerSoal;

                    $poinPerPasangan = $jumlahPasangan > 0
                        ? $bobotMaksimal / $jumlahPasangan
                        : 0;

                    $poin = $jumlahPasanganBenar * $poinPerPasangan;
                    $poin = min($bobotMaksimal, $poin);

                    $benar = $jumlahPasangan > 0 &&
                        $jumlahPasanganBenar === $jumlahPasangan;

                    $jawabanSimpan = json_encode(
                        $jawabanMatching,
                        JSON_UNESCAPED_UNICODE
                    );

                    $totalBobot += $bobotMaksimal;
                    $totalPoin += $poin;
                } else {
                    return $this->errorResponse(
                        'Tipe soal tidak dikenali.',
                        422
                    );
                }

                // Menyesuaikan batas kolom VARCHAR(255).
                if (mb_strlen($jawabanSimpan) > 255) {
                    return $this->validationErrorResponse([
                        "jawaban.{$soal->id}" => [
                            'Jawaban terlalu panjang untuk disimpan.'
                        ],
                    ]);
                }

                if ($benar) {
                    $jumlahBenar++;
                } else {
                    $jumlahSalah++;
                }

                $jawabanTersimpan[] = [
                    'soal_id'          => $soal->id,
                    'jawaban_dipilih'  => $jawabanSimpan,
                    'benar'            => $benar,
                    'poin_diperoleh'   => $poin,
                    'skor_essay'       => null,
                ];
            }

            // Konversi total poin ke skala nilai 0-100.
            $nilaiAkhir = $totalBobot > 0
                ? round(($totalPoin / $totalBobot) * 100, 2)
                : 0;

            $duplicateSubmit = false;
            $pengumpulan = null;

            DB::transaction(function () use (
                $siswa,
                $tugas,
                $status,
                $jawabanTersimpan,
                $nilaiAkhir,
                &$duplicateSubmit,
                &$pengumpulan
            ) {
                \App\Models\Siswa::whereKey($siswa->id)
                    ->lockForUpdate()
                    ->first();

                if (
                    Nilai::where('siswa_id', $siswa->id)
                    ->where('tugas_id', $tugas->id)
                    ->exists()
                ) {
                    $duplicateSubmit = true;
                    return;
                }

                foreach ($jawabanTersimpan as $item) {
                    Menjawab::updateOrCreate(
                        [
                            'soal_id'  => $item['soal_id'],
                            'siswa_id' => $siswa->id,
                        ],
                        [
                            'jawaban_dipilih' => $item['jawaban_dipilih'],
                            'benar'           => $item['benar'],
                            'poin_diperoleh'  => $item['poin_diperoleh'],
                            'skor_essay'      => $item['skor_essay'],
                        ]
                    );
                }

                $pengumpulan = Nilai::create([
                    'siswa_id'     => $siswa->id,
                    'tugas_id'     => $tugas->id,
                    'nilai'        => $nilaiAkhir,
                    'status'       => $status,
                    'file_jawaban' => null,
                    'durasi'       => null,
                ]);
            });

            if ($duplicateSubmit) {
                return $this->errorResponse(
                    'Kamu sudah mengumpulkan tugas ini dan tidak dapat mengubah jawaban.',
                    422
                );
            }

            if (!$pengumpulan instanceof Nilai) {
                return $this->errorResponse(
                    'Gagal menyimpan hasil pengumpulan tugas.',
                    500
                );
            }

            // Kirim notifikasi kepada guru.
            $guruUser = $tugas->pengampuKelas?->guruMapel?->guru?->user;

            if ($guruUser) {
                $namaSiswa = $siswa->nama_siswa
                    ?? $request->user()->name;

                $namaKelas = $tugas->pengampuKelas?->kelas?->nama_kelas
                    ?? 'Kelas';

                Notifikasi::kirimAtauRollupKeGuru(
                    $guruUser->id,
                    ($isLate
                        ? 'Pengumpulan Tugas Terlambat: '
                        : 'Tugas Pilihan Ganda Dikumpulkan: '
                    ) . $tugas->judul,
                    "Siswa {$namaSiswa} ({$namaKelas}) telah menyelesaikan tugas '{$tugas->judul}' dengan nilai {$pengumpulan->nilai}.",
                    $isLate ? 'tugas_terlambat' : 'tugas_dikumpulkan',
                    route('guru.tugas.show', $tugas->id),
                    $tugas->id,
                    $namaSiswa,
                    $tugas->judul,
                    $isLate
                        ? 'Mengumpulkan Tugas Terlambat'
                        : 'Mengumpulkan Tugas',
                    [
                        'resource_type' => 'tugas',
                        'resource_id'   => $tugas->id,
                        'siswa_id'      => $siswa->id,
                        'tugas_id'      => $tugas->id,
                        'nilai'         => $pengumpulan->nilai,
                        'is_late'       => $isLate,
                    ]
                );
            }

            return $this->successResponse([
                'id'           => $pengumpulan->id,
                'nilai'        => $pengumpulan->nilai,
                'total_soal'   => $soals->count(),
                'jumlah_benar' => $jumlahBenar,
                'jumlah_salah' => $jumlahSalah,
                'status'       => $pengumpulan->status,
                'is_late'      => $isLate,
            ], 'Tugas pilihan ganda berhasil dikumpulkan! Nilai kamu: ' . $pengumpulan->nilai);
        }

        /*
         * CABANG 2: TUGAS UPLOAD FILE
         */
        $validator = Validator::make($request->all(), [
            'file_jawaban' => [
                'required',
                'file',
                'mimes:pdf,docx,zip,rar,jpg,jpeg,png',
                'max:10240'
            ],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $pengumpulanLama = Nilai::where('siswa_id', $siswa->id)
            ->where('tugas_id', $tugas->id)
            ->first();

        if ($pengumpulanLama && $pengumpulanLama->nilai !== null) {
            return $this->errorResponse(
                'Tugas sudah dinilai dan tidak dapat diubah lagi.',
                422
            );
        }

        $filePath = $request->file('file_jawaban')
            ->store('jawaban_tugas', 'local');

        $pengumpulan = Nilai::updateOrCreate(
            [
                'siswa_id' => $siswa->id,
                'tugas_id' => $tugas->id,
            ],
            [
                'file_jawaban' => $filePath,
                'nilai'        => null,
                'status'       => $status,
            ]
        );

        if (
            $pengumpulanLama &&
            $pengumpulanLama->file_jawaban &&
            $pengumpulanLama->file_jawaban !== $filePath
        ) {
            Storage::disk('local')->delete($pengumpulanLama->file_jawaban);
            Storage::disk('public')->delete($pengumpulanLama->file_jawaban);
        }

        $guruUser = $tugas->pengampuKelas?->guruMapel?->guru?->user;

        if ($guruUser) {
            $namaSiswa = $siswa->nama_siswa
                ?? $request->user()->name;

            $namaKelas = $tugas->pengampuKelas?->kelas?->nama_kelas
                ?? 'Kelas';

            Notifikasi::kirimAtauRollupKeGuru(
                $guruUser->id,
                ($isLate
                    ? 'Pengumpulan Tugas Terlambat: '
                    : 'Pengumpulan Tugas Masuk: '
                ) . $tugas->judul,
                "Siswa {$namaSiswa} ({$namaKelas}) telah mengumpulkan tugas '{$tugas->judul}'" .
                    ($isLate ? ' melewati batas deadline.' : '.'),
                $isLate ? 'tugas_terlambat' : 'tugas_dikumpulkan',
                route('guru.tugas.show', $tugas->id),
                $tugas->id,
                $namaSiswa,
                $tugas->judul,
                $isLate
                    ? 'Mengumpulkan Tugas Terlambat'
                    : 'Mengumpulkan Tugas',
                [
                    'resource_type' => 'tugas',
                    'resource_id'   => $tugas->id,
                    'siswa_id'      => $siswa->id,
                    'tugas_id'      => $tugas->id,
                    'is_late'       => $isLate,
                ]
            );
        }

        return $this->successResponse([
            'id'               => $pengumpulan->id,
            'file_jawaban_url' => url("/api/file/jawaban/{$pengumpulan->id}"),
            'status'           => $pengumpulan->status,
            'is_late'          => $isLate,
        ], 'Tugas berhasil dikumpulkan.');
    }
}
