<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Nilai;
use App\Models\Notifikasi;
use App\Models\PengampuKelas;
use App\Models\Tugas;
use App\Models\Soal;
use App\Models\Menjawab;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TugasController extends Controller
{
    // 1. Menampilkan daftar tugas guru (per kelas, dengan filter Mapel & cascading kelas)
    public function index(Request $request)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $filters = $request->validate([
            'mapel_id' => ['nullable', 'integer', 'exists:mapels,id'],
            'tingkatan' => ['nullable', 'in:7,8,9'],
            'kelas_id' => ['nullable', 'integer', 'exists:kelases,id'],
            'status' => ['nullable', 'in:semua,aktif,perlu_dinilai,deadline_terdekat,selesai'],
            'tipe' => ['nullable', 'in:upload,pilihan_ganda'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:terbaru,terlama,deadline,judul_asc,judul_desc'],
        ]);

        $mapelId = $filters['mapel_id'] ?? null;
        $tingkatan = $filters['tingkatan'] ?? null;
        $kelasId = $filters['kelas_id'] ?? null;
        $status = $filters['status'] ?? 'semua';
        $tipe = $filters['tipe'] ?? null;
        $search = trim($filters['search'] ?? '');
        $sort = $filters['sort'] ?? 'terbaru';

        $mapels = Mapel::query()
            ->whereHas('pengampuKelases', function ($pkQuery) use ($guru_id) {
                $pkQuery->currentPeriod()
                    ->whereHas('guruMapel', function ($query) use ($guru_id) {
                        $query->where('guru_id', $guru_id);
                    });
            })
            ->orderBy('nama_mapel')
            ->get(['id', 'nama_mapel']);

        if ($mapelId && !$mapels->contains('id', (int) $mapelId)) {
            $mapelId = null;
            $filters['mapel_id'] = null;
        }

        $tingkatanOptions = Kelas::query()
            ->whereHas('pengampuKelases', function ($pkQuery) use ($guru_id, $mapelId) {
                $pkQuery->currentPeriod()
                    ->whereHas('guruMapel', function ($query) use ($guru_id, $mapelId) {
                        $query->where('guru_id', $guru_id)
                            ->when($mapelId, fn ($q) => $q->where('mapel_id', $mapelId));
                    });
            })
            ->distinct()
            ->orderBy('tingkatan')
            ->pluck('tingkatan');

        if ($tingkatan && !$tingkatanOptions->contains($tingkatan)) {
            $tingkatan = null;
            $filters['tingkatan'] = null;
        }

        $kelasOptions = Kelas::query()
            ->whereHas('pengampuKelases', function ($pkQuery) use ($guru_id, $mapelId) {
                $pkQuery->currentPeriod()
                    ->whereHas('guruMapel', function ($query) use ($guru_id, $mapelId) {
                        $query->where('guru_id', $guru_id)
                            ->when($mapelId, fn ($q) => $q->where('mapel_id', $mapelId));
                    });
            })
            ->when($tingkatan, fn ($q) => $q->where('tingkatan', $tingkatan))
            ->orderBy('tingkatan')
            ->orderBy('nama_kelas')
            ->get(['id', 'nama_kelas', 'tingkatan']);

        if ($kelasId && !$kelasOptions->contains('id', (int) $kelasId)) {
            $kelasId = null;
            $filters['kelas_id'] = null;
        }

        $allGuruTugases = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
        ])
            ->whereHas('pengampuKelas', function ($pkQuery) use ($guru_id) {
                $pkQuery->currentPeriod()
                    ->whereHas('guruMapel', function ($query) use ($guru_id) {
                        $query->where('guru_id', $guru_id);
                    });
            })
            ->withCount([
                'nilais as pengumpulans_count',
                'nilais as pengumpulans_dinilai_count' => function ($query) {
                    $query->whereNotNull('nilai');
                },
            ])
            ->latest()
            ->get();

        $totalSemuaTugas = $allGuruTugases->count();
        $mapelTugasCounts = $allGuruTugases
            ->groupBy(fn (Tugas $t) => (string) ($t->pengampuKelas?->guruMapel?->mapel_id ?? ''))
            ->map(fn ($items) => $items->count());

        // Filter berdasarkan mapel, tingkatan, kelas, tipe, dan pencarian
        $scopedTugases = $allGuruTugases->filter(function (Tugas $t) use ($mapelId, $tingkatan, $kelasId, $tipe, $search) {
            if ($mapelId && (int) ($t->pengampuKelas?->guruMapel?->mapel_id ?? 0) !== (int) $mapelId) {
                return false;
            }

            if ($tingkatan && (string) ($t->pengampuKelas?->kelas?->tingkatan ?? '') !== (string) $tingkatan) {
                return false;
            }

            if ($kelasId && (int) ($t->pengampuKelas?->kelas_id ?? 0) !== (int) $kelasId) {
                return false;
            }

            if ($tipe && $t->tipe !== $tipe) {
                return false;
            }

            if ($search !== '' && stripos((string) $t->judul, $search) === false) {
                return false;
            }

            return true;
        });

        $now = now();
        $next24h = $now->copy()->addHours(24);

        // Statistik pada cakupan filter saat ini (sebelum filter status agar 4 kartu stat tetap informatif)
        $totalTugas = $scopedTugases->count();

        $totalAktif = $scopedTugases->filter(function (Tugas $t) use ($now) {
            return $t->deadline && Carbon::parse($t->deadline)->greaterThanOrEqualTo($now);
        })->count();

        $perluDinilai = $scopedTugases->sum(function (Tugas $t) {
            return max(0, ($t->pengumpulans_count ?? 0) - ($t->pengumpulans_dinilai_count ?? 0));
        });

        $deadlineTerdekat = $scopedTugases->filter(function (Tugas $t) use ($now, $next24h) {
            if (!$t->deadline) {
                return false;
            }
            $d = Carbon::parse($t->deadline);
            return $d->greaterThanOrEqualTo($now) && $d->lessThanOrEqualTo($next24h);
        })->count();

        // Terapkan filter status
        $filteredTugases = $scopedTugases->filter(function (Tugas $t) use ($status, $now, $next24h) {
            if ($status === 'semua') {
                return true;
            }

            $deadline = $t->deadline ? Carbon::parse($t->deadline) : null;
            $isAktif = $deadline && $deadline->greaterThanOrEqualTo($now);
            $belumDinilai = max(0, ($t->pengumpulans_count ?? 0) - ($t->pengumpulans_dinilai_count ?? 0));

            return match ($status) {
                'aktif' => $isAktif,
                'perlu_dinilai' => $belumDinilai > 0,
                'deadline_terdekat' => $isAktif && $deadline->lessThanOrEqualTo($next24h),
                'selesai' => !$isAktif && $belumDinilai === 0,
                default => true,
            };
        });

        // Urutkan tugas
        $sortedTugases = match ($sort) {
            'terlama' => $filteredTugases->sortBy(fn (Tugas $t) => $t->created_at?->timestamp ?? 0),
            'deadline' => $filteredTugases->sortBy(fn (Tugas $t) => $t->deadline?->timestamp ?? PHP_INT_MAX),
            'judul_asc' => $filteredTugases->sortBy(fn (Tugas $t) => mb_strtolower((string) $t->judul)),
            'judul_desc' => $filteredTugases->sortByDesc(fn (Tugas $t) => mb_strtolower((string) $t->judul)),
            default => $filteredTugases->sortByDesc(fn (Tugas $t) => $t->created_at?->timestamp ?? 0),
        };

        $sortedTugases = $sortedTugases->values();

        $perPage = 10;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $paginatedItems = $sortedTugases->slice(($currentPage - 1) * $perPage, $perPage)->values();

        $tugases = new LengthAwarePaginator(
            $paginatedItems,
            $sortedTugases->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $filters['status'] = $status;
        $filters['sort'] = $sort;

        return view('guru.kelola_tugas.index', compact(
            'tugases',
            'mapels',
            'mapelTugasCounts',
            'totalSemuaTugas',
            'tingkatanOptions',
            'kelasOptions',
            'filters',
            'totalTugas',
            'totalAktif',
            'perluDinilai',
            'deadlineTerdekat'
        ));
    }

    // 2. Menampilkan halaman tambah tugas 
    public function create(Request $request)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $pengampuKelases = PengampuKelas::with([
            'guruMapel.mapel',
            'kelas'
        ])
            ->currentPeriod()
            ->whereHas('guruMapel', function ($query) use ($guru_id) {
                $query->where('guru_id', $guru_id);
            })
            ->get();

        $kelases = $pengampuKelases->pluck('kelas')
            ->unique('id')
            ->filter();

        $mapels = $pengampuKelases->pluck('guruMapel.mapel')
            ->unique('id')
            ->filter();

        return view('guru.kelola_tugas.create', compact(
            'pengampuKelases',
            'kelases',
            'mapels'
        ));
    }

    // 3. Menampilkan halaman edit tugas
    public function edit(Request $request, string $id)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'soals'
        ])->findOrFail($id);

        abort_unless(
            $tugas->pengampuKelas?->guruMapel?->guru_id == $guru_id,
            403,
            'Akses ditolak.'
        );

        $pengampuKelases = PengampuKelas::with([
            'guruMapel.mapel',
            'kelas'
        ])
            ->where(function ($q) use ($tugas) {
                $q->currentPeriod()
                    ->orWhere('id', $tugas->pengampu_kelas_id);
            })
            ->whereHas('guruMapel', function ($query) use ($guru_id) {
                $query->where('guru_id', $guru_id);
            })
            ->get();

        $kelases = $pengampuKelases->pluck('kelas')
            ->unique('id')
            ->filter();

        $mapels = $pengampuKelases->pluck('guruMapel.mapel')
            ->unique('id')
            ->filter();

        return view('guru.kelola_tugas.edit', compact(
            'tugas',
            'pengampuKelases',
            'kelases',
            'mapels'
        ));
    }

    // 4. Validasi data tugas dan soal
    private function validasiTugas(Request $request, bool $isUpdate = false)
    {
        $rules = [
            'judul' => 'required|string|max:200',
            'deskripsi' => 'nullable|string',
            'deadline' => $isUpdate ? 'required|date' : 'required|date|after:now',
            'tipe' => 'required|in:upload,pilihan_ganda',
            'pengampu_kelas_id' => $isUpdate
                ? 'required|integer|exists:pengampu_kelas,id'
                : 'required|array|min:1',

            'file_tugas_input' => [
                'nullable',
                'file',
                'mimes:pdf,docx,jpg,jpeg,png',
                'max:10240'
            ],
            'lampiran_tugas' => [
                'nullable',
                'file',
                'mimes:pdf,docx,jpg,jpeg,png',
                'max:10240'
            ],

            'soal' => 'required_if:tipe,pilihan_ganda|array|min:1',
            'soal.*.id' => 'nullable|integer',
            'soal.*.pertanyaan' => 'required_if:tipe,pilihan_ganda|string',
            'soal.*.gambar' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',

            'soal.*.pilihan' => [
                'required_if:tipe,pilihan_ganda',
                'array',
                function ($attribute, $value, $fail) {
                    if (!is_array($value)) {
                        $fail('Pilihan jawaban harus berupa daftar pilihan.');
                        return;
                    }

                    $jumlahPilihan = collect($value)
                        ->filter(
                            fn($jawaban) =>
                            is_string($jawaban) && trim($jawaban) !== ''
                        )
                        ->count();

                    if ($jumlahPilihan < 2) {
                        $fail('Minimal harus mengisi 2 pilihan jawaban.');
                    }

                    if ($jumlahPilihan > 5) {
                        $fail('Maksimal hanya boleh mengisi 5 pilihan jawaban.');
                    }
                },
            ],

            'soal.*.pilihan.a' => 'nullable|string',
            'soal.*.pilihan.b' => 'nullable|string',
            'soal.*.pilihan.c' => 'nullable|string',
            'soal.*.pilihan.d' => 'nullable|string',
            'soal.*.pilihan.e' => 'nullable|string',

            'soal.*.kunci_jawaban' => [
                'required_if:tipe,pilihan_ganda',
                'in:a,b,c,d,e',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->input('tipe') !== 'pilihan_ganda') {
                        return;
                    }

                    preg_match('/soal\.(\d+)\./', $attribute, $matches);

                    $index = $matches[1] ?? null;
                    $pilihan = $request->input("soal.$index.pilihan", []);

                    $jawabanBenar = is_array($pilihan) && is_string($value)
                        ? ($pilihan[$value] ?? null)
                        : null;

                    if (!is_string($jawabanBenar) || trim($jawabanBenar) === '') {
                        $fail('Kunci jawaban harus sesuai dengan pilihan yang sudah diisi.');
                    }
                },
            ],
        ];

        if (!$isUpdate) {
            $rules['pengampu_kelas_id.*'] = 'required|integer|distinct|exists:pengampu_kelas,id';
        }

        return $request->validate($rules, [
            'judul.required' => 'Judul tugas wajib diisi.',
            'deadline.required' => 'Deadline tugas wajib diisi.',
            'deadline.after' => 'Deadline harus setelah waktu sekarang.',
            'tipe.required' => 'Jenis tugas wajib dipilih.',
            'pengampu_kelas_id.required' => 'Mata pelajaran dan kelas wajib dipilih.',
            'pengampu_kelas_id.min' => 'Pilih minimal satu kelas.',
            'pengampu_kelas_id.*.exists' => 'Kelas yang dipilih tidak ditemukan.',
            'soal.required_if' => 'Minimal harus ada satu soal pilihan ganda.',
            'soal.*.pertanyaan.required_if' => 'Pertanyaan wajib diisi.',
            'soal.*.kunci_jawaban.required_if' => 'Kunci jawaban wajib dipilih.',
        ]);
    }

    // Upload gambar soal sekali agar bisa dipakai bersama oleh seluruh kelas dalam 1 grup
    private function uploadGambarSoalSekali(Request $request): array
    {
        $uploaded = [];
        $daftarSoal = $request->input('soal', []);

        foreach ($daftarSoal as $originalKey => $item) {
            $gambarBaru = $request->file("soal.$originalKey.gambar");
            if ($gambarBaru) {
                $uploaded[$originalKey] = $gambarBaru->store('gambar_soal', 'public');
            }
        }

        return $uploaded;
    }

    // 5. Menyimpan soal pilihan ganda (mendukung sinkronisasi lintas kelas dalam 1 grup)
    private function simpanSoal(
        Tugas $tugas,
        Request $request,
        array $uploadedGambarByKey = [],
        array $fallbackGambarByUrutan = []
    ): array {
        $gambarLamaTerdampak = [];

        if ($tugas->tipe !== 'pilihan_ganda') {
            $soalsLama = Soal::where('tugas_id', $tugas->id)->get();

            foreach ($soalsLama as $soalLama) {
                if ($soalLama->gambar) {
                    $gambarLamaTerdampak[] = $soalLama->gambar;
                }
            }

            Soal::where('tugas_id', $tugas->id)->delete();

            return $gambarLamaTerdampak;
        }

        $daftarSoal = $request->input('soal', []);
        $totalSoal = count($daftarSoal);

        if ($totalSoal === 0) {
            return $gambarLamaTerdampak;
        }

        $bobotPerSoal = 100 / $totalSoal;
        $soalIdsDipertahankan = [];

        $existingSoalsByUrutan = Soal::where('tugas_id', $tugas->id)
            ->orderBy('urutan')
            ->get()
            ->keyBy('urutan');

        $urutan = 0;
        foreach ($daftarSoal as $originalKey => $item) {
            $urutan++;
            $pilihan = $item['pilihan'] ?? [];
            $dataPilihan = [];

            foreach (['a', 'b', 'c', 'd', 'e'] as $huruf) {
                $jawaban = $pilihan[$huruf] ?? null;

                $dataPilihan[$huruf] = is_string($jawaban) &&
                    trim($jawaban) !== ''
                    ? trim($jawaban)
                    : null;
            }

            // Cari soal lama: cocokkan berdasarkan id milik tugas ini, lalu fallback berdasarkan urutan
            $soalId = !empty($item['id']) ? (int) $item['id'] : null;

            $soal = $soalId
                ? Soal::where('tugas_id', $tugas->id)->where('id', $soalId)->first()
                : null;

            if (!$soal) {
                $soal = $existingSoalsByUrutan->get($urutan);
            }

            // Pertahankan gambar lama jika tidak upload gambar baru
            $gambarPath = $soal?->gambar ?? ($fallbackGambarByUrutan[$urutan] ?? null);

            $gambarBaruPath = $uploadedGambarByKey[$originalKey] ?? null;
            if ($gambarBaruPath) {
                if ($soal?->gambar && $soal->gambar !== $gambarBaruPath) {
                    $gambarLamaTerdampak[] = $soal->gambar;
                }
                $gambarPath = $gambarBaruPath;
            }

            $payload = [
                'pertanyaan' => $item['pertanyaan'],
                'tipe_soal' => 'single_choice',
                'pilihan' => $dataPilihan,
                'kunci_jawaban' => strtolower($item['kunci_jawaban']),
                'gambar' => $gambarPath,
                'bobot' => $bobotPerSoal,
                'urutan' => $urutan,
                'quiz_id' => null,
                'tugas_id' => $tugas->id,
                'ujian_id' => null,
            ];

            if ($soal) {
                $soal->update($payload);
            } else {
                $soal = Soal::create($payload);
            }

            $soalIdsDipertahankan[] = $soal->id;
        }

        // Hapus soal yang tidak lagi ada dalam form
        $soalYangDihapus = Soal::where('tugas_id', $tugas->id)
            ->whereNotIn('id', $soalIdsDipertahankan)
            ->get();

        foreach ($soalYangDihapus as $soal) {
            if ($soal->gambar) {
                $gambarLamaTerdampak[] = $soal->gambar;
            }

            $soal->delete();
        }

        return $gambarLamaTerdampak;
    }

    // 6. Membuat tugas baru
    public function store(Request $request)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $data = $this->validasiTugas($request, false);

        // Memastikan semua kelas yang dipilih merupakan kelas guru pada periode aktif.
        $pengampuIds = array_values(array_unique(array_map('intval', $data['pengampu_kelas_id'])));
        $pengampus = PengampuKelas::with('guruMapel.mapel')
            ->currentPeriod()
            ->whereIn('id', $pengampuIds)
            ->whereHas('guruMapel', function ($query) use ($guru_id) {
                $query->where('guru_id', $guru_id);
            })
            ->get();

        if ($pengampus->count() !== count($pengampuIds)) {
            return back()->withInput()->withErrors([
                'pengampu_kelas_id' => 'Ada kelas yang bukan wewenang Anda.'
            ]);
        }

        // Semua kelas harus berasal dari mata pelajaran yang sama.
        if ($pengampus->pluck('guru_mapel_id')->unique()->count() > 1) {
            return back()->withInput()->withErrors([
                'pengampu_kelas_id' => 'Pilih kelas untuk mata pelajaran yang sama.'
            ]);
        }

        $filePath = null;
        $uploadedFile = $request->file('file_tugas_input') ?? $request->file('lampiran_tugas');
        if ($data['tipe'] === 'upload' && $uploadedFile) {
            $filePath = $uploadedFile->store('lampiran_tugas', 'local');
        }

        $uploadedGambarByKey = $data['tipe'] === 'pilihan_ganda'
            ? $this->uploadGambarSoalSekali($request)
            : [];

        try {
            // Membuat satu tugas untuk setiap kelas yang dipilih.
            $hasilTugas = DB::transaction(function () use (
                $data,
                $request,
                $filePath,
                $pengampus,
                $uploadedGambarByKey
            ) {
                $hasil = collect();

                foreach ($pengampus as $pengampu) {
                    $tugas = Tugas::create([
                        'pengampu_kelas_id' => $pengampu->id,
                        'judul' => $data['judul'],
                        'deskripsi' => $data['deskripsi'] ?? null,
                        'deadline' => Carbon::parse($data['deadline']),
                        'tipe' => $data['tipe'],
                        'file_lampiran' => $filePath,
                    ]);

                    // Setiap tugas memiliki soal masing-masing dengan gambar bersama.
                    $this->simpanSoal($tugas, $request, $uploadedGambarByKey);

                    $hasil->push([
                        'tugas' => $tugas,
                        'pengampu' => $pengampu,
                    ]);
                }

                return $hasil;
            });
        } catch (\Throwable $e) {
            if ($filePath) {
                Storage::disk('local')->delete($filePath);
            }
            foreach ($uploadedGambarByKey as $imgPath) {
                Storage::disk('public')->delete($imgPath);
            }

            throw $e;
        }

        $deadlineFormatted = Carbon::parse($data['deadline'])
            ->locale('id')
            ->isoFormat('D MMMM Y, HH:mm');

        // Mengirim notifikasi dengan ID tugas masing-masing kelas.
        foreach ($hasilTugas as $item) {
            $tugas = $item['tugas'];
            $pengampu = $item['pengampu'];
            $mapel = $pengampu->guruMapel?->mapel;

            $mapelNama = $mapel?->nama_mapel
                ?? 'Mata Pelajaran';

            Notifikasi::kirimKeKelas(
                $pengampu->kelas_id,
                "Tugas Baru: {$tugas->judul}",
                "Guru telah menerbitkan tugas baru untuk mata pelajaran {$mapelNama}. Batas pengumpulan: {$deadlineFormatted} WIB.",
                'tugas_baru',
                route('siswa.tugas.show', $tugas->id),
                $tugas->id,
                [
                    'resource_type' => 'tugas',
                    'resource_id'   => $tugas->id,
                    'tugas_id'      => $tugas->id,
                    'mapel_id'      => $mapel?->id,
                    'kelas_id'      => $pengampu->kelas_id,
                ],
                $mapel?->target_agama
            );
        }

        // Setelah berhasil, kembali ke daftar tugas.
        return redirect()->route('guru.tugas')
            ->with(
                'success',
                'Tugas berhasil dipublikasikan ke ' . $hasilTugas->count() . ' kelas!'
            );
    }

    // 7. Menampilkan detail pengumpulan tugas
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'soals'
        ])->findOrFail($id);

        abort_unless(
            $tugas->pengampuKelas?->guruMapel?->guru_id == $guru_id,
            403,
            'Akses ditolak.'
        );

        $kelas = $tugas->pengampuKelas?->kelas;

        abort_unless($kelas, 404, 'Kelas tugas tidak ditemukan.');

        // Mengambil siswa dari kelas yang menerima tugas pada periode tugas/aktif (filter agama jika mapel khusus agama).
        $currentPeriodId = \App\Models\AcademicPeriod::currentId();
        $periodId = $tugas->pengampuKelas?->academic_period_id ?? $currentPeriodId;
        $isHistoricalPeriod = $periodId !== null && $currentPeriodId !== null && (int) $periodId !== (int) $currentPeriodId;
        $excludedStatuses = $isHistoricalPeriod ? ['nonaktif', 'pindah'] : ['nonaktif', 'lulus', 'pindah'];
        $mapel = $tugas->pengampuKelas?->guruMapel?->mapel;
        $targetAgama = $mapel?->target_agama;

        $pengumpulans = Nilai::with('siswa')
            ->where('tugas_id', $tugas->id)
            ->orderByDesc('id')
            ->get();

        $pengumpulanBySiswa = $pengumpulans
            ->unique('siswa_id')
            ->keyBy('siswa_id');

        $siswaIdsWithNilai = $pengumpulanBySiswa->keys()->map(fn($sid) => (int) $sid)->all();

        $siswas = $kelas->siswas()
            ->wherePivot('academic_period_id', $periodId)
            ->when(filled($targetAgama), fn($q) => $q->where('siswas.agama', $targetAgama))
            ->where(function ($q) use ($excludedStatuses, $siswaIdsWithNilai) {
                $q->whereNotIn('siswas.status', $excludedStatuses)
                    ->orWhereNull('siswas.status');
                if (!empty($siswaIdsWithNilai)) {
                    $q->orWhereIn('siswas.id', $siswaIdsWithNilai);
                }
            })
            ->orderBy('siswas.nama_siswa')
            ->get();

        $deadline = $tugas->deadline
            ? Carbon::parse($tugas->deadline)
            : null;

        $daftarSiswa = $siswas->map(function ($siswa) use (
            $pengumpulanBySiswa,
            $deadline
        ) {
            $pengumpulan = $pengumpulanBySiswa->get($siswa->id);

            $waktuKumpul = $pengumpulan?->created_at
                ? Carbon::parse($pengumpulan->created_at)
                : null;

            $terlambat = $waktuKumpul && $deadline
                ? $waktuKumpul->greaterThan($deadline)
                : false;

            if (!$pengumpulan) {
                $statusFilter = 'belum_kumpul';
            } elseif ($pengumpulan->nilai !== null) {
                $statusFilter = 'sudah_dinilai';
            } else {
                $statusFilter = 'perlu_diperiksa';
            }

            return [
                'siswa_id' => $siswa->id,
                'nama' => $siswa->nama_siswa,
                'nis' => $siswa->nis,
                'pengumpulan_id' => $pengumpulan?->id,
                'pengumpulan' => $pengumpulan,

                'waktu' => $waktuKumpul
                    ? $waktuKumpul->locale('id')->translatedFormat('d M Y, H:i')
                    : null,

                'terlambat' => (bool) $terlambat,
                'file' => $pengumpulan?->file_jawaban,

                'file_url' => $pengumpulan && $pengumpulan->file_jawaban
                    ? route('file.jawaban', $pengumpulan->id)
                    : null,

                'nilai' => $pengumpulan?->nilai,
                'status_filter' => $statusFilter,
            ];
        })->values();

        $halaman = $tugas->tipe === 'pilihan_ganda'
            ? 'guru.kelola_tugas.show-pilihan-ganda'
            : 'guru.kelola_tugas.show';

        return view($halaman, compact(
            'tugas',
            'pengumpulans',
            'daftarSiswa'
        ));
    }

    // 8. Menampilkan kunci jawaban pilihan ganda
    public function kunciJawaban(Request $request, string $id)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'soals'
        ])->findOrFail($id);

        abort_unless(
            $tugas->pengampuKelas?->guruMapel?->guru_id == $guru_id,
            403,
            'Akses ditolak.'
        );

        abort_unless($tugas->tipe === 'pilihan_ganda', 404);

        $soals = $tugas->soals
            ->sortBy('urutan')
            ->values();

        return view('guru.kelola_tugas.kunci-jawaban', compact(
            'tugas',
            'soals'
        ));
    }

    // 9. Menampilkan detail jawaban siswa
    public function detailJawabanSiswa(
        Request $request,
        string $id,
        string $pengumpulanId
    ) {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        // Mengambil tugas dan memastikan tugas milik guru.
        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'soals'
        ])->findOrFail($id);

        abort_unless(
            $tugas->pengampuKelas?->guruMapel?->guru_id == $guru_id,
            403,
            'Akses ditolak.'
        );

        abort_unless($tugas->tipe === 'pilihan_ganda', 404);

        // Mengambil data pengumpulan siswa.
        $pengumpulan = Nilai::with([
            'siswa',
            'tugas'
        ])
            ->where('tugas_id', $tugas->id)
            ->findOrFail($pengumpulanId);

        $siswa = $pengumpulan->siswa;

        $soals = $tugas->soals
            ->sortBy('urutan')
            ->values();

        // Mengambil jawaban siswa berdasarkan ID siswa dan soal.
        $jawabans = Menjawab::where('siswa_id', $pengumpulan->siswa_id)
            ->whereIn('soal_id', $soals->pluck('id'))
            ->get()
            ->keyBy('soal_id');

        return view(
            'guru.kelola_tugas.detail-jawaban-siswa',
            compact(
                'tugas',
                'pengumpulan',
                'siswa',
                'soals',
                'jawabans'
            )
        );
    }

    // 10. Memperbarui tugas
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $tugas = Tugas::with('pengampuKelas.guruMapel')
            ->findOrFail($id);

        abort_unless(
            $tugas->pengampuKelas?->guruMapel?->guru_id == $guru_id,
            403,
            'Akses ditolak.'
        );

        $data = $this->validasiTugas($request, true);

        $pengampuKelasId = (int) $data['pengampu_kelas_id'];

        $pengampu = PengampuKelas::where('id', $pengampuKelasId)
            ->where(function ($q) use ($tugas) {
                $q->currentPeriod()
                    ->orWhere('pengampu_kelas.id', $tugas->pengampu_kelas_id);
            })
            ->whereHas('guruMapel', function ($query) use ($guru_id) {
                $query->where('guru_id', $guru_id);
            })
            ->first();

        if (!$pengampu) {
            return back()->withInput()->withErrors([
                'pengampu_kelas_id' => 'Kelas atau mata pelajaran bukan wewenang Anda.'
            ]);
        }

        $fileLama = $tugas->file_lampiran;
        $hapusLampiran = $request->input('hapus_lampiran') === '1';
        $fileBaru = null;

        $uploadedFile = $request->file('file_tugas_input') ?? $request->file('lampiran_tugas');
        if ($data['tipe'] === 'upload' && $uploadedFile) {
            $fileBaru = $uploadedFile->store('lampiran_tugas', 'local');
        }

        if ($data['tipe'] !== 'upload') {
            $filePath = null;
        } elseif ($fileBaru) {
            $filePath = $fileBaru;
        } elseif ($hapusLampiran) {
            $filePath = null;
        } else {
            $filePath = $fileLama;
        }

        $uploadedGambarByKey = $data['tipe'] === 'pilihan_ganda'
            ? $this->uploadGambarSoalSekali($request)
            : [];

        $gambarTerdampak = [];

        try {
            DB::transaction(function () use (
                $data,
                $request,
                $tugas,
                $filePath,
                $pengampuKelasId,
                $uploadedGambarByKey,
                &$gambarTerdampak
            ) {
                $tugas->update([
                    'judul' => $data['judul'],
                    'deskripsi' => $data['deskripsi'] ?? null,
                    'deadline' => Carbon::parse($data['deadline']),
                    'tipe' => $data['tipe'],
                    'file_lampiran' => $filePath,
                    'pengampu_kelas_id' => $pengampuKelasId,
                ]);

                $gambarTerdampak = $this->simpanSoal($tugas, $request, $uploadedGambarByKey);
            });
        } catch (\Throwable $e) {
            if ($fileBaru) {
                Storage::disk('local')->delete($fileBaru);
            }
            foreach ($uploadedGambarByKey as $imgPath) {
                Storage::disk('public')->delete($imgPath);
            }

            throw $e;
        }

        foreach (array_unique(array_filter($gambarTerdampak)) as $gambar) {
            if (!Soal::where('gambar', $gambar)->exists() && Storage::disk('public')->exists($gambar)) {
                Storage::disk('public')->delete($gambar);
            }
        }

        if (
            $fileLama &&
            $fileLama !== $filePath &&
            !Tugas::where('file_lampiran', $fileLama)->exists()
        ) {
            Storage::disk('local')->delete($fileLama);
            Storage::disk('public')->delete($fileLama);
        }

        return redirect()->route('guru.tugas')
            ->with('success', 'Tugas berhasil diperbarui!');
    }

    // 11. Menghapus tugas
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $tugas = Tugas::findOrFail($id);

        abort_unless(
            $tugas->pengampuKelas?->guruMapel?->guru_id == $guru_id,
            403,
            'Akses ditolak.'
        );

        $fileLama = $tugas->file_lampiran;
        $gambarSoals = $tugas->soals()->pluck('gambar')->filter()->all();
        $tugasId = $tugas->id;

        DB::transaction(function () use ($tugas) {
            Soal::where('tugas_id', $tugas->id)->delete();
            $tugas->delete();
        });

        Notifikasi::hapusByReferensi(
            ['tugas_baru', 'tugas_dikumpulkan', 'tugas_terlambat', 'nilai_tugas', 'pengingat_deadline'],
            $tugasId
        );

        foreach ($gambarSoals as $gambar) {
            if (!Soal::where('gambar', $gambar)->exists() && Storage::disk('public')->exists($gambar)) {
                Storage::disk('public')->delete($gambar);
            }
        }

        if (
            $fileLama &&
            !Tugas::where('file_lampiran', $fileLama)->exists()
        ) {
            Storage::disk('local')->delete($fileLama);
            Storage::disk('public')->delete($fileLama);
        }

        return redirect()->route('guru.tugas')
            ->with('success', 'Tugas berhasil dihapus!');
    }

    // 12. Memberikan nilai kepada siswa
    public function berikanNilai(Request $request, string $id)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $data = $request->validate([
            'nilai' => 'required|numeric|min:0|max:100',
        ]);

        $pengumpulan = Nilai::with([
            'tugas.pengampuKelas.guruMapel',
            'siswa.user'
        ])->findOrFail($id);

        $milikGuru = $pengumpulan->tugas
            ?->pengampuKelas
            ?->guruMapel
            ?->guru_id == $guru_id;

        abort_unless($milikGuru, 403, 'Akses ditolak.');

        $pengumpulan->update([
            'nilai' => $data['nilai'],
            'status' => $pengumpulan->status === 'telat' ? 'telat' : 'selesai',
        ]);

        if ($pengumpulan->siswa?->user) {
            $tugasJudul = $pengumpulan->tugas?->judul ?? 'Tugas';

            Notifikasi::kirim(
                $pengumpulan->siswa->user->id,
                "Nilai Tugas: {$tugasJudul}",
                "Guru telah memberikan nilai {$data['nilai']} untuk tugas '{$tugasJudul}'. Silakan cek detail evaluasi Anda.",
                'nilai_tugas',
                route('siswa.tugas.show', $pengumpulan->tugas_id),
                $pengumpulan->tugas_id,
                [
                    'nilai' => $data['nilai'],
                    'tugas_id' => $pengumpulan->tugas_id
                ]
            );
        }

        return redirect()->back()
            ->with('success', 'Nilai siswa berhasil disimpan!');
    }


    // 13. Mengambil data pengumpulan siswa untuk kebutuhan export
    private function dataExportPengumpulan(Request $request, string $id)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'soals'
        ])->findOrFail($id);

        abort_unless(
            $tugas->pengampuKelas?->guruMapel?->guru_id == $guru_id,
            403,
            'Akses ditolak.'
        );

        $kelas = $tugas->pengampuKelas?->kelas;

        abort_unless($kelas, 404, 'Kelas tugas tidak ditemukan.');

        $currentPeriodId = \App\Models\AcademicPeriod::currentId();
        $periodId = $tugas->pengampuKelas?->academic_period_id ?? $currentPeriodId;
        $isHistoricalPeriod = $periodId !== null && $currentPeriodId !== null && (int) $periodId !== (int) $currentPeriodId;
        $excludedStatuses = $isHistoricalPeriod ? ['nonaktif', 'pindah'] : ['nonaktif', 'lulus', 'pindah'];

        $mapel = $tugas->pengampuKelas?->guruMapel?->mapel;
        $targetAgama = $mapel?->target_agama;

        $pengumpulans = Nilai::with('siswa')
            ->where('tugas_id', $tugas->id)
            ->orderByDesc('id')
            ->get();

        $pengumpulanBySiswa = $pengumpulans
            ->unique('siswa_id')
            ->keyBy('siswa_id');

        $siswaIdsWithNilai = $pengumpulanBySiswa->keys()->map(fn($sid) => (int) $sid)->all();

        $siswas = $kelas->siswas()
            ->wherePivot('academic_period_id', $periodId)
            ->when(
                filled($targetAgama),
                fn($q) => $q->where('siswas.agama', $targetAgama)
            )
            ->where(function ($q) use ($excludedStatuses, $siswaIdsWithNilai) {
                $q->whereNotIn('siswas.status', $excludedStatuses)
                    ->orWhereNull('siswas.status');
                if (!empty($siswaIdsWithNilai)) {
                    $q->orWhereIn('siswas.id', $siswaIdsWithNilai);
                }
            })
            ->orderBy('siswas.nama_siswa')
            ->get();

        $deadline = $tugas->deadline
            ? Carbon::parse($tugas->deadline)
            : null;

        $daftarSiswa = $siswas->map(function ($siswa) use (
            $pengumpulanBySiswa,
            $deadline
        ) {
            $pengumpulan = $pengumpulanBySiswa->get($siswa->id);

            $waktuKumpul = $pengumpulan?->created_at
                ? Carbon::parse($pengumpulan->created_at)
                : null;

            $terlambat = $waktuKumpul && $deadline
                ? $waktuKumpul->greaterThan($deadline)
                : false;

            if (!$pengumpulan) {
                $status = 'Belum Mengerjakan';
            } elseif ($pengumpulan->nilai !== null) {
                $status = 'Sudah Dinilai';
            } else {
                $status = 'Perlu Diperiksa';
            }

            $formattedWaktu = $waktuKumpul
                ? $waktuKumpul->locale('id')->translatedFormat('d M Y, H:i')
                : '-';

            return [
                'pengumpulan_id' => $pengumpulan?->id,
                'nis' => $siswa->nis ?? '-',
                'nama' => $siswa->nama_siswa,
                'waktu' => $formattedWaktu,
                'waktu_raw' => $formattedWaktu,
                'terlambat' => (bool) $terlambat,
                'status' => $status,
                'status_penilaian' => $status,
                'nilai' => $pengumpulan?->nilai,
            ];
        })->values();

        return compact(
            'tugas',
            'kelas',
            'mapel',
            'daftarSiswa'
        );
    }

    // Export rekap pengumpulan tugas ke PDF
    public function exportPdf(Request $request, string $id)
    {
        $data = $this->dataExportPengumpulan($request, $id);

        $filename = 'Rekap-Pengumpulan-' .
            \Illuminate\Support\Str::slug($data['tugas']->judul) .
            '.pdf';

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView(
                'guru.kelola_tugas.export-pdf',
                $data
            )->setPaper('a4', 'landscape');

            return $pdf->download($filename);
        }

        return view(
            'guru.kelola_tugas.export-pdf',
            array_merge($data, ['autoPrint' => true])
        );
    }

    //14. Export rekap pengumpulan tugas ke CSV
    public function exportCsv(Request $request, string $id)
    {
        $data = $this->dataExportPengumpulan($request, $id);

        $filename = 'Rekap-Pengumpulan-' .
            \Illuminate\Support\Str::slug($data['tugas']->judul) .
            '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($data) {
            $handle = fopen('php://output', 'w');

            // BOM agar karakter terbaca dengan benar di Microsoft Excel.
            fwrite($handle, "\xEF\xBB\xBF");

            $safe = static function ($value): string {
                $str = (string) ($value ?? '');

                if (
                    $str !== '' &&
                    in_array($str[0], ['=', '+', '-', '@'], true) &&
                    !is_numeric($str)
                ) {
                    return "'" . $str;
                }

                return $str;
            };

            fputcsv($handle, [
                'No',
                'NIS',
                'Nama Siswa',
                'Waktu Pengumpulan',
                'Keterangan',
                'Status',
                'Nilai',
            ]);

            foreach ($data['daftarSiswa'] as $index => $siswa) {
                fputcsv($handle, [
                    $index + 1,
                    $safe($siswa['nis']),
                    $safe($siswa['nama']),
                    $siswa['waktu'],
                    $siswa['terlambat'] ? 'Terlambat' : (
                        $siswa['waktu'] === '-' ? '-' : 'Tepat Waktu'
                    ),
                    $siswa['status'],
                    $siswa['nilai'] !== null
                        ? number_format((float) $siswa['nilai'], 2, '.', '')
                        : '-',
                ]);
            }

            fclose($handle);
        }, 200, $headers);
    }
}
