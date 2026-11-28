<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Nilai;
use App\Models\Notifikasi;
use App\Models\PengampuKelas;
use App\Models\Tugas;
use App\Models\Soal;
use App\Models\Menjawab;
use Carbon\Carbon;
use Illuminate\Http\Request;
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

        $tugases = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'soals'
        ])
            ->whereHas('pengampuKelas.guruMapel', function ($query) use ($guru_id) {
                $query->where('guru_id', $guru_id);
            })
            ->withCount([
                'nilais as pengumpulans_count',
                'nilais as pengumpulans_dinilai_count' => function ($query) {
                    $query->whereNotNull('nilai');
                },
            ])
            ->latest()
            ->get();

        // Mengambil kelas dan mata pelajaran yang diampu guru.
        $pengampuKelases = PengampuKelas::with([
            'guruMapel.mapel',
            'kelas'
        ])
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

        // Statistik tugas.
        $totalTugas = $tugases->count();

        $tugasAktif = $tugases->filter(function ($item) {
            return $item->deadline &&
                Carbon::parse($item->deadline)->isFuture();
        });

        $totalAktif = $tugasAktif->count();
        $totalSelesai = $totalTugas - $totalAktif;

        $perluDinilai = Nilai::whereNull('nilai')
            ->whereHas('tugas.pengampuKelas.guruMapel', function ($query) use ($guru_id) {
                $query->where('guru_id', $guru_id);
            })
            ->count();

        $deadlineTerdekat = $tugasAktif->filter(function ($item) {
            return Carbon::parse($item->deadline)
                ->lessThanOrEqualTo(now()->addHours(24));
        })->count();

        return view('guru.kelola_tugas.index', compact(
            'tugases',
            'pengampuKelases',
            'kelases',
            'mapels',
            'totalTugas',
            'totalAktif',
            'totalSelesai',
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

    // 5. Menyimpan soal pilihan ganda
    private function simpanSoal(Tugas $tugas, Request $request)
    {
        if ($tugas->tipe !== 'pilihan_ganda') {
            $soalsLama = Soal::where('tugas_id', $tugas->id)->get();

            foreach ($soalsLama as $soalLama) {
                if ($soalLama->gambar) {
                    Storage::disk('public')->delete($soalLama->gambar);
                }
            }

            Soal::where('tugas_id', $tugas->id)->delete();

            return;
        }

        $daftarSoal = $request->input('soal', []);
        $totalSoal = count($daftarSoal);

        if ($totalSoal === 0) {
            return;
        }

        $bobotPerSoal = 100 / $totalSoal;
        $soalIdsDipertahankan = [];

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

            // Cari soal lama jika sedang mengedit
            $soalId = !empty($item['id'])
                ? (int) $item['id']
                : null;

            $soal = $soalId
                ? Soal::where('tugas_id', $tugas->id)
                ->where('id', $soalId)
                ->first()
                : null;

            // Pertahankan gambar lama jika tidak upload gambar baru
            $gambarPath = $soal?->gambar;

            // Ambil gambar berdasarkan key asli soal agar key sparse (misal 0, 2) tidak kehilangan file
            $gambarBaru = $request->file("soal.$originalKey.gambar");

            if ($gambarBaru) {
                $gambarPath = $gambarBaru->store(
                    'gambar_soal',
                    'public'
                );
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
                $gambarLama = $soal->gambar;

                $soal->update($payload);

                // Hapus gambar lama jika diganti gambar baru
                if (
                    $gambarBaru &&
                    $gambarLama &&
                    $gambarLama !== $gambarPath
                ) {
                    Storage::disk('public')->delete($gambarLama);
                }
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
                Storage::disk('public')->delete($soal->gambar);
            }

            $soal->delete();
        }
    }

    // 6. Membuat tugas baru
    public function store(Request $request)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $data = $this->validasiTugas($request, false);

        // Memastikan semua kelas yang dipilih merupakan kelas guru.
        $pengampuIds = array_values(array_unique(array_map('intval', $data['pengampu_kelas_id'])));
        $pengampus = PengampuKelas::with('guruMapel.mapel')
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

        if ($data['tipe'] === 'upload' && $request->hasFile('file_tugas_input')) {
            $filePath = $request->file('file_tugas_input')
                ->store('lampiran_tugas', 'local');
        }

        try {
            // Membuat satu tugas untuk setiap kelas yang dipilih.
            $hasilTugas = DB::transaction(function () use (
                $data,
                $request,
                $filePath,
                $pengampus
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

                    // Setiap tugas memiliki soal masing-masing.
                    $this->simpanSoal($tugas, $request);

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
        $periodId = $tugas->pengampuKelas?->academic_period_id ?? \App\Models\AcademicPeriod::currentId();
        $mapel = $tugas->pengampuKelas?->guruMapel?->mapel;
        $targetAgama = $mapel?->target_agama;

        $siswas = $kelas->siswas()
            ->wherePivot('academic_period_id', $periodId)
            ->when(filled($targetAgama), fn($q) => $q->where('siswas.agama', $targetAgama))
            ->orderBy('siswas.nama_siswa')
            ->get();

        $pengumpulans = Nilai::with('siswa')
            ->where('tugas_id', $tugas->id)
            ->orderByDesc('id')
            ->get();

        $pengumpulanBySiswa = $pengumpulans
            ->unique('siswa_id')
            ->keyBy('siswa_id');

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
        $fileBaru = null;

        if (
            $data['tipe'] === 'upload' &&
            $request->hasFile('file_tugas_input')
        ) {
            $fileBaru = $request->file('file_tugas_input')
                ->store('lampiran_tugas', 'local');
        }

        $filePath = $fileBaru
            ?? ($data['tipe'] === 'upload' ? $fileLama : null);

        try {
            DB::transaction(function () use (
                $data,
                $request,
                $tugas,
                $filePath,
                $pengampuKelasId
            ) {
                $tugas->update([
                    'judul' => $data['judul'],
                    'deskripsi' => $data['deskripsi'] ?? null,
                    'deadline' => Carbon::parse($data['deadline']),
                    'tipe' => $data['tipe'],
                    'file_lampiran' => $filePath,
                    'pengampu_kelas_id' => $pengampuKelasId,
                ]);

                $this->simpanSoal($tugas, $request);
            });
        } catch (\Throwable $e) {
            if ($fileBaru) {
                Storage::disk('local')->delete($fileBaru);
            }

            throw $e;
        }

        // Hapus file lama hanya jika tidak dipakai tugas lain.
        if (
            $fileLama &&
            $fileLama !== $filePath &&
            !Tugas::where('file_lampiran', $fileLama)->exists()
        ) {
            Storage::disk('local')->delete($fileLama);
            Storage::disk('public')->delete($fileLama);
        }

        // Setelah berhasil edit, kembali ke daftar tugas.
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

        // Hapus file lampiran jika ada dan tidak dipakai tugas lain.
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

    // 13. Export rekap pengumpulan tugas ke CSV
    public function exportCsv(Request $request, string $id)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
        ])->findOrFail($id);

        abort_unless(
            $tugas->pengampuKelas?->guruMapel?->guru_id == $guru_id,
            403,
            'Akses ditolak.'
        );

        $daftarSiswa = $this->dataExportPengumpulan($tugas);

        $namaFile = 'Rekap_Tugas_' . $tugas->id . '_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($tugas, $daftarSiswa) {
            $output = fopen('php://output', 'w');

            fwrite($output, "\xEF\xBB\xBF");

            // Header CSV
            fputcsv($output, [
                'Nama Tugas',
                'Mata Pelajaran',
                'Kelas',
                'Nama Siswa',
                'NIS',
                'Status Pengumpulan',
                'Waktu Pengumpulan',
                'Status Ketepatan',
                'Nilai',
                'Status Penilaian',
            ], ';');

            foreach ($daftarSiswa as $siswa) {
                $sudahKumpul = !empty($siswa['pengumpulan_id']);

                fputcsv($output, [
                    $tugas->judul ?? '-',
                    $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? '-',
                    $tugas->pengampuKelas?->kelas?->nama_kelas ?? '-',
                    $siswa['nama'] ?? '-',
                    $siswa['nis'] ?? '-',
                    $sudahKumpul ? 'Sudah Kumpul' : 'Belum Kumpul',
                    $siswa['waktu_raw'] ?? '-',
                    $sudahKumpul
                        ? ($siswa['terlambat'] ? 'Terlambat' : 'Tepat Waktu')
                        : '-',
                    $siswa['nilai'] !== null ? $siswa['nilai'] : '-',
                    $siswa['status_penilaian'] ?? '-',
                ], ';');
            }

            fclose($output);
        }, $namaFile, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
    // 14. Export rekap pengumpulan tugas ke PDF
    public function exportPdf(Request $request, string $id)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;

        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
        ])->findOrFail($id);

        abort_unless(
            $tugas->pengampuKelas?->guruMapel?->guru_id == $guru_id,
            403,
            'Akses ditolak.'
        );

        $daftarSiswa = $this->dataExportPengumpulan($tugas);

        $totalSiswa = $daftarSiswa->count();
        $sudahKumpul = $daftarSiswa
            ->filter(fn($siswa) => !empty($siswa['pengumpulan_id']))
            ->count();
        $belumKumpul = $totalSiswa - $sudahKumpul;
        $sudahDinilai = $daftarSiswa
            ->filter(fn($siswa) => $siswa['nilai'] !== null)
            ->count();
        $perluDiperiksa = $sudahKumpul - $sudahDinilai;
        $nilaiSiswa = $daftarSiswa->where('nilai', '!=', null)->pluck('nilai');
        $rataRata = $nilaiSiswa->count() ? round($nilaiSiswa->avg(), 2) : null;
        $nilaiTertinggi = $nilaiSiswa->count() ? $nilaiSiswa->max() : null;
        $nilaiTerendah = $nilaiSiswa->count() ? $nilaiSiswa->min() : null;

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('guru.kelola_tugas.export-pdf', compact(
            'tugas',
            'daftarSiswa',
            'totalSiswa',
            'sudahKumpul',
            'belumKumpul',
            'sudahDinilai',
            'perluDiperiksa',
            'rataRata',
            'nilaiTertinggi',
            'nilaiTerendah'
        ))->setPaper('a4', 'landscape');

        return $pdf->download('rekap_pengumpulan_' . $tugas->id . '.pdf');
    }

    // Data rekap pengumpulan untuk CSV dan PDF.
    private function dataExportPengumpulan(Tugas $tugas)
    {
        $kelas = $tugas->pengampuKelas?->kelas;
        abort_unless($kelas, 404, 'Kelas tugas tidak ditemukan.');

        $periodId = $tugas->pengampuKelas?->academic_period_id
            ?? \App\Models\AcademicPeriod::currentId();

        $targetAgama = $tugas->pengampuKelas?->guruMapel?->mapel?->target_agama;

        $siswas = $kelas->siswas()
            ->wherePivot('academic_period_id', $periodId)
            ->when(
                filled($targetAgama),
                fn($q) => $q->where('siswas.agama', $targetAgama)
            )
            ->orderBy('siswas.nama_siswa')
            ->get();

        $pengumpulans = Nilai::where('tugas_id', $tugas->id)
            ->orderByDesc('id')
            ->get()
            ->unique('siswa_id')
            ->keyBy('siswa_id');

        $deadline = $tugas->deadline
            ? Carbon::parse($tugas->deadline)
            : null;

        return $siswas->map(function ($siswa) use ($pengumpulans, $deadline) {
            $pengumpulan = $pengumpulans->get($siswa->id);

            $waktuKumpul = $pengumpulan?->created_at
                ? Carbon::parse($pengumpulan->created_at)
                : null;

            $terlambat = $waktuKumpul && $deadline
                ? $waktuKumpul->greaterThan($deadline)
                : false;

            return [
                'nama' => $siswa->nama_siswa,
                'nis' => $siswa->nis ?? '-',
                'pengumpulan_id' => $pengumpulan?->id,
                'waktu_raw' => $waktuKumpul
                    ? $waktuKumpul->locale('id')->translatedFormat('d M Y, H:i')
                    : null,
                'terlambat' => (bool) $terlambat,
                'nilai' => $pengumpulan?->nilai,
                'status_penilaian' => !$pengumpulan
                    ? 'Belum Kumpul'
                    : ($pengumpulan->nilai !== null ? 'Sudah Dinilai' : 'Perlu Diperiksa'),
            ];
        })->values();
    }
}
