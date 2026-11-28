<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Guru;
use App\Models\Siswa;
use App\Services\RekapNilaiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
     * Ambil profil guru yang sedang login.
     */
    protected function resolveGuru(Request $request): Guru
    {
        $user = $request->user();
        $guru = $user?->guru;

        abort_unless($user?->role === 'guru' && $guru, 403, 'Akses khusus guru.');

        return $guru;
    }

    /**
     * Halaman utama Perekapan Nilai khusus mapel & kelas yang diampu Guru.
     */
    public function index(Request $request)
    {
        $guru = $this->resolveGuru($request);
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
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $data['guru'] = $guru;
        $data['filteredTotal'] = $allFilteredRows->count();
        $data['rows'] = $paginatedRows;
        $data['perPage'] = $perPage;

        return view('guru.rekap_nilai.index', $data);
    }

    /**
     * Halaman detail transkrip nilai per siswa khusus mapel yang diampu guru.
     */
    public function showSiswa(Request $request, Siswa $siswa)
    {
        $guru = $this->resolveGuru($request);
        $periodId = $request->filled('academic_period_id')
            ? (int) $request->input('academic_period_id')
            : null;

        abort_unless(
            $this->rekapNilaiService->guruCanAccessSiswa($guru->id, $siswa, $periodId),
            403,
            'Anda tidak mengampu kelas siswa ini.'
        );

        $hitungKosong = (string) $request->input('hitung_kosong', 'abaikan');
        $metodeHitung = (string) $request->input('metode_hitung', 'rata');
        $data = $this->rekapNilaiService->buildGuruSiswaDetail($guru->id, $siswa, $periodId, $hitungKosong, $metodeHitung);

        $returnFilters = array_filter(
            $request->only(array_merge(self::FILTER_KEYS, ['per_page', 'page'])),
            fn ($v) => $v !== null && $v !== ''
        );
        if (!isset($returnFilters['academic_period_id']) && $data['selectedPeriodId']) {
            $returnFilters['academic_period_id'] = $data['selectedPeriodId'];
        }
        if (!isset($returnFilters['kelas_id']) && $data['kelas']?->id) {
            $returnFilters['kelas_id'] = $data['kelas']->id;
        }

        $data['guru'] = $guru;
        $data['returnFilters'] = $returnFilters;

        return view('guru.rekap_nilai.detail_siswa', $data);
    }

    /**
     * Export Perekapan Nilai Guru ke PDF (Ringkasan atau Leger Matriks Mapel yang diampu).
     */
    public function exportPdf(Request $request)
    {
        $guru = $this->resolveGuru($request);
        $data = $this->rekapNilaiService->buildGuruRekap($guru->id, $request->only(self::FILTER_KEYS));
        $data['guru'] = $guru;

        if (!empty($data['exportReadiness']['blocked'])) {
            return redirect()
                ->route('guru.rekap-nilai.index', $request->only(self::FILTER_KEYS))
                ->with('error', $data['exportReadiness']['block_reason']);
        }

        $periodSlug = Str::slug(
            ($data['selectedPeriod']?->tahun_ajaran ?? 'periode') . '-' . ($data['selectedPeriod']?->semester ?? '')
        );
        $mapelSlug = $data['selectedMapel'] ? Str::slug($data['selectedMapel']->nama_mapel) : 'mapel';
        $kelasSlug = $data['selectedKelas'] ? Str::slug($data['selectedKelas']->nama_kelas) : 'kelas';
        $draftPrefix = !empty($data['exportReadiness']['is_draft']) ? 'DRAFT-' : '';

        $filename = "{$draftPrefix}Rekap-Nilai-{$mapelSlug}-{$kelasSlug}-{$periodSlug}.pdf";
        $orientation = 'landscape';

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('guru.rekap_nilai.export_pdf', $data)
                ->setPaper('a4', $orientation);

            return $pdf->download($filename);
        }

        return view('guru.rekap_nilai.export_pdf', array_merge($data, ['autoPrint' => true]));
    }

    /**
     * Export Perekapan Nilai Guru ke CSV (UTF-8 BOM untuk Microsoft Excel).
     */
    public function exportCsv(Request $request): StreamedResponse|RedirectResponse
    {
        $guru = $this->resolveGuru($request);
        $data = $this->rekapNilaiService->buildGuruRekap($guru->id, $request->only(self::FILTER_KEYS));

        if (!empty($data['exportReadiness']['blocked'])) {
            return redirect()
                ->route('guru.rekap-nilai.index', $request->only(self::FILTER_KEYS))
                ->with('error', $data['exportReadiness']['block_reason']);
        }

        $periodSlug = Str::slug(
            ($data['selectedPeriod']?->tahun_ajaran ?? 'periode') . '-' . ($data['selectedPeriod']?->semester ?? '')
        );
        $mapelSlug = $data['selectedMapel'] ? Str::slug($data['selectedMapel']->nama_mapel) : 'mapel';
        $kelasSlug = $data['selectedKelas'] ? Str::slug($data['selectedKelas']->nama_kelas) : 'kelas';
        $draftPrefix = !empty($data['exportReadiness']['is_draft']) ? 'DRAFT-' : '';
        $filename = "{$draftPrefix}Rekap-Nilai-{$mapelSlug}-{$kelasSlug}-{$periodSlug}.csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($data) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM agar Excel membaca karakter dengan benar
            fwrite($handle, "\xEF\xBB\xBF");

            if (!empty($data['exportReadiness']['is_draft'])) {
                fputcsv($handle, ['STATUS DOKUMEN: DRAFT - DATA NILAI BELUM LENGKAP']);
                fputcsv($handle, ['Catatan: ' . implode(' | ', $data['exportReadiness']['warnings'] ?? [])]);
                fputcsv($handle, []);
            }

            $safe = static function ($value): string {
                $str = (string) $value;
                if ($str !== '' && in_array($str[0], ['=', '+', '-', '@'], true) && !is_numeric($str)) {
                    return "'" . $str;
                }

                return $str;
            };

            if ($data['mode'] === 'leger' && $data['legerMapels']->isNotEmpty()) {
                $headerRow = ['No', 'Peringkat', 'NIS', 'Nama Siswa', 'Kelas'];
                foreach ($data['legerMapels'] as $pk) {
                    $headerRow[] = ($pk->guruMapel?->mapel?->nama_mapel ?? 'Mapel') . ' (KKM ' . (int) ($pk->guruMapel?->mapel?->kkm ?? 75) . ')';
                }
                $headerRow[] = 'Rata-rata Akhir';
                $headerRow[] = 'Mapel Tuntas';
                $headerRow[] = 'Status';
                fputcsv($handle, $headerRow);

                foreach ($data['rows'] as $index => $row) {
                    $csvRow = [
                        $index + 1,
                        $row['peringkat'] ?? '-',
                        $safe($row['nis']),
                        $safe($row['nama_siswa']),
                        $safe($row['nama_kelas']),
                    ];

                    foreach ($data['legerMapels'] as $pk) {
                        $mId = $pk->guruMapel->mapel_id;
                        $cell = $row['mapel_scores'][$mId] ?? null;
                        if (!$cell || !$cell['accessible']) {
                            $csvRow[] = 'N/A';
                        } elseif ($cell['nilai_akhir'] === null) {
                            $csvRow[] = '-';
                        } else {
                            $csvRow[] = number_format($cell['nilai_akhir'], 2, '.', '');
                        }
                    }

                    $csvRow[] = $row['nilai_akhir'] !== null ? number_format($row['nilai_akhir'], 2, '.', '') : '-';
                    $csvRow[] = "{$row['mapel_tuntas']}/{$row['mapel_wajib']}";
                    $csvRow[] = match ($row['status_ketuntasan']) {
                        'tuntas' => 'Tuntas',
                        'tuntas_parsial' => 'Tuntas Sementara',
                        'belum_tuntas' => 'Belum Tuntas',
                        default => 'Belum Ada Nilai',
                    };

                    fputcsv($handle, $csvRow);
                }
            } else {
                fputcsv($handle, [
                    'No',
                    'Peringkat',
                    'NIS',
                    'Nama Siswa',
                    'Kelas',
                    'Rata-rata Tugas',
                    'Tugas Dinilai',
                    'Rata-rata Kuis',
                    'Kuis Selesai',
                    'Rata-rata Ujian',
                    'Ujian Selesai',
                    'Nilai Akhir',
                    'Mapel Tuntas',
                    'Mapel Belum Tuntas',
                    'Status Ketuntasan',
                ]);

                foreach ($data['rows'] as $index => $row) {
                    fputcsv($handle, [
                        $index + 1,
                        $row['peringkat'] ?? '-',
                        $safe($row['nis']),
                        $safe($row['nama_siswa']),
                        $safe($row['nama_kelas']),
                        $row['rata_tugas'] !== null ? number_format($row['rata_tugas'], 2, '.', '') : '-',
                        "{$row['tugas_dinilai']}/{$row['tugas_total']}",
                        $row['rata_kuis'] !== null ? number_format($row['rata_kuis'], 2, '.', '') : '-',
                        "{$row['kuis_dinilai']}/{$row['kuis_total']}",
                        $row['rata_ujian'] !== null ? number_format($row['rata_ujian'], 2, '.', '') : '-',
                        "{$row['ujian_dinilai']}/{$row['ujian_total']}",
                        $row['nilai_akhir'] !== null ? number_format($row['nilai_akhir'], 2, '.', '') : '-',
                        "{$row['mapel_tuntas']}/{$row['mapel_wajib']}",
                        !empty($row['mapel_belum_tuntas_list']) ? $safe(implode(', ', $row['mapel_belum_tuntas_list'])) : '-',
                        match ($row['status_ketuntasan']) {
                            'tuntas' => 'Tuntas',
                            'tuntas_parsial' => 'Tuntas Sementara',
                            'belum_tuntas' => 'Belum Tuntas',
                            default => 'Belum Ada Nilai',
                        },
                    ]);
                }
            }

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Export Transkrip Nilai Detail Siswa (khusus mapel yang diampu guru) ke PDF.
     */
    public function exportSiswaPdf(Request $request, Siswa $siswa)
    {
        $guru = $this->resolveGuru($request);
        $periodId = $request->filled('academic_period_id')
            ? (int) $request->input('academic_period_id')
            : null;

        abort_unless(
            $this->rekapNilaiService->guruCanAccessSiswa($guru->id, $siswa, $periodId),
            403,
            'Anda tidak mengampu kelas siswa ini.'
        );

        $hitungKosong = (string) $request->input('hitung_kosong', 'abaikan');
        $metodeHitung = (string) $request->input('metode_hitung', 'rata');
        $data = $this->rekapNilaiService->buildGuruSiswaDetail($guru->id, $siswa, $periodId, $hitungKosong, $metodeHitung);
        $data['guru'] = $guru;

        if (!empty($data['transkripReadiness']['blocked'])) {
            return redirect()
                ->route('guru.rekap-nilai.siswa', array_filter([
                    'siswa' => $siswa->id,
                    'academic_period_id' => $periodId,
                    'hitung_kosong' => $hitungKosong,
                    'metode_hitung' => $metodeHitung,
                ], fn ($v) => $v !== null && $v !== ''))
                ->with('error', $data['transkripReadiness']['block_reason']);
        }

        $namaSlug = Str::slug($siswa->nama_siswa ?? ('siswa-' . $siswa->id));
        $periodSlug = Str::slug(
            ($data['selectedPeriod']?->tahun_ajaran ?? 'periode') . '-' . ($data['selectedPeriod']?->semester ?? '')
        );
        $filename = "Transkrip-Nilai-Guru-{$namaSlug}-{$periodSlug}.pdf";

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('guru.rekap_nilai.siswa_pdf', $data)
                ->setPaper('a4', 'portrait');

            return $pdf->download($filename);
        }

        return view('guru.rekap_nilai.siswa_pdf', array_merge($data, ['autoPrint' => true]));
    }
}
