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
     * SISWA: Menampilkan daftar tugas untuk kelas siswa beserta statistik.
     */
    public function siswaIndex(Request $request)
    {
        $siswa = $request->user()?->siswa;

        $activePeriod = AcademicPeriod::current();
        $kelas = $siswa?->kelas
            ?? $siswa?->anggotaKelases()?->where('academic_period_id', $activePeriod?->id)->first()?->kelas;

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
                $query->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa);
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
                    'is_deadline_passed' => $tugas->deadline ? Carbon::parse($tugas->deadline)->isPast() : false,
                    'tipe'               => $tugas->tipe,
                    'soals_count'        => $tugas->soals_count,
                    'file_lampiran'      => $tugas->file_lampiran,
                    'file_url'           => $tugas->file_lampiran ? url("/api/file/tugas/{$tugas->id}") : null,
                    'mapel'              => $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                    'guru'               => $tugas->pengampuKelas?->guruMapel?->guru?->nama,
                    'is_submitted'       => $pengumpulan !== null,
                    'submission'         => $pengumpulan ? [
                        'id'               => $pengumpulan->id,
                        'file_jawaban_url' => $pengumpulan->file_jawaban ? url("/api/file/jawaban/{$pengumpulan->id}") : null,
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
     * SISWA: Detail tugas siswa (beserta butir soal jika tipe pilihan_ganda).
     */

    /**
     * SISWA: Detail tugas siswa (beserta butir soal jika tipe pilihan_ganda).
     */
    public function siswaShow(Request $request, string $id)
    {
        $siswa = $request->user()?->siswa;

        $kelas = $siswa?->kelas;

        $kelasId = $kelas?->id;

        if (!$kelasId) {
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
                $query->where('kelas_id', $kelasId)->forSiswa($siswa);
            })
            ->find($id);

        if (!$tugas) {
            return $this->notFoundResponse(
                'Tugas tidak ditemukan atau bukan untuk kelas Anda.'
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

        $soalsPayload = $soalsOrdered->map(function ($s) use ($pengumpulan, $jawabanSiswa) {
            $jwb = $jawabanSiswa->get($s->id);

            $item = [
                'id'         => $s->id,
                'urutan'     => $s->urutan,
                'pertanyaan' => $s->pertanyaan,
                'tipe_soal'  => $s->tipe_soal,
                'pilihan'    => $s->pilihan,
                'bobot'      => $s->bobot,
                'gambar'     => $s->gambar,
                'gambar_url' => $s->gambar
                    ? asset('storage/' . $s->gambar)
                    : null,
            ];

            if ($pengumpulan) {
                $item['kunci_jawaban'] = $s->kunci_jawaban;
                $item['jawaban_dipilih'] = $jwb?->jawaban_dipilih;
                $item['benar'] = (bool) $jwb?->benar;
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
            'mapel'              => $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
            'guru'               => $tugas->pengampuKelas?->guruMapel?->guru?->nama,
            'is_deadline_passed' => $tugas->deadline
                ? Carbon::parse($tugas->deadline)->isPast()
                : false,
            'soals'              => $soalsPayload,
            'jawaban_siswa'      => $pengumpulan
                ? $jawabanSiswa->map(function ($jawaban) {
                    return [
                        'soal_id' => $jawaban->soal_id,
                        'jawaban_dipilih' => $jawaban->jawaban_dipilih,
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
     * SISWA: Mengumpulkan jawaban tugas (Mendukung tipe 'upload' & 'pilihan_ganda').
     */
    public function siswaKumpulkan(Request $request, string $id)
    {
        $siswa = $request->user()?->siswa;

        $kelas = $siswa?->kelas;

        $kelasId = $kelas?->id;

        if (!$kelasId) {
            return $this->notFoundResponse('Data kelas siswa tidak ditemukan.');
        }

        $tugas = Tugas::with(['soals', 'pengampuKelas.guruMapel.guru.user', 'pengampuKelas.kelas'])
            ->whereHas('pengampuKelas', function ($query) use ($kelasId, $siswa) {
                $query->where('kelas_id', $kelasId)->forSiswa($siswa);
            })->find($id);

        if (!$tugas) {
            return $this->notFoundResponse('Tugas tidak ditemukan.');
        }

        $isLate = $tugas->deadline && now()->gt($tugas->deadline);
        $status = $isLate ? 'telat' : 'selesai';

        // =========================================================
        // CABANG 1: TUGAS PILIHAN GANDA
        // =========================================================
        if ($tugas->tipe === 'pilihan_ganda') {
            $sudahMengumpulkan = Nilai::where('siswa_id', $siswa->id)
                ->where('tugas_id', $tugas->id)
                ->exists();

            if ($sudahMengumpulkan) {
                return $this->errorResponse('Kamu sudah mengumpulkan tugas ini dan tidak dapat mengubah jawaban.', 422);
            }

            $validator = Validator::make($request->all(), [
                'jawaban'   => ['required', 'array'],
                'jawaban.*' => ['required', 'in:a,b,c,d,e,A,B,C,D,E'],
            ]);

            if ($validator->fails()) {
                return $this->validationErrorResponse($validator->errors());
            }

            $jawaban = $request->input('jawaban', []);
            $soals = $tugas->soals()->orderBy('urutan')->get();

            if ($soals->isEmpty()) {
                return $this->errorResponse('Soal tugas belum tersedia.', 422);
            }

            $idSoal = $soals->pluck('id')->map(fn($sid) => (string) $sid)->sort()->values()->all();
            $idJawaban = collect(array_keys($jawaban))->map(fn($sid) => (string) $sid)->sort()->values()->all();

            if ($idSoal !== $idJawaban) {
                return $this->validationErrorResponse([
                    'jawaban' => ['Pastikan semua soal sudah dijawab.'],
                ]);
            }

            $totalBobot = 0;
            $bobotBenar = 0;
            $jumlahBenar = 0;
            $pengumpulan = null;
            $duplicateSubmit = false;

            DB::transaction(function () use ($soals, $jawaban, $siswa, $tugas, $status, &$totalBobot, &$bobotBenar, &$jumlahBenar, &$pengumpulan, &$duplicateSubmit) {
                \App\Models\Siswa::whereKey($siswa->id)->lockForUpdate()->first();

                if (Nilai::where('siswa_id', $siswa->id)->where('tugas_id', $tugas->id)->exists()) {
                    $duplicateSubmit = true;
                    return;
                }

                foreach ($soals as $soal) {
                    $jawabanDipilih = strtolower(trim((string) $jawaban[$soal->id]));
                    $kunci = $soal->kunci_jawaban;
                    if (is_array($kunci)) {
                        $kunci = $kunci[0] ?? '';
                    }
                    $kunci = strtolower(trim((string) $kunci));

                    $benar = $jawabanDipilih === $kunci;
                    $bobot = (float) ($soal->bobot ?? 1);
                    $totalBobot += $bobot;

                    if ($benar) {
                        $bobotBenar += $bobot;
                        $jumlahBenar++;
                    }

                    Menjawab::updateOrCreate(
                        [
                            'soal_id'  => $soal->id,
                            'siswa_id' => $siswa->id,
                        ],
                        [
                            'jawaban_dipilih' => $jawabanDipilih,
                            'benar'           => $benar,
                        ]
                    );
                }

                $nilaiAkhir = $totalBobot > 0 ? round(($bobotBenar / $totalBobot) * 100, 2) : 0;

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
                return $this->errorResponse('Kamu sudah mengumpulkan tugas ini dan tidak dapat mengubah jawaban.', 422);
            }

            // Pastikan data pengumpulan berhasil dibuat.
            if (!$pengumpulan instanceof Nilai) {
                return $this->errorResponse(
                    'Gagal menyimpan hasil pengumpulan tugas.',
                    500
                );
            }

            $guruUser = $tugas->pengampuKelas?->guruMapel?->guru?->user;
            if ($guruUser) {
                $namaSiswa = $siswa->nama_siswa ?? $request->user()->name;
                $namaKelas = $tugas->pengampuKelas?->kelas?->nama_kelas ?? 'Kelas';
                Notifikasi::kirimAtauRollupKeGuru(
                    $guruUser->id,
                    ($isLate ? "Pengumpulan Tugas Terlambat: " : "Tugas Pilihan Ganda Dikumpulkan: ") . $tugas->judul,
                    "Siswa {$namaSiswa} ({$namaKelas}) telah menyelesaikan tugas pilihan ganda '{$tugas->judul}' dengan nilai {$pengumpulan->nilai}.",
                    $isLate ? 'tugas_terlambat' : 'tugas_dikumpulkan',
                    route('guru.tugas.show', $tugas->id),
                    $tugas->id,
                    $namaSiswa,
                    $tugas->judul,
                    $isLate ? 'Mengumpulkan Tugas Terlambat' : 'Mengumpulkan Tugas',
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
                'jumlah_salah' => $soals->count() - $jumlahBenar,
                'status'       => $pengumpulan->status,
                'is_late'      => $isLate,
            ], 'Tugas pilihan ganda berhasil dikumpulkan! Nilai kamu: ' . $pengumpulan->nilai);
        }

        // =========================================================
        // CABANG 2: TUGAS UPLOAD FILE
        // =========================================================
        $validator = Validator::make($request->all(), [
            'file_jawaban' => ['required', 'file', 'mimes:pdf,docx,zip,rar,jpg,jpeg,png', 'max:10240'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $pengumpulanLama = Nilai::where('siswa_id', $siswa->id)
            ->where('tugas_id', $tugas->id)
            ->first();

        if ($pengumpulanLama && $pengumpulanLama->nilai !== null) {
            return $this->errorResponse('Tugas sudah dinilai dan tidak dapat diubah lagi.', 422);
        }

        $filePath = $request->file('file_jawaban')->store('jawaban_tugas', 'local');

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

        if ($pengumpulanLama && $pengumpulanLama->file_jawaban && $pengumpulanLama->file_jawaban !== $filePath) {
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
                ($isLate ? "Pengumpulan Tugas Terlambat: " : "Pengumpulan Tugas Masuk: ") . $tugas->judul,
                "Siswa {$namaSiswa} ({$namaKelas}) telah mengumpulkan tugas '{$tugas->judul}'" . ($isLate ? ' melewati batas deadline.' : '.'),
                $isLate ? 'tugas_terlambat' : 'tugas_dikumpulkan',
                route('guru.tugas.show', $tugas->id),
                $tugas->id,
                $namaSiswa,
                $tugas->judul,
                $isLate ? 'Mengumpulkan Tugas Terlambat' : 'Mengumpulkan Tugas',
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
