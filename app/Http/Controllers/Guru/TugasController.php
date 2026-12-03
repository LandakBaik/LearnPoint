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
    // 1. Menampilkan daftar tugas guru
    public function index(Request $request)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $filters = $request->validate([
            'mapel_id' => ['nullable', 'integer', 'exists:mapels,id'],
            'tingkatan' => ['nullable', 'in:7,8,9'],
            'kelas_id' => ['nullable', 'integer', 'exists:kelases,id'],
            'status' => ['nullable', 'in:semua,draft,aktif,perlu_dinilai,deadline_terdekat,selesai'],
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
                            ->when($mapelId, fn($q) => $q->where('mapel_id', $mapelId));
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
                            ->when($mapelId, fn($q) => $q->where('mapel_id', $mapelId));
                    });
            })
            ->when($tingkatan, fn($q) => $q->where('tingkatan', $tingkatan))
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
            ->groupBy(fn(Tugas $t) => (string) ($t->pengampuKelas?->guruMapel?->mapel_id ?? ''))
            ->map(fn($items) => $items->count());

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

        $isPublished = fn(Tugas $t) => ($t->status ?? 'published') !== 'draft';

        $totalTugas = $scopedTugases->count();

        $tugasPublished = $scopedTugases->filter($isPublished);

        $totalAktif = $tugasPublished->filter(function (Tugas $t) use ($now) {
            return $t->deadline && Carbon::parse($t->deadline)->greaterThanOrEqualTo($now);
        })->count();

        $perluDinilai = $tugasPublished->sum(function (Tugas $t) {
            return max(
                0,
                ($t->pengumpulans_count ?? 0) - ($t->pengumpulans_dinilai_count ?? 0)
            );
        });

        $deadlineTerdekat = $tugasPublished->filter(function (Tugas $t) use ($now, $next24h) {
            if (!$t->deadline) {
                return false;
            }

            $d = Carbon::parse($t->deadline);

            return $d->greaterThanOrEqualTo($now)
                && $d->lessThanOrEqualTo($next24h);
        })->count();

        $filteredTugases = $scopedTugases->filter(function (Tugas $t) use ($status, $now, $next24h) {
            $isDraft = ($t->status ?? 'published') === 'draft';

            if ($status === 'semua') {
                return true;
            }

            if ($status === 'draft') {
                return $isDraft;
            }

            if ($isDraft) {
                return false;
            }

            $deadline = $t->deadline ? Carbon::parse($t->deadline) : null;

            $isAktif = $deadline && $deadline->greaterThanOrEqualTo($now);

            $belumDinilai = max(
                0,
                ($t->pengumpulans_count ?? 0) - ($t->pengumpulans_dinilai_count ?? 0)
            );

            return match ($status) {
                'aktif' => $isAktif,
                'perlu_dinilai' => $belumDinilai > 0,
                'deadline_terdekat' => $isAktif && $deadline->lessThanOrEqualTo($next24h),
                'selesai' => !$isAktif && $belumDinilai === 0,
                default => true,
            };
        });

        $sortedTugases = match ($sort) {
            'terlama' => $filteredTugases->sortBy(fn(Tugas $t) => $t->created_at?->timestamp ?? 0),
            'deadline' => $filteredTugases->sortBy(
                fn(Tugas $t) => $t->deadline ? Carbon::parse($t->deadline)->timestamp : PHP_INT_MAX
            ),
            'judul_asc' => $filteredTugases->sortBy(fn(Tugas $t) => mb_strtolower((string) $t->judul)),
            'judul_desc' => $filteredTugases->sortByDesc(fn(Tugas $t) => mb_strtolower((string) $t->judul)),
            default => $filteredTugases->sortByDesc(fn(Tugas $t) => $t->created_at?->timestamp ?? 0),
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
    private function validasiTugas(
        Request $request,
        bool $isUpdate = false,
        string $aksi = 'publish',
        bool $bolehEditWaktuMulai = true
    ) {
        $isDraft = $aksi === 'draft';

        $rules = [
            'judul' => 'required|string|max:200',
            'deskripsi' => 'nullable|string',

            'deadline' => $isDraft
                ? 'nullable|date'
                : 'required|date',

            'tipe' => 'required|in:upload,pilihan_ganda',

            'pengampu_kelas_id' => $isUpdate
                ? 'required|integer|exists:pengampu_kelas,id'
                : 'required|array|min:1',

            'file_tugas_input' => [
                'nullable',
                'file',
                'mimes:pdf,docx,jpg,jpeg,png',
                'max:10240',
            ],

            'lampiran_tugas' => [
                'nullable',
                'file',
                'mimes:pdf,docx,jpg,jpeg,png',
                'max:10240',
            ],
        ];

        // Waktu mulai hanya divalidasi ketika masih boleh diedit.
        if ($bolehEditWaktuMulai) {
            $rules['waktu_mulai'] = $isDraft
                ? 'nullable|date'
                : 'required|date';
        }

        if (!$isDraft) {
            $rules['soal'] = 'required_if:tipe,pilihan_ganda|array|min:1';
            $rules['soal.*.id'] = 'nullable|integer';

            $rules['soal.*.tipe_soal'] =
                'required_if:tipe,pilihan_ganda|in:single_choice,multiple_choice,matching';

            $rules['soal.*.pertanyaan'] =
                'required_if:tipe,pilihan_ganda|string';

            $rules['soal.*.gambar'] =
                'nullable|image|mimes:jpg,jpeg,png|max:2048';

            $rules['soal.*.pilihan'] = 'nullable|array';
            $rules['soal.*.kunci_jawaban'] = 'nullable';

            foreach (['a', 'b', 'c', 'd', 'e'] as $huruf) {
                $rules["soal.*.pilihan.$huruf"] = 'nullable|string';
            }
        }

        if (!$isUpdate) {
            $rules['pengampu_kelas_id.*'] =
                'required|integer|distinct|exists:pengampu_kelas,id';
        }

        $data = $request->validate($rules, [
            'judul.required' => 'Judul tugas wajib diisi.',
            'deadline.required' => 'Deadline tugas wajib diisi.',
            'waktu_mulai.required' => 'Waktu mulai wajib diisi saat mempublikasikan tugas.',
            'tipe.required' => 'Jenis tugas wajib dipilih.',
            'pengampu_kelas_id.required' => 'Mata pelajaran dan kelas wajib dipilih.',
            'pengampu_kelas_id.min' => 'Pilih minimal satu kelas.',
            'pengampu_kelas_id.*.exists' => 'Kelas yang dipilih tidak ditemukan.',
            'soal.required_if' => 'Minimal harus ada satu soal.',
            'soal.*.pertanyaan.required_if' => 'Pertanyaan wajib diisi.',
            'soal.*.tipe_soal.required_if' => 'Jenis soal wajib dipilih.',
            'soal.*.tipe_soal.in' => 'Jenis soal tidak valid.',
        ]);

        $waktuSekarang = now()->startOfMinute();

        $waktuMulai = !empty($data['waktu_mulai'])
            ? Carbon::parse($data['waktu_mulai'])->startOfMinute()
            : null;

        $deadline = !empty($data['deadline'])
            ? Carbon::parse($data['deadline'])->startOfMinute()
            : null;

        if ($bolehEditWaktuMulai && $waktuMulai && $waktuMulai->lt($waktuSekarang)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'waktu_mulai' => 'Waktu mulai tidak boleh lebih awal dari waktu sekarang.',
            ]);
        }

        if ($deadline && $deadline->lt($waktuSekarang)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'deadline' => 'Deadline tidak boleh lebih awal dari waktu sekarang.',
            ]);
        }

        if ($waktuMulai && $deadline && $deadline->lte($waktuMulai)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'deadline' => $deadline->equalTo($waktuMulai)
                    ? 'Deadline tidak boleh sama dengan waktu mulai.'
                    : 'Deadline harus setelah waktu mulai.',
            ]);
        }

        if (!$isDraft && ($data['tipe'] ?? null) === 'pilihan_ganda') {
            foreach ($request->input('soal', []) as $index => $item) {
                $jenis = $item['tipe_soal'] ?? 'single_choice';
                $pilihan = $item['pilihan'] ?? [];
                $kunci = $item['kunci_jawaban'] ?? [];

                if (in_array($jenis, ['single_choice', 'multiple_choice'], true)) {
                    $pilihanTerisi = collect($pilihan)
                        ->filter(fn($value) => is_string($value) && trim($value) !== '');

                    if ($pilihanTerisi->count() < 2 || $pilihanTerisi->count() > 5) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "soal.$index.pilihan" =>
                            'Soal pilihan harus memiliki minimal 2 dan maksimal 5 pilihan.',
                        ]);
                    }

                    $hurufTerisi = $pilihanTerisi->keys()->all();

                    if ($jenis === 'single_choice') {
                        if (
                            !is_string($kunci) ||
                            !in_array($kunci, $hurufTerisi, true)
                        ) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "soal.$index.kunci_jawaban" =>
                                'Pilih satu kunci jawaban yang tersedia.',
                            ]);
                        }
                    } else {
                        if (!is_array($kunci) || count($kunci) < 1) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "soal.$index.kunci_jawaban" =>
                                'Pilih minimal satu jawaban benar.',
                            ]);
                        }

                        foreach ($kunci as $jawaban) {
                            if (!in_array($jawaban, $hurufTerisi, true)) {
                                throw \Illuminate\Validation\ValidationException::withMessages([
                                    "soal.$index.kunci_jawaban" =>
                                    'Kunci jawaban harus sesuai dengan pilihan yang tersedia.',
                                ]);
                            }
                        }
                    }
                }

                if ($jenis === 'matching') {
                    $pertanyaanPasangan = $pilihan['pertanyaan'] ?? [];
                    $jawabanPasangan = $pilihan['jawaban'] ?? [];

                    if (
                        !is_array($pertanyaanPasangan) ||
                        !is_array($jawabanPasangan) ||
                        count($pertanyaanPasangan) < 2 ||
                        count($pertanyaanPasangan) !== count($jawabanPasangan)
                    ) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "soal.$index.pilihan" =>
                            'Soal mencocokkan harus memiliki minimal 2 pasangan yang lengkap.',
                        ]);
                    }

                    foreach ($pertanyaanPasangan as $pasangan) {
                        if (
                            !is_array($pasangan) ||
                            trim((string) ($pasangan['teks'] ?? '')) === ''
                        ) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "soal.$index.pilihan" =>
                                'Semua pertanyaan pasangan harus diisi.',
                            ]);
                        }
                    }

                    foreach ($jawabanPasangan as $pasangan) {
                        if (
                            !is_array($pasangan) ||
                            trim((string) ($pasangan['teks'] ?? '')) === ''
                        ) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "soal.$index.pilihan" =>
                                'Semua jawaban pasangan harus diisi.',
                            ]);
                        }
                    }

                    if (
                        !is_array($kunci) ||
                        count($kunci) !== count($pertanyaanPasangan)
                    ) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "soal.$index.kunci_jawaban" =>
                            'Semua pasangan harus memiliki kunci jawaban.',
                        ]);
                    }

                    $idPertanyaan = collect($pertanyaanPasangan)
                        ->pluck('id')
                        ->map(fn($value) => (string) $value)
                        ->all();

                    $idJawaban = collect($jawabanPasangan)
                        ->pluck('id')
                        ->map(fn($value) => (string) $value)
                        ->all();

                    foreach ($kunci as $pertanyaanId => $jawabanId) {
                        if (
                            !in_array((string) $pertanyaanId, $idPertanyaan, true) ||
                            !in_array((string) $jawabanId, $idJawaban, true)
                        ) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "soal.$index.kunci_jawaban" =>
                                'Pasangan kunci jawaban tidak sesuai dengan pilihan yang tersedia.',
                            ]);
                        }
                    }
                }
            }
        }

        return $data;
    }

    // 5. Menyimpan gambar soal satu kali
    private function uploadGambarSoalSekali(Request $request): array
    {
        $uploadedGambarByKey = [];

        foreach ($request->file('soal', []) as $key => $item) {
            if (!is_array($item)) {
                continue;
            }

            $gambar = $item['gambar'] ?? null;

            if ($gambar && $gambar->isValid()) {
                $uploadedGambarByKey[$key] = $gambar->store('gambar_soal', 'public');
            }
        }

        return $uploadedGambarByKey;
    }

    // 6. Menyimpan soal pilihan ganda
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

        if (empty($daftarSoal)) {
            return $gambarLamaTerdampak;
        }

        $soalIdsDipertahankan = [];

        $existingSoalsByUrutan = Soal::where('tugas_id', $tugas->id)
            ->orderBy('urutan')
            ->get()
            ->keyBy('urutan');

        $totalSoal = count($daftarSoal);
        $bobotPerSoal = $totalSoal > 0 ? 100 / $totalSoal : 0;

        $urutan = 0;

        foreach ($daftarSoal as $originalKey => $item) {
            $urutan++;

            $jenisSoal = $item['tipe_soal'] ?? 'single_choice';

            $pilihanInput = $item['pilihan'] ?? [];
            $dataPilihan = [];
            $kunciInput = $item['kunci_jawaban'] ?? [];

            if (in_array($jenisSoal, ['single_choice', 'multiple_choice'], true)) {
                foreach (['a', 'b', 'c', 'd', 'e'] as $huruf) {
                    $jawaban = $pilihanInput[$huruf] ?? null;

                    $dataPilihan[$huruf] = is_string($jawaban) &&
                        trim($jawaban) !== ''
                        ? trim($jawaban)
                        : null;
                }

                if ($jenisSoal === 'single_choice') {
                    $kunciJawaban = is_string($kunciInput) && trim($kunciInput) !== ''
                        ? [strtolower(trim($kunciInput))]
                        : [];
                } else {
                    $kunciJawaban = is_array($kunciInput)
                        ? array_values(array_unique(array_filter(
                            array_map(
                                fn($value) => strtolower(trim((string) $value)),
                                $kunciInput
                            ),
                            fn($value) => in_array($value, ['a', 'b', 'c', 'd', 'e'], true)
                        )))
                        : [];
                }
            } elseif ($jenisSoal === 'matching') {
                $pertanyaanPasangan = $pilihanInput['pertanyaan'] ?? [];
                $jawabanPasangan = $pilihanInput['jawaban'] ?? [];

                $dataPilihan = [
                    'pertanyaan' => [],
                    'jawaban' => [],
                ];

                foreach ($pertanyaanPasangan as $pasangan) {
                    $dataPilihan['pertanyaan'][] = [
                        'id' => (string) ($pasangan['id'] ?? ''),
                        'teks' => trim((string) ($pasangan['teks'] ?? '')),
                    ];
                }

                foreach ($jawabanPasangan as $pasangan) {
                    $dataPilihan['jawaban'][] = [
                        'id' => (string) ($pasangan['id'] ?? ''),
                        'teks' => trim((string) ($pasangan['teks'] ?? '')),
                    ];
                }

                $kunciJawaban = [];

                if (is_array($kunciInput)) {
                    foreach ($kunciInput as $pertanyaanId => $jawabanId) {
                        $kunciJawaban[(string) $pertanyaanId] = (string) $jawabanId;
                    }
                }
            } else {
                $dataPilihan = [];
                $kunciJawaban = [];
            }

            $bobotSoal = $bobotPerSoal;

            $soalId = !empty($item['id'])
                ? (int) $item['id']
                : null;

            $soal = $soalId
                ? Soal::where('tugas_id', $tugas->id)
                ->where('id', $soalId)
                ->first()
                : null;

            if (!$soal) {
                $soal = $existingSoalsByUrutan->get($urutan);
            }

            $gambarPath = $soal?->gambar
                ?? ($fallbackGambarByUrutan[$urutan] ?? null);

            $gambarBaruPath = $uploadedGambarByKey[$originalKey] ?? null;

            if ($gambarBaruPath) {
                if ($soal?->gambar && $soal->gambar !== $gambarBaruPath) {
                    $gambarLamaTerdampak[] = $soal->gambar;
                }

                $gambarPath = $gambarBaruPath;
            }

            $payload = [
                'pertanyaan' => trim((string) ($item['pertanyaan'] ?? '')),
                'tipe_soal' => $jenisSoal,
                'pilihan' => $dataPilihan,
                'kunci_jawaban' => $kunciJawaban,
                'gambar' => $gambarPath,
                'bobot' => $bobotSoal,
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

    // 7. Membuat tugas baru
    public function store(Request $request)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $aksi = $request->input('aksi', 'publish');

        if (!in_array($aksi, ['draft', 'publish'], true)) {
            return back()->withInput()->withErrors([
                'aksi' => 'Aksi tugas tidak valid.'
            ]);
        }

        $isDraft = $aksi === 'draft';

        $data = $this->validasiTugas($request, false, $aksi);

        $pengampuIds = array_values(array_unique(
            array_map('intval', $data['pengampu_kelas_id'])
        ));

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

        if ($pengampus->pluck('guru_mapel_id')->unique()->count() > 1) {
            return back()->withInput()->withErrors([
                'pengampu_kelas_id' => 'Pilih kelas untuk mata pelajaran yang sama.'
            ]);
        }

        $filePath = null;

        $uploadedFile = $request->file('file_tugas_input')
            ?? $request->file('lampiran_tugas');

        if ($data['tipe'] === 'upload' && $uploadedFile) {
            $filePath = $uploadedFile->store('lampiran_tugas', 'local');
        }

        $uploadedGambarByKey = ($data['tipe'] === 'pilihan_ganda')
            ? $this->uploadGambarSoalSekali($request)
            : [];

        try {
            $hasilTugas = DB::transaction(function () use (
                $data,
                $request,
                $filePath,
                $pengampus,
                $uploadedGambarByKey,
                $isDraft
            ) {
                $hasil = collect();

                foreach ($pengampus as $pengampu) {
                    $tugas = Tugas::create([
                        'pengampu_kelas_id' => $pengampu->id,
                        'judul' => $data['judul'],
                        'deskripsi' => $data['deskripsi'] ?? null,
                        'waktu_mulai' => !empty($data['waktu_mulai'])
                            ? Carbon::parse($data['waktu_mulai'])
                            : null,
                        'deadline' => !empty($data['deadline'])
                            ? Carbon::parse($data['deadline'])
                            : null,
                        'tipe' => $data['tipe'],
                        'status' => $isDraft ? 'draft' : 'published',
                        'file_lampiran' => $filePath,
                    ]);

                    if ($data['tipe'] === 'pilihan_ganda') {
                        $this->simpanSoal(
                            $tugas,
                            $request,
                            $uploadedGambarByKey
                        );
                    }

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

        if ($isDraft) {
            return redirect()->route('guru.tugas')
                ->with(
                    'success',
                    'Draft tugas berhasil disimpan untuk ' .
                        $hasilTugas->count() . ' kelas!'
                );
        }

        $deadlineFormatted = Carbon::parse($data['deadline'])
            ->locale('id')
            ->isoFormat('D MMMM Y, HH:mm');

        foreach ($hasilTugas as $item) {
            $tugas = $item['tugas'];
            $pengampu = $item['pengampu'];
            $mapel = $pengampu->guruMapel?->mapel;

            $mapelNama = $mapel?->nama_mapel ?? 'Mata Pelajaran';

            Notifikasi::kirimKeKelas(
                $pengampu->kelas_id,
                "Tugas Baru: {$tugas->judul}",
                "Guru telah menerbitkan tugas baru untuk mata pelajaran {$mapelNama}. Batas pengumpulan: {$deadlineFormatted} WIB.",
                'tugas_baru',
                route('siswa.tugas.show', $tugas->id),
                $tugas->id,
                [
                    'resource_type' => 'tugas',
                    'resource_id' => $tugas->id,
                    'tugas_id' => $tugas->id,
                    'mapel_id' => $mapel?->id,
                    'kelas_id' => $pengampu->kelas_id,
                ],
                $mapel?->target_agama
            );
        }

        return redirect()->route('guru.tugas')
            ->with(
                'success',
                'Tugas berhasil dipublikasikan ke ' .
                    $hasilTugas->count() . ' kelas!'
            );
    }

    // 8. Menampilkan detail pengumpulan tugas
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

        $currentPeriodId = \App\Models\AcademicPeriod::currentId();
        $periodId = $tugas->pengampuKelas?->academic_period_id ?? $currentPeriodId;

        $isHistoricalPeriod = $periodId !== null &&
            $currentPeriodId !== null &&
            (int) $periodId !== (int) $currentPeriodId;

        $excludedStatuses = $isHistoricalPeriod
            ? ['nonaktif', 'pindah']
            : ['nonaktif', 'lulus', 'pindah'];

        $mapel = $tugas->pengampuKelas?->guruMapel?->mapel;
        $targetAgama = $mapel?->target_agama;

        $pengumpulans = Nilai::with('siswa')
            ->where('tugas_id', $tugas->id)
            ->orderByDesc('id')
            ->get();

        $pengumpulanBySiswa = $pengumpulans
            ->unique('siswa_id')
            ->keyBy('siswa_id');

        $siswaIdsWithNilai = $pengumpulanBySiswa->keys()
            ->map(fn($sid) => (int) $sid)
            ->all();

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

    // 9. Menampilkan kunci jawaban pilihan ganda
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

    // 10. Menampilkan detail jawaban siswa
    public function detailJawabanSiswa(
        Request $request,
        string $id,
        string $pengumpulanId
    ) {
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

    // 11. Memperbarui tugas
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

        $isDraft = ($tugas->status ?? 'published') === 'draft';

        // Waktu mulai boleh diedit selama belum mencapai waktu mulai.
        $bolehEditWaktuMulai = !$tugas->waktu_mulai ||
            now()->lt(Carbon::parse($tugas->waktu_mulai));

        $aksi = $isDraft ? 'draft' : 'publish';

        $data = $this->validasiTugas(
            $request,
            true,
            $aksi,
            $bolehEditWaktuMulai
        );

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

        $uploadedFile = $request->file('file_tugas_input')
            ?? $request->file('lampiran_tugas');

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
                &$gambarTerdampak,
                $bolehEditWaktuMulai
            ) {

                $waktuMulai = $bolehEditWaktuMulai
                    ? (!empty($data['waktu_mulai'])
                        ? Carbon::parse($data['waktu_mulai'])
                        : null)
                    : $tugas->waktu_mulai;

                $tugas->update([
                    'judul' => $data['judul'],
                    'deskripsi' => $data['deskripsi'] ?? null,
                    'waktu_mulai' => $waktuMulai,
                    'deadline' => !empty($data['deadline'])
                        ? Carbon::parse($data['deadline'])
                        : null,
                    'tipe' => $data['tipe'],
                    'file_lampiran' => $filePath,
                    'pengampu_kelas_id' => $pengampuKelasId,
                ]);

                $gambarTerdampak = $this->simpanSoal(
                    $tugas,
                    $request,
                    $uploadedGambarByKey
                );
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
            if (
                !Soal::where('gambar', $gambar)->exists() &&
                Storage::disk('public')->exists($gambar)
            ) {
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

    // 12. Menghapus tugas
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
            if (
                !Soal::where('gambar', $gambar)->exists() &&
                Storage::disk('public')->exists($gambar)
            ) {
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

    // 13. Memberikan nilai kepada siswa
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

    // 14. Mengambil data pengumpulan siswa untuk kebutuhan export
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

        $isHistoricalPeriod = $periodId !== null &&
            $currentPeriodId !== null &&
            (int) $periodId !== (int) $currentPeriodId;

        $excludedStatuses = $isHistoricalPeriod
            ? ['nonaktif', 'pindah']
            : ['nonaktif', 'lulus', 'pindah'];

        $mapel = $tugas->pengampuKelas?->guruMapel?->mapel;
        $targetAgama = $mapel?->target_agama;

        $pengumpulans = Nilai::with('siswa')
            ->where('tugas_id', $tugas->id)
            ->orderByDesc('id')
            ->get();

        $pengumpulanBySiswa = $pengumpulans
            ->unique('siswa_id')
            ->keyBy('siswa_id');

        $siswaIdsWithNilai = $pengumpulanBySiswa->keys()
            ->map(fn($sid) => (int) $sid)
            ->all();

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

    // 15. Export rekap pengumpulan tugas ke PDF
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

    // 16. Export rekap pengumpulan tugas ke CSV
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
