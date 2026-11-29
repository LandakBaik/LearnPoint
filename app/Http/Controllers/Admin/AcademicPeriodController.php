<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Kelas;
use App\Models\PengampuKelas;
use App\Services\AcademicPeriodService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AcademicPeriodController extends Controller
{
    public function __construct(
        protected AcademicPeriodService $periodService
    ) {}

    public function index(Request $request)
    {
        $activePeriod = $this->periodService->getActivePeriod();
        $periods = AcademicPeriod::withCount([
                'anggotaKelases',
                'pengampuKelases',
                'kelasPeriods' => fn ($q) => $q->where(fn ($sub) => $sub->whereNotNull('guru_id')->orWhereNotNull('jadwal')),
            ])
            ->orderByDesc('tahun_ajaran')
            ->orderByRaw("CASE WHEN semester = 'genap' THEN 2 ELSE 1 END DESC")
            ->get();

        $suggestedNext = $this->periodService->suggestNextPeriod($activePeriod);
        $kelases = Kelas::orderBy('tingkatan')->orderBy('nama_kelas')->get();

        // Data anggota kelas siswa AKTIF untuk seluruh periode (agar sinkron dinamis saat admin mengganti dropdown Periode Asal)
        $allActiveMemberships = AnggotaKelas::with(['siswa:id,nama_siswa,nis,status', 'kelas:id,nama_kelas,tingkatan'])
            ->whereHas('siswa', fn ($q) => $q->where('status', 'aktif'))
            ->get();

        $periodClassCounts = [];
        $periodStudentsMap = [];
        $periodActiveStudentTotals = [];

        foreach ($periods as $p) {
            $periodClassCounts[$p->id] = [];
            $periodStudentsMap[$p->id] = [];
            $periodActiveStudentTotals[$p->id] = 0;
        }

        foreach ($allActiveMemberships as $ak) {
            $pid = (int) $ak->academic_period_id;
            if (!isset($periodClassCounts[$pid])) {
                continue;
            }
            $kid = (int) $ak->kelas_id;
            $periodClassCounts[$pid][$kid] = ($periodClassCounts[$pid][$kid] ?? 0) + 1;
            $periodActiveStudentTotals[$pid]++;

            $periodStudentsMap[$pid][] = [
                'siswa_id'   => (int) $ak->siswa_id,
                'nama_siswa' => $ak->siswa?->nama_siswa ?? '-',
                'nis'        => $ak->siswa?->nis ?? '-',
                'kelas_id'   => $kid,
                'nama_kelas' => $ak->kelas?->nama_kelas ?? '-',
                'tingkatan'  => (int) ($ak->kelas?->tingkatan ?? 99),
            ];
        }

        foreach ($periodStudentsMap as $pid => &$list) {
            usort($list, function ($a, $b) {
                $cmp = $a['tingkatan'] <=> $b['tingkatan'];
                if ($cmp !== 0) {
                    return $cmp;
                }
                $cmp = strcmp($a['nama_kelas'], $b['nama_kelas']);
                if ($cmp !== 0) {
                    return $cmp;
                }
                return strcmp($a['nama_siswa'], $b['nama_siswa']);
            });
        }
        unset($list);

        $periodsMeta = $periods->mapWithKeys(fn ($p) => [
            $p->id => [
                'id'              => $p->id,
                'label'           => $p->label,
                'tahun_ajaran'    => $p->tahun_ajaran,
                'semester'        => $p->semester,
                'sort_rank'       => $p->sort_rank,
                'active_students' => $periodActiveStudentTotals[$p->id] ?? 0,
                'pengampu_count'  => (int) $p->pengampu_kelases_count,
            ],
        ]);

        $sourceCounts = collect($periodClassCounts[$activePeriod->id] ?? []);
        $totalPeriods = $periods->count();
        $activeStudentCount = $periodActiveStudentTotals[$activePeriod->id] ?? 0;
        $activePengampuCount = PengampuKelas::where('academic_period_id', $activePeriod->id)->count();

        return view('admin.tahun_ajaran.index', compact(
            'activePeriod',
            'periods',
            'periodsMeta',
            'periodClassCounts',
            'periodStudentsMap',
            'suggestedNext',
            'kelases',
            'sourceCounts',
            'totalPeriods',
            'activeStudentCount',
            'activePengampuCount'
        ));
    }

    /**
     * Rule validasi format & urutan tahun ajaran (YYYY/YYYY dan tahun akhir = tahun awal + 1).
     */
    protected function tahunAjaranRules(): array
    {
        return [
            'required',
            'string',
            'max:20',
            'regex:/^\d{4}\/\d{4}$/',
            function (string $attribute, mixed $value, \Closure $fail) {
                if (preg_match('/^(\d{4})\/(\d{4})$/', (string) $value, $m)) {
                    $start = (int) $m[1];
                    $end = (int) $m[2];
                    if ($end !== $start + 1) {
                        $fail('Tahun akhir harus tepat 1 tahun setelah tahun awal (contoh: 2026/2027).');
                    }
                }
            },
        ];
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tahun_ajaran'    => $this->tahunAjaranRules(),
            'semester'        => [
                'required',
                'in:ganjil,genap',
                Rule::unique('academic_periods')->where(fn ($q) => $q->where('tahun_ajaran', $request->tahun_ajaran)),
            ],
            'tanggal_mulai'   => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'activate'        => ['nullable', 'boolean'],
        ], [
            'tahun_ajaran.regex' => 'Format Tahun Ajaran harus YYYY/YYYY (contoh: 2026/2027).',
            'semester.unique'    => 'Kombinasi Tahun Ajaran dan Semester tersebut sudah terdaftar.',
        ]);

        $period = $this->periodService->createPeriod(
            $validated['tahun_ajaran'],
            $validated['semester'],
            $validated['tanggal_mulai'] ?? null,
            $validated['tanggal_selesai'] ?? null,
            $request->boolean('activate')
        );

        return redirect()->route('admin.tahun-ajaran.index')
            ->with('success', "Periode {$period->label} berhasil disimpan" . ($period->is_active ? ' dan diaktifkan.' : '.'));
    }

    public function update(Request $request, AcademicPeriod $academicPeriod)
    {
        $validated = $request->validate([
            'tahun_ajaran'    => $this->tahunAjaranRules(),
            'semester'        => [
                'required',
                'in:ganjil,genap',
                Rule::unique('academic_periods')->where(fn ($q) => $q->where('tahun_ajaran', $request->tahun_ajaran))->ignore($academicPeriod->id),
            ],
            'tanggal_mulai'   => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
        ], [
            'tahun_ajaran.regex' => 'Format Tahun Ajaran harus YYYY/YYYY (contoh: 2026/2027).',
            'semester.unique'    => 'Kombinasi Tahun Ajaran dan Semester tersebut sudah ada.',
        ]);

        try {
            $updated = $this->periodService->updatePeriod($academicPeriod, $validated);

            return redirect()->route('admin.tahun-ajaran.index')
                ->with('success', "Periode {$updated->label} berhasil diperbarui.");
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy(AcademicPeriod $academicPeriod)
    {
        try {
            $label = $academicPeriod->label;
            $this->periodService->deletePeriod($academicPeriod);

            return redirect()->route('admin.tahun-ajaran.index')
                ->with('success', "Periode {$label} berhasil dihapus.");
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function activate(AcademicPeriod $academicPeriod)
    {
        $this->periodService->activatePeriod($academicPeriod);

        $lockNote = $academicPeriod->is_locked ? ' (Mode Arsip Read-Only — terkunci)' : '';

        return redirect()->route('admin.tahun-ajaran.index')
            ->with('success', "Periode aktif sekarang berpindah ke {$academicPeriod->label}{$lockNote}.");
    }

    public function toggleLock(AcademicPeriod $academicPeriod)
    {
        $updated = $this->periodService->toggleLockPeriod($academicPeriod);

        $statusMsg = $updated->is_locked
            ? "Periode {$updated->label} berhasil dikunci (Mode Arsip Read-Only)."
            : "Kunci periode {$updated->label} berhasil dibuka kembali.";

        return redirect()->route('admin.tahun-ajaran.index')
            ->with('success', $statusMsg);
    }

    public function copySemester(Request $request)
    {
        $validated = $request->validate([
            'source_period_id'   => ['required', 'exists:academic_periods,id'],
            'tahun_ajaran'       => $this->tahunAjaranRules(),
            'semester'           => ['required', 'in:ganjil,genap'],
            'copy_pengampu'      => ['nullable', 'boolean'],
            'reset_gamification' => ['nullable', 'boolean'],
        ], [
            'tahun_ajaran.regex' => 'Format Tahun Ajaran harus YYYY/YYYY (contoh: 2026/2027).',
        ]);

        $from = AcademicPeriod::findOrFail($validated['source_period_id']);
        $targetRank = $this->periodService->computeSortRank($validated['tahun_ajaran'], $validated['semester']);

        if ($targetRank <= $from->sort_rank) {
            return back()->with('error', 'Periode tujuan harus lebih baru secara kronologis dibandingkan periode asal.');
        }

        try {
            $to = $this->periodService->createPeriod(
                $validated['tahun_ajaran'],
                $validated['semester'],
                null,
                null,
                false
            );

            $result = $this->periodService->copySemesterMemberships(
                $from,
                $to,
                $request->boolean('copy_pengampu'),
                true,
                $request->boolean('reset_gamification')
            );

            $details = [
                "{$result['copied_students']} keanggotaan siswa disalin",
                "{$result['copied_pengampu']} pengampu mapel disalin",
            ];
            if ($result['skipped_pengampu'] > 0) {
                $details[] = "{$result['skipped_pengampu']} pengampu dilewati karena sudah terisi";
            }
            if ($result['gamification_reset'] > 0) {
                $details[] = "gamifikasi {$result['gamification_reset']} siswa di-reset";
            }

            return redirect()->route('admin.tahun-ajaran.index')
                ->with('success', "Berhasil berpindah ke {$to->label}: " . implode(', ', $details) . '.');
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function promote(Request $request)
    {
        $validated = $request->validate([
            'source_period_id'   => ['required', 'exists:academic_periods,id'],
            'tahun_ajaran'       => $this->tahunAjaranRules(),
            'semester'           => ['required', 'in:ganjil,genap'],
            'mapping'            => ['required', 'array'],
            'stay_student_ids'   => ['nullable', 'array'],
            'stay_student_ids.*' => ['integer', 'exists:siswas,id'],
            'copy_pengampu'      => ['nullable', 'boolean'],
            'copy_wali_kelas'    => ['nullable', 'boolean'],
            'reset_gamification' => ['nullable', 'boolean'],
        ], [
            'tahun_ajaran.regex' => 'Format Tahun Ajaran harus YYYY/YYYY (contoh: 2026/2027).',
        ]);

        $from = AcademicPeriod::findOrFail($validated['source_period_id']);
        $targetRank = $this->periodService->computeSortRank($validated['tahun_ajaran'], $validated['semester']);

        if ($targetRank <= $from->sort_rank) {
            return back()->with('error', 'Periode tujuan kenaikan kelas harus lebih baru secara kronologis dibandingkan periode asal.');
        }

        try {
            $to = $this->periodService->createPeriod(
                $validated['tahun_ajaran'],
                $validated['semester'],
                null,
                null,
                false
            );

            $stayIds = array_map('intval', $validated['stay_student_ids'] ?? []);
            $result = $this->periodService->promoteStudents(
                $from,
                $to,
                $validated['mapping'],
                $stayIds,
                [],
                true,
                $request->boolean('copy_pengampu'),
                $request->boolean('reset_gamification'),
                $request->boolean('copy_wali_kelas')
            );

            $details = [
                "{$result['promoted']} naik kelas",
                "{$result['stayed']} tinggal kelas",
                "{$result['graduated']} lulus/alumni",
            ];
            if ($result['skipped'] > 0) {
                $details[] = "{$result['skipped']} dilewati";
            }
            if ($result['copied_pengampu'] > 0) {
                $details[] = "{$result['copied_pengampu']} pengampu mapel disalin";
            }
            if ($result['copied_wali_kelas'] > 0) {
                $details[] = "{$result['copied_wali_kelas']} wali kelas disalin";
            }
            if ($result['gamification_reset'] > 0) {
                $details[] = "gamifikasi {$result['gamification_reset']} siswa di-reset";
            }

            return redirect()->route('admin.tahun-ajaran.index')
                ->with('success', "Kenaikan kelas ke {$to->label} selesai: " . implode(', ', $details) . '.');
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
