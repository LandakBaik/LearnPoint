<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\KelasPeriod;
use App\Models\Mapel;
use App\Models\Nilai;
use App\Models\PengampuKelas;
use App\Models\Quiz;
use App\Models\SeleksiUjian;
use App\Models\Siswa;
use App\Models\Tugas;
use App\Models\Ujian;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class RekapNilaiService
{
    /**
     * Hitung batas interval predikat secara proporsional berdasarkan KKM.
     *
     * @return array{kkm: float, c_max: float, b_min: float, b_max: float, a_min: float}
     */
    public static function predikatThreshold(float $kkm = 75.0): array
    {
        $kkm = max(0.0, min(100.0, $kkm));
        $interval = (100.0 - $kkm) / 3.0;
        $bMin = round($kkm + $interval, 2);
        $aMin = round($kkm + ($interval * 2.0), 2);

        return [
            'kkm' => $kkm,
            'b_min' => $bMin,
            'a_min' => $aMin,
        ];
    }

    /**
     * Hitung predikat nilai berdasarkan skor dan KKM secara proporsional.
     * Nilai di bawah KKM selalu mendapat predikat D.
     */
    public static function hitungPredikat(?float $nilai, float $kkm = 75.0): string
    {
        if ($nilai === null) {
            return '-';
        }
        if ($nilai < $kkm) {
            return 'D';
        }
        if ($kkm >= 100.0) {
            return 'A';
        }

        $threshold = self::predikatThreshold($kkm);
        if ($nilai >= $threshold['a_min']) {
            return 'A';
        }
        if ($nilai >= $threshold['b_min']) {
            return 'B';
        }

        return 'C';
    }

    /**
     * Hitung nilai akhir mapel dari 3 komponen (Tugas, Kuis, Ujian) sesuai metode perhitungan.
     */
    public static function hitungNilaiAkhirKomponen(
        ?float $rataTugas,
        ?float $rataKuis,
        ?float $rataUjian,
        string $metodeHitung = 'rata'
    ): ?float {
        if ($metodeHitung === 'bobot') {
            $bobotMap = [
                'tugas' => ['val' => $rataTugas, 'weight' => 30.0],
                'kuis' => ['val' => $rataKuis, 'weight' => 20.0],
                'ujian' => ['val' => $rataUjian, 'weight' => 50.0],
            ];

            $weightedSum = 0.0;
            $totalWeight = 0.0;

            foreach ($bobotMap as $item) {
                if ($item['val'] !== null) {
                    $weightedSum += $item['val'] * $item['weight'];
                    $totalWeight += $item['weight'];
                }
            }

            return $totalWeight > 0 ? round($weightedSum / $totalWeight, 2) : null;
        }

        $komponenAktif = array_values(array_filter(
            [$rataTugas, $rataKuis, $rataUjian],
            fn ($v) => $v !== null
        ));

        return count($komponenAktif) > 0
            ? round(array_sum($komponenAktif) / count($komponenAktif), 2)
            : null;
    }

    /**
     * Membangun data perekapan nilai khusus untuk Guru (hanya memantau mapel & kelas yang diampu).
     */
    public function buildGuruRekap(int $guruId, array $filters = []): array
    {
        return $this->buildAdminRekap($filters, $guruId);
    }

    /**
     * Cek apakah siswa berstatus aktif untuk periode akademik yang sedang ditinjau.
     * Pada periode lampau (non-aktif), siswa berstatus 'lulus' tetap dihitung karena dulunya aktif.
     */
    protected function isSiswaAktifUntukPeriode(?Siswa $siswa, ?AcademicPeriod $period): bool
    {
        if (!$siswa) {
            return false;
        }

        $statusSiswa = strtolower((string) ($siswa->status ?? 'aktif'));

        if ($period && !$period->is_active) {
            return in_array($statusSiswa, ['aktif', 'lulus'], true);
        }

        if ($statusSiswa !== 'aktif') {
            return false;
        }

        if ($siswa->user && !$siswa->user->isAktif()) {
            return false;
        }

        return true;
    }

    /**
     * Sinkronisasi relasi Wali Kelas historis pada koleksi Kelas berdasarkan periode akademik yang dipilih.
     *
     * @param  Collection<int, Kelas>  $kelases
     */
    protected function hydrateHistoricalWaliKelas(Collection $kelases, ?int $periodId, ?int $activePeriodId): void
    {
        if ($kelases->isEmpty() || !$periodId) {
            return;
        }

        $isTargetActive = $activePeriodId !== null && (int) $periodId === (int) $activePeriodId;

        if (!Schema::hasTable('kelas_periods')) {
            if (!$isTargetActive) {
                foreach ($kelases as $k) {
                    $k->setRelation('guru', null);
                }
            }

            return;
        }

        $snapshots = KelasPeriod::where('academic_period_id', $periodId)
            ->whereIn('kelas_id', $kelases->pluck('id')->all())
            ->get()
            ->keyBy('kelas_id');

        $guruIds = $snapshots->pluck('guru_id')->filter()->unique()->values()->all();
        $gurusById = !empty($guruIds)
            ? Guru::whereIn('id', $guruIds)->get()->keyBy('id')
            : collect();

        foreach ($kelases as $k) {
            if ($snapshots->has($k->id)) {
                $gId = $snapshots->get($k->id)->guru_id;
                $k->setRelation('guru', $gId ? ($gurusById->get($gId) ?? null) : null);
            } elseif (!$isTargetActive) {
                $k->setRelation('guru', null);
            }
        }
    }

    /**
     * Cek apakah ujian wajib diikuti siswa berdasarkan daftar peserta_khusus (jika ada).
     */
    protected function isUjianWajibUntukSiswa(Ujian $ujian, int $siswaId): bool
    {
        $pesertaKhusus = $ujian->peserta_khusus;
        if (is_array($pesertaKhusus) && count($pesertaKhusus) > 0) {
            return in_array($siswaId, array_map('intval', $pesertaKhusus), true);
        }

        return true;
    }

    /**
     * Membangun data perekapan nilai keseluruhan untuk Admin (dan reusable untuk role Guru).
     *
     * @param  array{
     *     academic_period_id?: int|string|null,
     *     tingkatan?: string|null,
     *     kelas_id?: int|string|null,
     *     mapel_id?: int|string|null,
     *     status?: string|null,
     *     search?: string|null,
     *     mode?: string|null,
     *     hitung_kosong?: string|null,
     *     metode_hitung?: string|null,
     *     sort_by?: string|null,
     *     sort_dir?: string|null,
     * }  $filters
     */
    public function buildAdminRekap(array $filters = [], ?int $guruId = null): array
    {
        $periods = AcademicPeriod::orderByDesc('tahun_ajaran')
            ->orderByRaw("CASE WHEN semester = 'genap' THEN 2 ELSE 1 END DESC")
            ->get();

        $activePeriod = AcademicPeriod::current();
        $selectedPeriodId = !empty($filters['academic_period_id'])
            ? (int) $filters['academic_period_id']
            : ($activePeriod->id ?? $periods->first()?->id);

        $selectedPeriod = $periods->firstWhere('id', $selectedPeriodId) ?? $activePeriod;
        $selectedPeriodId = $selectedPeriod?->id;

        $tingkatanList = collect();
        $selectedTingkatan = null;
        $scopeKelasIds = [];

        if ($guruId !== null) {
            // Scope khusus Guru: hanya pengampu, mapel, dan kelas yang benar-benar diampu guru pada periode ini
            $guruPengampusForPeriod = PengampuKelas::with(['guruMapel.mapel', 'guruMapel.guru', 'kelas.guru'])
                ->whereHas('guruMapel', fn ($q) => $q->where('guru_id', $guruId))
                ->when($selectedPeriodId, fn ($q) => $q->where('academic_period_id', $selectedPeriodId))
                ->get()
                ->filter(fn ($p) => $p->guruMapel?->mapel && $p->kelas)
                ->values();

            // Daftar semua mapel yang diampu guru pada periode ini (selalu lengkap agar guru bebas berpindah mapel)
            $mapelList = $guruPengampusForPeriod
                ->map(fn ($p) => $p->guruMapel->mapel)
                ->unique('id')
                ->sortBy('nama_mapel')
                ->values();

            $selectedMapelId = !empty($filters['mapel_id']) ? (int) $filters['mapel_id'] : null;
            $selectedMapel = $selectedMapelId ? $mapelList->firstWhere('id', $selectedMapelId) : null;
            if (!$selectedMapel && $mapelList->isNotEmpty()) {
                $selectedMapel = $mapelList->first();
            }
            $selectedMapelId = $selectedMapel?->id;

            // Daftar kelas yang diampu guru untuk mapel terpilih
            $pengampusBySelectedMapel = $selectedMapelId
                ? $guruPengampusForPeriod->filter(fn ($p) => (int) $p->guruMapel->mapel_id === $selectedMapelId)->values()
                : $guruPengampusForPeriod;

            $kelasList = $pengampusBySelectedMapel
                ->map(fn ($p) => $p->kelas)
                ->unique('id')
                ->sortBy([['tingkatan', 'asc'], ['nama_kelas', 'asc']])
                ->values();

            $selectedKelasId = !empty($filters['kelas_id']) ? (int) $filters['kelas_id'] : null;
            $selectedKelas = $selectedKelasId ? $kelasList->firstWhere('id', $selectedKelasId) : null;
            if (!$selectedKelas && $kelasList->isNotEmpty()) {
                $selectedKelas = $kelasList->first();
            }
            $selectedKelasId = $selectedKelas?->id;
            $selectedTingkatan = $selectedKelas
                ? (filled($selectedKelas->tingkatan) ? (string) $selectedKelas->tingkatan : 'Lainnya')
                : null;

            $allPengampus = $selectedKelasId
                ? $guruPengampusForPeriod->where('kelas_id', $selectedKelasId)->values()
                : $guruPengampusForPeriod;
        } else {
            $kelasList = Kelas::with('guru')
                ->orderBy('tingkatan')
                ->orderBy('nama_kelas')
                ->get();

            $tingkatanList = $kelasList
                ->map(fn ($k) => filled($k->tingkatan) ? (string) $k->tingkatan : 'Lainnya')
                ->unique()
                ->sort(SORT_NATURAL)
                ->values();

            $selectedKelasId = !empty($filters['kelas_id']) ? (int) $filters['kelas_id'] : null;
            $selectedKelas = $selectedKelasId ? $kelasList->firstWhere('id', $selectedKelasId) : null;
            $selectedKelasId = $selectedKelas?->id;

            if ($selectedKelas) {
                $selectedTingkatan = filled($selectedKelas->tingkatan) ? (string) $selectedKelas->tingkatan : 'Lainnya';
                $scopeKelasIds = [$selectedKelas->id];
            } else {
                $requestedTingkatan = isset($filters['tingkatan']) && $filters['tingkatan'] !== ''
                    ? (string) $filters['tingkatan']
                    : null;

                if ($requestedTingkatan !== null && $tingkatanList->contains($requestedTingkatan)) {
                    $selectedTingkatan = $requestedTingkatan;
                } else {
                    // Default Admin: Semua Kelas pada Tingkatan pertama (tidak mencampur lintas tingkatan)
                    $selectedTingkatan = $tingkatanList->first();
                }

                $scopeKelasIds = $selectedTingkatan !== null
                    ? $kelasList
                        ->filter(fn ($k) => (filled($k->tingkatan) ? (string) $k->tingkatan : 'Lainnya') === $selectedTingkatan)
                        ->pluck('id')
                        ->values()
                        ->all()
                    : [];
            }

            // Ambil pengampu kelas untuk periode dan scope kelas/tingkatan terpilih
            $pengampuQuery = PengampuKelas::with(['guruMapel.mapel', 'guruMapel.guru', 'kelas'])
                ->when($selectedPeriodId, fn ($q) => $q->where('academic_period_id', $selectedPeriodId));

            if (!empty($scopeKelasIds)) {
                $pengampuQuery->whereIn('kelas_id', $scopeKelasIds);
            } else {
                $pengampuQuery->whereRaw('1 = 0');
            }

            $allPengampus = $pengampuQuery->get()
                ->filter(fn ($p) => $p->guruMapel?->mapel && $p->kelas)
                ->values();

            // Daftar mapel unik yang tersedia pada filter periode (+ kelas/tingkatan) saat ini
            $mapelList = $allPengampus
                ->map(fn ($p) => $p->guruMapel->mapel)
                ->unique('id')
                ->sortBy('nama_mapel')
                ->values();

            if ($mapelList->isEmpty()) {
                $mapelList = Mapel::orderBy('nama_mapel')->get();
            }

            $selectedMapelId = !empty($filters['mapel_id']) ? (int) $filters['mapel_id'] : null;
            $selectedMapel = $selectedMapelId ? $mapelList->firstWhere('id', $selectedMapelId) : null;
            $selectedMapelId = $selectedMapel?->id;
        }

        $this->hydrateHistoricalWaliKelas($kelasList, $selectedPeriodId, $activePeriod?->id);

        $selectedStatus = $filters['status'] ?? 'semua';
        if (!in_array($selectedStatus, ['semua', 'tuntas', 'tuntas_parsial', 'belum_tuntas', 'belum_ada'], true)) {
            $selectedStatus = 'semua';
        }

        $search = trim((string) ($filters['search'] ?? ''));

        $mode = $filters['mode'] ?? 'ringkasan';
        if (!in_array($mode, ['ringkasan', 'leger'], true)) {
            $mode = 'ringkasan';
        }
        // Mode leger matriks mapel hanya tersedia jika kelas dipilih dan mapel tidak difilter tunggal
        if ($mode === 'leger' && (!$selectedKelas || $selectedMapel)) {
            $mode = 'ringkasan';
        }

        $hitungKosong = $filters['hitung_kosong'] ?? 'abaikan';
        if (!in_array($hitungKosong, ['abaikan', 'nol'], true)) {
            $hitungKosong = 'abaikan';
        }

        $metodeHitung = $filters['metode_hitung'] ?? 'rata';
        if (!in_array($metodeHitung, ['rata', 'bobot'], true)) {
            $metodeHitung = 'rata';
        }

        $allowedSorts = ['peringkat', 'nilai_akhir', 'nama_siswa', 'nis', 'nama_kelas', 'rata_tugas', 'rata_kuis', 'rata_ujian'];
        $sortBy = $filters['sort_by'] ?? 'peringkat';
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'peringkat';
        }

        $sortDir = strtolower((string) ($filters['sort_dir'] ?? ($sortBy === 'nilai_akhir' ? 'desc' : 'asc')));
        if (!in_array($sortDir, ['asc', 'desc'], true)) {
            $sortDir = 'asc';
        }

        // Filter pengampu berdasarkan mapel jika dipilih
        $pengampus = $selectedMapelId
            ? $allPengampus->filter(fn ($p) => (int) $p->guruMapel->mapel_id === $selectedMapelId)->values()
            : $allPengampus;

        // Ambil anggota kelas untuk periode (dan kelas/tingkatan yang dipilih)
        if ($guruId !== null) {
            $allowedKelasIds = $pengampus->pluck('kelas_id')->unique()->values()->all();
            if (empty($allowedKelasIds)) {
                $anggotaList = collect();
            } else {
                $anggotaQuery = AnggotaKelas::with(['siswa.user', 'kelas'])
                    ->when($selectedPeriodId, fn ($q) => $q->where('academic_period_id', $selectedPeriodId))
                    ->whereIn('kelas_id', $allowedKelasIds)
                    ->whereHas('siswa');

                $anggotaList = $anggotaQuery->get()
                    ->unique(fn ($a) => $a->siswa_id . '-' . $a->kelas_id)
                    ->values();
            }
        } else {
            if (empty($scopeKelasIds)) {
                $anggotaList = collect();
            } else {
                $anggotaQuery = AnggotaKelas::with(['siswa.user', 'kelas'])
                    ->when($selectedPeriodId, fn ($q) => $q->where('academic_period_id', $selectedPeriodId))
                    ->whereIn('kelas_id', $scopeKelasIds)
                    ->whereHas('siswa');

                $anggotaList = $anggotaQuery->get()
                    ->unique(fn ($a) => $a->siswa_id . '-' . $a->kelas_id)
                    ->values();
            }
        }

        // Poin 10: Kecualikan siswa non-aktif / pindah agar tidak mendistorsi KPI & ranking kelas
        $totalAnggotaSebelumFilterAktif = $anggotaList->count();
        $anggotaList = $anggotaList->filter(
            fn ($a) => $this->isSiswaAktifUntukPeriode($a->siswa, $selectedPeriod)
        )->values();
        $siswaNonaktifDikecualikan = max(0, $totalAnggotaSebelumFilterAktif - $anggotaList->count());

        // Jika filter mapel khusus agama dipilih, saring siswa yang berhak mengikuti mapel tersebut
        if ($selectedMapel && filled($selectedMapel->target_agama)) {
            $anggotaList = $anggotaList->filter(
                fn ($a) => $selectedMapel->isAccessibleBySiswa($a->siswa)
            )->values();
        }

        $pengampuIds = $pengampus->pluck('id')->all();
        $siswaIds = $anggotaList->pluck('siswa_id')->unique()->values()->all();
        $now = now();

        // Batch query semua komponen penilaian sekaligus (hindari N+1)
        $tugasByPengampu = collect();
        $quizByPengampu = collect();
        $ujianByPengampu = collect();

        $nilaiTugasBySiswa = collect();
        $nilaiQuizBySiswa = collect();
        $seleksiUjianBySiswa = collect();
        $childSeleksiByParentAndSiswa = [];

        if (!empty($pengampuIds) && !empty($siswaIds)) {
            $tugases = Tugas::whereIn('pengampu_kelas_id', $pengampuIds)
                ->select('id', 'judul', 'pengampu_kelas_id', 'deadline')
                ->get();
            $tugasByPengampu = $tugases->groupBy('pengampu_kelas_id');

            $quizzes = Quiz::whereIn('pengampu_kelas_id', $pengampuIds)
                ->where('status', 'published')
                ->select('id', 'judul', 'pengampu_kelas_id', 'waktu_mulai', 'waktu_selesai')
                ->get();
            $quizByPengampu = $quizzes->groupBy('pengampu_kelas_id');

            // Poin 1: Abaikan ujian draft & unpublished yang belum pernah dikerjakan (ujian selesai yang diarsipkan tetap dihitung)
            $ujians = Ujian::whereIn('pengampu_kelas_id', $pengampuIds)
                ->where(function ($q) {
                    $q->where('jenis_ujian', 'reguler')->orWhereNull('jenis_ujian');
                })
                ->where(function ($q) {
                    $q->whereIn('status', ['published', 'completed'])
                        ->orWhere(function ($sub) {
                            $sub->where('status', 'unpublished')->whereHas('seleksiUjians');
                        });
                })
                ->select('id', 'judul', 'pengampu_kelas_id', 'status', 'deadline', 'peserta_khusus', 'kebijakan_remidi', 'kkm')
                ->get();
            $ujianByPengampu = $ujians->groupBy('pengampu_kelas_id');

            // Poin 9: Ambil semua Nilai tugas (termasuk yang nilai === null untuk deteksi 'menunggu penilaian')
            $tugasIds = $tugases->pluck('id')->all();
            if (!empty($tugasIds)) {
                $nilaiTugasBySiswa = Nilai::whereIn('tugas_id', $tugasIds)
                    ->whereIn('siswa_id', $siswaIds)
                    ->select('id', 'siswa_id', 'tugas_id', 'nilai', 'status')
                    ->get()
                    ->groupBy('siswa_id');
            }

            $quizIds = $quizzes->pluck('id')->all();
            if (!empty($quizIds)) {
                $nilaiQuizBySiswa = Nilai::whereIn('quiz_id', $quizIds)
                    ->whereIn('siswa_id', $siswaIds)
                    ->where('status', 'selesai')
                    ->whereNotNull('nilai')
                    ->select('id', 'siswa_id', 'quiz_id', 'nilai', 'status')
                    ->get()
                    ->groupBy('siswa_id');
            }

            $ujianIds = $ujians->pluck('id')->all();
            if (!empty($ujianIds)) {
                $seleksiUjianBySiswa = SeleksiUjian::whereIn('ujian_id', $ujianIds)
                    ->whereIn('siswa_id', $siswaIds)
                    ->where(function ($q) {
                        $q->where('status', 'selesai')->orWhereNotNull('waktu_selesai');
                    })
                    ->whereNotNull('nilai_akhir')
                    ->select('id', 'siswa_id', 'ujian_id', 'nilai_awal', 'nilai_akhir', 'jumlah_remidi', 'status')
                    ->get()
                    ->groupBy('siswa_id');

                // Poin 6: Fallback nilai dari ujian susulan/remidi anak yang belum tersinkron ke ujian induk
                $childUjians = Ujian::whereIn('parent_ujian_id', $ujianIds)
                    ->select('id', 'parent_ujian_id')
                    ->get();

                if ($childUjians->isNotEmpty()) {
                    $childToParent = $childUjians->pluck('parent_ujian_id', 'id')->all();
                    $childSeleksis = SeleksiUjian::whereIn('ujian_id', array_keys($childToParent))
                        ->whereIn('siswa_id', $siswaIds)
                        ->where(function ($q) {
                            $q->where('status', 'selesai')->orWhereNotNull('waktu_selesai');
                        })
                        ->whereNotNull('nilai_akhir')
                        ->select('id', 'siswa_id', 'ujian_id', 'nilai_akhir')
                        ->get();

                    foreach ($childSeleksis as $cs) {
                        $parentId = (int) ($childToParent[$cs->ujian_id] ?? 0);
                        if ($parentId <= 0) {
                            continue;
                        }
                        $sId = (int) $cs->siswa_id;
                        $val = (float) $cs->nilai_akhir;
                        if (!isset($childSeleksiByParentAndSiswa[$sId][$parentId]) || $val > $childSeleksiByParentAndSiswa[$sId][$parentId]) {
                            $childSeleksiByParentAndSiswa[$sId][$parentId] = $val;
                        }
                    }
                }
            }
        }

        // Pengampu dikelompokkan per kelas_id
        $pengampuByKelas = $pengampus->groupBy('kelas_id');

        // Poin 5: Daftar kolom mapel unik untuk mode Leger (deduplikasi per mapel_id jika ada pengampu ganda)
        $legerMapels = $selectedKelas
            ? ($pengampuByKelas->get($selectedKelas->id) ?? collect())
                ->unique(fn ($p) => $p->guruMapel->mapel_id)
                ->sortBy(fn ($p) => strtolower((string) $p->guruMapel->mapel->nama_mapel))
                ->values()
            : collect();

        // Hitung baris rekap per siswa (sebelum filter search agar peringkat & KPI tetap akurat)
        $rows = $anggotaList->map(function ($anggota) use (
            $pengampuByKelas,
            $tugasByPengampu,
            $quizByPengampu,
            $ujianByPengampu,
            $nilaiTugasBySiswa,
            $nilaiQuizBySiswa,
            $seleksiUjianBySiswa,
            $childSeleksiByParentAndSiswa,
            $selectedMapel,
            $hitungKosong,
            $metodeHitung,
            $now
        ) {
            $siswa = $anggota->siswa;
            $kelas = $anggota->kelas;

            // Poin 5: Kelompokkan pengampu kelas per mapel_id agar pengampu ganda (ganti guru/team teaching) tidak overwrite/double-count
            $pengampuGroupedByMapel = ($pengampuByKelas->get($kelas->id) ?? collect())
                ->groupBy(fn ($p) => $p->guruMapel->mapel_id)
                ->sortBy(fn ($group) => strtolower((string) $group->first()->guruMapel->mapel->nama_mapel));

            $siswaTugasMap = ($nilaiTugasBySiswa->get($siswa->id) ?? collect())->keyBy('tugas_id');
            $siswaQuizMap = ($nilaiQuizBySiswa->get($siswa->id) ?? collect())->keyBy('quiz_id');
            $siswaUjianMap = ($seleksiUjianBySiswa->get($siswa->id) ?? collect())->keyBy('ujian_id');
            $siswaChildUjianMap = $childSeleksiByParentAndSiswa[$siswa->id] ?? [];

            $mapelScores = [];
            // Poin 4: Basis rata-rata komponen per mapel agar sinkron dengan nilai_akhir antar mapel
            $rataTugasPerMapel = [];
            $rataQuizPerMapel = [];
            $rataUjianPerMapel = [];

            $totalTugasTersedia = 0;
            $totalTugasDinilai = 0;
            $totalTugasMenunggu = 0;
            $totalQuizTersedia = 0;
            $totalQuizDinilai = 0;
            $totalUjianTersedia = 0;
            $totalUjianDinilai = 0;

            $nilaiAkhirPerMapel = [];
            $kkmPerMapel = [];
            $totalMapelWajib = 0;
            $mapelTuntasCount = 0;
            $mapelBelumTuntasCount = 0;
            $mapelDinilaiCount = 0;
            $mapelBelumTuntasList = [];

            foreach ($pengampuGroupedByMapel as $pkGroup) {
                $mapel = $pkGroup->first()->guruMapel->mapel;
                $kkm = (float) ($mapel->kkm ?? 75);

                // Cek kecocokan agama untuk mapel khusus agama
                if (!$mapel->isAccessibleBySiswa($siswa)) {
                    $mapelScores[$mapel->id] = [
                        'accessible' => false,
                        'mapel_id' => $mapel->id,
                        'nama_mapel' => $mapel->nama_mapel,
                        'kkm' => $kkm,
                        'rata_tugas' => null,
                        'rata_kuis' => null,
                        'rata_ujian' => null,
                        'nilai_akhir' => null,
                        'tuntas' => null,
                        'status' => 'na',
                    ];
                    continue;
                }

                $totalMapelWajib++;
                $kkmPerMapel[] = $kkm;

                // Gabungkan semua item tugas/kuis/ujian dari seluruh pengampu mapel ini di kelas tersebut
                $pkTugases = $pkGroup->flatMap(fn ($pk) => $tugasByPengampu->get($pk->id) ?? collect())->unique('id')->values();
                $pkQuizzes = $pkGroup->flatMap(fn ($pk) => $quizByPengampu->get($pk->id) ?? collect())->unique('id')->values();
                $pkUjians = $pkGroup->flatMap(fn ($pk) => $ujianByPengampu->get($pk->id) ?? collect())->unique('id')->values();

                // 1. Tugas pada mapel ini
                $totalTugasTersedia += $pkTugases->count();
                $pkTugasVals = [];
                foreach ($pkTugases as $t) {
                    $n = $siswaTugasMap->get($t->id);
                    if ($n && $n->nilai !== null) {
                        $val = (float) $n->nilai;
                        $pkTugasVals[] = $val;
                        $totalTugasDinilai++;
                    } else {
                        if ($n && $n->nilai === null) {
                            $totalTugasMenunggu++;
                        }
                        // Poin 2: Hitung 0 hanya jika tugas sudah lewat deadline
                        $isPastDue = $t->deadline && $now->greaterThan($t->deadline);
                        if ($hitungKosong === 'nol' && $isPastDue) {
                            $pkTugasVals[] = 0.0;
                        }
                    }
                }
                $rataTugasMapel = count($pkTugasVals) > 0
                    ? round(array_sum($pkTugasVals) / count($pkTugasVals), 2)
                    : null;
                if ($rataTugasMapel !== null) {
                    $rataTugasPerMapel[] = $rataTugasMapel;
                }

                // 2. Kuis pada mapel ini
                $totalQuizTersedia += $pkQuizzes->count();
                $pkQuizVals = [];
                foreach ($pkQuizzes as $qz) {
                    $n = $siswaQuizMap->get($qz->id);
                    if ($n && $n->nilai !== null) {
                        $val = (float) $n->nilai;
                        $pkQuizVals[] = $val;
                        $totalQuizDinilai++;
                    } else {
                        // Poin 2: Hitung 0 hanya jika kuis sudah berakhir (waktu_selesai terlewati)
                        $isEnded = $qz->waktu_selesai && $now->greaterThan($qz->waktu_selesai);
                        if ($hitungKosong === 'nol' && $isEnded) {
                            $pkQuizVals[] = 0.0;
                        }
                    }
                }
                $rataQuizMapel = count($pkQuizVals) > 0
                    ? round(array_sum($pkQuizVals) / count($pkQuizVals), 2)
                    : null;
                if ($rataQuizMapel !== null) {
                    $rataQuizPerMapel[] = $rataQuizMapel;
                }

                // 3. Ujian pada mapel ini (Poin 6: cek peserta_khusus & fallback susulan/remidi)
                $pkUjianVals = [];
                foreach ($pkUjians as $uj) {
                    if (!$this->isUjianWajibUntukSiswa($uj, (int) $siswa->id)) {
                        continue;
                    }
                    $totalUjianTersedia++;
                    $s = $siswaUjianMap->get($uj->id);
                    $nilaiUjianVal = ($s && $s->nilai_akhir !== null)
                        ? (float) $s->nilai_akhir
                        : ($siswaChildUjianMap[$uj->id] ?? null);

                    if ($nilaiUjianVal !== null) {
                        $pkUjianVals[] = $nilaiUjianVal;
                        $totalUjianDinilai++;
                    } else {
                        // Poin 2: Hitung 0 hanya jika ujian sudah selesai/lewat deadline
                        $isUjianEnded = $uj->status === 'completed' || ($uj->deadline && $now->greaterThan($uj->deadline));
                        if ($hitungKosong === 'nol' && $isUjianEnded) {
                            $pkUjianVals[] = 0.0;
                        }
                    }
                }
                $rataUjianMapel = count($pkUjianVals) > 0
                    ? round(array_sum($pkUjianVals) / count($pkUjianVals), 2)
                    : null;
                if ($rataUjianMapel !== null) {
                    $rataUjianPerMapel[] = $rataUjianMapel;
                }

                // Nilai akhir mapel berdasarkan metode hitung (rata-rata setara atau berbobot)
                $nilaiAkhirMapel = self::hitungNilaiAkhirKomponen(
                    $rataTugasMapel,
                    $rataQuizMapel,
                    $rataUjianMapel,
                    $metodeHitung
                );

                $statusMapel = 'belum_ada';
                $isTuntas = null;
                if ($nilaiAkhirMapel !== null) {
                    $nilaiAkhirPerMapel[] = $nilaiAkhirMapel;
                    $mapelDinilaiCount++;
                    if ($nilaiAkhirMapel >= $kkm) {
                        $isTuntas = true;
                        $statusMapel = 'tuntas';
                        $mapelTuntasCount++;
                    } else {
                        $isTuntas = false;
                        $statusMapel = 'belum_tuntas';
                        $mapelBelumTuntasCount++;
                        $mapelBelumTuntasList[] = $mapel->nama_mapel;
                    }
                }

                $mapelScores[$mapel->id] = [
                    'accessible' => true,
                    'mapel_id' => $mapel->id,
                    'nama_mapel' => $mapel->nama_mapel,
                    'kkm' => $kkm,
                    'rata_tugas' => $rataTugasMapel,
                    'rata_kuis' => $rataQuizMapel,
                    'rata_ujian' => $rataUjianMapel,
                    'nilai_akhir' => $nilaiAkhirMapel,
                    'tuntas' => $isTuntas,
                    'status' => $statusMapel,
                ];
            }

            $rataTugas = count($rataTugasPerMapel) > 0
                ? round(array_sum($rataTugasPerMapel) / count($rataTugasPerMapel), 2)
                : null;
            $rataKuis = count($rataQuizPerMapel) > 0
                ? round(array_sum($rataQuizPerMapel) / count($rataQuizPerMapel), 2)
                : null;
            $rataUjian = count($rataUjianPerMapel) > 0
                ? round(array_sum($rataUjianPerMapel) / count($rataUjianPerMapel), 2)
                : null;

            $nilaiAkhirKeseluruhan = count($nilaiAkhirPerMapel) > 0
                ? round(array_sum($nilaiAkhirPerMapel) / count($nilaiAkhirPerMapel), 2)
                : null;

            // Tentukan KKM acuan dari kolom mapels.kkm (rata-rata KKM mapel wajib siswa jika Semua Mapel)
            $kkmAcuan = $selectedMapel
                ? (float) ($selectedMapel->kkm ?? 75)
                : (count($kkmPerMapel) > 0 ? round(array_sum($kkmPerMapel) / count($kkmPerMapel), 2) : 75.0);

            // Poin 3: Bedakan Tuntas Penuh vs Tuntas Parsial (Sementara) pada Semua Mapel
            if ($nilaiAkhirKeseluruhan === null) {
                $statusKeseluruhan = 'belum_ada';
            } elseif ($selectedMapel) {
                $statusKeseluruhan = $nilaiAkhirKeseluruhan >= $kkmAcuan ? 'tuntas' : 'belum_tuntas';
            } elseif ($mapelBelumTuntasCount > 0) {
                $statusKeseluruhan = 'belum_tuntas';
            } elseif ($mapelDinilaiCount < $totalMapelWajib) {
                $statusKeseluruhan = 'tuntas_parsial';
            } else {
                $statusKeseluruhan = 'tuntas';
            }

            return [
                'siswa_id' => $siswa->id,
                'nama_siswa' => $siswa->nama_siswa ?? $siswa->user?->name ?? ('Siswa #' . $siswa->id),
                'nis' => $siswa->nis ?? '-',
                'agama' => $siswa->agama ?? '-',
                'kelas_id' => $kelas->id,
                'nama_kelas' => $kelas->nama_kelas,
                'tingkatan' => $kelas->tingkatan,
                'kkm_acuan' => $kkmAcuan,
                'rata_tugas' => $rataTugas,
                'tugas_dinilai' => $totalTugasDinilai,
                'tugas_menunggu' => $totalTugasMenunggu,
                'tugas_total' => $totalTugasTersedia,
                'rata_kuis' => $rataKuis,
                'kuis_dinilai' => $totalQuizDinilai,
                'kuis_total' => $totalQuizTersedia,
                'rata_ujian' => $rataUjian,
                'ujian_dinilai' => $totalUjianDinilai,
                'ujian_total' => $totalUjianTersedia,
                'nilai_akhir' => $nilaiAkhirKeseluruhan,
                'predikat' => self::hitungPredikat($nilaiAkhirKeseluruhan, $kkmAcuan),
                'status_ketuntasan' => $statusKeseluruhan,
                'mapel_tuntas' => $mapelTuntasCount,
                'mapel_belum_tuntas' => $mapelBelumTuntasCount,
                'mapel_belum_tuntas_list' => $mapelBelumTuntasList,
                'mapel_dinilai' => $mapelDinilaiCount,
                'mapel_wajib' => $totalMapelWajib,
                'mapel_scores' => $mapelScores,
                'peringkat' => null,
            ];
        });

        // Khusus Guru: hanya tampilkan siswa yang mengikuti minimal 1 mapel yang diampu guru
        if ($guruId !== null) {
            $rows = $rows->filter(fn ($r) => ($r['mapel_wajib'] ?? 0) > 0)->values();
        }

        // Urutkan berdasarkan nilai_akhir tertinggi (null di bawah), lalu nama A-Z, lalu beri peringkat (Standard Competition Ranking untuk nilai seri)
        $rankedRows = $rows
            ->sort(function ($a, $b) {
                $na = $a['nilai_akhir'];
                $nb = $b['nilai_akhir'];
                if ($na === null && $nb === null) {
                    return strcasecmp($a['nama_siswa'], $b['nama_siswa']);
                }
                if ($na === null) {
                    return 1;
                }
                if ($nb === null) {
                    return -1;
                }
                if (abs($nb - $na) > 0.001) {
                    return $nb <=> $na;
                }

                return strcasecmp($a['nama_siswa'], $b['nama_siswa']);
            })
            ->values();

        $position = 0;
        $lastScore = null;
        $currentRank = 0;
        $rankedRows = $rankedRows->map(function ($row) use (&$position, &$lastScore, &$currentRank) {
            if ($row['nilai_akhir'] !== null) {
                $position++;
                if ($lastScore === null || abs($lastScore - $row['nilai_akhir']) > 0.001) {
                    $currentRank = $position;
                    $lastScore = $row['nilai_akhir'];
                }
                $row['peringkat'] = $currentRank;
            }

            return $row;
        });

        // KPI, distribusi predikat, rekap per kelas & per mapel dihitung pada scope periode/kelas/mapel (tidak terdistorsi oleh search/status)
        $nilaiValid = $rankedRows->pluck('nilai_akhir')->filter(fn ($v) => $v !== null);
        $tugasValid = $rankedRows->pluck('rata_tugas')->filter(fn ($v) => $v !== null);
        $kuisValid = $rankedRows->pluck('rata_kuis')->filter(fn ($v) => $v !== null);
        $ujianValid = $rankedRows->pluck('rata_ujian')->filter(fn ($v) => $v !== null);

        $totalSiswa = $rankedRows->count();
        $jumlahTuntas = $rankedRows->where('status_ketuntasan', 'tuntas')->count();
        $jumlahTuntasParsial = $rankedRows->where('status_ketuntasan', 'tuntas_parsial')->count();
        $jumlahBelumTuntas = $rankedRows->where('status_ketuntasan', 'belum_tuntas')->count();
        $jumlahBelumAda = $rankedRows->where('status_ketuntasan', 'belum_ada')->count();
        $siswaDinilai = $jumlahTuntas + $jumlahTuntasParsial + $jumlahBelumTuntas;
        $totalTugasMenungguScope = (int) $rankedRows->sum('tugas_menunggu');

        $topStudent = $rankedRows->first(fn ($r) => $r['nilai_akhir'] !== null);
        $lowestStudent = $rankedRows->filter(fn ($r) => $r['nilai_akhir'] !== null)->last();

        $summary = [
            'total_siswa' => $totalSiswa,
            'siswa_dinilai' => $siswaDinilai,
            'jumlah_tuntas' => $jumlahTuntas,
            'jumlah_tuntas_parsial' => $jumlahTuntasParsial,
            'jumlah_belum_tuntas' => $jumlahBelumTuntas,
            'jumlah_belum_ada' => $jumlahBelumAda,
            'persen_tuntas' => $siswaDinilai > 0 ? round(($jumlahTuntas / $siswaDinilai) * 100, 1) : 0,
            'rata_keseluruhan' => $nilaiValid->isNotEmpty() ? round($nilaiValid->avg(), 2) : null,
            'rata_tugas' => $tugasValid->isNotEmpty() ? round($tugasValid->avg(), 2) : null,
            'rata_kuis' => $kuisValid->isNotEmpty() ? round($kuisValid->avg(), 2) : null,
            'rata_ujian' => $ujianValid->isNotEmpty() ? round($ujianValid->avg(), 2) : null,
            'nilai_tertinggi' => $topStudent['nilai_akhir'] ?? null,
            'siswa_tertinggi' => $topStudent['nama_siswa'] ?? null,
            'nilai_terendah' => $lowestStudent['nilai_akhir'] ?? null,
            'siswa_terendah' => $lowestStudent['nama_siswa'] ?? null,
            'total_tugas_menunggu' => $totalTugasMenungguScope,
            'siswa_nonaktif_dikecualikan' => $siswaNonaktifDikecualikan,
        ];

        $distribusiPredikat = [
            'A' => $rankedRows->where('predikat', 'A')->count(),
            'B' => $rankedRows->where('predikat', 'B')->count(),
            'C' => $rankedRows->where('predikat', 'C')->count(),
            'D' => $rankedRows->where('predikat', 'D')->count(),
            '-' => $rankedRows->where('predikat', '-')->count(),
        ];

        $avgKkmScope = $selectedMapel
            ? (float) ($selectedMapel->kkm ?? 75)
            : ($rankedRows->isNotEmpty() ? round((float) $rankedRows->avg('kkm_acuan'), 2) : 75.0);
        $predikatThreshold = self::predikatThreshold($avgKkmScope);

        // Ringkasan rata-rata per kelas (berguna ketika filter Semua Kelas)
        $rekapPerKelas = $rankedRows
            ->groupBy('kelas_id')
            ->map(function (Collection $group) {
                $first = $group->first();
                $vals = $group->pluck('nilai_akhir')->filter(fn ($v) => $v !== null);
                $kkmVals = $group->pluck('kkm_acuan')->filter(fn ($v) => $v !== null);
                $tuntas = $group->where('status_ketuntasan', 'tuntas')->count();
                $dinilai = $group->whereIn('status_ketuntasan', ['tuntas', 'tuntas_parsial', 'belum_tuntas'])->count();

                return [
                    'kelas_id' => $first['kelas_id'],
                    'nama_kelas' => $first['nama_kelas'],
                    'tingkatan' => $first['tingkatan'],
                    'total_siswa' => $group->count(),
                    'siswa_dinilai' => $dinilai,
                    'jumlah_tuntas' => $tuntas,
                    'persen_tuntas' => $dinilai > 0 ? round(($tuntas / $dinilai) * 100, 1) : 0,
                    'rata_nilai' => $vals->isNotEmpty() ? round($vals->avg(), 2) : null,
                    'rata_kkm' => $kkmVals->isNotEmpty() ? round($kkmVals->avg(), 2) : 75.0,
                ];
            })
            ->sortBy([['tingkatan', 'asc'], ['nama_kelas', 'asc']])
            ->values();

        // Ringkasan performa per mata pelajaran (berguna ketika filter Semua Mata Pelajaran)
        $rekapPerMapel = collect();
        if (!$selectedMapel && $rankedRows->isNotEmpty()) {
            $mapelBucket = [];
            foreach ($rankedRows as $row) {
                foreach ($row['mapel_scores'] as $mId => $cell) {
                    if (!$cell['accessible']) {
                        continue;
                    }
                    if (!isset($mapelBucket[$mId])) {
                        $mapelBucket[$mId] = [
                            'mapel_id' => $mId,
                            'nama_mapel' => $cell['nama_mapel'],
                            'kkm' => $cell['kkm'],
                            'total_siswa' => 0,
                            'siswa_dinilai' => 0,
                            'jumlah_tuntas' => 0,
                            'scores' => [],
                        ];
                    }
                    $mapelBucket[$mId]['total_siswa']++;
                    if ($cell['nilai_akhir'] !== null) {
                        $mapelBucket[$mId]['siswa_dinilai']++;
                        $mapelBucket[$mId]['scores'][] = $cell['nilai_akhir'];
                        if ($cell['tuntas']) {
                            $mapelBucket[$mId]['jumlah_tuntas']++;
                        }
                    }
                }
            }

            $rekapPerMapel = collect($mapelBucket)
                ->map(function (array $item) {
                    $dinilai = $item['siswa_dinilai'];
                    $scores = $item['scores'];

                    return [
                        'mapel_id' => $item['mapel_id'],
                        'nama_mapel' => $item['nama_mapel'],
                        'kkm' => $item['kkm'],
                        'total_siswa' => $item['total_siswa'],
                        'siswa_dinilai' => $dinilai,
                        'jumlah_tuntas' => $item['jumlah_tuntas'],
                        'persen_tuntas' => $dinilai > 0 ? round(($item['jumlah_tuntas'] / $dinilai) * 100, 1) : 0,
                        'rata_nilai' => count($scores) > 0 ? round(array_sum($scores) / count($scores), 2) : null,
                    ];
                })
                ->sortBy(fn ($m) => strtolower((string) $m['nama_mapel']))
                ->values();
        }

        // Terapkan filter status & pencarian SETELAH ranking agar peringkat asli siswa tetap terjaga
        $filteredRows = $rankedRows;
        if ($selectedStatus !== 'semua') {
            $filteredRows = $filteredRows->where('status_ketuntasan', $selectedStatus)->values();
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $filteredRows = $filteredRows->filter(function ($r) use ($needle) {
                return str_contains(mb_strtolower((string) $r['nama_siswa']), $needle)
                    || str_contains(mb_strtolower((string) $r['nis']), $needle)
                    || str_contains(mb_strtolower((string) $r['nama_kelas']), $needle);
            })->values();
        }

        // Terapkan sorting fleksibel pada hasil tabel
        $filteredRows = $filteredRows->sort(function ($a, $b) use ($sortBy, $sortDir) {
            $dir = $sortDir === 'desc' ? -1 : 1;

            if (in_array($sortBy, ['nama_siswa', 'nis', 'nama_kelas'], true)) {
                $cmp = strcasecmp((string) $a[$sortBy], (string) $b[$sortBy]);
                if ($cmp !== 0) {
                    return $cmp * $dir;
                }

                return strcasecmp((string) $a['nama_siswa'], (string) $b['nama_siswa']);
            }

            $va = $a[$sortBy];
            $vb = $b[$sortBy];

            // Nilai null selalu ditaruh di bawah agar rapi
            if ($va === null && $vb === null) {
                return strcasecmp((string) $a['nama_siswa'], (string) $b['nama_siswa']);
            }
            if ($va === null) {
                return 1;
            }
            if ($vb === null) {
                return -1;
            }

            if (abs((float) $va - (float) $vb) > 0.001) {
                return ($va <=> $vb) * $dir;
            }

            return strcasecmp((string) $a['nama_siswa'], (string) $b['nama_siswa']);
        })->values();

        // Evaluasi kesiapan ekspor Halaman Index:
        // Hanya diblokir jika data 0 siswa; jika nilai belum lengkap (termasuk tugas menunggu penilaian), tetap bisa ekspor dengan konfirmasi & cap DRAFT.
        $exportRowsCount = $filteredRows->count();
        $exportTugasMenunggu = (int) $filteredRows->sum('tugas_menunggu');
        $exportSiswaBelumAda = $filteredRows->where('status_ketuntasan', 'belum_ada')->count();
        $exportSiswaTuntasParsial = $filteredRows->where('status_ketuntasan', 'tuntas_parsial')->count();
        $exportSiswaKomponenKurang = $filteredRows->filter(function ($r) {
            return ($r['tugas_dinilai'] < $r['tugas_total'])
                || ($r['kuis_dinilai'] < $r['kuis_total'])
                || ($r['ujian_dinilai'] < $r['ujian_total']);
        })->count();

        $exportBlocked = $exportRowsCount === 0;
        $exportBlockReason = $exportBlocked
            ? 'Tidak ada data siswa yang dapat diekspor pada filter saat ini.'
            : null;

        $exportWarnings = [];
        if (!$exportBlocked) {
            if ($exportTugasMenunggu > 0) {
                $exportWarnings[] = "{$exportTugasMenunggu} tugas sudah dikumpulkan siswa namun belum dinilai guru.";
            }
            if ($exportSiswaBelumAda > 0) {
                $exportWarnings[] = "{$exportSiswaBelumAda} siswa belum memiliki nilai sama sekali.";
            }
            if ($exportSiswaTuntasParsial > 0) {
                $exportWarnings[] = "{$exportSiswaTuntasParsial} siswa berstatus Tuntas Sementara (belum semua mata pelajaran wajib memiliki nilai).";
            }
            if ($exportSiswaKomponenKurang > 0) {
                $exportWarnings[] = "{$exportSiswaKomponenKurang} siswa masih memiliki tugas, kuis, atau ujian yang belum dikerjakan/dinilai.";
            }
        }

        $exportReadiness = [
            'blocked' => $exportBlocked,
            'block_reason' => $exportBlockReason,
            'is_draft' => !$exportBlocked && count($exportWarnings) > 0,
            'warnings' => $exportWarnings,
            'tugas_menunggu' => $exportTugasMenunggu,
            'siswa_belum_ada' => $exportSiswaBelumAda,
            'siswa_tuntas_parsial' => $exportSiswaTuntasParsial,
            'siswa_komponen_kurang' => $exportSiswaKomponenKurang,
        ];

        return [
            'periods' => $periods,
            'selectedPeriod' => $selectedPeriod,
            'selectedPeriodId' => $selectedPeriodId,
            'tingkatanList' => $tingkatanList,
            'selectedTingkatan' => $selectedTingkatan,
            'kelasList' => $kelasList,
            'selectedKelas' => $selectedKelas,
            'selectedKelasId' => $selectedKelasId,
            'mapelList' => $mapelList,
            'selectedMapel' => $selectedMapel,
            'selectedMapelId' => $selectedMapelId,
            'selectedStatus' => $selectedStatus,
            'search' => $search,
            'mode' => $mode,
            'hitungKosong' => $hitungKosong,
            'metodeHitung' => $metodeHitung,
            'sortBy' => $sortBy,
            'sortDir' => $sortDir,
            'legerMapels' => $legerMapels,
            'rows' => $filteredRows,
            'allRowsCount' => $totalSiswa,
            'summary' => $summary,
            'exportReadiness' => $exportReadiness,
            'distribusiPredikat' => $distribusiPredikat,
            'predikatThreshold' => $predikatThreshold,
            'rekapPerKelas' => $rekapPerKelas,
            'rekapPerMapel' => $rekapPerMapel,
        ];
    }

    /**
     * Cek apakah seorang guru berhak melihat rekap detail seorang siswa
     * (siswa berada di kelas yang diampu oleh guru tersebut).
     */
    public function guruCanAccessSiswa(int $guruId, Siswa $siswa, ?int $academicPeriodId = null): bool
    {
        $pengampuQuery = PengampuKelas::whereHas('guruMapel', fn ($q) => $q->where('guru_id', $guruId));

        if ($academicPeriodId) {
            $kelasIdsInPeriod = (clone $pengampuQuery)
                ->where('academic_period_id', $academicPeriodId)
                ->pluck('kelas_id')
                ->unique()
                ->all();

            if (!empty($kelasIdsInPeriod)) {
                $existsInPeriod = AnggotaKelas::where('siswa_id', $siswa->id)
                    ->where('academic_period_id', $academicPeriodId)
                    ->whereIn('kelas_id', $kelasIdsInPeriod)
                    ->exists();

                if ($existsInPeriod) {
                    return true;
                }
            }
        }

        // Fallback: izinkan jika siswa berada di kelas yang pernah diampu guru pada periode mana pun
        // (berguna saat guru mengganti dropdown periode di halaman detail siswa).
        $allGuruPairs = $pengampuQuery->get(['kelas_id', 'academic_period_id']);
        if ($allGuruPairs->isEmpty()) {
            return false;
        }

        $anggotaPairs = AnggotaKelas::where('siswa_id', $siswa->id)
            ->get(['kelas_id', 'academic_period_id']);

        foreach ($anggotaPairs as $ap) {
            $matched = $allGuruPairs->contains(function ($gp) use ($ap) {
                if ((int) $gp->kelas_id !== (int) $ap->kelas_id) {
                    return false;
                }
                if ($gp->academic_period_id && $ap->academic_period_id) {
                    return (int) $gp->academic_period_id === (int) $ap->academic_period_id;
                }

                return true;
            });

            if ($matched) {
                return true;
            }
        }

        return false;
    }

    /**
     * Membangun transkrip detail nilai seorang siswa khusus untuk mapel yang diampu guru tertentu.
     */
    public function buildGuruSiswaDetail(
        int $guruId,
        Siswa $siswa,
        ?int $academicPeriodId = null,
        string $hitungKosong = 'abaikan',
        string $metodeHitung = 'rata'
    ): array {
        return $this->buildSiswaDetail($siswa, $academicPeriodId, $hitungKosong, $metodeHitung, $guruId);
    }

    /**
     * Membangun transkrip detail nilai seorang siswa pada periode akademik tertentu.
     */
    public function buildSiswaDetail(
        Siswa $siswa,
        ?int $academicPeriodId = null,
        string $hitungKosong = 'abaikan',
        string $metodeHitung = 'rata',
        ?int $guruId = null
    ): array {
        if (!in_array($hitungKosong, ['abaikan', 'nol'], true)) {
            $hitungKosong = 'abaikan';
        }
        if (!in_array($metodeHitung, ['rata', 'bobot'], true)) {
            $metodeHitung = 'rata';
        }

        $periods = AcademicPeriod::orderByDesc('tahun_ajaran')
            ->orderByRaw("CASE WHEN semester = 'genap' THEN 2 ELSE 1 END DESC")
            ->get();

        $activePeriod = AcademicPeriod::current();
        $selectedPeriodId = $academicPeriodId ?: ($activePeriod->id ?? $periods->first()?->id);
        $selectedPeriod = $periods->firstWhere('id', $selectedPeriodId) ?? $activePeriod;
        $selectedPeriodId = $selectedPeriod?->id;

        $siswa->loadMissing('user');

        $anggota = AnggotaKelas::with('kelas.guru')
            ->where('siswa_id', $siswa->id)
            ->when($selectedPeriodId, fn ($q) => $q->where('academic_period_id', $selectedPeriodId))
            ->first();

        $kelas = $anggota?->kelas;
        $waliKelas = null;
        if ($kelas) {
            $waliKelas = $kelas->waliKelasForPeriod($selectedPeriodId);
            $kelas->setRelation('guru', $waliKelas);
        }
        $detailMapels = collect();

        if ($kelas) {
            $pengampus = PengampuKelas::with(['guruMapel.mapel', 'guruMapel.guru'])
                ->where('kelas_id', $kelas->id)
                ->when($selectedPeriodId, fn ($q) => $q->where('academic_period_id', $selectedPeriodId))
                ->when($guruId !== null, fn ($q) => $q->whereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId)))
                ->get()
                ->filter(fn ($p) => $p->guruMapel?->mapel && $p->guruMapel->mapel->isAccessibleBySiswa($siswa))
                ->sortBy(fn ($p) => strtolower((string) $p->guruMapel->mapel->nama_mapel))
                ->values();

            $pengampuIds = $pengampus->pluck('id')->all();

            $tugases = Tugas::whereIn('pengampu_kelas_id', $pengampuIds)
                ->orderBy('created_at')
                ->get()
                ->groupBy('pengampu_kelas_id');

            $quizzes = Quiz::whereIn('pengampu_kelas_id', $pengampuIds)
                ->where('status', 'published')
                ->orderBy('created_at')
                ->get()
                ->groupBy('pengampu_kelas_id');

            $ujians = Ujian::whereIn('pengampu_kelas_id', $pengampuIds)
                ->where(function ($q) {
                    $q->where('jenis_ujian', 'reguler')->orWhereNull('jenis_ujian');
                })
                ->where(function ($q) {
                    $q->whereIn('status', ['published', 'completed'])
                        ->orWhere(function ($sub) {
                            $sub->where('status', 'unpublished')->whereHas('seleksiUjians');
                        });
                })
                ->orderBy('waktu_mulai')
                ->orderBy('id')
                ->get()
                ->groupBy('pengampu_kelas_id');

            $allTugasIds = $tugases->flatten()->pluck('id')->all();
            $allQuizIds = $quizzes->flatten()->pluck('id')->all();
            $allUjianIds = $ujians->flatten()->pluck('id')->all();

            $nilaiTugasMap = !empty($allTugasIds)
                ? Nilai::where('siswa_id', $siswa->id)->whereIn('tugas_id', $allTugasIds)->get()->keyBy('tugas_id')
                : collect();

            $nilaiQuizMap = !empty($allQuizIds)
                ? Nilai::where('siswa_id', $siswa->id)->whereIn('quiz_id', $allQuizIds)->get()->keyBy('quiz_id')
                : collect();

            $seleksiUjianMap = !empty($allUjianIds)
                ? SeleksiUjian::where('siswa_id', $siswa->id)->whereIn('ujian_id', $allUjianIds)->get()->keyBy('ujian_id')
                : collect();

            // Fallback nilai susulan/remidi anak untuk siswa ini
            $childUjianFallback = [];
            if (!empty($allUjianIds)) {
                $childUjians = Ujian::whereIn('parent_ujian_id', $allUjianIds)
                    ->get(['id', 'parent_ujian_id']);

                if ($childUjians->isNotEmpty()) {
                    $childToParent = $childUjians->pluck('parent_ujian_id', 'id')->all();
                    $childSeleksis = SeleksiUjian::where('siswa_id', $siswa->id)
                        ->whereIn('ujian_id', array_keys($childToParent))
                        ->where(function ($q) {
                            $q->where('status', 'selesai')->orWhereNotNull('waktu_selesai');
                        })
                        ->whereNotNull('nilai_akhir')
                        ->get();

                    foreach ($childSeleksis as $cs) {
                        $parentId = (int) ($childToParent[$cs->ujian_id] ?? 0);
                        if ($parentId <= 0) {
                            continue;
                        }
                        if (!isset($childUjianFallback[$parentId]) || (float) $cs->nilai_akhir > (float) $childUjianFallback[$parentId]->nilai_akhir) {
                            $childUjianFallback[$parentId] = $cs;
                        }
                    }
                }
            }

            $now = now();

            // Poin 5: Kelompokkan pengampu per mapel_id agar pengampu ganda tidak duplikat/overwrite
            $pengampusByMapel = $pengampus
                ->groupBy(fn ($p) => $p->guruMapel->mapel_id)
                ->sortBy(fn ($group) => strtolower((string) $group->first()->guruMapel->mapel->nama_mapel))
                ->values();

            $detailMapels = $pengampusByMapel->map(function ($pkGroup) use (
                $siswa,
                $tugases,
                $quizzes,
                $ujians,
                $nilaiTugasMap,
                $nilaiQuizMap,
                $seleksiUjianMap,
                $childUjianFallback,
                $hitungKosong,
                $metodeHitung,
                $now
            ) {
                $firstPk = $pkGroup->first();
                $mapel = $firstPk->guruMapel->mapel;
                $guruNames = $pkGroup
                    ->map(fn ($p) => $p->guruMapel?->guru?->nama)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                $kkm = (float) ($mapel->kkm ?? 75);

                $pkTugases = $pkGroup->flatMap(fn ($pk) => $tugases->get($pk->id) ?? collect())->unique('id')->sortBy('created_at')->values();
                $pkQuizzes = $pkGroup->flatMap(fn ($pk) => $quizzes->get($pk->id) ?? collect())->unique('id')->sortBy('created_at')->values();
                $pkUjians = $pkGroup->flatMap(fn ($pk) => $ujians->get($pk->id) ?? collect())
                    ->unique('id')
                    ->filter(fn ($uj) => $this->isUjianWajibUntukSiswa($uj, (int) $siswa->id))
                    ->sortBy('waktu_mulai')
                    ->values();

                // Rincian Tugas
                $tugasItems = $pkTugases->map(function ($t) use ($nilaiTugasMap, $now) {
                    $n = $nilaiTugasMap->get($t->id);
                    $status = 'belum_mengumpulkan';
                    if ($n) {
                        $status = $n->nilai !== null ? 'dinilai' : 'menunggu_penilaian';
                    }

                    return [
                        'id' => $t->id,
                        'judul' => $t->judul,
                        'deadline' => $t->deadline,
                        'is_past_due' => (bool) ($t->deadline && $now->greaterThan($t->deadline)),
                        'nilai' => $n?->nilai !== null ? round((float) $n->nilai, 2) : null,
                        'status_pengumpulan' => $n?->status,
                        'status' => $status,
                    ];
                })->values();

                // Rincian Kuis
                $quizItems = $pkQuizzes->map(function ($qz) use ($nilaiQuizMap, $now) {
                    $n = $nilaiQuizMap->get($qz->id);
                    $selesai = $n && $n->status === 'selesai' && $n->nilai !== null;

                    return [
                        'id' => $qz->id,
                        'judul' => $qz->judul,
                        'is_ended' => (bool) ($qz->waktu_selesai && $now->greaterThan($qz->waktu_selesai)),
                        'nilai' => $selesai ? round((float) $n->nilai, 2) : null,
                        'durasi' => $n?->durasi_formatted,
                        'status' => $selesai ? 'selesai' : 'belum_dikerjakan',
                    ];
                })->values();

                // Rincian Ujian (KKM mengikuti kolom kkm pada tabel mapels)
                $ujianItems = $pkUjians->map(function ($uj) use ($seleksiUjianMap, $childUjianFallback, $kkm, $now) {
                    $s = $seleksiUjianMap->get($uj->id);
                    $selesai = $s && ($s->status === 'selesai' || !is_null($s->waktu_selesai)) && $s->nilai_akhir !== null;
                    $fallback = !$selesai ? ($childUjianFallback[$uj->id] ?? null) : null;
                    if ($fallback) {
                        $s = $fallback;
                        $selesai = true;
                    }

                    return [
                        'id' => $uj->id,
                        'judul' => $uj->judul,
                        'kkm' => $kkm,
                        'waktu_mulai' => $uj->waktu_mulai,
                        'is_ended' => (bool) ($uj->status === 'completed' || ($uj->deadline && $now->greaterThan($uj->deadline))),
                        'nilai_awal' => $selesai ? round((float) ($s->nilai_awal ?? $s->nilai_akhir), 2) : null,
                        'nilai_akhir' => $selesai ? round((float) $s->nilai_akhir, 2) : null,
                        'jumlah_remidi' => (int) ($s->jumlah_remidi ?? 0),
                        'status' => $selesai ? 'selesai' : ($s ? 'sedang_dikerjakan' : 'belum_ujian'),
                    ];
                })->values();

                // Poin 2: Hitung 0 hanya untuk item yang sudah melewati tenggat / selesai
                $tugasVals = $tugasItems->map(function ($item) use ($hitungKosong) {
                    if ($item['nilai'] !== null) {
                        return $item['nilai'];
                    }

                    return ($hitungKosong === 'nol' && $item['is_past_due']) ? 0.0 : null;
                })->filter(fn ($v) => $v !== null);

                $quizVals = $quizItems->map(function ($item) use ($hitungKosong) {
                    if ($item['nilai'] !== null) {
                        return $item['nilai'];
                    }

                    return ($hitungKosong === 'nol' && $item['is_ended']) ? 0.0 : null;
                })->filter(fn ($v) => $v !== null);

                $ujianVals = $ujianItems->map(function ($item) use ($hitungKosong) {
                    if ($item['nilai_akhir'] !== null) {
                        return $item['nilai_akhir'];
                    }

                    return ($hitungKosong === 'nol' && $item['is_ended']) ? 0.0 : null;
                })->filter(fn ($v) => $v !== null);

                $rataTugas = $tugasVals->isNotEmpty() ? round($tugasVals->avg(), 2) : null;
                $rataKuis = $quizVals->isNotEmpty() ? round($quizVals->avg(), 2) : null;
                $rataUjian = $ujianVals->isNotEmpty() ? round($ujianVals->avg(), 2) : null;

                $nilaiAkhir = self::hitungNilaiAkhirKomponen($rataTugas, $rataKuis, $rataUjian, $metodeHitung);

                $status = 'belum_ada';
                if ($nilaiAkhir !== null) {
                    $status = $nilaiAkhir >= $kkm ? 'tuntas' : 'belum_tuntas';
                }

                return [
                    'pengampu_kelas_id' => $firstPk->id,
                    'mapel_id' => $mapel->id,
                    'nama_mapel' => $mapel->nama_mapel,
                    'tipe_label' => $mapel->tipe_label,
                    'kkm' => $kkm,
                    'nama_guru' => !empty($guruNames) ? implode(', ', $guruNames) : '-',
                    'rata_tugas' => $rataTugas,
                    'rata_kuis' => $rataKuis,
                    'rata_ujian' => $rataUjian,
                    'nilai_akhir' => $nilaiAkhir,
                    'predikat' => self::hitungPredikat($nilaiAkhir, $kkm),
                    'status' => $status,
                    'tugas_items' => $tugasItems,
                    'quiz_items' => $quizItems,
                    'ujian_items' => $ujianItems,
                ];
            });
        }

        $nilaiValid = $detailMapels->pluck('nilai_akhir')->filter(fn ($v) => $v !== null);
        $rataKeseluruhan = $nilaiValid->isNotEmpty() ? round($nilaiValid->avg(), 2) : null;
        $rataKkm = $detailMapels->isNotEmpty() ? round((float) $detailMapels->avg('kkm'), 2) : 75.0;

        // Evaluasi kesiapan ekspor Transkrip Detail Siswa (dikunci sementara jika nilai siswa belum lengkap)
        $transkripReasons = [];
        $tugasMenungguCount = 0;
        $tugasBelumCount = 0;
        $kuisBelumCount = 0;
        $ujianBelumCount = 0;
        $mapelBelumAdaNilaiCount = 0;

        if (!$kelas || $detailMapels->isEmpty()) {
            $transkripReasons[] = 'Belum ada mata pelajaran aktif pada periode ini untuk siswa tersebut.';
        } else {
            foreach ($detailMapels as $dm) {
                if ($dm['nilai_akhir'] === null) {
                    $mapelBelumAdaNilaiCount++;
                }

                foreach ($dm['tugas_items'] as $ti) {
                    if ($ti['status'] === 'menunggu_penilaian') {
                        $tugasMenungguCount++;
                    } elseif ($ti['nilai'] === null && !($hitungKosong === 'nol' && !empty($ti['is_past_due']))) {
                        $tugasBelumCount++;
                    }
                }

                foreach ($dm['quiz_items'] as $qi) {
                    if ($qi['nilai'] === null && !($hitungKosong === 'nol' && !empty($qi['is_ended']))) {
                        $kuisBelumCount++;
                    }
                }

                foreach ($dm['ujian_items'] as $ui) {
                    if ($ui['nilai_akhir'] === null && !($hitungKosong === 'nol' && !empty($ui['is_ended']))) {
                        $ujianBelumCount++;
                    }
                }
            }

            if ($tugasMenungguCount > 0) {
                $transkripReasons[] = "{$tugasMenungguCount} tugas sudah dikumpulkan siswa tetapi belum dinilai guru.";
            }
            if ($tugasBelumCount > 0) {
                $transkripReasons[] = "{$tugasBelumCount} tugas belum dikumpulkan/dinilai.";
            }
            if ($kuisBelumCount > 0) {
                $transkripReasons[] = "{$kuisBelumCount} kuis belum diselesaikan.";
            }
            if ($ujianBelumCount > 0) {
                $transkripReasons[] = "{$ujianBelumCount} ujian belum diselesaikan.";
            }
            if ($mapelBelumAdaNilaiCount > 0) {
                $transkripReasons[] = "{$mapelBelumAdaNilaiCount} mata pelajaran belum memiliki nilai akhir.";
            }
        }

        $transkripBlocked = count($transkripReasons) > 0;
        $transkripReadiness = [
            'blocked' => $transkripBlocked,
            'reasons' => $transkripReasons,
            'block_reason' => $transkripBlocked
                ? 'Ekspor PDF Transkrip dikunci sementara karena nilai siswa belum lengkap: ' . implode(' ', $transkripReasons)
                : null,
            'tugas_menunggu' => $tugasMenungguCount,
            'tugas_belum' => $tugasBelumCount,
            'kuis_belum' => $kuisBelumCount,
            'ujian_belum' => $ujianBelumCount,
            'mapel_belum_ada' => $mapelBelumAdaNilaiCount,
        ];

        return [
            'siswa' => $siswa,
            'kelas' => $kelas,
            'waliKelas' => $waliKelas,
            'periods' => $periods,
            'selectedPeriod' => $selectedPeriod,
            'selectedPeriodId' => $selectedPeriodId,
            'hitungKosong' => $hitungKosong,
            'metodeHitung' => $metodeHitung,
            'predikatThreshold' => self::predikatThreshold($rataKkm),
            'detailMapels' => $detailMapels,
            'transkripReadiness' => $transkripReadiness,
            'summary' => [
                'total_mapel' => $detailMapels->count(),
                'mapel_dinilai' => $nilaiValid->count(),
                'mapel_tuntas' => $detailMapels->where('status', 'tuntas')->count(),
                'mapel_belum_tuntas' => $detailMapels->where('status', 'belum_tuntas')->count(),
                'rata_keseluruhan' => $rataKeseluruhan,
                'rata_kkm' => $rataKkm,
                'predikat' => self::hitungPredikat($rataKeseluruhan, $rataKkm),
            ],
        ];
    }

    /**
     * Membangun data statistik nilai riil & dinamis untuk Dashboard Siswa (Web & API).
     */
    public function buildSiswaStatistik(?Siswa $siswa, ?int $kelasId = null, ?AcademicPeriod $period = null): array
    {
        $period = $period ?? AcademicPeriod::current();
        $periodId = $period?->id;

        if ($siswa && !$kelasId) {
            $anggota = AnggotaKelas::where('siswa_id', $siswa->id)
                ->when($periodId, fn ($q) => $q->where('academic_period_id', $periodId))
                ->first();
            $kelasId = $anggota?->kelas_id ?? $siswa->kelas?->id;
        }

        $pengampus = collect();
        if ($siswa && $kelasId) {
            $pengampus = PengampuKelas::with(['guruMapel.mapel', 'guruMapel.guru'])
                ->where('kelas_id', $kelasId)
                ->when($periodId, fn ($q) => $q->where('academic_period_id', $periodId))
                ->get()
                ->filter(fn ($p) => $p->guruMapel?->mapel && $p->guruMapel->mapel->isAccessibleBySiswa($siswa))
                ->sortBy(fn ($p) => strtolower((string) $p->guruMapel->mapel->nama_mapel))
                ->values();
        }

        $pengampuIds = $pengampus->pluck('id')->all();
        $siswaId = $siswa?->id;

        $tugases = collect();
        $quizzes = collect();
        $ujians = collect();
        $nilaiTugasList = collect();
        $nilaiQuizList = collect();
        $seleksiUjianList = collect();

        if ($siswaId && !empty($pengampuIds)) {
            $tugases = Tugas::whereIn('pengampu_kelas_id', $pengampuIds)
                ->select('id', 'judul', 'pengampu_kelas_id', 'created_at')
                ->get();

            $quizzes = Quiz::whereIn('pengampu_kelas_id', $pengampuIds)
                ->where('status', 'published')
                ->select('id', 'judul', 'pengampu_kelas_id', 'created_at')
                ->get();

            $ujians = Ujian::whereIn('pengampu_kelas_id', $pengampuIds)
                ->where(function ($q) {
                    $q->where('jenis_ujian', 'reguler')->orWhereNull('jenis_ujian');
                })
                ->where(function ($q) {
                    $q->whereIn('status', ['published', 'completed'])
                        ->orWhere(function ($sub) {
                            $sub->where('status', 'unpublished')->whereHas('seleksiUjians');
                        });
                })
                ->select('id', 'judul', 'kkm', 'pengampu_kelas_id', 'waktu_mulai', 'created_at', 'peserta_khusus')
                ->get()
                ->filter(fn ($uj) => $this->isUjianWajibUntukSiswa($uj, (int) $siswaId))
                ->values();

            $tugasIds = $tugases->pluck('id')->all();
            if (!empty($tugasIds)) {
                $nilaiTugasList = Nilai::where('siswa_id', $siswaId)
                    ->whereIn('tugas_id', $tugasIds)
                    ->whereNotNull('nilai')
                    ->select('id', 'siswa_id', 'tugas_id', 'nilai', 'status', 'created_at', 'updated_at')
                    ->get();
            }

            $quizIds = $quizzes->pluck('id')->all();
            if (!empty($quizIds)) {
                $nilaiQuizList = Nilai::where('siswa_id', $siswaId)
                    ->whereIn('quiz_id', $quizIds)
                    ->where('status', 'selesai')
                    ->whereNotNull('nilai')
                    ->select('id', 'siswa_id', 'quiz_id', 'nilai', 'status', 'created_at', 'updated_at')
                    ->get();
            }

            $ujianIds = $ujians->pluck('id')->all();
            if (!empty($ujianIds)) {
                $seleksiUjianList = SeleksiUjian::where('siswa_id', $siswaId)
                    ->whereIn('ujian_id', $ujianIds)
                    ->where(function ($q) {
                        $q->where('status', 'selesai')->orWhereNotNull('waktu_selesai');
                    })
                    ->whereNotNull('nilai_akhir')
                    ->select('id', 'siswa_id', 'ujian_id', 'nilai_awal', 'nilai_akhir', 'waktu_selesai', 'status', 'created_at', 'updated_at')
                    ->get();
            }
        }

        // Hitung rata-rata riil per komponen
        $avgTugasReal = $nilaiTugasList->isNotEmpty() ? round((float) $nilaiTugasList->avg('nilai'), 1) : null;
        $avgQuizReal = $nilaiQuizList->isNotEmpty() ? round((float) $nilaiQuizList->avg('nilai'), 1) : null;
        $avgUjianReal = $seleksiUjianList->isNotEmpty() ? round((float) $seleksiUjianList->avg('nilai_akhir'), 1) : null;

        $komponenAktif = array_values(array_filter(
            [$avgTugasReal, $avgQuizReal, $avgUjianReal],
            fn ($v) => $v !== null
        ));

        $hasRealData = count($komponenAktif) > 0;
        $rataRataTugas = $avgTugasReal ?? 0.0;
        $rataRataQuiz = $avgQuizReal ?? 0.0;
        $rataRataUjian = $avgUjianReal ?? 0.0;
        $rataRataSemua = $hasRealData
            ? round(array_sum($komponenAktif) / count($komponenAktif), 1)
            : 0.0;

        if (!$hasRealData) {
            $kategoriNilai = 'Belum Ada Data';
        } elseif ($rataRataSemua >= 90.0) {
            $kategoriNilai = 'Sangat Baik';
        } elseif ($rataRataSemua >= 80.0) {
            $kategoriNilai = 'Baik';
        } elseif ($rataRataSemua >= 70.0) {
            $kategoriNilai = 'Cukup';
        } else {
            $kategoriNilai = 'Perlu Bimbingan';
        }

        $donutDegree = $hasRealData
            ? (int) round((min(100.0, max(0.0, $rataRataSemua)) / 100.0) * 360)
            : 0;

        // Data nilai riil per Mata Pelajaran (gabungan Tugas, Kuis, Ujian)
        $tugasByPengampu = $tugases->groupBy('pengampu_kelas_id');
        $quizByPengampu = $quizzes->groupBy('pengampu_kelas_id');
        $ujianByPengampu = $ujians->groupBy('pengampu_kelas_id');

        $nilaiTugasMap = $nilaiTugasList->keyBy('tugas_id');
        $nilaiQuizMap = $nilaiQuizList->keyBy('quiz_id');
        $seleksiUjianMap = $seleksiUjianList->keyBy('ujian_id');

        $listNilaiMapel = [];
        foreach ($pengampus as $index => $pk) {
            $mapel = $pk->guruMapel->mapel;
            $kkm = (float) ($mapel->kkm ?? 75);

            $pkTugasVals = [];
            foreach (($tugasByPengampu->get($pk->id) ?? collect()) as $t) {
                $n = $nilaiTugasMap->get($t->id);
                if ($n && $n->nilai !== null) {
                    $pkTugasVals[] = (float) $n->nilai;
                }
            }
            $rataTugasMapel = count($pkTugasVals) > 0 ? round(array_sum($pkTugasVals) / count($pkTugasVals), 1) : null;

            $pkQuizVals = [];
            foreach (($quizByPengampu->get($pk->id) ?? collect()) as $qz) {
                $n = $nilaiQuizMap->get($qz->id);
                if ($n && $n->nilai !== null) {
                    $pkQuizVals[] = (float) $n->nilai;
                }
            }
            $rataQuizMapel = count($pkQuizVals) > 0 ? round(array_sum($pkQuizVals) / count($pkQuizVals), 1) : null;

            $pkUjianVals = [];
            foreach (($ujianByPengampu->get($pk->id) ?? collect()) as $uj) {
                $s = $seleksiUjianMap->get($uj->id);
                if ($s && $s->nilai_akhir !== null) {
                    $pkUjianVals[] = (float) $s->nilai_akhir;
                }
            }
            $rataUjianMapel = count($pkUjianVals) > 0 ? round(array_sum($pkUjianVals) / count($pkUjianVals), 1) : null;

            $mapelKomponen = array_values(array_filter(
                [$rataTugasMapel, $rataQuizMapel, $rataUjianMapel],
                fn ($v) => $v !== null
            ));
            $nilaiMapel = count($mapelKomponen) > 0
                ? round(array_sum($mapelKomponen) / count($mapelKomponen), 1)
                : null;

            $visual = $this->resolveMapelVisual((string) $mapel->nama_mapel, $index);

            $listNilaiMapel[] = [
                'id' => $mapel->id,
                'mapel_id' => $mapel->id,
                'nama' => $mapel->nama_mapel,
                'kode_mapel' => $mapel->kode_mapel ?? null,
                'kkm' => $kkm,
                'nilai' => $nilaiMapel,
                'has_nilai' => $nilaiMapel !== null,
                'tuntas' => $nilaiMapel !== null ? $nilaiMapel >= $kkm : null,
                'rata_tugas' => $rataTugasMapel,
                'rata_kuis' => $rataQuizMapel,
                'rata_ujian' => $rataUjianMapel,
                'color' => $visual['color'],
                'type' => $visual['type'],
            ];
        }

        // Perkembangan nilai bulanan riil (dinamis mengikuti periode akademik / data penilaian)
        $perkembanganNilai = $this->buildPerkembanganNilaiBulanan(
            $period,
            $nilaiTugasList,
            $nilaiQuizList,
            $seleksiUjianList
        );

        return [
            'has_real_data' => $hasRealData,
            'has_tugas_data' => $avgTugasReal !== null,
            'has_quiz_data' => $avgQuizReal !== null,
            'has_ujian_data' => $avgUjianReal !== null,
            'rata_rata_semua' => $rataRataSemua,
            'rata_rata_tugas' => $rataRataTugas,
            'rata_rata_quiz' => $rataRataQuiz,
            'rata_rata_ujian' => $rataRataUjian,
            'tugas_dinilai' => $nilaiTugasList->count(),
            'tugas_total' => $tugases->count(),
            'kuis_dinilai' => $nilaiQuizList->count(),
            'kuis_total' => $quizzes->count(),
            'ujian_dinilai' => $seleksiUjianList->count(),
            'ujian_total' => $ujians->count(),
            'kategori_nilai' => $kategoriNilai,
            'donut_degree' => $donutDegree,
            'list_nilai_mapel' => $listNilaiMapel,
            'perkembangan_nilai' => $perkembanganNilai,
        ];
    }

    /**
     * Tentukan warna & tipe ikon visual untuk kartu mata pelajaran.
     */
    private function resolveMapelVisual(string $namaMapel, int $index): array
    {
        $lower = mb_strtolower($namaMapel);

        if (str_contains($lower, 'matematika') || str_contains($lower, 'math')) {
            return ['color' => '#2563EB', 'type' => 'math'];
        }
        if (str_contains($lower, 'indonesia')) {
            return ['color' => '#EF4444', 'type' => 'book'];
        }
        if (str_contains($lower, 'inggris') || str_contains($lower, 'english')) {
            return ['color' => '#6366F1', 'type' => 'letters'];
        }
        if (str_contains($lower, 'ipa') || str_contains($lower, 'sains') || str_contains($lower, 'biologi') || str_contains($lower, 'fisika') || str_contains($lower, 'kimia')) {
            return ['color' => '#10B981', 'type' => 'beaker'];
        }
        if (str_contains($lower, 'ips') || str_contains($lower, 'sosial') || str_contains($lower, 'geografi') || str_contains($lower, 'sejarah')) {
            return ['color' => '#F59E0B', 'type' => 'globe'];
        }
        if (str_contains($lower, 'pkn') || str_contains($lower, 'ppkn') || str_contains($lower, 'kewarganegaraan')) {
            return ['color' => '#06B6D4', 'type' => 'group'];
        }

        $palette = ['#2563EB', '#EF4444', '#6366F1', '#10B981', '#F59E0B', '#06B6D4', '#8B5CF6', '#EC4899'];

        return [
            'color' => $palette[$index % count($palette)],
            'type' => 'default',
        ];
    }

    /**
     * Membangun seri grafik perkembangan nilai bulanan riil dari data Tugas, Kuis, dan Ujian.
     */
    private function buildPerkembanganNilaiBulanan(
        ?AcademicPeriod $period,
        Collection $nilaiTugasList,
        Collection $nilaiQuizList,
        Collection $seleksiUjianList
    ): array {
        $groupByMonth = function (Collection $items, callable $dateResolver, callable $scoreResolver): array {
            $buckets = [];
            foreach ($items as $item) {
                $dt = $dateResolver($item);
                if (!$dt) {
                    continue;
                }
                $key = Carbon::parse($dt)->format('Y-m');
                $buckets[$key][] = (float) $scoreResolver($item);
            }

            $averages = [];
            foreach ($buckets as $key => $scores) {
                $averages[$key] = [
                    'avg' => round(array_sum($scores) / count($scores), 1),
                    'count' => count($scores),
                ];
            }

            return $averages;
        };

        $tugasByMonth = $groupByMonth(
            $nilaiTugasList,
            fn ($n) => $n->updated_at ?? $n->created_at,
            fn ($n) => $n->nilai
        );

        $quizByMonth = $groupByMonth(
            $nilaiQuizList,
            fn ($n) => $n->updated_at ?? $n->created_at,
            fn ($n) => $n->nilai
        );

        $ujianByMonth = $groupByMonth(
            $seleksiUjianList,
            fn ($s) => $s->waktu_selesai ?? $s->updated_at ?? $s->created_at,
            fn ($s) => $s->nilai_akhir
        );

        $allDataMonths = array_unique(array_merge(
            array_keys($tugasByMonth),
            array_keys($quizByMonth),
            array_keys($ujianByMonth)
        ));
        sort($allDataMonths);

        $monthSlots = $this->resolveSemesterMonths($period, $allDataMonths);

        $slotCount = count($monthSlots);
        $xStart = 70;
        $xEnd = 490;
        $xCoords = [];
        for ($i = 0; $i < $slotCount; $i++) {
            $xCoords[] = $slotCount > 1
                ? (int) round($xStart + ($i * ($xEnd - $xStart) / ($slotCount - 1)))
                : (int) round(($xStart + $xEnd) / 2);
        }

        $shortNames = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];
        $fullNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
            7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $buildSeries = function (array $byMonth) use ($monthSlots, $xCoords, $fullNames): array {
            $coords = [];
            $pointsArr = [];
            foreach ($monthSlots as $idx => $ym) {
                if (!isset($byMonth[$ym])) {
                    continue;
                }
                $score = min(100.0, max(0.0, (float) $byMonth[$ym]['avg']));
                $x = $xCoords[$idx];
                // Y-axis SVG: 100 -> 20, 0 -> 195 (tinggi 175px)
                $y = round(195 - ($score / 100.0) * 175, 1);
                $monthNum = (int) substr($ym, 5, 2);
                $yearNum = substr($ym, 0, 4);

                $coords[] = [
                    'x' => $x,
                    'y' => $y,
                    'nilai' => $score,
                    'jumlah' => $byMonth[$ym]['count'],
                    'bulan' => ($fullNames[$monthNum] ?? $ym) . ' ' . $yearNum,
                    'index' => $idx,
                ];
                $pointsArr[] = "{$x},{$y}";
            }

            return [
                'points' => count($pointsArr) >= 2 ? implode(' ', $pointsArr) : '',
                'coords' => $coords,
            ];
        };

        $bulanLabels = [];
        $monthlySummary = [];
        foreach ($monthSlots as $idx => $ym) {
            $monthNum = (int) substr($ym, 5, 2);
            $yearNum = substr($ym, 0, 4);
            $short = $shortNames[$monthNum] ?? $ym;
            $full = ($fullNames[$monthNum] ?? $ym) . ' ' . $yearNum;

            $bulanLabels[] = $short;
            $monthlySummary[] = [
                'ym' => $ym,
                'label' => $short,
                'bulan_penuh' => $full,
                'x' => $xCoords[$idx],
                'tugas' => $tugasByMonth[$ym]['avg'] ?? null,
                'kuis' => $quizByMonth[$ym]['avg'] ?? null,
                'ujian' => $ujianByMonth[$ym]['avg'] ?? null,
            ];
        }

        $tugasSeries = $buildSeries($tugasByMonth);
        $kuizSeries = $buildSeries($quizByMonth);
        $ujianSeries = $buildSeries($ujianByMonth);

        $hasChartData = !empty($tugasSeries['coords']) || !empty($kuizSeries['coords']) || !empty($ujianSeries['coords']);

        return [
            'bulan' => $bulanLabels,
            'x_coords' => $xCoords,
            'tugas' => $tugasSeries,
            'kuiz' => $kuizSeries,
            'ujian' => $ujianSeries,
            'monthly_summary' => $monthlySummary,
            'has_chart_data' => $hasChartData,
        ];
    }

    /**
     * Menentukan 6 slot bulan (YYYY-MM) sesuai semester aktif atau rentang data riil siswa.
     */
    private function resolveSemesterMonths(?AcademicPeriod $period, array $allDataMonths): array
    {
        $slots = [];

        if ($period && $period->tanggal_mulai && $period->tanggal_selesai) {
            $cursor = $period->tanggal_mulai->copy()->startOfMonth();
            $end = $period->tanggal_selesai->copy()->startOfMonth();
            while ($cursor->lte($end) && count($slots) < 6) {
                $slots[] = $cursor->format('Y-m');
                $cursor->addMonth();
            }
        }

        if (empty($slots)) {
            $startYear = (int) now()->format('Y');
            if ($period && preg_match('/^(\d{4})/', (string) $period->tahun_ajaran, $m)) {
                $startYear = (int) $m[1];
            }

            $isGenap = $period && strtolower((string) $period->semester) === 'genap';
            $cursor = $isGenap
                ? Carbon::create($startYear + 1, 1, 1)
                : Carbon::create($startYear, 7, 1);

            for ($i = 0; $i < 6; $i++) {
                $slots[] = $cursor->copy()->addMonths($i)->format('Y-m');
            }
        }

        // Jika ada data riil namun seluruhnya berada di luar rentang default semester,
        // geser jendela 6 bulan hingga bulan data terbaru agar grafik tetap menampilkan data riil.
        if (!empty($allDataMonths) && empty(array_intersect($slots, $allDataMonths))) {
            $latestMonth = Carbon::createFromFormat('Y-m', end($allDataMonths))->startOfMonth();
            $slots = [];
            for ($i = 5; $i >= 0; $i--) {
                $slots[] = $latestMonth->copy()->subMonths($i)->format('Y-m');
            }
        }

        return $slots;
    }
}
