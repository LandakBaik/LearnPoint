<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GuruMapel;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Materi;
use App\Models\PengampuKelas;
use Illuminate\Http\Request;

class MateriController extends Controller
{
    /**
     * SISWA: Menampilkan daftar mapel materi untuk kelas siswa yang sedang login.
     */
    public function siswaIndex(Request $request)
    {
        $siswa = $request->user()?->siswa;
        $activePeriod = \App\Models\AcademicPeriod::current();
        $anggotaKelas = $siswa?->anggotaKelases()
            ?->where('academic_period_id', $activePeriod?->id)
            ->first();
        $kelas = $siswa?->kelas ?? $anggotaKelas?->kelas;
        $kelasId = $kelas?->id;

        if (!$kelasId) {
            return $this->notFoundResponse('Data kelas siswa tidak ditemukan.');
        }

        Materi::sinkronisasiTerjadwal();

        $daftarMapel = Mapel::forSiswa($siswa)->whereHas('pengampuKelases', function ($q) use ($kelasId) {
            $q->currentPeriod()->where('kelas_id', $kelasId);
        })
        ->with(['pengampuKelases' => function ($q) use ($kelasId) {
            $q->currentPeriod()->where('kelas_id', $kelasId)->with([
                'guruMapel.guru',
                'materis' => function ($mq) {
                    $mq->published();
                },
                'quizzes' => function ($qq) {
                    $qq->where('status', 'published');
                },
            ]);
        }])
        ->get()
        ->map(function ($mapel) {
            $materisCount = $mapel->pengampuKelases->flatMap->materis->unique('id')->count();

            $kuisCount = $mapel->pengampuKelases->sum(function ($pk) {
                return $pk->quizzes->count();
            });

            $guruPengampu = $mapel->pengampuKelases->map(function ($pk) {
                return $pk->guruMapel?->guru?->nama;
            })->filter()->unique()->values();

            return [
                'id' => $mapel->id,
                'nama_mapel' => $mapel->nama_mapel,
                'asset' => (int) ($mapel->asset ?? 0),
                'total_materi' => $materisCount,
                'total_kuis' => $kuisCount,
                'guru' => $guruPengampu,
            ];
        });

        return $this->successResponse($daftarMapel);
    }

