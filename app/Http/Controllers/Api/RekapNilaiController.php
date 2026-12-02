<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Siswa;
use App\Services\RekapNilaiService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class RekapNilaiController extends Controller
{
    private const FILTER_KEYS = [
        'academic_period_id',
        'kelas_id',
        'mapel_id',
        'status',
        'search',
        'mode',
        'hitung_kosong',
        'metode_hitung',
        'sort_by',
        'sort_dir',
    ];

    public function __construct(
        protected RekapNilaiService $rekapNilaiService
    ) {}

    /**
     * GURU API: Daftar perekapan nilai siswa khusus mapel & kelas yang diampu guru.
     */
    public function guruIndex(Request $request)
    {
        $guru = $request->user()?->guru;
        if (!$guru) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $data = $this->rekapNilaiService->buildGuruRekap($guru->id, $request->only(self::FILTER_KEYS));

        $perPage = (int) $request->input('per_page', 25);
        if (!in_array($perPage, [15, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $allFilteredRows = $data['rows'];
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $paginatedRows = new LengthAwarePaginator(
            $allFilteredRows->forPage($currentPage, $perPage)->values(),
            $allFilteredRows->count(),
            $perPage,
            $currentPage,
            [
                'path'  => $request->url(),
                'query' => $request->query(),
            ]
        );

        $data['filtered_total'] = $allFilteredRows->count();
        $data['per_page'] = $perPage;
        $data['rows'] = $paginatedRows->items();
        $data['pagination'] = [
            'current_page' => $paginatedRows->currentPage(),
            'last_page'    => $paginatedRows->lastPage(),
            'per_page'     => $paginatedRows->perPage(),
            'total'        => $paginatedRows->total(),
        ];

        return $this->successResponse($data);
    }

    /**
     * GURU API: Detail transkrip nilai seorang siswa khusus mapel yang diampu guru.
     */
    public function guruShowSiswa(Request $request, Siswa $siswa)
    {
        $guru = $request->user()?->guru;
        if (!$guru) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $periodId = $request->filled('academic_period_id')
            ? (int) $request->input('academic_period_id')
            : null;

        if (!$this->rekapNilaiService->guruCanAccessSiswa($guru->id, $siswa, $periodId)) {
            return $this->forbiddenResponse('Anda tidak mengampu kelas siswa ini.');
        }

        $hitungKosong = (string) $request->input('hitung_kosong', 'abaikan');
        $metodeHitung = (string) $request->input('metode_hitung', 'rata');

        $data = $this->rekapNilaiService->buildGuruSiswaDetail(
            $guru->id,
            $siswa,
            $periodId,
            $hitungKosong,
            $metodeHitung
        );

        return $this->successResponse($data);
    }
}
