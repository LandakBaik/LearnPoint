<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Kelas;
use App\Models\PengampuKelas;
use App\Models\Siswa;
use App\Services\AcademicPeriodService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class AcademicPeriodController extends Controller
{
    public function __construct(
        protected AcademicPeriodService $periodService
    ) {}

    public function index(Request $request)
    {
        $activePeriod = $this->periodService->getActivePeriod();
        $hasGuruMapelPeriods = Schema::hasTable('guru_mapel_periods');
        $hasGraduatedCol = Schema::hasColumn('siswas', 'graduated_at_period_id');

        $withCounts = [
            'anggotaKelases',
            'pengampuKelases',
            'kelasPeriods' => fn ($q) => $q->where(fn ($sub) => $sub->whereNotNull('guru_id')->orWhere(fn ($sq) => $sq->whereNotNull('jadwal')->where('jadwal', '!=', ''))),
        ];
        if ($hasGuruMapelPeriods) {
            $withCounts['guruMapelPeriods'] = fn ($q) => $q->whereNotNull('jadwal')->where('jadwal', '!=', '');
        }

        $periods = AcademicPeriod::withCount($withCounts)
            ->orderByDesc('tahun_ajaran')
            ->orderByRaw("CASE WHEN semester = 'genap' THEN 2 ELSE 1 END DESC")
            ->get();

        $periodRanksById = $periods->mapWithKeys(fn (AcademicPeriod $p) => [$p->id => $p->sort_rank])->all();
        $periodsByTaSem = [];
        foreach ($periods as $p) {
            $periodsByTaSem[$p->tahun_ajaran . ':' . $p->semester] = $p;
        }

        $suggestedNext = $this->periodService->suggestNextPeriod($activePeriod);
        $kelases = Kelas::orderBy('tingkatan')->orderBy('nama_kelas')->get();

        // Ambil keanggotaan kelas seluruh periode beserta status & jejak kelulusan siswa
        $siswaSelect = $hasGraduatedCol
            ? 'id,nama_siswa,nis,status,graduated_at_period_id'
            : 'id,nama_siswa,nis,status';

        $allMemberships = AnggotaKelas::with(["siswa:{$siswaSelect}", 'kelas:id,nama_kelas,tingkatan'])->get();

        $periodClassCounts = [];
        $periodStudentsMap = [];
        $periodActiveStudentTotals = [];
        $periodHistoricalStudentTotals = [];

        foreach ($periods as $p) {
            $periodClassCounts[$p->id] = [];
            $periodStudentsMap[$p->id] = [];
            $periodActiveStudentTotals[$p->id] = 0;
            $periodHistoricalStudentTotals[$p->id] = 0;
        }

        foreach ($allMemberships as $ak) {
            $pid = (int) $ak->academic_period_id;
            if (!isset($periodClassCounts[$pid]) || !$ak->siswa) {
                continue;
            }

            $sourceRank = $periodRanksById[$pid] ?? 0;
            $gradPeriodId = $hasGraduatedCol ? $ak->siswa->graduated_at_period_id : null;
            $gradRank = $gradPeriodId ? ($periodRanksById[(int) $gradPeriodId] ?? null) : null;

            $wasActiveInThisPeriod = $ak->siswa->status === 'aktif'
                || ($ak->siswa->status === 'lulus' && $gradRank !== null && $gradRank > $sourceRank);

            if ($wasActiveInThisPeriod) {
                $periodHistoricalStudentTotals[$pid]++;
            }

            // Untuk sumber transisi aktif (salin semester / kenaikan kelas), hanya sertakan siswa berstatus aktif saat ini
            if ($ak->siswa->status !== 'aktif') {
                continue;
            }

            $kid = (int) $ak->kelas_id;
            $periodClassCounts[$pid][$kid] = ($periodClassCounts[$pid][$kid] ?? 0) + 1;
            $periodActiveStudentTotals[$pid]++;

            $periodStudentsMap[$pid][] = [
                'siswa_id'   => (int) $ak->siswa_id,
                'nama_siswa' => $ak->siswa->nama_siswa ?? '-',
                'nis'        => $ak->siswa->nis ?? '-',
                'kelas_id'   => $kid,
                'nama_kelas' => $ak->kelas?->nama_kelas ?? '-',
                'tingkatan'  => (int) ($ak->kelas?->tingkatan ?? 99),
            ];
        }

        foreach ($periodStudentsMap as &$list) {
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

        // Hitung jumlah siswa yang lulus setelah suatu periode (untuk informasi saat tombol Pulihkan diklik)
        $graduatedStudents = $hasGraduatedCol
            ? Siswa::where('status', 'lulus')->whereNotNull('graduated_at_period_id')->get(['id', 'graduated_at_period_id'])
            : collect();

        $periodsMeta = $periods->mapWithKeys(function (AcademicPeriod $p) use (
            $periodActiveStudentTotals,
            $periodHistoricalStudentTotals,
            $periodsByTaSem,
            $graduatedStudents,
            $periodRanksById
        ) {
            [, $endYear] = $this->periodService->parseYears($p->tahun_ajaran);
            $nextTa = $endYear . '/' . ($endYear + 1);

            [$defGenapMulai, $defGenapSelesai] = $this->periodService->defaultDatesFor($p->tahun_ajaran, 'genap');
            $companionGenap = $periodsByTaSem[$p->tahun_ajaran . ':genap'] ?? null;

            [$defNextMulaiGanjil, $defNextSelesaiGanjil] = $this->periodService->defaultDatesFor($nextTa, 'ganjil');
            [$defNextMulaiGenap, $defNextSelesaiGenap] = $this->periodService->defaultDatesFor($nextTa, 'genap');
            $existingNextGanjil = $periodsByTaSem[$nextTa . ':ganjil'] ?? null;
            $existingNextGenap = $periodsByTaSem[$nextTa . ':genap'] ?? null;

            $restorableAlumniCount = $graduatedStudents->filter(function ($s) use ($p, $periodRanksById) {
                $gRank = $periodRanksById[(int) $s->graduated_at_period_id] ?? 0;
                return $gRank > $p->sort_rank;
            })->count();

            return [
                $p->id => [
                    'id'                       => $p->id,
                    'label'                    => $p->label,
                    'tahun_ajaran'             => $p->tahun_ajaran,
                    'semester'                 => $p->semester,
                    'tanggal_mulai'            => $p->tanggal_mulai?->format('Y-m-d'),
                    'tanggal_selesai'          => $p->tanggal_selesai?->format('Y-m-d'),
                    'is_active'                => (bool) $p->is_active,
                    'is_locked'                => (bool) $p->is_locked,
                    'sort_rank'                => $p->sort_rank,
                    'active_students'          => $periodActiveStudentTotals[$p->id] ?? 0,
                    'historical_students'      => $periodHistoricalStudentTotals[$p->id] ?? 0,
                    'pengampu_count'           => (int) $p->pengampu_kelases_count,
                    'restorable_alumni_count'  => $restorableAlumniCount,
                    'genap_target'             => [
                        'exists'          => $companionGenap !== null,
                        'is_locked'       => (bool) ($companionGenap?->is_locked ?? false),
                        'existing_count'  => (int) ($companionGenap?->anggota_kelases_count ?? 0),
                        'tanggal_mulai'   => $companionGenap?->tanggal_mulai?->format('Y-m-d') ?? $defGenapMulai,
                        'tanggal_selesai' => $companionGenap?->tanggal_selesai?->format('Y-m-d') ?? $defGenapSelesai,
                    ],
                    'promote_target'           => [
                        'tahun_ajaran'           => $nextTa,
                        'exists'                 => $existingNextGanjil !== null,
                        'is_locked'              => (bool) ($existingNextGanjil?->is_locked ?? false),
                        'existing_count'         => (int) ($existingNextGanjil?->anggota_kelases_count ?? 0),
                        'tanggal_mulai_ganjil'   => $existingNextGanjil?->tanggal_mulai?->format('Y-m-d') ?? $defNextMulaiGanjil,
                        'tanggal_selesai_ganjil' => $existingNextGanjil?->tanggal_selesai?->format('Y-m-d') ?? $defNextSelesaiGanjil,
                        'tanggal_mulai_genap'    => $existingNextGenap?->tanggal_mulai?->format('Y-m-d') ?? $defNextMulaiGenap,
                        'tanggal_selesai_genap'  => $existingNextGenap?->tanggal_selesai?->format('Y-m-d') ?? $defNextSelesaiGenap,
                    ],
                ],
            ];
        });

        $sourceCounts = collect($periodClassCounts[$activePeriod->id] ?? []);
        $totalPeriods = $periods->count();
        $totalAcademicYears = $periods->pluck('tahun_ajaran')->unique()->count();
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
            'totalAcademicYears',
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

    /**
     * Endpoint store dipertahankan untuk kompatibilitas API internal/pengujian (mendukung mode sepaket maupun single).
     */
    public function store(Request $request)
    {
        if ($request->filled('tanggal_mulai_ganjil') || $request->boolean('bundle')) {
            $validated = $request->validate([
                'tahun_ajaran'           => [
                    ...$this->tahunAjaranRules(),
                    Rule::unique('academic_periods', 'tahun_ajaran'),
                ],
                'tanggal_mulai_ganjil'   => ['required', 'date'],
                'tanggal_selesai_ganjil' => ['required', 'date', 'after_or_equal:tanggal_mulai_ganjil'],
                'tanggal_mulai_genap'    => ['required', 'date', 'after:tanggal_selesai_ganjil'],
                'tanggal_selesai_genap'  => ['required', 'date', 'after_or_equal:tanggal_mulai_genap'],
                'activate'               => ['nullable', 'boolean'],
            ], [
                'tahun_ajaran.regex'         => 'Format Tahun Ajaran harus YYYY/YYYY (contoh: 2026/2027).',
                'tahun_ajaran.unique'        => 'Tahun Ajaran tersebut sudah terdaftar.',
                'tanggal_mulai_genap.after'  => 'Tanggal mulai Semester Genap harus setelah tanggal selesai Semester Ganjil.',
            ]);

            try {
                $pair = $this->periodService->createAcademicYearPair(
                    $validated['tahun_ajaran'],
                    $validated['tanggal_mulai_ganjil'],
                    $validated['tanggal_selesai_ganjil'],
                    $validated['tanggal_mulai_genap'],
                    $validated['tanggal_selesai_genap'],
                    $request->boolean('activate')
                );

                return redirect()->route('admin.tahun-ajaran.index')
                    ->with('success', "Paket Tahun Ajaran {$pair['ganjil']->tahun_ajaran} (Ganjil & Genap) berhasil disimpan.");
            } catch (\InvalidArgumentException $e) {
                return back()->withInput()->with('error', $e->getMessage());
            }
        }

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
        $targetTa = $request->input('tahun_ajaran', $academicPeriod->tahun_ajaran);

        $validated = $request->validate([
            'tahun_ajaran'    => $request->has('tahun_ajaran') ? $this->tahunAjaranRules() : ['nullable'],
            'semester'        => [
                $request->has('semester') ? 'required' : 'nullable',
                'in:ganjil,genap',
                Rule::unique('academic_periods')
                    ->where(fn ($q) => $q->where('tahun_ajaran', $targetTa))
                    ->ignore($academicPeriod->id),
            ],
            'tanggal_mulai'   => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
        ], [
            'tahun_ajaran.regex'            => 'Format Tahun Ajaran harus YYYY/YYYY (contoh: 2026/2027).',
            'semester.unique'               => 'Kombinasi Tahun Ajaran dan Semester tersebut sudah ada.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh mendahului tanggal mulai.',
        ]);

        try {
            $updated = $this->periodService->updatePeriod($academicPeriod, [
                'tahun_ajaran'    => $validated['tahun_ajaran'] ?? $academicPeriod->tahun_ajaran,
                'semester'        => $validated['semester'] ?? $academicPeriod->semester,
                'tanggal_mulai'   => $validated['tanggal_mulai'] ?? null,
                'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
            ]);

            return redirect()->route('admin.tahun-ajaran.index')
                ->with('success', "Rentang tanggal periode {$updated->label} berhasil diperbarui.");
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

    public function activate(Request $request, AcademicPeriod $academicPeriod)
    {
        $restoreGraduated = $request->boolean('restore_graduated');
        $updated = $this->periodService->activatePeriod($academicPeriod, $restoreGraduated);

        $lockNote = $updated->is_locked ? ' (Mode Arsip Read-Only — terkunci)' : '';
        $restoreNote = $restoreGraduated ? ' Status siswa yang lulus setelah periode ini turut dipulihkan.' : '';

        return redirect()->route('admin.tahun-ajaran.index')
            ->with('success', "Periode aktif sekarang berpindah ke {$updated->label}{$lockNote}.{$restoreNote}");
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
            'source_period_id'      => ['required', 'exists:academic_periods,id'],
            'tahun_ajaran'          => $request->filled('tahun_ajaran') ? $this->tahunAjaranRules() : ['nullable'],
            'semester'              => ['nullable', 'in:ganjil,genap'],
            'tanggal_mulai'         => ['nullable', 'date'],
            'tanggal_selesai'       => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'copy_pengampu'         => ['nullable', 'boolean'],
            'copy_wali_kelas'       => ['nullable', 'boolean'],
            'copy_jadwal'           => ['nullable', 'boolean'],
            'activate_target'       => ['nullable', 'boolean'],
            'lock_source'           => ['nullable', 'boolean'],
            'overwrite_memberships' => ['nullable', 'boolean'],
            'reset_gamification'    => ['nullable', 'boolean'],
        ], [
            'tahun_ajaran.regex'             => 'Format Tahun Ajaran harus YYYY/YYYY (contoh: 2026/2027).',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai Semester Genap tidak boleh mendahului tanggal mulainya.',
        ]);

        $from = AcademicPeriod::findOrFail($validated['source_period_id']);
        $targetTa = $validated['tahun_ajaran'] ?? $from->tahun_ajaran;
        $targetSem = $validated['semester'] ?? 'genap';

        $targetRank = $this->periodService->computeSortRank($targetTa, $targetSem);
        if ($targetRank <= $from->sort_rank) {
            return back()->withInput()->with('error', 'Periode tujuan harus lebih baru secara kronologis dibandingkan periode asal.');
        }

        if ($from->semester !== 'ganjil' || $targetSem !== 'genap' || $targetTa !== $from->tahun_ajaran) {
            return back()->withInput()->with(
                'error',
                'Pergantian semester hanya berlaku dari Semester Ganjil ke Semester Genap pada Tahun Ajaran yang sama. Untuk berpindah ke Tahun Ajaran baru, gunakan tab Kenaikan Kelas & Tahun Ajaran Baru.'
            );
        }

        $activateTarget = $request->has('activate_target') ? $request->boolean('activate_target') : true;
        $copyWaliKelas  = $request->has('copy_wali_kelas') ? $request->boolean('copy_wali_kelas') : true;
        $copyJadwal     = $request->has('copy_jadwal') ? $request->boolean('copy_jadwal') : true;

        try {
            [$to, $result] = DB::transaction(function () use (
                $from,
                $targetTa,
                $targetSem,
                $validated,
                $request,
                $activateTarget,
                $copyWaliKelas,
                $copyJadwal
            ) {
                $to = $this->periodService->createPeriod(
                    $targetTa,
                    $targetSem,
                    $validated['tanggal_mulai'] ?? null,
                    $validated['tanggal_selesai'] ?? null,
                    false
                );

                // Validasi urutan tanggal terhadap pasangan Ganjil jika tanggal custom dikirim
                if (!empty($validated['tanggal_mulai']) && $from->tanggal_selesai && $to->tanggal_mulai) {
                    if ($to->tanggal_mulai->startOfDay()->lte($from->tanggal_selesai->startOfDay())) {
                        throw new \InvalidArgumentException(
                            'Tanggal mulai Semester Genap harus setelah tanggal selesai Semester Ganjil (' . $from->tanggal_selesai->format('d M Y') . ').'
                        );
                    }
                }

                $result = $this->periodService->copySemesterMemberships(
                    $from,
                    $to,
                    $request->boolean('copy_pengampu'),
                    $activateTarget,
                    $request->boolean('reset_gamification'),
                    $copyWaliKelas,
                    $copyJadwal,
                    $request->boolean('overwrite_memberships'),
                    $request->boolean('lock_source')
                );

                return [$to->fresh(), $result];
            });

            $details = [
                "{$result['copied_students']} keanggotaan siswa disalin",
            ];
            if (($result['updated_students'] ?? 0) > 0) {
                $details[] = "{$result['updated_students']} penempatan siswa diperbarui";
            }
            $details[] = "{$result['copied_pengampu']} pengampu mapel disalin";
            if ($result['skipped_pengampu'] > 0) {
                $details[] = "{$result['skipped_pengampu']} pengampu dilewati karena sudah terisi";
            }
            if ($result['gamification_reset'] > 0) {
                $details[] = "gamifikasi {$result['gamification_reset']} siswa di-reset";
            }

            $modeLabel = $activateTarget ? "Berhasil berpindah ke {$to->label}" : "Persiapan {$to->label} berhasil disimpan (periode aktif belum berpindah)";

            return redirect()->route('admin.tahun-ajaran.index')
                ->with('success', "{$modeLabel}: " . implode(', ', $details) . '.');
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function promote(Request $request)
    {
        $validated = $request->validate([
            'source_period_id'       => ['required', 'exists:academic_periods,id'],
            'tahun_ajaran'           => $this->tahunAjaranRules(),
            'semester'               => ['nullable', 'in:ganjil,genap'],
            'tanggal_mulai_ganjil'   => ['nullable', 'date'],
            'tanggal_selesai_ganjil' => ['nullable', 'date', 'after_or_equal:tanggal_mulai_ganjil'],
            'tanggal_mulai_genap'    => ['nullable', 'date', 'after:tanggal_selesai_ganjil'],
            'tanggal_selesai_genap'  => ['nullable', 'date', 'after_or_equal:tanggal_mulai_genap'],
            'mapping'                => ['required', 'array'],
            'stay_student_ids'       => ['nullable', 'array'],
            'stay_student_ids.*'     => ['integer', 'exists:siswas,id'],
            'copy_pengampu'          => ['nullable', 'boolean'],
            'copy_wali_kelas'        => ['nullable', 'boolean'],
            'copy_jadwal'            => ['nullable', 'boolean'],
            'activate_target'        => ['nullable', 'boolean'],
            'lock_source'            => ['nullable', 'boolean'],
            'overwrite_memberships'  => ['nullable', 'boolean'],
            'reset_gamification'     => ['nullable', 'boolean'],
        ], [
            'tahun_ajaran.regex'                    => 'Format Tahun Ajaran harus YYYY/YYYY (contoh: 2027/2028).',
            'tanggal_selesai_ganjil.after_or_equal' => 'Tanggal selesai Semester Ganjil tidak boleh mendahului tanggal mulainya.',
            'tanggal_mulai_genap.after'             => 'Tanggal mulai Semester Genap harus setelah tanggal selesai Semester Ganjil.',
            'tanggal_selesai_genap.after_or_equal'  => 'Tanggal selesai Semester Genap tidak boleh mendahului tanggal mulainya.',
        ]);

        $from = AcademicPeriod::findOrFail($validated['source_period_id']);
        $targetSem = $validated['semester'] ?? 'ganjil';
        $targetRank = $this->periodService->computeSortRank($validated['tahun_ajaran'], $targetSem);

        if ($targetRank <= $from->sort_rank) {
            return back()->withInput()->with('error', 'Periode tujuan kenaikan kelas harus lebih baru secara kronologis dibandingkan periode asal.');
        }

        if ($from->semester !== 'genap') {
            return back()->withInput()->with(
                'error',
                'Kenaikan kelas hanya dapat dilakukan setelah menyelesaikan Semester Genap. Silakan selesaikan Pergantian Semester (Ganjil ke Genap) terlebih dahulu.'
            );
        }

        if ($targetSem !== 'ganjil') {
            return back()->withInput()->with('error', 'Tahun Ajaran baru hasil kenaikan kelas harus dimulai dari Semester Ganjil.');
        }

        $activateTarget = $request->has('activate_target') ? $request->boolean('activate_target') : true;

        try {
            [$to, $result] = DB::transaction(function () use ($from, $validated, $request, $activateTarget) {
                // Buat sepaket penuh Tahun Ajaran baru (Semester Ganjil + Semester Genap)
                $pair = $this->periodService->createAcademicYearPair(
                    $validated['tahun_ajaran'],
                    $validated['tanggal_mulai_ganjil'] ?? null,
                    $validated['tanggal_selesai_ganjil'] ?? null,
                    $validated['tanggal_mulai_genap'] ?? null,
                    $validated['tanggal_selesai_genap'] ?? null,
                    false
                );

                $to = $pair['ganjil'];
                $stayIds = array_map('intval', $validated['stay_student_ids'] ?? []);

                $result = $this->periodService->promoteStudents(
                    $from,
                    $to,
                    $validated['mapping'],
                    $stayIds,
                    [],
                    $activateTarget,
                    $request->boolean('copy_pengampu'),
                    $request->boolean('reset_gamification'),
                    $request->boolean('copy_wali_kelas'),
                    $request->boolean('copy_jadwal'),
                    $request->boolean('overwrite_memberships'),
                    $request->boolean('lock_source'),
                    !$activateTarget
                );

                return [$to->fresh(), $result];
            });

            $details = [
                "{$result['promoted']} naik kelas",
            ];
            if (($result['updated'] ?? 0) > 0) {
                $details[] = "{$result['updated']} penempatan dikoreksi";
            }
            $details[] = "{$result['stayed']} tinggal kelas";
            $details[] = "{$result['graduated']} lulus/alumni" . (!$activateTarget && $result['graduated'] > 0 ? ' (aktif saat periode dimulai)' : '');

            if ($result['skipped'] > 0) {
                $details[] = "{$result['skipped']} dilewati";
            }
            if ($result['copied_pengampu'] > 0) {
                $details[] = "{$result['copied_pengampu']} pengampu mapel disalin";
            }
            if ($result['copied_wali_kelas'] > 0) {
                $details[] = "{$result['copied_wali_kelas']} wali/jadwal kelas disalin";
            }
            if ($result['gamification_reset'] > 0) {
                $details[] = "gamifikasi {$result['gamification_reset']} siswa di-reset";
            }

            $prefixMsg = $activateTarget
                ? "Paket Tahun Ajaran {$to->tahun_ajaran} dibuat & kenaikan kelas ke {$to->label} selesai"
                : "Persiapan Tahun Ajaran {$to->tahun_ajaran} (Ganjil & Genap) disimpan tanpa memindahkan periode aktif";

            return redirect()->route('admin.tahun-ajaran.index')
                ->with('success', "{$prefixMsg}: " . implode(', ', $details) . '.');
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }
}