    /**
     * SISWA: Menampilkan daftar materi, tugas, dan ujian di dalam suatu mapel untuk siswa.
     */
    public function siswaShow(Request $request, $mapelId)
    {
        $siswa = $request->user()?->siswa;
        $activePeriod = \App\Models\AcademicPeriod::current();
        $anggotaKelas = $siswa?->anggotaKelases()
            ?->with('academicPeriod')
            ->where('academic_period_id', $activePeriod->id)
            ->first();
        $kelas = $siswa?->kelas ?? $anggotaKelas?->kelas;
        $kelasId = $kelas?->id;

        if (!$kelasId) {
            return $this->notFoundResponse('Data kelas siswa tidak ditemukan.');
        }

        Materi::sinkronisasiTerjadwal();

        $tahunAjaran = $anggotaKelas?->academicPeriod?->tahun_ajaran ?? $activePeriod->tahun_ajaran;
        $semester = ucfirst($anggotaKelas?->academicPeriod?->semester ?? $activePeriod->semester);

        $mapel = Mapel::with(['guruMapels.guru', 'pengampuKelases.guruMapel.guru'])->find($mapelId);

        if (!$mapel) {
            return $this->notFoundResponse('Mata pelajaran tidak ditemukan.');
        }

        if (!$mapel->isAccessibleBySiswa($siswa)) {
            return $this->forbiddenResponse('Mata pelajaran ini tidak sesuai dengan agama Anda.');
        }

        $hasMapelInKelas = $mapel->pengampuKelases()->currentPeriod()->where('kelas_id', $kelasId)->exists();
        if (!$hasMapelInKelas) {
            return $this->forbiddenResponse('Mata pelajaran ini tidak tersedia untuk kelas Anda.');
        }

        $materis = Materi::published()
            ->with(['guru', 'guruMapel.guru', 'pengampuKelases.guruMapel.guru'])
            ->whereHas('pengampuKelases', function ($q) use ($kelasId, $mapelId) {
                $q->currentPeriod()
                    ->where('kelas_id', $kelasId)
                    ->whereHas('guruMapel', function ($gq) use ($mapelId) {
                        $gq->where('mapel_id', $mapelId);
                    });
            })
            ->latest()
            ->get()
            ->map(function (Materi $item) {
                $guruNama = $item->guru?->nama
                    ?? $item->guruMapel?->guru?->nama
                    ?? $item->pengampuKelases->first()?->guruMapel?->guru?->nama;

                return [
                    'id' => $item->id,
                    'id_grub_materi' => (string) $item->id,
                    'judul' => $item->judul,
                    'deskripsi' => $item->deskripsi,
                    'url_youtube' => $item->url_youtube,
                    'file_materi' => $item->file_materi,
                    'file_url' => $item->file_materi ? url("/api/file/materi/{$item->id}") : null,
                    'guru' => $guruNama,
                    'created_at' => $item->created_at,
                ];
            });

        // Tugas pada mapel ini
        $tugases = \App\Models\Tugas::with([
            'pengampuKelas.guruMapel.guru',
            'nilais' => function ($q) use ($siswa) {
                if ($siswa) {
                    $q->where('siswa_id', $siswa->id);
                }
            },
        ])
            ->whereHas('pengampuKelas', function ($q) use ($kelasId, $mapelId) {
                $q->currentPeriod()
                    ->where('kelas_id', $kelasId)
                    ->whereHas('guruMapel', fn ($gq) => $gq->where('mapel_id', $mapelId));
            })
            ->latest('deadline')
            ->get()
            ->map(function ($t) {
                $nilai = $t->nilais->first();
                return [
                    'id' => $t->id,
                    'judul' => $t->judul,
                    'deskripsi' => $t->deskripsi,
                    'tipe' => $t->tipe,
                    'deadline' => $t->deadline,
                    'file_url' => $t->file_lampiran ? url("/api/file/tugas/{$t->id}") : null,
                    'guru' => $t->pengampuKelas?->guruMapel?->guru?->nama,
                    'is_submitted' => $nilai !== null,
                    'nilai' => $nilai?->nilai,
                    'status' => $nilai?->status,
                ];
            });

        // Selaraskan statistik banner mobile dengan halaman detail mapel web:
        // hanya nilai tugas yang telah diberikan guru yang dihitung.
        $totalTugas = $tugases->count();
        $tugasSelesai = $tugases->where('is_submitted', true)->count();
        $nilaiTugasDinilai = $tugases
            ->pluck('nilai')
            ->filter(fn ($nilai) => $nilai !== null)
            ->map(fn ($nilai) => (float) $nilai);
        $jumlahTugasDinilai = $nilaiTugasDinilai->count();

        // Ujian pada mapel ini (selaras dengan UjianController@siswaIndex)
        $siswaId = $siswa?->id;
        $ujians = \App\Models\Ujian::with([
            'pengampuKelas.guruMapel.guru',
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'seleksiUjians' => function ($q) use ($siswaId) {
                if ($siswaId) {
                    $q->where('siswa_id', $siswaId);
                }
            },
            'seleksiUjians.nilais',
        ])
            ->withCount('soals')
            ->whereIn('status', ['scheduled', 'published', 'completed'])
            ->whereHas('pengampuKelas', function ($q) use ($kelasId, $mapelId) {
                $q->currentPeriod()
                    ->where('kelas_id', $kelasId)
                    ->whereHas('guruMapel', fn ($gq) => $gq->where('mapel_id', $mapelId));
            })
            ->latest('waktu_mulai')
            ->get()
            ->filter(function ($u) use ($siswaId) {
                $pesertaKhusus = is_array($u->peserta_khusus)
                    ? array_map('intval', $u->peserta_khusus)
                    : [];

                if (in_array($u->jenis_ujian, ['remidi', 'susulan'], true) || !empty($pesertaKhusus)) {
                    return $siswaId && in_array((int) $siswaId, $pesertaKhusus, true);
                }

                return true;
            })
            ->values()
            ->map(function ($u) use ($mapel, $kelas) {
                $u->sinkronisasiStatus();
                $sesi = $u->seleksiUjians->first();
                $nilai = $sesi?->nilais?->first();
                $sudahDikerjakan = $nilai !== null || ($sesi && $sesi->status === 'selesai');
                $skorTampil = $nilai?->nilai ?? ($sesi && $sesi->status === 'selesai' ? $sesi->nilai_akhir : null);

                return [
                    'id' => $u->id,
                    'judul' => $u->judul,
                    'kisi_kisi' => $u->kisi_kisi,
                    'jenis_ujian' => $u->jenis_ujian ?? 'reguler',
                    'durasi_menit' => (int) ($u->durasi_menit ?? 60),
                    'total_soal' => (int) ($u->soals_count ?? 0),
                    'kkm' => (float) ($u->kkm ?? 75),
                    'tampilkan_nilai' => (bool) $u->tampilkan_nilai,
                    'sesi' => (int) ($u->sesi ?? 1),
                    'status' => $u->status,
                    'status_label' => $u->status_label,
                    'waktu_mulai' => $u->waktu_mulai?->toIso8601String(),
                    'waktu_mulai_sesi' => $u->waktu_mulai_sesi?->toIso8601String(),
                    'deadline' => $u->deadline?->toIso8601String(),
                    'mapel' => $u->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? $mapel->nama_mapel,
                    'kelas' => $u->pengampuKelas?->kelas?->nama_kelas ?? $kelas?->nama_kelas,
                    'guru' => $u->pengampuKelas?->guruMapel?->guru?->nama,
                    'sudah_mulai' => $sesi !== null,
                    'sudah_dikerjakan' => $sudahDikerjakan,
                    'status_sesi' => $sesi?->status,
                    'waktu_selesai' => $sesi?->waktu_selesai,
                    'nilai' => $u->tampilkan_nilai ? $skorTampil : null,
                    'nilai_siswa' => $u->tampilkan_nilai ? $skorTampil : null,
                ];
            });

        return $this->successResponse([
            'mapel' => [
                'id' => $mapel->id,
                'nama_mapel' => $mapel->nama_mapel,
                'tipe_mapel' => $mapel->tipe_mapel,
                'asset' => (int) ($mapel->asset ?? 0),
                'nama_kelas' => $kelas?->nama_kelas,
                'tingkatan' => $kelas?->tingkatan,
                'semester' => $semester,
                'tahun_ajaran' => $tahunAjaran,
            ],
            'materis' => $materis,
            'tugases' => $tugases,
            'ujians' => $ujians,
            'statistik_tugas' => [
                'total_tugas' => $totalTugas,
                'tugas_selesai' => $tugasSelesai,
                'persen_tugas' => $totalTugas > 0
                    ? (int) round(($tugasSelesai / $totalTugas) * 100)
                    : 0,
                'jumlah_tugas_dinilai' => $jumlahTugasDinilai,
                'rata_rata_nilai_tugas' => $jumlahTugasDinilai > 0
                    ? round($nilaiTugasDinilai->avg(), 1)
                    : null,
            ],
        ]);
    }
}
