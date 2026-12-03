<?php

namespace App\Http\Controllers;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Siswa;
use App\Models\Tugas;
use App\Models\Quiz;
use App\Models\Ujian;
use App\Models\Materi;
use App\Models\Nilai;
use App\Models\SeleksiUjian;
use App\Models\User;
use App\Services\RekapNilaiService;
use App\Services\MonitoringGuruService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    /**
     * Redirect ke dashboard sesuai role user yang login.
     */
    public function index()
    {
        $role = Auth::user()->role;

        return match ($role) {
            'operator', 'admin' => redirect()->route('admin.dashboard'),
            'guru' => redirect()->route('guru.dashboard'),
            'siswa' => redirect()->route('siswa.dashboard'),
            'kepala_sekolah' => redirect()->route('kepala_sekolah.dashboard'),
            default => redirect()->route('login'),
        };
    }

    /**
     * Halaman Dashboard Admin / Operator.
     */
    public function operatorDashboard()
    {
        $user = Auth::user();
        if (!in_array($user->role, ['operator', 'admin'])) {
            return redirect()->route('dashboard');
        }

        $totalSiswa = Siswa::where(fn($q) => $q->where('status', 'aktif')->orWhereNull('status'))->count();
        $totalGuru = Guru::where(fn($q) => $q->where('status', 'aktif')->orWhereNull('status'))->count();
        $totalKelas = Kelas::count();
        $totalMapel = Mapel::count();

        // Data Chart 1: Komposisi Pengguna Berdasarkan Peran (Pie Chart)
        $userRoleCounts = [
            'siswa'          => User::where('role', 'siswa')->count(),
            'guru'           => User::where('role', 'guru')->count(),
            'operator'       => User::where('role', 'operator')->count(),
            'kepala_sekolah' => User::where('role', 'kepala_sekolah')->count(),
        ];

        // Data Chart 2: Perbandingan Siswa Laki-laki dan Perempuan per Tingkatan (Bar Chart)
        $tingkatans = Kelas::select('tingkatan')
            ->distinct()
            ->orderBy('tingkatan', 'asc')
            ->pluck('tingkatan');

        $tingkatanLabels = [];
        $siswaLakiPerTingkat = [];
        $siswaPerempuanPerTingkat = [];

        foreach ($tingkatans as $tingkat) {
            $tingkatanLabels[] = 'Tingkat ' . $tingkat;

            $baseQuery = fn() => Siswa::where(fn($sq) => $sq->where('status', 'aktif')->orWhereNull('status'))
                ->whereHas('kelas', function ($q) use ($tingkat) {
                    $q->where('tingkatan', $tingkat);
                });

            $siswaLakiPerTingkat[] = $baseQuery()->where('jenis_kelamin', 'L')->count();
            $siswaPerempuanPerTingkat[] = $baseQuery()->where('jenis_kelamin', 'P')->count();
        }

        if (empty($tingkatanLabels)) {
            $tingkatanLabels = ['Tingkat 7', 'Tingkat 8', 'Tingkat 9'];
            $siswaLakiPerTingkat = [0, 0, 0];
            $siswaPerempuanPerTingkat = [0, 0, 0];
        }

        return view('admin.dashboard', compact(
            'totalSiswa',
            'totalGuru',
            'totalKelas',
            'totalMapel',
            'userRoleCounts',
            'tingkatanLabels',
            'siswaLakiPerTingkat',
            'siswaPerempuanPerTingkat'
        ));
    }

    /**
     * Halaman Dashboard Guru.
     */
    public function guruDashboard()
    {
        $user = Auth::user();
        if ($user->role !== 'guru') {
            return redirect()->route('dashboard');
        }

        $guru = $user->guru;
        $totalSiswa = Siswa::where(fn($q) => $q->where('status', 'aktif')->orWhereNull('status'))->count();
        $totalKelas = Kelas::count();
        $totalMapel = Mapel::count();

        $totalKelasDiajar = $guru
            ? $guru->pengampuKelases()->currentPeriod()->distinct('kelas_id')->count('kelas_id')
            : 0;
        if ($totalKelasDiajar === 0 && $guru && $guru->kelas) {
            $totalKelasDiajar = 1;
        }
        $totalMapelDiampu = $guru
            ? $guru->guruMapels()->whereHas('pengampuKelases', fn($q) => $q->currentPeriod())->count()
            : 0;
        $totalMateri = $guru ? Materi::whereHas('pengampuKelases', function ($pk) use ($guru) {
            $pk->currentPeriod()->whereHas('guruMapel', fn($gm) => $gm->where('guru_id', $guru->id));
        })->count() : 0;
        $totalTugas = $guru ? Tugas::whereHas('pengampuKelas', function ($pk) use ($guru) {
            $pk->currentPeriod()->whereHas('guruMapel', fn($gm) => $gm->where('guru_id', $guru->id));
        })->count() : 0;
        $totalKuis = $guru ? Quiz::whereHas('pengampuKelas', function ($pk) use ($guru) {
            $pk->currentPeriod()->whereHas('guruMapel', fn($gm) => $gm->where('guru_id', $guru->id));
        })->count() : 0;
        $totalUjian = $guru ? Ujian::whereHas('pengampuKelas', function ($pk) use ($guru) {
            $pk->currentPeriod()->whereHas('guruMapel', fn($gm) => $gm->where('guru_id', $guru->id));
        })->count() : 0;

        // Data Jadwal Mengajar & Mapel Guru (periode aktif)
        $guruMapels = $guru ? $guru->guruMapels()
            ->where(fn($q) => $q->whereHas('pengampuKelases', fn($pk) => $pk->currentPeriod())->orWhereNotNull('jadwal'))
            ->with([
                'mapel',
                'pengampuKelases' => fn($pk) => $pk->currentPeriod()->with('kelas'),
            ])
            ->get() : collect();
        $jadwalUrl = $guru?->jadwal_url;

        // Data Perlu Ditindaklanjuti (Pengumpulan Tugas yang Belum Dinilai pada periode aktif)
        $perluDinilaiTugases = collect();
        $perluDinilaiCount = 0;
        if ($guru) {
            $perluDinilaiTugases = Nilai::with(['siswa', 'tugas.pengampuKelas.kelas', 'tugas.pengampuKelas.guruMapel.mapel'])
                ->whereNull('nilai')
                ->whereNotNull('tugas_id')
                ->whereHas('tugas.pengampuKelas', fn($pk) => $pk->currentPeriod()->whereHas('guruMapel', fn($q) => $q->where('guru_id', $guru->id)))
                ->latest()
                ->take(5)
                ->get();

            $perluDinilaiCount = Nilai::whereNull('nilai')
                ->whereNotNull('tugas_id')
                ->whereHas('tugas.pengampuKelas', fn($pk) => $pk->currentPeriod()->whereHas('guruMapel', fn($q) => $q->where('guru_id', $guru->id)))
                ->count();
        }

        // Data Aktivitas Pembelajaran Terbaru (Materi, Tugas, Kuis yang Dibuat pada periode aktif)
        $aktivitasTerbaru = collect();
        if ($guru) {
            $materis = Materi::whereHas('pengampuKelases', function ($pk) use ($guru) {
                $pk->currentPeriod()->whereHas('guruMapel', fn($gm) => $gm->where('guru_id', $guru->id));
            })
                ->with([
                    'guruMapel.mapel',
                    'pengampuKelases' => fn($pk) => $pk->currentPeriod()->with(['guruMapel.mapel', 'kelas']),
                ])
                ->latest()
                ->take(4)
                ->get()
                ->map(function (Materi $m) {
                    $kelasNames = $m->pengampuKelases->map(fn($pk) => $pk->kelas?->nama_kelas)
                        ->filter()
                        ->unique()
                        ->sort()
                        ->implode(', ');
                    $mapelNama = $m->guruMapel?->mapel?->nama_mapel
                        ?? $m->pengampuKelases->first()?->guruMapel?->mapel?->nama_mapel
                        ?? 'Mata Pelajaran';

                    return [
                        'tipe' => 'Materi',
                        'judul' => $m->judul,
                        'kategori' => 'Modul Ajar',
                        'mapel' => $mapelNama,
                        'kelas' => $kelasNames !== '' ? $kelasNames : '-',
                        'waktu' => $m->created_at,
                        'status' => $m->status_label,
                        'url' => route('guru.materi'),
                    ];
                })
                ->values();

            $tugases = Tugas::whereHas('pengampuKelas', fn($pk) => $pk->currentPeriod()->whereHas('guruMapel', fn($q) => $q->where('guru_id', $guru->id)))
                ->with(['pengampuKelas.guruMapel.mapel', 'pengampuKelas.kelas'])
                ->latest()
                ->take(4)
                ->get()
                ->map(fn($t) => [
                    'tipe' => 'Tugas',
                    'judul' => $t->judul,
                    'kategori' => 'Penugasan Siswa',
                    'mapel' => $t->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran',
                    'kelas' => $t->pengampuKelas?->kelas?->nama_kelas ?? '-',
                    'waktu' => $t->created_at,
                    'status' => \Carbon\Carbon::parse($t->deadline)->isFuture() ? 'Berlangsung' : 'Selesai',
                    'url' => route('guru.tugas.show', $t->id),
                ]);

            $quizzes = Quiz::whereHas('pengampuKelas', fn($pk) => $pk->currentPeriod()->whereHas('guruMapel', fn($q) => $q->where('guru_id', $guru->id)))
                ->with(['pengampuKelas.guruMapel.mapel', 'pengampuKelas.kelas'])
                ->latest()
                ->take(4)
                ->get()
                ->map(fn($q) => [
                    'tipe' => 'Kuis',
                    'judul' => $q->judul,
                    'kategori' => 'Evaluasi Interaktif',
                    'mapel' => $q->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran',
                    'kelas' => $q->pengampuKelas?->kelas?->nama_kelas ?? '-',
                    'waktu' => $q->created_at,
                    'status' => $q->status === 'published' ? 'Aktif' : 'Draft',
                    'url' => route('guru.kuis.show', $q->id),
                ]);

            $aktivitasTerbaru = $materis->concat($tugases)->concat($quizzes)
                ->sortByDesc('waktu')
                ->take(5)
                ->values();
        }

        return view('guru.dashboard', compact(
            'user',
            'guru',
            'totalSiswa',
            'totalKelas',
            'totalMapel',
            'totalKelasDiajar',
            'totalMapelDiampu',
            'totalMateri',
            'totalTugas',
            'totalKuis',
            'totalUjian',
            'guruMapels',
            'jadwalUrl',
            'perluDinilaiTugases',
            'perluDinilaiCount',
            'aktivitasTerbaru'
        ));
    }

    /**
     * Halaman Dashboard Siswa.
     */
    public function siswaDashboard(Request $request, RekapNilaiService $rekapNilaiService)
    {
        $user = Auth::user();
        if ($user->role !== 'siswa') {
            return redirect()->route('dashboard');
        }

        if (in_array(request('tab'), ['kuiz', 'kuis'])) {
            return redirect()->route('siswa.kuis');
        }

        $siswa = $user->siswa;
        $activePeriod = \App\Models\AcademicPeriod::current();
        $anggotaKelas = $siswa?->anggotaKelases()?->with('academicPeriod')
            ?->where('academic_period_id', $activePeriod->id)
            ->first();
        $kelas = $siswa?->kelas ?? $anggotaKelas?->kelas;
        $kelasId = $kelas?->id;
        $tahunAjaran = $anggotaKelas?->academicPeriod?->tahun_ajaran ?? $activePeriod->tahun_ajaran;
        $semester = ucfirst($anggotaKelas?->academicPeriod?->semester ?? $activePeriod->semester);

        // Ambil daftar mapel beserta relasi guru khusus untuk kelas siswa (periode aktif)
        if ($kelasId) {
            Materi::sinkronisasiTerjadwal();

            $daftarMapel = Mapel::forSiswa($siswa)->whereHas('pengampuKelases', function ($query) use ($kelasId, $activePeriod) {
                $query->currentPeriod($activePeriod->id)->where('kelas_id', $kelasId);
            })->with(['pengampuKelases' => function ($query) use ($kelasId, $activePeriod) {
                $query->currentPeriod($activePeriod->id)->where('kelas_id', $kelasId)->with([
                    'guruMapel.guru',
                    'materis' => fn($mq) => $mq->published(),
                    'tugases',
                    'ujians',
                ]);
            }])->get();
        } else {
            $daftarMapel = collect();
        }

        // Hitung total mapel sesuai kelas siswa
        $totalMapel = $daftarMapel->count();

        // Tugas terbaru
        $siswaId = $siswa?->id;

        $tugasTerbaru = null;

        if ($siswaId && $kelasId) {
            $tugasTerbaru = Tugas::whereHas('pengampuKelas', function ($q) use ($kelasId, $siswa) {
                $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa);
            })
                ->whereDoesntHave('nilais', function ($q) use ($siswaId) {
                    $q->where('siswa_id', $siswaId);
                })
                ->where('deadline', '>=', now())
                ->orderBy('deadline', 'asc')
                ->first();

            if (!$tugasTerbaru) {
                $tugasTerbaru = Tugas::whereHas('pengampuKelas', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
                    ->whereDoesntHave('nilais', function ($q) use ($siswaId) {
                        $q->where('siswa_id', $siswaId);
                    })
                    ->latest()
                    ->first();
            }
        }

        // Materi terbaru (hanya yang sudah terbit)
        $materiTerbaru = $kelasId
            ? Materi::published()
            ->whereHas('pengampuKelases', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
            ->with(['guruMapel.mapel', 'pengampuKelases.guruMapel.mapel'])
            ->latest()
            ->first()
            : null;

        // Hitung badge counts (selaras dengan API Dashboard)
        $tugasMenantiCount = $kelasId ? Tugas::whereHas('pengampuKelas', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
            ->whereDoesntHave('nilais', fn($q) => $q->where('siswa_id', $siswaId))
            ->where('deadline', '>=', now())
            ->count() : 0;
        $quizCount         = $kelasId ? Quiz::whereHas('pengampuKelas', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))->where('status', 'published')->count() : 0;
        $ujianCount        = $kelasId ? Ujian::whereHas('pengampuKelas', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
            ->whereIn('status', ['published', 'scheduled', 'completed'])
            ->where(function ($q) use ($siswaId) {
                $q->where('jenis_ujian', 'reguler')
                    ->orWhereNull('jenis_ujian')
                    ->orWhere(function ($sq) use ($siswaId) {
                        $sq->whereIn('jenis_ujian', ['remidi', 'susulan'])
                            ->whereJsonContains('peserta_khusus', (int) $siswaId);
                    });
            })
            ->count() : 0;

        // Quizzes Dipublikasikan untuk Kelas Siswa
        $quizzes = $kelasId
            ? Quiz::whereHas('pengampuKelas', fn($q) => $q->currentPeriod()->where('kelas_id', $kelasId)->forSiswa($siswa))
            ->where('status', 'published')
            ->with([
                'pengampuKelas.guruMapel.mapel',
                'pengampuKelas.guruMapel.guru',
                'nilais' => fn($q) => $q->where('siswa_id', $siswa?->id),
            ])
            ->withCount('soals')
            ->latest()
            ->take(6)
            ->get()
            : collect();

        $unreadNotifCount = $user->unreadNotifikasiCount();

        // =========================================================
        // STATISTIK SISWA (DATA RIIL & DINAMIS)
        // =========================================================
        $statistikPeriodIds = $siswa
            ? $siswa->anggotaKelases()->pluck('academic_period_id')->filter()->unique()->all()
            : [];
        if ($activePeriod?->id && !in_array($activePeriod->id, $statistikPeriodIds, true)) {
            $statistikPeriodIds[] = $activePeriod->id;
        }

        $statistikPeriods = !empty($statistikPeriodIds)
            ? \App\Models\AcademicPeriod::whereIn('id', $statistikPeriodIds)
            ->orderByDesc('tahun_ajaran')
            ->orderByRaw("CASE WHEN semester = 'genap' THEN 2 ELSE 1 END DESC")
            ->get()
            : collect([$activePeriod])->filter();

        $requestedPeriodId = $request->filled('period_id') ? (int) $request->input('period_id') : null;
        $selectedStatistikPeriod = ($requestedPeriodId ? $statistikPeriods->firstWhere('id', $requestedPeriodId) : null)
            ?? $activePeriod;

        $statistikKelasId = null;
        if ($siswa && $selectedStatistikPeriod) {
            if ($selectedStatistikPeriod->id === $activePeriod?->id) {
                $statistikKelasId = $kelasId;
            } else {
                $statistikKelasId = $siswa->anggotaKelases()
                    ->where('academic_period_id', $selectedStatistikPeriod->id)
                    ->value('kelas_id');
            }
        }

        $statistik = $rekapNilaiService->buildSiswaStatistik($siswa, $statistikKelasId, $selectedStatistikPeriod);

        $rataRataSemua     = $statistik['rata_rata_semua'];
        $rataRataTugas     = $statistik['rata_rata_tugas'];
        $rataRataQuiz      = $statistik['rata_rata_quiz'];
        $rataRataUjian     = $statistik['rata_rata_ujian'];
        $kategoriNilai     = $statistik['kategori_nilai'];
        $donutDegree       = $statistik['donut_degree'];
        $listNilaiMapel    = $statistik['list_nilai_mapel'];
        $perkembanganNilai = $statistik['perkembangan_nilai'];

        return view('siswa.dashboard', compact(
            'siswa',
            'kelas',
            'tahunAjaran',
            'semester',
            'totalMapel',
            'daftarMapel',
            'tugasTerbaru',
            'materiTerbaru',
            'tugasMenantiCount',
            'quizCount',
            'ujianCount',
            'quizzes',
            'unreadNotifCount',
            'statistik',
            'statistikPeriods',
            'selectedStatistikPeriod',
            'rataRataSemua',
            'rataRataTugas',
            'rataRataQuiz',
            'rataRataUjian',
            'kategoriNilai',
            'donutDegree',
            'listNilaiMapel',
            'perkembanganNilai'
        ));
    }


    /**
     * Halaman Dashboard Kepala Sekolah.
     */
    public function kepalaSekolahDashboard(
        RekapNilaiService $rekapNilaiService,
        MonitoringGuruService $monitoringGuruService
    ) {
        $user = Auth::user();

        if (!$user || $user->role !== 'kepala_sekolah') {
            return redirect()->route('dashboard');
        }

        // 1. STATISTIK UMUM SEKOLAH
        // ==========================================
        $totalSiswa = Siswa::where(function ($q) {
            $q->where('status', 'aktif')
                ->orWhereNull('status');
        })->count();

        $totalGuru = Guru::where(function ($q) {
            $q->where('status', 'aktif')
                ->orWhereNull('status');
        })->count();

        $totalKelas = Kelas::count();
        $totalMapel = Mapel::count();

        // 2. REKAP AKADEMIK PER TINGKATAN
        $daftarTingkatan = Kelas::query()
            ->whereNotNull('tingkatan')
            ->distinct()
            ->orderBy('tingkatan')
            ->pluck('tingkatan');

        $rekapPerTingkatan = collect();
        $rekapPerKelas = collect();

        $jumlahSiswaDinilai = 0;
        $jumlahTuntas = 0;
        $jumlahBelumTuntas = 0;
        $jumlahBelumAdaNilai = 0;
        $totalNilaiBerbobot = 0;

        foreach ($daftarTingkatan as $tingkatan) {
            $rekapAkademik = $rekapNilaiService->buildAdminRekap([
                'tingkatan' => (string) $tingkatan,
                'mode' => 'ringkasan',
                'hitung_kosong' => 'abaikan',
                'metode_hitung' => 'rata',
            ]);

            $summary = $rekapAkademik['summary'] ?? [];

            $siswaDinilai = (int) ($summary['siswa_dinilai'] ?? 0);
            $rataNilai = (float) ($summary['rata_keseluruhan'] ?? 0);

            // Data diagram rata-rata nilai per tingkatan
            $rekapPerTingkatan->push([
                'tingkatan' => (string) $tingkatan,
                'label' => match ((string) $tingkatan) {
                    '7' => 'VII',
                    '8' => 'VIII',
                    '9' => 'IX',
                    default => (string) $tingkatan,
                },
                'rata_nilai' => $siswaDinilai > 0 ? $rataNilai : null,
                'siswa_dinilai' => $siswaDinilai,
            ]);

            // Gabungkan data kelas dari seluruh tingkatan
            $rekapPerKelas = $rekapPerKelas->merge(
                collect($rekapAkademik['rekapPerKelas'] ?? [])
            );

            // Akumulasi ringkasan akademik
            $jumlahSiswaDinilai += $siswaDinilai;
            $jumlahTuntas += (int) ($summary['jumlah_tuntas'] ?? 0);
            $jumlahBelumTuntas += (int) ($summary['jumlah_belum_tuntas'] ?? 0);
            $jumlahBelumAdaNilai += (int) ($summary['jumlah_belum_ada'] ?? 0);

            $totalNilaiBerbobot += $rataNilai * $siswaDinilai;
        }

        // Rata-rata seluruh tingkatan berdasarkan jumlah siswa yang dinilai
        $rataRataSekolah = $jumlahSiswaDinilai > 0
            ? $totalNilaiBerbobot / $jumlahSiswaDinilai
            : 0;

        // Persentase ketuntasan hanya dari siswa yang sudah memiliki nilai
        $totalSiswaSudahDinilai = $jumlahTuntas + $jumlahBelumTuntas;

        $persenTuntas = $totalSiswaSudahDinilai > 0
            ? ($jumlahTuntas / $totalSiswaSudahDinilai) * 100
            : 0;

        // Urutkan data kelas
        $rekapPerKelas = $rekapPerKelas
            ->sortBy('nama_kelas')
            ->values();

        // 3. MONITORING AKTIVITAS GURU
        $monitoringGuru = $monitoringGuruService->buildAdminMonitoring();

        $monitoringGuruSummary = $monitoringGuru['summary'] ?? [];

        $monitoringGuruRows = collect($monitoringGuru['rows'] ?? [])
            ->take(10)
            ->values();

        $periodeMonitoringGuru = $monitoringGuru['selectedPeriod'] ?? null;

        return view('kepala_sekolah.dashboard', compact(
            'totalSiswa',
            'totalGuru',
            'totalKelas',
            'totalMapel',
            'rataRataSekolah',
            'jumlahSiswaDinilai',
            'jumlahTuntas',
            'jumlahBelumTuntas',
            'jumlahBelumAdaNilai',
            'persenTuntas',
            'rekapPerKelas',
            'rekapPerTingkatan',
            'monitoringGuruSummary',
            'monitoringGuruRows',
            'periodeMonitoringGuru'
        ));
    }
}
