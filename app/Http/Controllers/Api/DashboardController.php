<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Materi;
use App\Models\Nilai;
use App\Models\Quiz;
use App\Models\Siswa;
use App\Models\Tugas;
use App\Models\Ujian;
use App\Services\RekapNilaiService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Dashboard Data untuk Guru.
     */
    public function guruDashboard(Request $request)
    {
        $user = $request->user();
        $guru = $user->guru;

        if (!$guru) {
            return $this->notFoundResponse('Profil Guru tidak ditemukan untuk akun ini.');
        }

        $guruId = $guru->id;
        $activePeriod = AcademicPeriod::current();

        $totalSiswa = Siswa::where(function ($q) {
            $q->where('status', 'aktif')->orWhereNull('status');
        })->count();
        $totalKelas = Kelas::count();
        $totalMapel = Mapel::count();

        $totalKelasDiajar = $guru->pengampuKelases()->currentPeriod()->distinct('kelas_id')->count('kelas_id');
        if ($totalKelasDiajar === 0 && $guru->kelas) {
            $totalKelasDiajar = 1;
        }

        $totalMapelDiampu = $guru->guruMapels()
            ->whereHas('pengampuKelases', fn ($q) => $q->currentPeriod())
            ->count();

        $totalMateri = Materi::where(function ($q) use ($guruId) {
            $q->whereHas('pengampuKelases', function ($pk) use ($guruId) {
                $pk->currentPeriod()->whereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
            })->orWhere(function ($draft) use ($guruId) {
                $draft->whereDoesntHave('pengampuKelases')
                    ->where(function ($owner) use ($guruId) {
                        $owner->where('guru_id', $guruId)
                            ->orWhereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
                    });
            });
        })->count();

        $totalTugas = Tugas::whereHas('pengampuKelas', function ($q) use ($guruId) {
            $q->currentPeriod()->whereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
        })->count();

        $totalKuis = Quiz::whereHas('pengampuKelas', function ($q) use ($guruId) {
            $q->currentPeriod()->whereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
        })->count();

        $totalUjian = Ujian::whereHas('pengampuKelas', function ($q) use ($guruId) {
            $q->currentPeriod()->whereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
        })->count();

        // Data Mata Pelajaran dan Kelas yang Diampu pada Periode Aktif
        $guruMapels = $guru->guruMapels()
            ->whereHas('pengampuKelases', fn ($q) => $q->currentPeriod())
            ->with(['mapel', 'pengampuKelases' => fn ($q) => $q->currentPeriod()->with('kelas')])
            ->get()
            ->map(function ($gm) {
                return [
                    'guru_mapel_id' => $gm->id,
                    'mapel_id'      => $gm->mapel?->id,
                    'nama_mapel'    => $gm->mapel?->nama_mapel,
                    'kode_mapel'    => $gm->mapel?->kode_mapel,
                    'kelases'       => $gm->pengampuKelases->map(function ($pk) {
                        return [
                            'pengampu_kelas_id' => $pk->id,
                            'kelas_id'          => $pk->kelas?->id,
                            'nama_kelas'        => $pk->kelas?->nama_kelas,
                            'tingkatan'         => $pk->kelas?->tingkatan,
                        ];
                    }),
                ];
            });

        // Pengumpulan Tugas yang Belum Dinilai (Perlu Tindakan) pada Periode Aktif
        $perluDinilaiQuery = Nilai::whereNull('nilai')
            ->whereNotNull('tugas_id')
            ->whereHas('tugas.pengampuKelas', function ($q) use ($guruId) {
                $q->currentPeriod()->whereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
            });

        $perluDinilaiTugases = (clone $perluDinilaiQuery)
            ->with(['siswa', 'tugas.pengampuKelas.kelas', 'tugas.pengampuKelas.guruMapel.mapel'])
            ->latest()
            ->take(5)
            ->get()
            ->map(function ($item) {
                return [
                    'id'               => $item->id,
                    'tugas_id'         => $item->tugas_id,
                    'judul_tugas'      => $item->tugas?->judul,
                    'mapel'            => $item->tugas?->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                    'nama_kelas'       => $item->tugas?->pengampuKelas?->kelas?->nama_kelas,
                    'siswa'            => [
                        'id'   => $item->siswa?->id,
                        'nama' => $item->siswa?->nama_siswa,
                        'nis'  => $item->siswa?->nis,
                    ],
                    'file_jawaban_url' => $item->file_jawaban ? url("/api/file/jawaban/{$item->id}") : null,
                    'submitted_at'     => $item->created_at,
                ];
            });

        $perluDinilaiCount = (clone $perluDinilaiQuery)->count();

        // Aktivitas Pembelajaran Terbaru Milik Guru (Periode Aktif)
        $materis = Materi::where(function ($q) use ($guruId) {
            $q->whereHas('pengampuKelases', function ($pk) use ($guruId) {
                $pk->currentPeriod()->whereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
            })->orWhere(function ($draft) use ($guruId) {
                $draft->whereDoesntHave('pengampuKelases')
                    ->where(function ($owner) use ($guruId) {
                        $owner->where('guru_id', $guruId)
                            ->orWhereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
                    });
            });
        })
            ->with([
                'guruMapel.mapel',
                'pengampuKelases' => fn ($q) => $q->currentPeriod()->with(['guruMapel.mapel', 'kelas']),
            ])
            ->latest()
            ->take(4)
            ->get()
            ->map(function (Materi $m) {
                $kelasNames = $m->pengampuKelases->map(fn ($pk) => $pk->kelas?->nama_kelas)
                    ->filter()
                    ->unique()
                    ->sort()
                    ->implode(', ');
                $mapelNama = $m->guruMapel?->mapel?->nama_mapel
                    ?? $m->pengampuKelases->first()?->guruMapel?->mapel?->nama_mapel
                    ?? 'Mata Pelajaran';

                return [
                    'id'             => $m->id,
                    'id_grub_materi' => (string) $m->id,
                    'tipe'           => 'Materi',
                    'judul'          => $m->judul,
                    'kategori'       => 'Modul Ajar',
                    'mapel'          => $mapelNama,
                    'kelas'          => $kelasNames !== '' ? $kelasNames : '-',
                    'waktu'          => $m->created_at,
                    'status'         => $m->status_label,
                ];
            })
            ->values();

        $tugases = Tugas::whereHas('pengampuKelas', function ($q) use ($guruId) {
            $q->currentPeriod()->whereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
        })
            ->with(['pengampuKelas.guruMapel.mapel', 'pengampuKelas.kelas'])
            ->latest()
            ->take(4)
            ->get()
            ->map(fn($t) => [
                'id'       => $t->id,
                'tipe'     => 'Tugas',
                'judul'    => $t->judul,
                'kategori' => 'Penugasan Siswa',
                'mapel'    => $t->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran',
                'kelas'    => $t->pengampuKelas?->kelas?->nama_kelas ?? '-',
                'waktu'    => $t->created_at,
                'status'   => Carbon::parse($t->deadline)->isFuture() ? 'Berlangsung' : 'Selesai',
            ]);

        $quizzes = Quiz::whereHas('pengampuKelas', function ($q) use ($guruId) {
            $q->currentPeriod()->whereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
        })
            ->with(['pengampuKelas.guruMapel.mapel', 'pengampuKelas.kelas'])
            ->latest()
            ->take(4)
            ->get()
            ->map(fn($q) => [
                'id'       => $q->id,
                'tipe'     => 'Kuis',
                'judul'    => $q->judul,
                'kategori' => 'Evaluasi Interaktif',
                'mapel'    => $q->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran',
                'kelas'    => $q->pengampuKelas?->kelas?->nama_kelas ?? '-',
                'waktu'    => $q->created_at,
                'status'   => $q->status === 'published' ? 'Aktif' : 'Draft',
            ]);

        $aktivitasTerbaru = $materis->concat($tugases)->concat($quizzes)
            ->sortByDesc('waktu')
            ->take(5)
            ->values();

        return $this->successResponse([
            'user' => [
                'id'       => $user->id,
                'name'     => $user->name,
                'username' => $user->username,
                'email'    => $user->email,
                'role'     => $user->role,
            ],
            'guru' => [
                'id'                 => $guru->id,
                'nama'               => $guru->nama,
                'nip'                => $guru->nip,
                'status_kepegawaian' => $guru->status_kepegawaian ?? Guru::STATUS_PEGAWAI_TETAP,
                'jenis_kelamin'      => $guru->jenis_kelamin,
                'nomor_telepon'      => $guru->nomor_telepon,
                'jadwal_url'         => $guru->jadwal_url,
            ],
            'akademik' => [
                'id'           => $activePeriod?->id,
                'tahun_ajaran' => $activePeriod?->tahun_ajaran,
                'semester'     => $activePeriod ? ucfirst($activePeriod->semester) : null,
            ],
            'statistics' => [
                'total_siswa'        => $totalSiswa,
                'total_kelas'        => $totalKelas,
                'total_mapel'        => $totalMapel,
                'total_kelas_diajar' => $totalKelasDiajar,
                'total_mapel_diampu' => $totalMapelDiampu,
                'total_materi'       => $totalMateri,
                'total_tugas'        => $totalTugas,
                'total_kuis'         => $totalKuis,
                'total_ujian'        => $totalUjian,
                'perlu_dinilai'      => $perluDinilaiCount,
                'unread_notif_count' => $user->unreadNotifikasiCount(),
            ],
            'guru_mapels'           => $guruMapels,
            'perlu_dinilai_tugases' => $perluDinilaiTugases,
            'aktivitas_terbaru'     => $aktivitasTerbaru,
        ]);
    }

    /**
     * Dashboard Data untuk Siswa.
     */
    public function siswaDashboard(Request $request, RekapNilaiService $rekapNilaiService)
    {
        $user = $request->user();
        $siswa = $user->siswa;

        if (!$siswa) {
            return $this->notFoundResponse('Profil Siswa tidak ditemukan untuk akun ini.');
        }

        $activePeriod = \App\Models\AcademicPeriod::current();
        $anggotaKelas = $siswa->anggotaKelases()?->with('academicPeriod')
            ?->where('academic_period_id', $activePeriod->id)
            ->first();
        $kelas = $siswa->kelas ?? $anggotaKelas?->kelas;
        $kelasId = $kelas?->id;
        $tahunAjaran = $anggotaKelas?->academicPeriod?->tahun_ajaran ?? $activePeriod->tahun_ajaran;
        $semester = ucfirst($anggotaKelas?->academicPeriod?->semester ?? $activePeriod->semester);

        $totalMapel = $kelasId
            ? Mapel::forSiswa($siswa)
                ->whereHas('pengampuKelases', fn ($q) => $q->currentPeriod()->where('kelas_id', $kelasId))
                ->count()
            : 0;
        $siswaId = $siswa->id;

        // Hitung badge counts
        $tugasMenantiCount = $kelasId ? Tugas::whereHas('pengampuKelas', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
            ->where('deadline', '>=', now())
            ->whereDoesntHave('nilais', fn($q) => $q->where('siswa_id', $siswaId))
            ->count() : 0;

        $quizCount = $kelasId ? Quiz::whereHas('pengampuKelas', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
            ->where('status', 'published')
            ->count() : 0;

        $ujianCount = $kelasId ? Ujian::whereHas('pengampuKelas', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
            ->whereIn('status', ['published', 'scheduled', 'completed'])
            ->where(function ($query) use ($siswaId) {
                $query->where(function ($q) {
                    $q->where('jenis_ujian', 'reguler')->orWhereNull('jenis_ujian');
                })->orWhere(function ($q) use ($siswaId) {
                    $q->whereIn('jenis_ujian', ['remidi', 'susulan'])
                      ->whereJsonContains('peserta_khusus', (int) $siswaId);
                });
            })
            ->count() : 0;

        $unreadNotifCount = $user->unreadNotifikasiCount();

        // Tugas terbaru yang belum diselesaikan
        $tugasTerbaru = null;
        if ($kelasId) {
            $tugas = Tugas::whereHas('pengampuKelas', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
                ->with(['pengampuKelas.guruMapel.mapel', 'pengampuKelas.guruMapel.guru'])
                ->whereDoesntHave('nilais', fn($q) => $q->where('siswa_id', $siswaId))
                ->where('deadline', '>=', now())
                ->orderBy('deadline', 'asc')
                ->first();

            if (!$tugas) {
                $tugas = Tugas::whereHas('pengampuKelas', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
                    ->with(['pengampuKelas.guruMapel.mapel', 'pengampuKelas.guruMapel.guru'])
                    ->whereDoesntHave('nilais', fn($q) => $q->where('siswa_id', $siswaId))
                    ->latest()
                    ->first();
            }

            if ($tugas) {
                $tugasTerbaru = [
                    'id'                 => $tugas->id,
                    'judul'              => $tugas->judul,
                    'deskripsi'          => $tugas->deskripsi,
                    'deadline'           => $tugas->deadline,
                    'mapel'              => $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                    'guru'               => $tugas->pengampuKelas?->guruMapel?->guru?->nama,
                    'is_deadline_passed' => Carbon::parse($tugas->deadline)->isPast(),
                ];
            }
        }

        // Materi terbaru (hanya yang sudah terbit)
        $materiTerbaru = null;
        if ($kelasId) {
            Materi::sinkronisasiTerjadwal();

            $materi = Materi::published()
                ->whereHas('pengampuKelases', fn ($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
                ->with(['guru', 'guruMapel.mapel', 'guruMapel.guru', 'pengampuKelases.guruMapel.mapel', 'pengampuKelases.guruMapel.guru'])
                ->latest()
                ->first();

            if ($materi) {
                $firstPk = $materi->pengampuKelases->firstWhere('kelas_id', $kelasId) ?? $materi->pengampuKelases->first();
                $materiTerbaru = [
                    'id'             => $materi->id,
                    'id_grub_materi' => (string) $materi->id,
                    'judul'          => $materi->judul,
                    'deskripsi'      => $materi->deskripsi,
                    'file_url'       => $materi->file_materi ? url("/api/file/materi/{$materi->id}") : null,
                    'url_youtube'    => $materi->url_youtube,
                    'mapel'          => $materi->guruMapel?->mapel?->nama_mapel ?? $firstPk?->guruMapel?->mapel?->nama_mapel,
                    'guru'           => $materi->guru?->nama ?? $materi->guruMapel?->guru?->nama ?? $firstPk?->guruMapel?->guru?->nama,
                    'created_at'     => $materi->created_at,
                ];
            }
        }

        // Kuis interaktif yang tersedia untuk kelas
        $quizzes = collect();
        if ($kelasId) {
            $quizzes = Quiz::whereHas('pengampuKelas', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
                ->where('status', 'published')
                ->with([
                    'pengampuKelas.guruMapel.mapel',
                    'pengampuKelas.guruMapel.guru',
                    'nilais' => fn($q) => $q->where('siswa_id', $siswaId),
                ])
                ->withCount('soals')
                ->latest()
                ->take(6)
                ->get()
                ->map(function ($q) {
                    $riwayat = $q->nilais->first();
                    return [
                        'id'           => $q->id,
                        'judul'        => $q->judul,
                        'level'        => $q->level,
                        'kesulitan'    => $q->kesulitan,
                        'mapel'        => $q->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                        'guru'         => $q->pengampuKelas?->guruMapel?->guru?->nama,
                        'total_soal'   => $q->soals_count,
                        'is_completed' => $riwayat !== null,
                        'nilai'        => $riwayat?->nilai,
                    ];
                });
        }

        // =========================================================
        // STATISTIK NILAI SISWA (DATA RIIL & DINAMIS)
        // =========================================================
        $statistik = $rekapNilaiService->buildSiswaStatistik($siswa, $kelasId, $activePeriod);

        $rataRataSemua = $statistik['rata_rata_semua'];
        $rataRataTugas = $statistik['rata_rata_tugas'];
        $rataRataQuiz  = $statistik['rata_rata_quiz'];
        $rataRataUjian = $statistik['rata_rata_ujian'];
        $kategoriNilai = $statistik['kategori_nilai'];
        $donutDegree   = $statistik['donut_degree'];

        $listNilaiMapel = array_map(fn ($item) => [
            'mapel_id'   => $item['mapel_id'],
            'nama_mapel' => $item['nama'],
            'kode_mapel' => $item['kode_mapel'],
            'kkm'        => $item['kkm'],
            'nilai'      => $item['nilai'],
            'rata_tugas' => $item['rata_tugas'],
            'rata_kuis'  => $item['rata_kuis'],
            'rata_ujian' => $item['rata_ujian'],
            'tuntas'     => $item['tuntas'],
            'color'      => $item['color'],
        ], $statistik['list_nilai_mapel']);

        // Daftar Guru Pengampu Kelas (Periode Aktif)
        $guruPengampus = collect();
        if ($kelas) {
            $guruPengampus = $kelas->pengampuKelases()
                ->currentPeriod($activePeriod->id)
                ->forSiswa($siswa)
                ->with(['guruMapel.guru', 'guruMapel.mapel'])
                ->get()
                ->map(function ($pk) {
                    return [
                        'pengampu_kelas_id' => $pk->id,
                        'mapel'             => $pk->guruMapel?->mapel?->nama_mapel,
                        'kode_mapel'        => $pk->guruMapel?->mapel?->kode_mapel,
                        'guru'              => $pk->guruMapel?->guru?->nama,
                        'nip'               => $pk->guruMapel?->guru?->nip,
                    ];
                });
        }

        return $this->successResponse([
            'user' => [
                'id'       => $user->id,
                'name'     => $user->name,
                'username' => $user->username,
                'email'    => $user->email,
                'role'     => $user->role,
            ],
            'siswa' => [
                'id'            => $siswa->id,
                'nama_siswa'    => $siswa->nama_siswa,
                'nis'           => $siswa->nis,
                'jenis_kelamin' => $siswa->jenis_kelamin,
                'alamat'        => $siswa->alamat,
            ],
            'kelas' => $kelas ? [
                'id'         => $kelas->id,
                'nama_kelas' => $kelas->nama_kelas,
                'tingkatan'  => $kelas->tingkatan,
                'wali_kelas' => $kelas->guru?->nama,
                'jadwal_url' => $kelas->jadwal_url,
            ] : null,
            'akademik' => [
                'tahun_ajaran' => $tahunAjaran,
                'semester'     => $semester,
            ],
            'statistics' => [
                'total_mapel'         => $totalMapel,
                'tugas_menanti_count' => $tugasMenantiCount,
                'quiz_count'          => $quizCount,
                'ujian_count'         => $ujianCount,
                'unread_notif_count'  => $unreadNotifCount,
            ],
            'evaluasi' => [
                'has_real_data'      => $statistik['has_real_data'],
                'rata_rata_semua'    => $rataRataSemua,
                'kategori_nilai'     => $kategoriNilai,
                'donut_degree'       => $donutDegree,
                'rata_rata_tugas'    => $rataRataTugas,
                'rata_rata_quiz'     => $rataRataQuiz,
                'rata_rata_ujian'    => $rataRataUjian,
                'tugas_dinilai'      => $statistik['tugas_dinilai'],
                'tugas_total'        => $statistik['tugas_total'],
                'kuis_dinilai'       => $statistik['kuis_dinilai'],
                'kuis_total'         => $statistik['kuis_total'],
                'ujian_dinilai'      => $statistik['ujian_dinilai'],
                'ujian_total'        => $statistik['ujian_total'],
                'nilai_mapel'        => $listNilaiMapel,
                'perkembangan_nilai' => $statistik['perkembangan_nilai'],
            ],
            'tugas_terbaru'   => $tugasTerbaru,
            'materi_terbaru'  => $materiTerbaru,
            'kuis_tersedia'   => $quizzes,
            'guru_pengampu'   => $guruPengampus,
        ]);
    }
}
