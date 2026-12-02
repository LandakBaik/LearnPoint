<?php

namespace App\Http\Controllers;

use App\Models\AcademicPeriod;
use App\Models\Materi;
use App\Models\Nilai;
use App\Models\Tugas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FileController extends Controller
{
    private function failResponse(Request $request, int $status, string $message = '')
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            $defaultMessage = $status === 404 ? 'Berkas tidak ditemukan.' : 'Akses ditolak.';

            return response()->json([
                'success' => false,
                'message' => $message !== '' ? $message : $defaultMessage,
            ], $status);
        }

        abort($status, $message);
    }

    /**
     * Unduh atau tampilkan berkas materi dengan pemeriksaan hak akses.
     */
    public function materi(Request $request, Materi $materi)
    {
        $user = $request->user();
        if (! $user) {
            return $this->failResponse($request, 403);
        }

        $materi->loadMissing(['guruMapel.mapel', 'pengampuKelases.guruMapel.mapel', 'pengampuKelases.kelas']);

        if ($user->role === 'guru') {
            $guruId = $user->guru?->id;
            $ownerGuruId = $materi->guru_id
                ?? $materi->guruMapel?->guru_id
                ?? $materi->pengampuKelases->first()?->guruMapel?->guru_id;

            if (! ($guruId && (int) $ownerGuruId === (int) $guruId)) {
                return $this->failResponse($request, 403, 'Anda tidak memiliki akses ke berkas materi ini.');
            }
        } elseif ($user->role === 'siswa') {
            $siswa = $user->siswa;
            if (! $siswa) {
                return $this->failResponse($request, 403, 'Profil siswa tidak ditemukan.');
            }

            $materi->sinkronisasiStatus();
            if (! $materi->isEffectivelyPublished()) {
                return $this->failResponse($request, 403, 'Materi pembelajaran ini belum diterbitkan.');
            }

            $activePeriodId = AcademicPeriod::currentId();
            $anggotaKelas = $siswa->anggotaKelases()
                ->when($activePeriodId, fn ($q) => $q->where('academic_period_id', $activePeriodId))
                ->latest()
                ->first();
            $kelasId = $siswa->kelas?->id ?? $anggotaKelas?->kelas?->id;

            $hasKelasAccess = $kelasId && $materi->pengampuKelases->contains(function ($pk) use ($kelasId, $activePeriodId) {
                $sameKelas = (int) $pk->kelas_id === (int) $kelasId;
                $samePeriod = ! $activePeriodId || (int) $pk->academic_period_id === (int) $activePeriodId;

                return $sameKelas && $samePeriod;
            });

            if (! $hasKelasAccess) {
                return $this->failResponse($request, 403, 'Anda tidak memiliki akses ke berkas materi kelas lain.');
            }

            $mapel = $materi->guruMapel?->mapel ?? $materi->pengampuKelases->first()?->guruMapel?->mapel;
            if ($mapel && method_exists($mapel, 'isAccessibleBySiswa') && ! $mapel->isAccessibleBySiswa($siswa)) {
                return $this->failResponse($request, 403, 'Mata pelajaran ini tidak sesuai dengan agama Anda.');
            }
        } elseif (! in_array($user->role, ['operator', 'admin', 'kepala_sekolah'], true)) {
            return $this->failResponse($request, 403);
        }

        return $this->servePrivateOrLegacyFile($request, $materi->file_materi, $request->boolean('download'));
    }

    /**
     * Unduh atau tampilkan berkas lampiran tugas dengan pemeriksaan hak akses.
     */
    public function tugas(Request $request, Tugas $tugas)
    {
        $user = $request->user();
        if (! $user) {
            return $this->failResponse($request, 403);
        }

        $tugas->loadMissing(['pengampuKelas.guruMapel.mapel', 'pengampuKelas.kelas']);

        if ($user->role === 'guru') {
            $guruId = $user->guru?->id;
            if (! ($guruId && (int) $tugas->pengampuKelas?->guruMapel?->guru_id === (int) $guruId)) {
                return $this->failResponse($request, 403, 'Anda tidak memiliki akses ke lampiran tugas ini.');
            }
        } elseif ($user->role === 'siswa') {
            $siswa = $user->siswa;
            if (! $siswa) {
                return $this->failResponse($request, 403, 'Profil siswa tidak ditemukan.');
            }

            $activePeriodId = AcademicPeriod::currentId();
            $kelasId = $siswa->kelas()->value('kelases.id')
                ?? $siswa->anggotaKelases()
                    ->when($activePeriodId, fn ($q) => $q->where('academic_period_id', $activePeriodId))
                    ->latest()
                    ->first()?->kelas_id;

            $sameKelas = $kelasId && (int) $tugas->pengampuKelas?->kelas_id === (int) $kelasId;
            $samePeriod = ! $activePeriodId || (int) $tugas->pengampuKelas?->academic_period_id === (int) $activePeriodId;

            if (! ($sameKelas && $samePeriod)) {
                return $this->failResponse($request, 403, 'Anda tidak memiliki akses ke lampiran tugas kelas lain.');
            }

            $mapel = $tugas->pengampuKelas?->guruMapel?->mapel;
            if ($mapel && method_exists($mapel, 'isAccessibleBySiswa') && ! $mapel->isAccessibleBySiswa($siswa)) {
                return $this->failResponse($request, 403, 'Mata pelajaran ini tidak sesuai dengan agama Anda.');
            }
        } elseif (! in_array($user->role, ['operator', 'admin', 'kepala_sekolah'], true)) {
            return $this->failResponse($request, 403);
        }

        return $this->servePrivateOrLegacyFile($request, $tugas->file_lampiran, $request->boolean('download'));
    }

    /**
     * Unduh atau tampilkan berkas jawaban tugas siswa dengan pemeriksaan hak akses.
     */
    public function jawaban(Request $request, Nilai $nilai)
    {
        $user = $request->user();
        if (! $user) {
            return $this->failResponse($request, 403);
        }

        $nilai->loadMissing(['tugas.pengampuKelas.guruMapel']);

        if ($user->role === 'siswa') {
            $siswaId = $user->siswa?->id;
            if (! ($siswaId && (int) $nilai->siswa_id === (int) $siswaId)) {
                return $this->failResponse($request, 403, 'Anda tidak memiliki akses ke berkas jawaban siswa lain.');
            }
        } elseif ($user->role === 'guru') {
            $guruId = $user->guru?->id;
            if (! ($guruId && (int) $nilai->tugas?->pengampuKelas?->guruMapel?->guru_id === (int) $guruId)) {
                return $this->failResponse($request, 403, 'Anda tidak memiliki akses ke berkas jawaban tugas ini.');
            }
        } elseif (! in_array($user->role, ['operator', 'admin', 'kepala_sekolah'], true)) {
            return $this->failResponse($request, 403);
        }

        return $this->servePrivateOrLegacyFile($request, $nilai->file_jawaban, $request->boolean('download'));
    }

    /**
     * Melayani berkas dari disk 'local' (privat), dengan fallback ke disk 'public' untuk berkas lama.
     */
    private function servePrivateOrLegacyFile(Request $request, ?string $path, bool $forceDownload = false)
    {
        if (empty($path)) {
            return $this->failResponse($request, 404, 'Berkas tidak ditemukan.');
        }

        $disk = null;
        if (Storage::disk('local')->exists($path)) {
            $disk = 'local';
        } elseif (Storage::disk('public')->exists($path)) {
            $disk = 'public';
        }

        if (! $disk) {
            return $this->failResponse($request, 404, 'Berkas tidak ditemukan di penyimpanan.');
        }

        $filename = basename($path);

        if ($forceDownload) {
            return Storage::disk($disk)->download($path, $filename);
        }

        return Storage::disk($disk)->response($path, $filename);
    }
}
