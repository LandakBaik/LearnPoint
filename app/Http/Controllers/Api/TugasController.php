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
     * SISWA: Daftar tugas untuk kelas siswa.
     */
    public function siswaIndex(Request $request)
    {
        $siswa = $request->user()?->siswa;

        $activePeriod = AcademicPeriod::current();

        $kelas = $siswa?->kelas
            ?? $siswa?->anggotaKelases()
            ?->where('academic_period_id', $activePeriod?->id)
            ->first()?->kelas;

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
                $query->currentPeriod()
                    ->where('kelas_id', $kelasId)
                    ->forSiswa($siswa);
            })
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
        $activePeriod = AcademicPeriod::current();

        $kelas = $siswa?->kelas
            ?? $siswa?->anggotaKelases()
            ?->where('academic_period_id', $activePeriod?->id)
            ->first()?->kelas;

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

                    $kunciBenar = is_array($kunci)
                        ? array_values(array_unique(array_map(
                            'strtolower',
                            $kunci
                        )))
                        : [];

                    if (empty($kunciBenar)) {
                        return $this->errorResponse(
                            'Kunci jawaban soal belum tersedia.',
                            422
                        );
                    }

                    $bobotMaksimal = $bobotPerSoal;
                    $poinPerJawaban = $bobotMaksimal / count($kunciBenar);

                    $jumlahBenarDipilih = count(array_intersect(
                        $jawabanDipilih,
                        $kunciBenar
                    ));

                    $poin = $jumlahBenarDipilih * $poinPerJawaban;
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
