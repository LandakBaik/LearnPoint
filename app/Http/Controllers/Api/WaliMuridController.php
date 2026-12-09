<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\Nilai;
use App\Models\Siswa;
use App\Models\WaliMurid;
use App\Services\RekapNilaiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WaliMuridController extends Controller
{
    /**
     * Daftar seluruh anak yang terhubung ke akun Wali Murid.
     */
    public function anak(Request $request, RekapNilaiService $rekapNilaiService)
    {
        $wali = $this->resolveWali($request);
        if ($wali instanceof JsonResponse) {
            return $wali;
        }

        $activePeriod = AcademicPeriod::current();
        $anaks = $wali->activeSiswas()
            ->with(['kelas.guru', 'anggotaKelases.kelas'])
            ->orderBy('nama_siswa')
            ->get()
            ->map(function (Siswa $siswa) use ($rekapNilaiService, $activePeriod) {
                $kelasAktif = $siswa->kelas
                    ?? $siswa->anggotaKelases->firstWhere('academic_period_id', $activePeriod?->id)?->kelas;
                $statistik = $rekapNilaiService->buildSiswaStatistik($siswa, $kelasAktif?->id, $activePeriod);

                return [
                    'id'              => $siswa->id,
                    'nama_siswa'      => $siswa->nama_siswa,
                    'nis'             => $siswa->nis,
                    'angkatan'        => $siswa->angkatan,
                    'jenis_kelamin'   => $siswa->jenis_kelamin,
                    'status'          => $siswa->status ?? 'aktif',
                    'kelas'           => $kelasAktif ? [
                        'id'         => $kelasAktif->id,
                        'nama_kelas' => $kelasAktif->nama_kelas,
                        'tingkatan'  => $kelasAktif->tingkatan,
                        'wali_kelas' => $kelasAktif->guru?->nama,
                    ] : null,
                    'ringkasan_nilai' => [
                        'rata_rata_keseluruhan' => $statistik['rata_rata_keseluruhan'] ?? 0,
                        'rata_rata_tugas'       => $statistik['rata_rata_tugas'] ?? 0,
                        'rata_rata_quiz'        => $statistik['rata_rata_quiz'] ?? 0,
                        'rata_rata_ujian'       => $statistik['rata_rata_ujian'] ?? 0,
                        'has_real_data'         => (bool) ($statistik['has_real_data'] ?? false),
                    ],
                ];
            })
            ->values();

        return $this->successResponse([
            'wali_murid' => [
                'id'           => $wali->id,
                'nama'         => $wali->nama,
                'nomor_hp'     => $wali->nomor_hp,
                'siswas_count' => $anaks->count(),
            ],
            'anak' => $anaks,
        ]);
    }

    /**
     * Dashboard monitoring nilai anak terpilih (mendukung multi-anak via ?siswa_id=...).
     */
    public function dashboard(Request $request, RekapNilaiService $rekapNilaiService)
    {
        $resolved = $this->resolveWaliAndChild($request);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        ['wali' => $wali, 'anakList' => $anakList, 'siswa' => $siswa] = $resolved;

        $activePeriod = AcademicPeriod::current();
        $anggotaKelas = $siswa->anggotaKelases()
            ->with(['kelas.guru', 'academicPeriod'])
            ->where('academic_period_id', $activePeriod?->id)
            ->first();
        $kelas = $siswa->kelas ?? $anggotaKelas?->kelas;

        $evaluasi = $rekapNilaiService->buildSiswaStatistik($siswa, $kelas?->id, $activePeriod);

        $nilaiTerbaru = Nilai::with([
            'tugas.pengampuKelas.guruMapel.mapel',
            'quiz.pengampuKelas.guruMapel.mapel',
            'seleksiUjian.ujian.pengampuKelas.guruMapel.mapel',
        ])
            ->where('siswa_id', $siswa->id)
            ->whereNotNull('nilai')
            ->latest('updated_at')
            ->take(10)
            ->get()
            ->map(function (Nilai $n) {
                $jenis = 'evaluasi';
                $judul = '-';
                $mapel = '-';

                if ($n->tugas) {
                    $jenis = 'tugas';
                    $judul = $n->tugas->judul;
                    $mapel = $n->tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? '-';
                } elseif ($n->quiz) {
                    $jenis = 'kuis';
                    $judul = $n->quiz->judul;
                    $mapel = $n->quiz->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? '-';
                } elseif ($n->seleksiUjian?->ujian) {
                    $jenis = 'ujian';
                    $judul = $n->seleksiUjian->ujian->judul;
                    $mapel = $n->seleksiUjian->ujian->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? '-';
                }

                return [
                    'id'         => $n->id,
                    'jenis'      => $jenis,
                    'judul'      => $judul,
                    'mapel'      => $mapel,
                    'nilai'      => (float) $n->nilai,
                    'status'     => $n->status,
                    'updated_at' => $n->updated_at?->toIso8601String(),
                    'tanggal'    => $n->updated_at?->locale('id')->translatedFormat('d M Y, H:i'),
                ];
            })
            ->values();

        return $this->successResponse([
            'wali_murid' => [
                'id'           => $wali->id,
                'nama'         => $wali->nama,
                'nomor_hp'     => $wali->nomor_hp,
                'siswas_count' => $anakList->count(),
            ],
            'anak_list' => $anakList->map(fn (Siswa $item) => [
                'id'         => $item->id,
                'nama_siswa' => $item->nama_siswa,
                'nis'        => $item->nis,
                'status'     => $item->status ?? 'aktif',
                'nama_kelas' => $item->kelas?->nama_kelas,
            ])->values(),
            'siswa' => [
                'id'         => $siswa->id,
                'nama_siswa' => $siswa->nama_siswa,
                'nis'        => $siswa->nis,
                'angkatan'   => $siswa->angkatan,
                'status'     => $siswa->status ?? 'aktif',
                'kelas'      => $kelas ? [
                    'id'         => $kelas->id,
                    'nama_kelas' => $kelas->nama_kelas,
                    'tingkatan'  => $kelas->tingkatan,
                    'wali_kelas' => $kelas->guru?->nama,
                ] : null,
            ],
            'akademik' => $activePeriod ? [
                'id'           => $activePeriod->id,
                'tahun_ajaran' => $activePeriod->tahun_ajaran,
                'semester'     => ucfirst($activePeriod->semester),
            ] : null,
            'evaluasi'      => $evaluasi,
            'nilai_terbaru' => $nilaiTerbaru,
        ]);
    }

    /**
     * Statistik nilai anak terpilih per periode akademik.
     */
    public function statistik(Request $request, RekapNilaiService $rekapNilaiService)
    {
        $periodInput = $request->input('academic_period_id', $request->input('period_id'));
        $validator = Validator::make(
            ['academic_period_id' => $periodInput],
            ['academic_period_id' => ['nullable', 'integer', 'exists:academic_periods,id']]
        );

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $resolved = $this->resolveWaliAndChild($request);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        ['siswa' => $siswa] = $resolved;

        $activePeriod = AcademicPeriod::current();
        $periodIds = $siswa->anggotaKelases()
            ->whereNotNull('academic_period_id')
            ->pluck('academic_period_id')
            ->push($activePeriod?->id)
            ->filter()
            ->unique()
            ->values();

        $periods = AcademicPeriod::whereIn('id', $periodIds)
            ->orderByDesc('tahun_ajaran')
            ->orderByRaw("CASE WHEN semester = 'genap' THEN 2 ELSE 1 END DESC")
            ->get();

        $requestedPeriodId = $periodInput ? (int) $periodInput : 0;
        $selectedPeriod = $requestedPeriodId
            ? $periods->firstWhere('id', $requestedPeriodId)
            : ($periods->firstWhere('id', $activePeriod?->id) ?? $periods->first());

        if ($requestedPeriodId && !$selectedPeriod) {
            return $this->forbiddenResponse('Siswa tidak terdaftar pada periode akademik yang dipilih.');
        }

        $anggotaKelas = $selectedPeriod
            ? $siswa->anggotaKelases()->where('academic_period_id', $selectedPeriod->id)->first()
            : null;

        $statistik = $rekapNilaiService->buildSiswaStatistik(
            $siswa,
            $anggotaKelas?->kelas_id,
            $selectedPeriod
        );

        return $this->successResponse([
            'siswa' => [
                'id'         => $siswa->id,
                'nama_siswa' => $siswa->nama_siswa,
                'nis'        => $siswa->nis,
            ],
            'academic_period' => $selectedPeriod ? [
                'id'              => $selectedPeriod->id,
                'tahun_ajaran'    => $selectedPeriod->tahun_ajaran,
                'semester'        => ucfirst($selectedPeriod->semester),
                'tanggal_mulai'   => $selectedPeriod->tanggal_mulai,
                'tanggal_selesai' => $selectedPeriod->tanggal_selesai,
            ] : null,
            'available_periods' => $periods->map(fn (AcademicPeriod $period) => [
                'id'           => $period->id,
                'tahun_ajaran' => $period->tahun_ajaran,
                'semester'     => ucfirst($period->semester),
            ])->values(),
            'evaluasi' => $statistik,
        ]);
    }

    /**
     * Rincian nilai anak terpilih per mata pelajaran (Tugas, Kuis, Ujian).
     */
    public function nilai(Request $request, RekapNilaiService $rekapNilaiService)
    {
        $periodInput = $request->input('academic_period_id', $request->input('period_id'));
        $validator = Validator::make(
            ['academic_period_id' => $periodInput],
            ['academic_period_id' => ['nullable', 'integer', 'exists:academic_periods,id']]
        );

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $resolved = $this->resolveWaliAndChild($request);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        ['siswa' => $siswa] = $resolved;

        $periodId = $periodInput ? (int) $periodInput : null;
        $hitungKosong = (string) $request->input('hitung_kosong', 'abaikan');
        $metodeHitung = (string) $request->input('metode_hitung', 'rata');

        $detail = $rekapNilaiService->buildSiswaDetail(
            $siswa,
            $periodId,
            $hitungKosong,
            $metodeHitung
        );

        return $this->successResponse($detail);
    }

    private function resolveWali(Request $request): WaliMurid|JsonResponse
    {
        $wali = $request->user()?->waliMurid;
        if (!$wali) {
            return $this->notFoundResponse('Profil Wali Murid tidak ditemukan untuk akun ini.');
        }

        return $wali;
    }

    private function resolveWaliAndChild(Request $request): array|JsonResponse
    {
        $wali = $this->resolveWali($request);
        if ($wali instanceof JsonResponse) {
            return $wali;
        }

        $anakList = $wali->activeSiswas()
            ->with(['kelas.guru'])
            ->orderBy('nama_siswa')
            ->get();

        if ($anakList->isEmpty()) {
            return $this->notFoundResponse('Belum ada siswa aktif yang terhubung dengan akun Wali Murid ini.');
        }

        $requestedSiswaId = $request->input('siswa_id');
        if ($requestedSiswaId !== null && $requestedSiswaId !== '') {
            $siswa = $anakList->firstWhere('id', (int) $requestedSiswaId);
            if (!$siswa) {
                return $this->forbiddenResponse('Anda tidak memiliki izin untuk memantau nilai siswa tersebut.');
            }
        } else {
            $siswa = $anakList->first();
        }

        return [
            'wali'     => $wali,
            'anakList' => $anakList,
            'siswa'    => $siswa,
        ];
    }
}
