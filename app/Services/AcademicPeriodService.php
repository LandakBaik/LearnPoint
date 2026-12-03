<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\GuruMapel;
use App\Models\GuruMapelPeriod;
use App\Models\Inventory;
use App\Models\Item;
use App\Models\Kelas;
use App\Models\KelasPeriod;
use App\Models\PengampuKelas;
use App\Models\Siswa;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Models\WaliMurid;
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
     * Menghasilkan tanggal mulai & selesai default berdasarkan Tahun Ajaran dan Semester.
     *
     * @return array{0: string, 1: string}
     */
    public function defaultDatesFor(string $tahunAjaran, string $semester): array
    {
        [$startYear, $endYear] = $this->parseYears($tahunAjaran);

        if ($semester === 'ganjil') {
            return ["{$startYear}-07-01", "{$startYear}-12-31"];
        }

        return ["{$endYear}-01-01", "{$endYear}-06-30"];
    }

    /**
     * Mengaktifkan satu periode akademik, menonaktifkan yang lain,
     * menyinkronkan snapshot Wali Kelas & Jadwal (Kelas + Guru),
     * serta mengeksekusi kelulusan tertunda (jika ada) atau pemulihan alumni.
     */
    public function activatePeriod(AcademicPeriod $period, bool $restoreGraduatedAfter = false): AcademicPeriod
    {
        return DB::transaction(function () use ($period, $restoreGraduatedAfter) {
            $previousActive = AcademicPeriod::where('is_active', true)->first();
            if ($previousActive && $previousActive->id !== $period->id) {
                $this->captureKelasSnapshotsForPeriod($previousActive);
                $this->captureGuruMapelSnapshotsForPeriod($previousActive);
            }

            AcademicPeriod::where('id', '!=', $period->id)->update(['is_active' => false]);
            $period->update(['is_active' => true]);

            $this->applyKelasSnapshotsForPeriod($period);
            $this->applyGuruMapelSnapshotsForPeriod($period);

            $this->finalizeDeferredGraduationsUpTo($period);

            if ($restoreGraduatedAfter) {
                $this->restoreGraduatedStudentsAfter($period);
            }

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
     * Membuat atau memperbarui sepaket Tahun Ajaran penuh (Semester Ganjil + Semester Genap sekaligus).
     *
     * @return array{ganjil: AcademicPeriod, genap: AcademicPeriod}
     */
    public function createAcademicYearPair(
        string $tahunAjaran,
        ?string $mulaiGanjil = null,
        ?string $selesaiGanjil = null,
        ?string $mulaiGenap = null,
        ?string $selesaiGenap = null,
        bool $activateGanjil = false
    ): array {
        [$defMulaiGanjil, $defSelesaiGanjil] = $this->defaultDatesFor($tahunAjaran, 'ganjil');
        [$defMulaiGenap, $defSelesaiGenap] = $this->defaultDatesFor($tahunAjaran, 'genap');

        $mulaiGanjil   = $mulaiGanjil ?: $defMulaiGanjil;
        $selesaiGanjil = $selesaiGanjil ?: $defSelesaiGanjil;
        $mulaiGenap    = $mulaiGenap ?: $defMulaiGenap;
        $selesaiGenap  = $selesaiGenap ?: $defSelesaiGenap;

        $dMulaiGanjil   = Carbon::parse($mulaiGanjil)->startOfDay();
        $dSelesaiGanjil = Carbon::parse($selesaiGanjil)->startOfDay();
        $dMulaiGenap    = Carbon::parse($mulaiGenap)->startOfDay();
        $dSelesaiGenap  = Carbon::parse($selesaiGenap)->startOfDay();

        if ($dSelesaiGanjil->lt($dMulaiGanjil)) {
            throw new \InvalidArgumentException('Tanggal selesai Semester Ganjil tidak boleh mendahului tanggal mulainya.');
        }

        if ($dMulaiGenap->lte($dSelesaiGanjil)) {
            throw new \InvalidArgumentException('Tanggal mulai Semester Genap harus setelah tanggal selesai Semester Ganjil.');
        }

        if ($dSelesaiGenap->lt($dMulaiGenap)) {
            throw new \InvalidArgumentException('Tanggal selesai Semester Genap tidak boleh mendahului tanggal mulainya.');
        }

        return DB::transaction(function () use (
            $tahunAjaran,
            $mulaiGanjil,
            $selesaiGanjil,
            $mulaiGenap,
            $selesaiGenap,
            $activateGanjil
        ) {
            $ganjil = $this->createPeriod($tahunAjaran, 'ganjil', $mulaiGanjil, $selesaiGanjil, false);
            $genap  = $this->createPeriod($tahunAjaran, 'genap', $mulaiGenap, $selesaiGenap, false);

            if ($activateGanjil) {
                $ganjil = $this->activatePeriod($ganjil);
            }

            return [
                'ganjil' => $ganjil->fresh(),
                'genap'  => $genap->fresh(),
            ];
        });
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
        $hasExplicitStart = !empty($tanggalMulai);
        $hasExplicitEnd   = !empty($tanggalSelesai);

        [$defStart, $defEnd] = $this->defaultDatesFor($tahunAjaran, $semester);
        $resolvedStart = $tanggalMulai ?: $defStart;
        $resolvedEnd   = $tanggalSelesai ?: $defEnd;

        return DB::transaction(function () use (
            $tahunAjaran,
            $semester,
            $resolvedStart,
            $resolvedEnd,
            $hasExplicitStart,
            $hasExplicitEnd,
            $activate
        ) {
            $period = AcademicPeriod::firstOrCreate(
                [
                    'tahun_ajaran' => $tahunAjaran,
                    'semester'     => $semester,
                ],
                [
                    'tanggal_mulai'   => $resolvedStart,
                    'tanggal_selesai' => $resolvedEnd,
                    'is_active'       => false,
                ]
            );

            if (!$period->wasRecentlyCreated && !$period->is_locked && ($hasExplicitStart || $hasExplicitEnd)) {
                $period->update([
                    'tanggal_mulai'   => $hasExplicitStart ? $resolvedStart : ($period->tanggal_mulai?->format('Y-m-d') ?? $resolvedStart),
                    'tanggal_selesai' => $hasExplicitEnd ? $resolvedEnd : ($period->tanggal_selesai?->format('Y-m-d') ?? $resolvedEnd),
                ]);
            }

            if ($activate) {
                return $this->activatePeriod($period);
            }

            return $period;
        });
    }

    /**
     * Memperbarui rentang tanggal atau koreksi data periode akademik dengan validasi pasangan Ganjil-Genap.
     */
    public function updatePeriod(AcademicPeriod $period, array $data): AcademicPeriod
    {
        if ($period->is_locked) {
            throw new \InvalidArgumentException('Periode ini sedang dikunci (Arsip Read-Only). Buka kunci terlebih dahulu untuk mengubah data periode.');
        }

        $targetTa  = $data['tahun_ajaran'] ?? $period->tahun_ajaran;
        $targetSem = $data['semester'] ?? $period->semester;

        if (($targetTa !== $period->tahun_ajaran || $targetSem !== $period->semester)
            && ($period->anggotaKelases()->exists() || $period->pengampuKelases()->exists())
        ) {
            throw new \InvalidArgumentException('Tahun Ajaran dan Semester tidak dapat diubah karena periode ini sudah memiliki riwayat kelas/pengampu. Anda tetap dapat menyesuaikan rentang tanggalnya.');
        }

        [$defStart, $defEnd] = $this->defaultDatesFor($targetTa, $targetSem);
        $mulai   = !empty($data['tanggal_mulai']) ? $data['tanggal_mulai'] : $defStart;
        $selesai = !empty($data['tanggal_selesai']) ? $data['tanggal_selesai'] : $defEnd;

        $dMulai   = Carbon::parse($mulai)->startOfDay();
        $dSelesai = Carbon::parse($selesai)->startOfDay();

        if ($dSelesai->lt($dMulai)) {
            throw new \InvalidArgumentException('Tanggal selesai tidak boleh mendahului tanggal mulai.');
        }

        $companion = AcademicPeriod::where('tahun_ajaran', $targetTa)
            ->where('semester', $targetSem === 'ganjil' ? 'genap' : 'ganjil')
            ->where('id', '!=', $period->id)
            ->first();

        if ($companion && $companion->tanggal_mulai && $companion->tanggal_selesai) {
            if ($targetSem === 'ganjil' && $dSelesai->gte($companion->tanggal_mulai->startOfDay())) {
                throw new \InvalidArgumentException(
                    'Tanggal selesai Semester Ganjil harus sebelum tanggal mulai Semester Genap (' . $companion->tanggal_mulai->format('d M Y') . ').'
                );
            }

            if ($targetSem === 'genap' && $dMulai->lte($companion->tanggal_selesai->startOfDay())) {
                throw new \InvalidArgumentException(
                    'Tanggal mulai Semester Genap harus setelah tanggal selesai Semester Ganjil (' . $companion->tanggal_selesai->format('d M Y') . ').'
                );
            }
        }

        $period->update([
            'tahun_ajaran'    => $targetTa,
            'semester'        => $targetSem,
            'tanggal_mulai'   => $mulai,
            'tanggal_selesai' => $selesai,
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
                ->where(fn ($q) => $q->whereNotNull('guru_id')->orWhere(fn ($sq) => $sq->whereNotNull('jadwal')->where('jadwal', '!=', '')))
                ->exists();

        $hasGuruJadwalHistory = Schema::hasTable('guru_mapel_periods')
            && $period->guruMapelPeriods()
                ->whereNotNull('jadwal')
                ->where('jadwal', '!=', '')
                ->exists();

        if ($period->anggotaKelases()->exists() || $period->pengampuKelases()->exists() || $hasKelasHistory || $hasGuruJadwalHistory) {
            throw new \InvalidArgumentException('Periode ini sudah memiliki riwayat kelas, wali kelas/jadwal, atau pengampu mapel sehingga tidak dapat dihapus.');
        }

        if (Schema::hasTable('kelas_periods')) {
            $period->kelasPeriods()->delete();
        }

        if (Schema::hasTable('guru_mapel_periods')) {
            $period->guruMapelPeriods()->delete();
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
            [$mulai, $selesai] = $this->defaultDatesFor($current->tahun_ajaran, 'genap');
            $existingGenap = $current->companionPeriod();

            return [
                'type'            => 'semester',
                'tahun_ajaran'    => $current->tahun_ajaran,
                'semester'        => 'genap',
                'label'           => "{$current->tahun_ajaran} • Genap",
                'tanggal_mulai'   => $existingGenap?->tanggal_mulai?->format('Y-m-d') ?? $mulai,
                'tanggal_selesai' => $existingGenap?->tanggal_selesai?->format('Y-m-d') ?? $selesai,
            ];
        }

        $nextTa = $endYear . '/' . ($endYear + 1);
        [$mGanjil, $sGanjil] = $this->defaultDatesFor($nextTa, 'ganjil');
        [$mGenap, $sGenap]   = $this->defaultDatesFor($nextTa, 'genap');

        return [
            'type'                   => 'promote',
            'tahun_ajaran'           => $nextTa,
            'semester'               => 'ganjil',
            'label'                  => "{$nextTa} • Ganjil (Tahun Ajaran Baru)",
            'tanggal_mulai_ganjil'   => $mGanjil,
            'tanggal_selesai_ganjil' => $sGanjil,
            'tanggal_mulai_genap'    => $mGenap,
            'tanggal_selesai_genap'  => $sGenap,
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
     * Pergantian semester (Wajib Ganjil -> Genap pada Tahun Ajaran yang sama):
     * Menyalin keanggotaan kelas siswa aktif dan opsional wali kelas, pengampu mapel, serta jadwal.
     */
    public function copySemesterMemberships(
        AcademicPeriod $from,
        AcademicPeriod $to,
        bool $copyPengampu = true,
        bool $activateTarget = true,
        bool $resetGamification = false,
        bool $copyWaliKelas = true,
        bool $copyJadwal = true,
        bool $overwriteExisting = false,
        bool $lockSource = false
    ): array {
        if ($from->id === $to->id) {
            throw new \InvalidArgumentException('Periode tujuan harus berbeda dari periode asal.');
        }

        if ($to->sort_rank <= $from->sort_rank) {
            throw new \InvalidArgumentException('Periode tujuan harus lebih baru secara kronologis dibandingkan periode asal.');
        }

        if ($from->semester !== 'ganjil' || $to->semester !== 'genap' || $from->tahun_ajaran !== $to->tahun_ajaran) {
            throw new \InvalidArgumentException(
                'Pergantian semester hanya berlaku dari Semester Ganjil ke Semester Genap pada Tahun Ajaran yang sama. Untuk berpindah ke Tahun Ajaran baru, silakan gunakan menu Kenaikan Kelas & Tahun Ajaran Baru.'
            );
        }

        if ($to->is_locked) {
            throw new \InvalidArgumentException('Periode tujuan sedang dikunci (Arsip Read-Only). Buka kunci terlebih dahulu.');
        }

        return DB::transaction(function () use (
            $from,
            $to,
            $copyPengampu,
            $activateTarget,
            $resetGamification,
            $copyWaliKelas,
            $copyJadwal,
            $overwriteExisting,
            $lockSource
        ) {
            if ($from->is_active) {
                $this->captureKelasSnapshotsForPeriod($from);
                $this->captureGuruMapelSnapshotsForPeriod($from);
            }

            $copiedKelasPeriods = 0;
            if ($copyWaliKelas || $copyJadwal) {
                $copiedKelasPeriods = $this->copyKelasPeriodsSafely($from, $to, $copyWaliKelas, $copyJadwal);
            }

            $copiedGuruJadwals = 0;
            if ($copyJadwal) {
                $copiedGuruJadwals = $this->copyGuruMapelPeriodsSafely($from, $to);
            }

            $sourceMembers = AnggotaKelas::with('siswa')
                ->where('academic_period_id', $from->id)
                ->get();

            $copiedStudents = 0;
            $updatedStudents = 0;
            $affectedStudentIds = [];

            foreach ($sourceMembers as $member) {
                if (!$member->siswa || !$this->isSiswaEligibleFromSourcePeriod($member->siswa, $from)) {
                    continue;
                }

                $affectedStudentIds[] = (int) $member->siswa_id;

                if ($overwriteExisting) {
                    $existing = AnggotaKelas::where('siswa_id', $member->siswa_id)
                        ->where('academic_period_id', $to->id)
                        ->first();

                    if (!$existing) {
                        AnggotaKelas::create([
                            'siswa_id'           => $member->siswa_id,
                            'academic_period_id' => $to->id,
                            'kelas_id'           => $member->kelas_id,
                        ]);
                        $copiedStudents++;
                    } elseif ((int) $existing->kelas_id !== (int) $member->kelas_id) {
                        $existing->update(['kelas_id' => $member->kelas_id]);
                        $updatedStudents++;
                    }
                } else {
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
                if ($lockSource && !$from->is_locked) {
                    $from->update(['is_locked' => true]);
                }
            }

            return [
                'copied_students'      => $copiedStudents,
                'updated_students'     => $updatedStudents,
                'copied_pengampu'      => $pengampuResult['copied'],
                'skipped_pengampu'     => $pengampuResult['skipped'],
                'copied_kelas_periods' => $copiedKelasPeriods,
                'copied_guru_jadwals'  => $copiedGuruJadwals,
                'gamification_reset'   => $gamificationReset,
            ];
        });
    }

    /**
     * Kenaikan kelas & kelulusan massal saat pergantian Tahun Ajaran (Wajib dari Semester Genap -> TA Baru Ganjil).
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
        bool $copyWaliKelas = false,
        bool $copyJadwal = false,
        bool $overwriteExisting = false,
        bool $lockSource = false,
        bool $deferGraduationUntilActivated = false
    ): array {
        if ($from->id === $to->id) {
            throw new \InvalidArgumentException('Periode tujuan kenaikan kelas harus berbeda dari periode asal.');
        }

        if ($from->semester !== 'genap') {
            throw new \InvalidArgumentException(
                'Kenaikan kelas hanya dapat dilakukan setelah menyelesaikan Semester Genap. Silakan lakukan Pergantian Semester ke Genap terlebih dahulu.'
            );
        }

        [$fromStart, $fromEnd] = $this->parseYears($from->tahun_ajaran);
        [$toStart] = $this->parseYears($to->tahun_ajaran);
        $expectedTa = $fromEnd . '/' . ($fromEnd + 1);

        if ($to->semester !== 'ganjil' || $toStart !== $fromStart + 1) {
            throw new \InvalidArgumentException(
                "Kenaikan kelas harus menuju Semester Ganjil pada Tahun Ajaran berikutnya ({$expectedTa})."
            );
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
            $copyWaliKelas,
            $copyJadwal,
            $overwriteExisting,
            $lockSource,
            $deferGraduationUntilActivated
        ) {
            if ($from->is_active) {
                $this->captureKelasSnapshotsForPeriod($from);
                $this->captureGuruMapelSnapshotsForPeriod($from);
            }

            $sourceMembers = AnggotaKelas::with('siswa')
                ->where('academic_period_id', $from->id)
                ->get();

            $promotedCount  = 0;
            $updatedCount   = 0;
            $stayedCount    = 0;
            $graduatedCount = 0;
            $skippedCount   = 0;
            $activeTargetStudentIds = [];
            $graduatedStudentIds = [];
            $hasGraduatedColumn = Schema::hasColumn('siswas', 'graduated_at_period_id');

            foreach ($sourceMembers as $member) {
                $siswa = $member->siswa;
                if (!$siswa || !$this->isSiswaEligibleFromSourcePeriod($siswa, $from, $overwriteExisting, $to)) {
                    continue;
                }

                $target = $classMapping[$member->kelas_id] ?? null;

                // Helper penempatan siswa aktif (naik / tinggal kelas) ke periode baru
                $placeInClass = function (int $targetKelasId) use ($siswa, $to, $overwriteExisting, $hasGraduatedColumn, &$updatedCount): bool {
                    // Jika sebelumnya siswa ini sempat ditandai lulus di periode tujuan ini lalu dikoreksi menjadi tinggal/naik kelas, pulihkan statusnya
                    if ($hasGraduatedColumn && (int) $siswa->graduated_at_period_id === (int) $to->id) {
                        $siswa->update([
                            'status'                 => 'aktif',
                            'graduated_at_period_id' => null,
                        ]);
                        if ($siswa->user) {
                            $siswa->user->update(['status' => 'aktif']);
                        }
                    }

                    if ($overwriteExisting) {
                        $existing = AnggotaKelas::where('siswa_id', $siswa->id)
                            ->where('academic_period_id', $to->id)
                            ->first();

                        if (!$existing) {
                            AnggotaKelas::create([
                                'siswa_id'           => $siswa->id,
                                'academic_period_id' => $to->id,
                                'kelas_id'           => $targetKelasId,
                            ]);
                            return true;
                        }

                        if ((int) $existing->kelas_id !== $targetKelasId) {
                            $existing->update(['kelas_id' => $targetKelasId]);
                            $updatedCount++;
                        }
                        return false;
                    }

                    $created = AnggotaKelas::firstOrCreate(
                        [
                            'siswa_id'           => $siswa->id,
                            'academic_period_id' => $to->id,
                        ],
                        [
                            'kelas_id' => $targetKelasId,
                        ]
                    );

                    return $created->wasRecentlyCreated;
                };

                // 1. Kelulusan eksplisit per siswa
                if (in_array((int) $siswa->id, $graduateStudentIds, true)) {
                    $this->processStudentGraduation($siswa, $to, $overwriteExisting, $deferGraduationUntilActivated && !$activateTarget, $hasGraduatedColumn, $graduatedStudentIds);
                    $graduatedCount++;
                    continue;
                }

                // 2. Pengecualian tinggal kelas (prioritas lebih tinggi daripada mapping kelas 'lulus' / naik kelas)
                if (in_array((int) $siswa->id, $stayStudentIds, true)) {
                    $activeTargetStudentIds[] = (int) $siswa->id;
                    if ($placeInClass((int) $member->kelas_id)) {
                        $stayedCount++;
                    }
                    continue;
                }

                // 3. Kelulusan berdasarkan mapping kelas (misal kelas 9 -> 'lulus')
                if ($target === 'lulus') {
                    $this->processStudentGraduation($siswa, $to, $overwriteExisting, $deferGraduationUntilActivated && !$activateTarget, $hasGraduatedColumn, $graduatedStudentIds);
                    $graduatedCount++;
                    continue;
                }

                // 4. Kenaikan kelas normal ke kelas tujuan
                if ($target && is_numeric($target)) {
                    $activeTargetStudentIds[] = (int) $siswa->id;
                    if ($placeInClass((int) $target)) {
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
            if ($copyWaliKelas || $copyJadwal) {
                $copiedWaliKelas = $this->copyKelasPeriodsSafely($from, $to, $copyWaliKelas, $copyJadwal);
            }

            $copiedGuruJadwals = 0;
            if ($copyJadwal) {
                $copiedGuruJadwals = $this->copyGuruMapelPeriodsSafely($from, $to);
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
                if ($lockSource && !$from->is_locked) {
                    $from->update(['is_locked' => true]);
                }
            }

            return [
                'promoted'            => $promotedCount,
                'updated'             => $updatedCount,
                'stayed'              => $stayedCount,
                'graduated'           => $graduatedCount,
                'skipped'             => $skippedCount,
                'copied_pengampu'     => $pengampuResult['copied'],
                'skipped_pengampu'    => $pengampuResult['skipped'],
                'copied_wali_kelas'   => $copiedWaliKelas,
                'copied_guru_jadwals' => $copiedGuruJadwals,
                'gamification_reset'  => $gamificationReset,
            ];
        });
    }

    /**
     * Cek apakah siswa layak diproses dari periode asal (aktif, atau sedang dikoreksi dari kelulusan periode tujuan yang sama).
     */
    protected function isSiswaEligibleFromSourcePeriod(
        Siswa $siswa,
        AcademicPeriod $from,
        bool $overwriteExisting = false,
        ?AcademicPeriod $to = null
    ): bool {
        if ($siswa->status === 'aktif') {
            return true;
        }

        if ($overwriteExisting && $to && $siswa->status === 'lulus' && Schema::hasColumn('siswas', 'graduated_at_period_id')) {
            return (int) $siswa->graduated_at_period_id === (int) $to->id;
        }

        return false;
    }

    /**
     * Memproses status kelulusan siswa (langsung atau ditunda hingga periode tujuan aktif pada Mode Persiapan).
     */
    protected function processStudentGraduation(
        Siswa $siswa,
        AcademicPeriod $to,
        bool $overwriteExisting,
        bool $deferUntilActivated,
        bool $hasGraduatedColumn,
        array &$graduatedStudentIds
    ): void {
        if ($overwriteExisting) {
            AnggotaKelas::where('siswa_id', $siswa->id)
                ->where('academic_period_id', $to->id)
                ->delete();
        }

        if ($deferUntilActivated) {
            if ($hasGraduatedColumn) {
                $siswa->update(['graduated_at_period_id' => $to->id]);
            }
            return;
        }

        $payload = ['status' => 'lulus'];
        if ($hasGraduatedColumn) {
            $payload['graduated_at_period_id'] = $to->id;
        }
        $siswa->update($payload);
        $graduatedStudentIds[] = (int) $siswa->id;
    }

    /**
     * Mengeksekusi kelulusan siswa yang sebelumnya ditunda (Mode Persiapan) saat periode tujuan mulai diaktifkan.
     */
    protected function finalizeDeferredGraduationsUpTo(AcademicPeriod $activePeriod): void
    {
        if (!Schema::hasColumn('siswas', 'graduated_at_period_id')) {
            return;
        }

        $eligiblePeriodIds = AcademicPeriod::all()
            ->filter(fn (AcademicPeriod $p) => $p->sort_rank <= $activePeriod->sort_rank)
            ->pluck('id')
            ->all();

        if (empty($eligiblePeriodIds)) {
            return;
        }

        $pendingSiswas = Siswa::where('status', 'aktif')
            ->whereIn('graduated_at_period_id', $eligiblePeriodIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($pendingSiswas)) {
            return;
        }

        Siswa::whereIn('id', $pendingSiswas)->update(['status' => 'lulus']);
        $this->revokeGraduatedStudentSessions($pendingSiswas);

        $waliIds = Siswa::whereIn('id', $pendingSiswas)
            ->whereNotNull('wali_murid_id')
            ->pluck('wali_murid_id')
            ->all();
        WaliMurid::syncUserAccountStatusByIds($waliIds);
    }

    /**
     * Memulihkan kembali status aktif & akses login siswa yang baru lulus pada periode setelah periode target (Rollback/Pulihkan).
     */
    public function restoreGraduatedStudentsAfter(AcademicPeriod $targetPeriod): int
    {
        if (!Schema::hasColumn('siswas', 'graduated_at_period_id')) {
            return 0;
        }

        $laterPeriodIds = AcademicPeriod::all()
            ->filter(fn (AcademicPeriod $p) => $p->sort_rank > $targetPeriod->sort_rank)
            ->pluck('id')
            ->all();

        if (empty($laterPeriodIds)) {
            return 0;
        }

        $siswaIds = Siswa::where('status', 'lulus')
            ->whereIn('graduated_at_period_id', $laterPeriodIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Bersihkan juga tanda kelulusan tertunda (Mode Persiapan) jika dibatalkan kembali ke masa sebelumnya
        Siswa::where('status', 'aktif')
            ->whereIn('graduated_at_period_id', $laterPeriodIds)
            ->update(['graduated_at_period_id' => null]);

        if (empty($siswaIds)) {
            return 0;
        }

        Siswa::whereIn('id', $siswaIds)->update([
            'status'                 => 'aktif',
            'graduated_at_period_id' => null,
        ]);

        User::whereIn('siswa_id', $siswaIds)->update(['status' => 'aktif']);

        $waliIds = Siswa::whereIn('id', $siswaIds)
            ->whereNotNull('wali_murid_id')
            ->pluck('wali_murid_id')
            ->all();
        WaliMurid::syncUserAccountStatusByIds($waliIds);

        return count($siswaIds);
    }

    /**
     * Menyimpan snapshot wali kelas & jadwal dari tabel kelases ke kelas_periods secara akurat (updateOrCreate).
     */
    protected function captureKelasSnapshotsForPeriod(AcademicPeriod $period): void
    {
        if (!Schema::hasTable('kelas_periods')) {
            return;
        }

        $kelases = Kelas::all(['id', 'guru_id', 'jadwal']);
        foreach ($kelases as $k) {
            if ($k->guru_id === null && empty($k->jadwal)) {
                KelasPeriod::where('kelas_id', $k->id)
                    ->where('academic_period_id', $period->id)
                    ->update([
                        'guru_id' => null,
                        'jadwal'  => null,
                    ]);
                continue;
            }

            KelasPeriod::updateOrCreate(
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
     * Menerapkan snapshot wali kelas & jadwal dari kelas_periods periode target ke tabel kelases.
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
     * Menyimpan snapshot foto jadwal mengajar guru dari tabel guru_mapels ke guru_mapel_periods.
     */
    protected function captureGuruMapelSnapshotsForPeriod(AcademicPeriod $period): void
    {
        if (!Schema::hasTable('guru_mapel_periods')) {
            return;
        }

        $guruMapels = GuruMapel::all(['id', 'jadwal']);
        foreach ($guruMapels as $gm) {
            if (empty($gm->jadwal)) {
                GuruMapelPeriod::where('guru_mapel_id', $gm->id)
                    ->where('academic_period_id', $period->id)
                    ->update(['jadwal' => null]);
                continue;
            }

            GuruMapelPeriod::updateOrCreate(
                [
                    'guru_mapel_id'      => $gm->id,
                    'academic_period_id' => $period->id,
                ],
                [
                    'jadwal' => $gm->jadwal,
                ]
            );
        }
    }

    /**
     * Menerapkan snapshot foto jadwal mengajar guru dari guru_mapel_periods ke tabel guru_mapels.
     */
    protected function applyGuruMapelSnapshotsForPeriod(AcademicPeriod $period): void
    {
        if (!Schema::hasTable('guru_mapel_periods')) {
            return;
        }

        $snapshots = GuruMapelPeriod::where('academic_period_id', $period->id)
            ->whereNotNull('jadwal')
            ->where('jadwal', '!=', '')
            ->get()
            ->keyBy('guru_mapel_id');

        GuruMapel::$skipPeriodSync = true;
        try {
            GuruMapel::query()->update(['jadwal' => null]);

            foreach ($snapshots as $gmId => $snap) {
                GuruMapel::where('id', $gmId)->update([
                    'jadwal' => $snap->jadwal,
                ]);
            }
        } finally {
            GuruMapel::$skipPeriodSync = false;
        }
    }

    /**
     * Menyalin pengaturan wali kelas dan/atau foto jadwal kelas secara aman tanpa terhalang baris kosong.
     */
    protected function copyKelasPeriodsSafely(
        AcademicPeriod $from,
        AcademicPeriod $to,
        bool $copyWali = true,
        bool $copyJadwal = true
    ): int {
        if (!Schema::hasTable('kelas_periods') || (!$copyWali && !$copyJadwal)) {
            return 0;
        }

        $existingByKelas = KelasPeriod::where('academic_period_id', $to->id)
            ->get()
            ->keyBy('kelas_id');

        $usedGuruIds = $existingByKelas
            ->pluck('guru_id')
            ->filter(fn ($id) => $id !== null)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $sourceSnapshots = KelasPeriod::where('academic_period_id', $from->id)->get();
        $copied = 0;

        foreach ($sourceSnapshots as $snap) {
            $existing = $existingByKelas->get($snap->kelas_id);

            $targetGuruId = $existing?->guru_id !== null ? (int) $existing->guru_id : null;
            $targetJadwal = !empty($existing?->jadwal) ? $existing->jadwal : null;
            $changed = false;

            if ($copyWali && $targetGuruId === null && $snap->guru_id !== null) {
                $candidateGuruId = (int) $snap->guru_id;
                if (!in_array($candidateGuruId, $usedGuruIds, true)) {
                    $targetGuruId = $candidateGuruId;
                    $usedGuruIds[] = $candidateGuruId;
                    $changed = true;
                }
            }

            if ($copyJadwal && empty($targetJadwal) && !empty($snap->jadwal)) {
                $targetJadwal = $snap->jadwal;
                $changed = true;
            }

            if (!$changed || ($targetGuruId === null && empty($targetJadwal))) {
                continue;
            }

            KelasPeriod::updateOrCreate(
                [
                    'kelas_id'           => $snap->kelas_id,
                    'academic_period_id' => $to->id,
                ],
                [
                    'guru_id' => $targetGuruId,
                    'jadwal'  => $targetJadwal,
                ]
            );

            $copied++;
        }

        // Jika periode tujuan memang sudah sedang aktif (misal disalin ulang ke periode aktif), sinkronkan langsung ke kelases
        if ($to->is_active) {
            $this->applyKelasSnapshotsForPeriod($to);
        }

        return $copied;
    }

    /**
     * Menyalin foto jadwal mengajar guru dari periode asal ke periode tujuan.
     */
    protected function copyGuruMapelPeriodsSafely(AcademicPeriod $from, AcademicPeriod $to): int
    {
        if (!Schema::hasTable('guru_mapel_periods')) {
            return 0;
        }

        $existingByGm = GuruMapelPeriod::where('academic_period_id', $to->id)
            ->get()
            ->keyBy('guru_mapel_id');

        $sourceSnapshots = GuruMapelPeriod::where('academic_period_id', $from->id)
            ->whereNotNull('jadwal')
            ->where('jadwal', '!=', '')
            ->get();

        $copied = 0;

        foreach ($sourceSnapshots as $snap) {
            $existing = $existingByGm->get($snap->guru_mapel_id);
            if ($existing && !empty($existing->jadwal)) {
                continue;
            }

            GuruMapelPeriod::updateOrCreate(
                [
                    'guru_mapel_id'      => $snap->guru_mapel_id,
                    'academic_period_id' => $to->id,
                ],
                [
                    'jadwal' => $snap->jadwal,
                ]
            );

            $copied++;
        }

        if ($to->is_active) {
            $this->applyGuruMapelSnapshotsForPeriod($to);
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

    public function parseYears(string $tahunAjaran): array
    {
        $parts = preg_split('/[\/\-]/', trim($tahunAjaran));
        $start = isset($parts[0]) && is_numeric($parts[0]) ? (int) $parts[0] : (int) Carbon::now()->format('Y');
        $end   = isset($parts[1]) && is_numeric($parts[1]) ? (int) $parts[1] : ($start + 1);

        return [$start, $end];
    }
}
