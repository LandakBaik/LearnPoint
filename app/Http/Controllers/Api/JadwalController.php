<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class JadwalController extends Controller
{
    /**
     * SISWA: Jadwal kelas siswa.
     */
    public function siswaIndex(Request $request)
    {
        $user = $request->user();
        $siswa = $user->siswa;

        if (!$siswa) {
            return $this->notFoundResponse('Profil siswa tidak ditemukan.');
        }

        $activePeriod = \App\Models\AcademicPeriod::current();
        $anggotaKelas = $siswa->anggotaKelases()
            ->with('academicPeriod')
            ->where('academic_period_id', $activePeriod->id)
            ->first();
        $kelas = $siswa->kelas ?? $anggotaKelas?->kelas;

        if (!$kelas) {
            return $this->notFoundResponse('Data kelas siswa tidak ditemukan.');
        }

        $pengampuKelases = $kelas->pengampuKelases()
            ->currentPeriod($activePeriod->id)
            ->forSiswa($siswa)
            ->with(['guruMapel.guru', 'guruMapel.mapel'])
            ->get()
            ->map(function ($pk) {
                return [
                    'pengampu_kelas_id' => $pk->id,
                    'mapel_id' => $pk->guruMapel?->mapel_id,
                    'mapel' => $pk->guruMapel?->mapel?->nama_mapel,
                    'tipe_mapel' => $pk->guruMapel?->mapel?->tipe_mapel,
                    'guru' => $pk->guruMapel?->guru?->nama,
                    'nip' => $pk->guruMapel?->guru?->nip,
                ];
            });

        return $this->successResponse([
            'kelas' => [
                'id' => $kelas->id,
                'nama_kelas' => $kelas->nama_kelas,
                'tingkatan' => $kelas->tingkatan,
                'wali_kelas' => $kelas->guru?->nama,
            ],
            'akademik' => [
                'tahun_ajaran' => $anggotaKelas?->academicPeriod?->tahun_ajaran ?? $activePeriod->tahun_ajaran,
                'semester' => ucfirst($anggotaKelas?->academicPeriod?->semester ?? $activePeriod->semester),
            ],
            'jadwal_url' => $kelas->jadwal_url,
            'jadwal_file' => $kelas->jadwal,
            'mata_pelajaran' => $pengampuKelases,
        ]);
    }
}
