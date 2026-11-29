<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Inventory;
use App\Models\Item;
use App\Models\Kelas;
use App\Models\KelasPeriod;
use App\Models\PengampuKelas;
use App\Models\Siswa;
use App\Models\User;
use App\Models\UserDeviceToken;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AcademicPeriodService
{
    public function getActivePeriod(): AcademicPeriod
    {
        return AcademicPeriod::current();
    }

    /**
     * Mengaktifkan satu periode akademik, menonaktifkan yang lain,
     * dan menyinkronkan snapshot Wali Kelas & Jadwal kelas sesuai periode tersebut.
     */
    public function activatePeriod(AcademicPeriod $period): AcademicPeriod
    {
        return DB::transaction(function () use ($period) {
            $previousActive = AcademicPeriod::where('is_active', true)->first();
            if ($previousActive && $previousActive->id !== $period->id) {
                $this->captureKelasSnapshotsForPeriod($previousActive);
            }

            AcademicPeriod::where('id', '!=', $period->id)->update(['is_active' => false]);
            $period->update(['is_active' => true]);

            $this->applyKelasSnapshotsForPeriod($period);

            return $period->fresh();
        });
    }

    /**
     * Mengunci atau membuka kunci periode akademik (Arsip Read-Only / Tutup Buku).
     */
    public function toggleLockPeriod(AcademicPeriod $period): AcademicPeriod
    {
        $period->update([
            'is_locked' => !$period->is_locked,
        ]);

        return $period->fresh();
    }

    /**
     * Membuat periode akademik baru (atau mengambil yang sudah ada) lalu mengaktifkannya jika diminta.
     */
    public function createPeriod(
        string $tahunAjaran,
        string $semester,
        ?string $tanggalMulai = null,
        ?string $tanggalSelesai = null,
        bool $activate = false
    ): AcademicPeriod {
        [$startYear, $endYear] = $this->parseYears($tahunAjaran);

        if (!$tanggalMulai || !$tanggalSelesai) {
            if ($semester === 'ganjil') {
                $tanggalMulai   = $tanggalMulai ?? "{$startYear}-07-01";
                $tanggalSelesai = $tanggalSelesai ?? "{$startYear}-12-31";
            } else {
                $tanggalMulai   = $tanggalMulai ?? "{$endYear}-01-01";
                $tanggalSelesai = $tanggalSelesai ?? "{$endYear}-06-30";
            }
        }

        return DB::transaction(function () use ($tahunAjaran, $semester, $tanggalMulai, $tanggalSelesai, $activate) {
            $period = AcademicPeriod::firstOrCreate(
                [
                    'tahun_ajaran' => $tahunAjaran,
                    'semester'     => $semester,
                ],
                [
                    'tanggal_mulai'   => $tanggalMulai,
                    'tanggal_selesai' => $tanggalSelesai,
                    'is_active'       => false,
                ]
            );

            if ($activate) {
                return $this->activatePeriod($period);
            }

            return $period;
        });
    }

    /**
     * Memperbarui data periode akademik (misal koreksi salah input nama tahun ajaran atau tanggal).
     */
    public function updatePeriod(AcademicPeriod $period, array $data): AcademicPeriod
    {
        if ($period->is_locked) {
            throw new \InvalidArgumentException('Periode ini sedang dikunci (Arsip Read-Only). Buka kunci terlebih dahulu untuk mengubah data periode.');
        }

        $period->update([
            'tahun_ajaran'    => $data['tahun_ajaran'],
            'semester'        => $data['semester'],
            'tanggal_mulai'   => $data['tanggal_mulai'] ?? null,
            'tanggal_selesai' => $data['tanggal_selesai'] ?? null,
        ]);

        return $period->fresh();
    }

    /**
     * Menghapus periode akademik jika belum aktif, tidak terkunci, dan belum memiliki relasi data.
     */
    public function deletePeriod(AcademicPeriod $period): void
    {
        if ($period->is_active) {
            throw new \InvalidArgumentException('Periode yang sedang aktif tidak dapat dihapus.');
        }

        if ($period->is_locked) {
            throw new \InvalidArgumentException('Periode yang sedang dikunci tidak dapat dihapus. Buka kunci terlebih dahulu.');
        }

        $hasKelasHistory = Schema::hasTable('kelas_periods')
            && $period->kelasPeriods()
                ->where(fn ($q) => $q->whereNotNull('guru_id')->orWhereNotNull('jadwal'))
                ->exists();

        if ($period->anggotaKelases()->exists() || $period->pengampuKelases()->exists() || $hasKelasHistory) {
            throw new \InvalidArgumentException('Periode ini sudah memiliki riwayat kelas, wali kelas/jadwal, atau pengampu mapel sehingga tidak dapat dihapus.');
        }

        if (Schema::hasTable('kelas_periods')) {
            $period->kelasPeriods()->delete();
        }

        $period->delete();
    }

    /**
     * Menghasilkan saran periode berikutnya (Ganjil -> Genap di TA sama; Genap -> Ganjil TA baru).
     */
    public function suggestNextPeriod(AcademicPeriod $current): array
    {
        [$startYear, $endYear] = $this->parseYears($current->tahun_ajaran);

        if ($current->semester === 'ganjil') {
            return [
                'tahun_ajaran' => $current->tahun_ajaran,
                'semester'     => 'genap',
                'label'        => "{$current->tahun_ajaran} • Genap",
            ];
        }

        $nextTa = $endYear . '/' . ($endYear + 1);
        return [
            'tahun_ajaran' => $nextTa,
            'semester'     => 'ganjil',
            'label'        => "{$nextTa} • Ganjil",
        ];
    }

    /**
     * Menghitung nilai urutan kronologis periode dari string tahun ajaran & semester.
     */
    public function computeSortRank(string $tahunAjaran, string $semester): int
    {
        [$startYear] = $this->parseYears($tahunAjaran);

        return ($startYear * 10) + ($semester === 'genap' ? 2 : 1);
    }

    /**
     * Pergantian semester (mis. Ganjil -> Genap pada tahun ajaran yang sama):
     * Menyalin keanggotaan kelas siswa aktif dan opsional pengampu kelas ke periode tujuan
     * tanpa menghapus histori periode sebelumnya.
     */
    public function copySemesterMemberships(
        AcademicPeriod $from,
        AcademicPeriod $to,
        bool $copyPengampu = true,
        bool $activateTarget = true,
        bool $resetGamification = false
    ): array {
        if ($from->id === $to->id) {
            throw new \InvalidArgumentException('Periode tujuan harus berbeda dari periode asal.');
        }

        if ($to->sort_rank <= $from->sort_rank) {
            throw new \InvalidArgumentException('Periode tujuan harus lebih baru secara kronologis dibandingkan periode asal.');
        }

        if ($to->is_locked) {
            throw new \InvalidArgumentException('Periode tujuan sedang dikunci (Arsip Read-Only). Buka kunci terlebih dahulu.');
        }

        return DB::transaction(function () use ($from, $to, $copyPengampu, $activateTarget, $resetGamification) {
            // Hanya ambil snapshot dari tabel kelases jika periode asal memang sedang aktif (mencegah polusi histori)
            if ($from->is_active) {
                $this->captureKelasSnapshotsForPeriod($from);
            }
            $copiedKelasPeriods = $this->copyKelasPeriodsSafely($from, $to, true);
            $sourceMembers = AnggotaKelas::with('siswa')
                ->where('academic_period_id', $from->id)
                ->get();

            $copiedStudents = 0;
            $affectedStudentIds = [];

            foreach ($sourceMembers as $member) {
                if (!$member->siswa || $member->siswa->status !== 'aktif') {
                    continue;
                }

                $affectedStudentIds[] = (int) $member->siswa_id;

                $created = AnggotaKelas::firstOrCreate(
                    [
                        'siswa_id'           => $member->siswa_id,
                        'academic_period_id' => $to->id,
                    ],
                    [
                        'kelas_id' => $member->kelas_id,
                    ]
                );

                if ($created->wasRecentlyCreated) {
                    $copiedStudents++;
                }
            }

            $pengampuResult = ['copied' => 0, 'skipped' => 0];
            if ($copyPengampu) {
                $pengampuResult = $this->copyPengampuSafely($from, $to);
            }

            $gamificationReset = 0;
            if ($resetGamification && !empty($affectedStudentIds)) {
                $gamificationReset = $this->resetGamificationForStudents($affectedStudentIds);
            }

            if ($activateTarget) {
                $this->activatePeriod($to);
            }

            return [
                'copied_students'      => $copiedStudents,
                'copied_pengampu'      => $pengampuResult['copied'],
                'skipped_pengampu'     => $pengampuResult['skipped'],
                'copied_kelas_periods' => $copiedKelasPeriods,
                'gamification_reset'   => $gamificationReset,
            ];
        });
    }

    /**
     * Kenaikan kelas & kelulusan massal saat pergantian tahun ajaran.
     */
    public function promoteStudents(
        AcademicPeriod $from,
        AcademicPeriod $to,
        array $classMapping,
        array $stayStudentIds = [],
        array $graduateStudentIds = [],
        bool $activateTarget = true,
        bool $copyPengampu = false,
        bool $resetGamification = false,
        bool $copyWaliKelas = false
    ): array {
        if ($from->id === $to->id) {
            throw new \InvalidArgumentException('Periode tujuan kenaikan kelas harus berbeda dari periode asal.');
        }

        if ($to->sort_rank <= $from->sort_rank) {
            throw new \InvalidArgumentException('Periode tujuan kenaikan kelas harus lebih baru secara kronologis dibandingkan periode asal.');
        }

        if ($to->is_locked) {
            throw new \InvalidArgumentException('Periode tujuan sedang dikunci (Arsip Read-Only). Buka kunci terlebih dahulu.');
        }

        return DB::transaction(function () use (
            $from,
            $to,
            $classMapping,
            $stayStudentIds,
            $graduateStudentIds,
            $activateTarget,
            $copyPengampu,
            $resetGamification,
            $copyWaliKelas
        ) {
            if ($from->is_active) {
                $this->captureKelasSnapshotsForPeriod($from);
            }
            $sourceMembers = AnggotaKelas::with('siswa')
                ->where('academic_period_id', $from->id)
                ->get();

            $promotedCount  = 0;
            $stayedCount    = 0;
            $graduatedCount = 0;
            $skippedCount   = 0;
            $activeTargetStudentIds = [];
            $graduatedStudentIds = [];

            foreach ($sourceMembers as $member) {
                $siswa = $member->siswa;
                if (!$siswa || $siswa->status !== 'aktif') {
                    continue;
                }

                $target = $classMapping[$member->kelas_id] ?? null;

                // 1. Kelulusan eksplisit per siswa
                if (in_array((int) $siswa->id, $graduateStudentIds, true)) {
                    $siswa->update(['status' => 'lulus']);
                    $graduatedStudentIds[] = (int) $siswa->id;
                    $graduatedCount++;
                    continue;
                }

                // 2. Pengecualian tinggal kelas (prioritas lebih tinggi daripada mapping kelas 'lulus' / naik kelas)
                if (in_array((int) $siswa->id, $stayStudentIds, true)) {
                    $activeTargetStudentIds[] = (int) $siswa->id;

                    $created = AnggotaKelas::firstOrCreate(
                        [
                            'siswa_id'           => $siswa->id,
                            'academic_period_id' => $to->id,
                        ],
                        [
                            'kelas_id' => $member->kelas_id,
                        ]
                    );
                    if ($created->wasRecentlyCreated) {
                        $stayedCount++;
                    }
                    continue;
                }

                // 3. Kelulusan berdasarkan mapping kelas (misal kelas 9 -> 'lulus')
                if ($target === 'lulus') {
                    $siswa->update(['status' => 'lulus']);
                    $graduatedStudentIds[] = (int) $siswa->id;
                    $graduatedCount++;
                    continue;
                }

                // 4. Kenaikan kelas normal ke kelas tujuan
                if ($target && is_numeric($target)) {
                    $activeTargetStudentIds[] = (int) $siswa->id;

                    $created = AnggotaKelas::firstOrCreate(
                        [
                            'siswa_id'           => $siswa->id,
                            'academic_period_id' => $to->id,
                        ],
                        [
                            'kelas_id' => (int) $target,
                        ]
                    );
                    if ($created->wasRecentlyCreated) {
                        $promotedCount++;
                    }
                    continue;
                }

                // 5. Kelas tidak dipetakan / dilewati
                $skippedCount++;
            }

            $pengampuResult = ['copied' => 0, 'skipped' => 0];
            if ($copyPengampu) {
                $pengampuResult = $this->copyPengampuSafely($from, $to);
            }

            $copiedWaliKelas = 0;
            if ($copyWaliKelas) {
                $copiedWaliKelas = $this->copyKelasPeriodsSafely($from, $to, false);
            }

            $gamificationReset = 0;
            if ($resetGamification && !empty($activeTargetStudentIds)) {
                $gamificationReset = $this->resetGamificationForStudents($activeTargetStudentIds);
            }

            if (!empty($graduatedStudentIds)) {
                $this->revokeGraduatedStudentSessions($graduatedStudentIds);
            }

            if ($activateTarget) {
                $this->activatePeriod($to);
            }

            return [
                'promoted'           => $promotedCount,
                'stayed'             => $stayedCount,
                'graduated'          => $graduatedCount,
                'skipped'            => $skippedCount,
                'copied_pengampu'    => $pengampuResult['copied'],
                'skipped_pengampu'   => $pengampuResult['skipped'],
                'copied_wali_kelas'  => $copiedWaliKelas,
                'gamification_reset' => $gamificationReset,
            ];
        });
    }

    /**
     * Menyimpan snapshot wali kelas & jadwal dari tabel kelases ke kelas_periods untuk periode tertentu (jika belum tercatat).
     */
    protected function captureKelasSnapshotsForPeriod(AcademicPeriod $period): void
    {
        if (!Schema::hasTable('kelas_periods')) {
            return;
        }

        $kelases = Kelas::all(['id', 'guru_id', 'jadwal']);
        foreach ($kelases as $k) {
            if ($k->guru_id === null && empty($k->jadwal)) {
                continue;
            }

            KelasPeriod::firstOrCreate(
                [
                    'kelas_id'           => $k->id,
                    'academic_period_id' => $period->id,
                ],
                [
                    'guru_id' => $k->guru_id,
                    'jadwal'  => $k->jadwal,
                ]
            );
        }
    }

    /**
     * Menerapkan snapshot wali kelas & jadwal dari kelas_periods periode target ke tabel kelases
     * agar seluruh modul yang membaca kelases.guru_id / kelases.jadwal otomatis mengikuti periode aktif.
     */
    protected function applyKelasSnapshotsForPeriod(AcademicPeriod $period): void
    {
        if (!Schema::hasTable('kelas_periods')) {
            return;
        }

        $snapshots = KelasPeriod::where('academic_period_id', $period->id)
            ->get()
            ->keyBy('kelas_id');

        Kelas::$skipPeriodSync = true;
        try {
            // Kosongkan dulu guru_id & jadwal untuk mencegah bentrok unique(guru_id) saat wali kelas bertukar antar periode
            Kelas::query()->update([
                'guru_id' => null,
                'jadwal'  => null,
            ]);

            $assignedGuruIds = [];
            foreach ($snapshots as $kelasId => $snap) {
                $guruId = $snap->guru_id !== null ? (int) $snap->guru_id : null;
                if ($guruId !== null && in_array($guruId, $assignedGuruIds, true)) {
                    $guruId = null;
                } elseif ($guruId !== null) {
                    $assignedGuruIds[] = $guruId;
                }

                Kelas::where('id', $kelasId)->update([
                    'guru_id' => $guruId,
                    'jadwal'  => $snap->jadwal,
                ]);
            }
        } finally {
            Kelas::$skipPeriodSync = false;
        }
    }

    /**
     * Menyalin pengaturan wali kelas (dan opsional jadwal) dari periode asal ke periode tujuan
     * sambil mencegah bentrok satu guru menjadi wali di lebih dari satu kelas pada periode yang sama.
     */
    protected function copyKelasPeriodsSafely(AcademicPeriod $from, AcademicPeriod $to, bool $includeJadwal = true): int
    {
        if (!Schema::hasTable('kelas_periods')) {
            return 0;
        }

        $existingByKelas = KelasPeriod::where('academic_period_id', $to->id)
            ->pluck('id', 'kelas_id')
            ->all();

        $usedGuruIds = KelasPeriod::where('academic_period_id', $to->id)
            ->whereNotNull('guru_id')
            ->pluck('guru_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $sourceSnapshots = KelasPeriod::where('academic_period_id', $from->id)->get();
        $copied = 0;

        foreach ($sourceSnapshots as $snap) {
            if (isset($existingByKelas[$snap->kelas_id])) {
                continue;
            }

            $guruId = $snap->guru_id !== null ? (int) $snap->guru_id : null;
            if ($guruId !== null && in_array($guruId, $usedGuruIds, true)) {
                $guruId = null;
            }

            $jadwal = $includeJadwal ? $snap->jadwal : null;
            if ($guruId === null && empty($jadwal)) {
                continue;
            }

            $created = KelasPeriod::firstOrCreate(
                [
                    'kelas_id'           => $snap->kelas_id,
                    'academic_period_id' => $to->id,
                ],
                [
                    'guru_id' => $guruId,
                    'jadwal'  => $jadwal,
                ]
            );

            if ($created->wasRecentlyCreated) {
                $copied++;
                if ($guruId !== null) {
                    $usedGuruIds[] = $guruId;
                }
            }
        }

        return $copied;
    }

    /**
     * Cabut sesi aktif & token FCM perangkat untuk siswa yang baru saja diluluskan.
     */
    protected function revokeGraduatedStudentSessions(array $siswaIds): void
    {
        $userIds = User::whereIn('siswa_id', array_values(array_unique($siswaIds)))
            ->pluck('id')
            ->all();

        if (empty($userIds)) {
            return;
        }

        // Nonaktifkan status akun user milik siswa yang lulus agar konsisten dengan SiswaController & UserController
        User::whereIn('id', $userIds)->update(['status' => 'nonaktif']);

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->whereIn('user_id', $userIds)->delete();
        }

        if (Schema::hasTable('user_device_tokens')) {
            UserDeviceToken::whereIn('user_id', $userIds)->delete();
        }

        if (Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->whereIn('tokenable_id', $userIds)
                ->delete();
        }
    }

    /**
     * Menyalin penugasan PengampuKelas secara aman dengan melewati konflik (kelas + mapel sudah terisi di periode tujuan).
     */
    protected function copyPengampuSafely(AcademicPeriod $from, AcademicPeriod $to): array
    {
        $sourcePengampus = PengampuKelas::with('guruMapel')
            ->where('academic_period_id', $from->id)
            ->get();

        $copied = 0;
        $skipped = 0;

        foreach ($sourcePengampus as $pk) {
            $mapelId = $pk->guruMapel?->mapel_id;
            if (!$mapelId) {
                $skipped++;
                continue;
            }

            // Cek apakah kelas + mapel ini sudah memiliki pengampu di periode tujuan
            $alreadyExists = PengampuKelas::where('kelas_id', $pk->kelas_id)
                ->where('academic_period_id', $to->id)
                ->whereHas('guruMapel', fn ($q) => $q->where('mapel_id', $mapelId))
                ->exists();

            if ($alreadyExists) {
                $skipped++;
                continue;
            }

            $createdPk = PengampuKelas::firstOrCreate([
                'guru_mapel_id'      => $pk->guru_mapel_id,
                'kelas_id'           => $pk->kelas_id,
                'academic_period_id' => $to->id,
            ]);

            if ($createdPk->wasRecentlyCreated) {
                $copied++;
            }
        }

        return [
            'copied'  => $copied,
            'skipped' => $skipped,
        ];
    }

    /**
     * Reset gamifikasi per periode (Koin, Pity Gacha, dan stok Power kembali ke stok awal).
     * Banner kosmetik yang sudah dibuka siswa tetap dipertahankan.
     */
    public function resetGamificationForStudents(array $studentIds): int
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $studentIds)));
        if (empty($uniqueIds)) {
            return 0;
        }

        Siswa::whereIn('id', $uniqueIds)->update([
            'koin'       => 0,
            'pity_gacha' => 0,
        ]);

        Item::ensureDefaultCatalog();
        $activePowers = Item::powers()->where('is_active', true)->get();

        foreach ($activePowers as $power) {
            $defaultStock = max(0, (int) $power->stok_awal);

            Inventory::whereIn('siswa_id', $uniqueIds)
                ->where('item_id', $power->id)
                ->update(['jumlah' => $defaultStock]);
        }

        return count($uniqueIds);
    }

    private function parseYears(string $tahunAjaran): array
    {
        $parts = preg_split('/[\/\-]/', trim($tahunAjaran));
        $start = isset($parts[0]) && is_numeric($parts[0]) ? (int) $parts[0] : (int) Carbon::now()->format('Y');
        $end   = isset($parts[1]) && is_numeric($parts[1]) ? (int) $parts[1] : ($start + 1);

        return [$start, $end];
    }
}
