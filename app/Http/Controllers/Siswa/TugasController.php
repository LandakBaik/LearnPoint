<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use App\Models\Menjawab;
use App\Models\Nilai;
use App\Models\Notifikasi;
use App\Models\Tugas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TugasController extends Controller
{
    // 1. Daftar tugas siswa
    public function index()
    {
        $siswa = Auth::user()->siswa;

        if (!$siswa) {
            abort(403, 'Data siswa tidak ditemukan.');
        }

        $kelas = $siswa->kelas;
        $kelasId = $kelas?->id;

        $daftarTugas = $kelasId
            ? Tugas::with([
                'pengampuKelas.guruMapel.guru',
                'pengampuKelas.guruMapel.mapel',
                'pengampuKelas.kelas',
            ])
            ->where(function ($query) {
                $query->whereNull('status')
                    ->orWhere('status', '!=', 'draft');
            })
            // Tugas hanya muncul jika waktu mulai sudah tiba.
            ->whereNotNull('waktu_mulai')
            ->where('waktu_mulai', '<=', now())
            ->whereHas('pengampuKelas', function ($query) use ($kelasId, $siswa) {
                $query->currentPeriod()
                    ->where('kelas_id', $kelasId)
                    ->forSiswa($siswa);
            })
            ->latest()
            ->get()
            : collect();

        // Ambil pengumpulan terbaru jika terdapat data ganda.
        $pengumpulanMap = $daftarTugas->isNotEmpty()
            ? Nilai::where('siswa_id', $siswa->id)
            ->whereIn('tugas_id', $daftarTugas->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->unique('tugas_id')
            ->keyBy('tugas_id')
            : collect();

        foreach ($daftarTugas as $tugas) {
            $tugas->pengumpulanSiswa = $pengumpulanMap->get($tugas->id);
        }

        $tugasBelumSelesai = $daftarTugas
            ->filter(fn($tugas) => $tugas->pengumpulanSiswa === null)
            ->values();

        $urutan = request('urutan', 'terbaru');

        if ($urutan === 'terlama') {
            $tugasBelumSelesai = $tugasBelumSelesai
                ->sortBy('deadline')
                ->values();
        } else {
            $tugasBelumSelesai = $tugasBelumSelesai
                ->sortByDesc('deadline')
                ->values();
        }

        $totalTugas = $daftarTugas->count();

        $tugasSelesai = $daftarTugas->filter(function ($tugas) {
            return $tugas->pengumpulanSiswa !== null;
        })->count();

        $persentase = $totalTugas > 0
            ? round(($tugasSelesai / $totalTugas) * 100)
            : 0;

        $belumDikumpulkan = $daftarTugas->filter(function ($tugas) {
            return $tugas->pengumpulanSiswa === null;
        })->count();

        $menungguPenilaian = $daftarTugas->filter(function ($tugas) {
            $pengumpulan = $tugas->pengumpulanSiswa;

            return $pengumpulan
                && $pengumpulan->nilai === null;
        })->count();

        $tugasMendekatiTenggat = $daftarTugas
            ->filter(function ($tugas) {
                return $tugas->pengumpulanSiswa === null
                    && $tugas->deadline !== null;
            })
            ->sortBy('deadline')
            ->first();

        return view('siswa.tugas.index', compact(
            'siswa',
            'kelas',
            'daftarTugas',
            'tugasBelumSelesai',
            'totalTugas',
            'tugasSelesai',
            'persentase',
            'belumDikumpulkan',
            'menungguPenilaian',
            'tugasMendekatiTenggat'
        ));
    }

    // 2. Detail tugas siswa
    public function show(string $id)
    {
        $siswa = Auth::user()->siswa;

        if (!$siswa) {
            abort(403, 'Data siswa tidak ditemukan.');
        }

        $tugas = Tugas::with([
            'pengampuKelas.guruMapel.guru',
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'soals',
        ])->findOrFail($id);

        // Draft tidak boleh diakses oleh siswa.
        abort_unless(
            ($tugas->status ?? 'published') !== 'draft',
            404
        );

        // Tugas belum bisa diakses sebelum waktu mulai.
        abort_unless(
            $tugas->waktu_mulai && now()->gte($tugas->waktu_mulai),
            403,
            'Tugas belum dimulai. Silakan akses kembali sesuai jadwal.'
        );

        $kelas = $siswa->kelas;
        $kelasId = $kelas?->id;

        abort_unless(
            $kelasId && $tugas->pengampuKelas?->kelas_id == $kelasId,
            403,
            'Anda tidak memiliki akses ke tugas ini.'
        );

        // Pastikan tugas berasal dari periode aktif dan memang ditujukan kepada siswa.
        $aksesTugas = $tugas->pengampuKelas()
            ->currentPeriod()
            ->forSiswa($siswa)
            ->where('kelas_id', $kelasId)
            ->exists();

        abort_unless(
            $aksesTugas,
            403,
            'Anda tidak memiliki akses ke tugas ini.'
        );

        $mapel = $tugas->pengampuKelas?->guruMapel?->mapel;

        if ($mapel && method_exists($mapel, 'isAccessibleBySiswa')) {
            abort_unless(
                $mapel->isAccessibleBySiswa($siswa),
                403,
                'Mata pelajaran ini tidak sesuai dengan agama Anda.'
            );
        }

        $pengumpulan = Nilai::where('siswa_id', $siswa->id)
            ->where('tugas_id', $tugas->id)
            ->orderByDesc('id')
            ->first();

        $soals = $tugas->soals()
            ->orderBy('urutan')
            ->get();

        $jawabanSiswa = collect();

        if ($tugas->tipe === 'pilihan_ganda' && $pengumpulan) {
            $jawabanSiswa = Menjawab::where('siswa_id', $siswa->id)
                ->whereIn('soal_id', $soals->pluck('id'))
                ->get()
                ->keyBy('soal_id');
        }

        if ($tugas->tipe === 'pilihan_ganda') {
            return view('siswa.tugas.show-pilgan', compact(
                'tugas',
                'siswa',
                'soals',
                'pengumpulan',
                'jawabanSiswa'
            ));
        }

        return view('siswa.tugas.show', compact(
            'tugas',
            'siswa',
            'pengumpulan'
        ));
    }

    // 3. Mengumpulkan tugas
    public function kumpulkanTugas(Request $request, string $id)
    {
        $siswa = Auth::user()->siswa;

        if (!$siswa) {
            abort(403, 'Data siswa tidak ditemukan.');
        }

        $tugas = Tugas::with([
            'soals',
            'pengampuKelas.guruMapel.guru',
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
        ])->findOrFail($id);

        // Draft tidak boleh dikumpulkan oleh siswa.
        abort_unless(
            ($tugas->status ?? 'published') !== 'draft',
            404
        );

        // Siswa tidak boleh mengumpulkan sebelum waktu mulai.
        abort_unless(
            $tugas->waktu_mulai && now()->gte($tugas->waktu_mulai),
            403,
            'Tugas belum dimulai. Kamu belum bisa mengumpulkan jawaban.'
        );

        $kelas = $siswa->kelas;
        $kelasId = $kelas?->id;

        abort_unless(
            $kelasId && $tugas->pengampuKelas?->kelas_id == $kelasId,
            403,
            'Anda tidak memiliki akses ke tugas ini.'
        );

        // Pastikan tugas berasal dari periode aktif dan ditujukan kepada siswa.
        $aksesTugas = $tugas->pengampuKelas()
            ->currentPeriod()
            ->forSiswa($siswa)
            ->where('kelas_id', $kelasId)
            ->exists();

        abort_unless(
            $aksesTugas,
            403,
            'Anda tidak memiliki akses ke tugas ini.'
        );

        $mapel = $tugas->pengampuKelas?->guruMapel?->mapel;

        if ($mapel && method_exists($mapel, 'isAccessibleBySiswa')) {
            abort_unless(
                $mapel->isAccessibleBySiswa($siswa),
                403,
                'Mata pelajaran ini tidak sesuai dengan agama Anda.'
            );
        }

        $status = (
            $tugas->deadline &&
            now()->gt($tugas->deadline)
        ) ? 'telat' : 'selesai';

        // 4. Pengumpulan tugas pilihan ganda
        if ($tugas->tipe === 'pilihan_ganda') {

            $sudahMengumpulkan = Nilai::where('siswa_id', $siswa->id)
                ->where('tugas_id', $tugas->id)
                ->exists();

            if ($sudahMengumpulkan) {
                return back()->with(
                    'error',
                    'Kamu sudah mengumpulkan tugas ini dan tidak dapat mengubah jawaban.'
                );
            }

            $soals = $tugas->soals()
                ->orderBy('urutan')
                ->get();

            if ($soals->isEmpty()) {
                return back()->with('error', 'Soal tugas belum tersedia.');
            }

            $totalSoal = $soals->count();
            $bobotPerSoal = 100 / $totalSoal;

            $jawaban = $request->input('jawaban');

            if (!is_array($jawaban)) {
                return back()
                    ->withErrors(['jawaban' => 'Jawaban wajib diisi.'])
                    ->withInput();
            }

            // Pastikan semua soal dijawab dan tidak ada ID tambahan.
            $idSoal = $soals->pluck('id')
                ->map(fn($id) => (string) $id)
                ->sort()
                ->values()
                ->all();

            $idJawaban = collect(array_keys($jawaban))
                ->map(fn($id) => (string) $id)
                ->sort()
                ->values()
                ->all();

            if ($idSoal !== $idJawaban) {
                return back()
                    ->withErrors([
                        'jawaban' => 'Pastikan semua soal sudah dijawab.'
                    ])
                    ->withInput();
            }

            $jawabanTersimpan = [];
            $totalBobot = 0;
            $totalPoin = 0;

            foreach ($soals as $soal) {
                $jenis = $soal->tipe_soal ?? 'single_choice';
                $inputJawaban = $jawaban[$soal->id] ?? null;
                $kunci = $soal->kunci_jawaban ?? [];
                $pilihan = $soal->pilihan ?? [];

                $jawabanSimpan = '';
                $benar = false;
                $poin = 0;

                // SINGLE CHOICE
                if ($jenis === 'single_choice') {
                    if (
                        !is_string($inputJawaban) ||
                        !in_array($inputJawaban, ['a', 'b', 'c', 'd', 'e'], true)
                    ) {
                        return back()
                            ->withErrors([
                                "jawaban.{$soal->id}" => 'Pilih satu jawaban yang tersedia.'
                            ])
                            ->withInput();
                    }

                    $jawabanSimpan = strtolower($inputJawaban);

                    $kunciBenar = is_array($kunci)
                        ? strtolower((string) ($kunci[0] ?? ''))
                        : strtolower((string) $kunci);

                    $benar = $jawabanSimpan === $kunciBenar;

                    $bobotMaksimal = $bobotPerSoal;
                    $poin = $benar ? $bobotMaksimal : 0;

                    $totalBobot += $bobotMaksimal;
                    $totalPoin += $poin;
                }

                // MULTIPLE CHOICE
                elseif ($jenis === 'multiple_choice') {
                    if (!is_array($inputJawaban) || empty($inputJawaban)) {
                        return back()
                            ->withErrors([
                                "jawaban.{$soal->id}" => 'Pilih minimal satu jawaban.'
                            ])
                            ->withInput();
                    }

                    $jawabanDipilih = [];

                    foreach ($inputJawaban as $itemJawaban) {
                        if (!is_string($itemJawaban)) {
                            return back()
                                ->withErrors([
                                    "jawaban.{$soal->id}" => 'Pilihan jawaban tidak valid.'
                                ])
                                ->withInput();
                        }

                        $jawabanDipilih[] = strtolower($itemJawaban);
                    }

                    $jawabanDipilih = array_values(array_unique($jawabanDipilih));

                    foreach ($jawabanDipilih as $pilihanDipilih) {
                        if (
                            !in_array(
                                $pilihanDipilih,
                                ['a', 'b', 'c', 'd', 'e'],
                                true
                            ) ||
                            !isset($pilihan[$pilihanDipilih]) ||
                            $pilihan[$pilihanDipilih] === null ||
                            $pilihan[$pilihanDipilih] === ''
                        ) {
                            return back()
                                ->withErrors([
                                    "jawaban.{$soal->id}" => 'Pilihan jawaban tidak valid.'
                                ])
                                ->withInput();
                        }
                    }

                    $kunciBenar = is_array($kunci)
                        ? array_values(array_unique(array_map('strtolower', $kunci)))
                        : [];

                    if (empty($kunciBenar)) {
                        return back()->with(
                            'error',
                            'Kunci jawaban soal belum tersedia.'
                        );
                    }

                    $bobotMaksimal = $bobotPerSoal;
                    $totalKomponen = count($pilihan);
                    $poinPerKomponen = $bobotMaksimal / $totalKomponen;

                    $jumlahBenarDipilih = count(array_intersect(
                        $jawabanDipilih,
                        $kunciBenar
                    ));

                    $jumlahSalahDipilih = count(array_diff(
                        $jawabanDipilih,
                        $kunciBenar
                    ));

                    $poinBenar = $jumlahBenarDipilih * $poinPerKomponen;
                    $pengurangan = $jumlahSalahDipilih * ($poinPerKomponen / 2);

                    $poin = max(0, $poinBenar - $pengurangan);
                    $poin = min($bobotMaksimal, $poin);

                    $benar = count($jawabanDipilih) === count($kunciBenar)
                        && empty(array_diff($jawabanDipilih, $kunciBenar))
                        && empty(array_diff($kunciBenar, $jawabanDipilih));

                    $jawabanSimpan = json_encode(
                        $jawabanDipilih,
                        JSON_UNESCAPED_UNICODE
                    );

                    $totalBobot += $bobotMaksimal;
                    $totalPoin += $poin;
                }

                // MATCHING
                elseif ($jenis === 'matching') {
                    if (!is_array($inputJawaban) || empty($inputJawaban)) {
                        return back()
                            ->withErrors([
                                "jawaban.{$soal->id}" => 'Lengkapi semua pasangan jawaban.'
                            ])
                            ->withInput();
                    }

                    $daftarPertanyaan = $pilihan['pertanyaan'] ?? [];
                    $daftarJawaban = $pilihan['jawaban'] ?? [];

                    $kunciMatching = is_array($kunci) ? $kunci : [];

                    $idPertanyaan = collect($daftarPertanyaan)
                        ->pluck('id')
                        ->map(fn($value) => (string) $value)
                        ->all();

                    $idJawabanValid = collect($daftarJawaban)
                        ->pluck('id')
                        ->map(fn($value) => (string) $value)
                        ->all();

                    $jawabanMatching = [];

                    foreach ($inputJawaban as $pertanyaanId => $jawabanId) {
                        $pertanyaanId = (string) $pertanyaanId;

                        if (!is_string($jawabanId) && !is_numeric($jawabanId)) {
                            return back()
                                ->withErrors([
                                    "jawaban.{$soal->id}" => 'Pasangan jawaban tidak valid.'
                                ])
                                ->withInput();
                        }

                        $jawabanId = (string) $jawabanId;

                        if (
                            !in_array($pertanyaanId, $idPertanyaan, true) ||
                            !in_array($jawabanId, $idJawabanValid, true)
                        ) {
                            return back()
                                ->withErrors([
                                    "jawaban.{$soal->id}" => 'Pasangan jawaban tidak valid.'
                                ])
                                ->withInput();
                        }

                        $jawabanMatching[$pertanyaanId] = $jawabanId;
                    }

                    if (
                        count($jawabanMatching) !== count($idPertanyaan) ||
                        count(array_unique(array_values($jawabanMatching))) !== count($idJawabanValid)
                    ) {
                        return back()
                            ->withErrors([
                                "jawaban.{$soal->id}" => 'Pastikan semua pasangan sudah dicocokkan.'
                            ])
                            ->withInput();
                    }

                    $jumlahPasanganBenar = 0;

                    foreach ($kunciMatching as $pertanyaanId => $jawabanBenar) {
                        if (
                            isset($jawabanMatching[$pertanyaanId]) &&
                            $jawabanMatching[$pertanyaanId] === (string) $jawabanBenar
                        ) {
                            $jumlahPasanganBenar++;
                        }
                    }

                    $jumlahPasangan = count($kunciMatching);
                    $bobotMaksimal = $bobotPerSoal;

                    $poinPerPasangan = $jumlahPasangan > 0
                        ? $bobotMaksimal / $jumlahPasangan
                        : 0;

                    $poin = $jumlahPasanganBenar * $poinPerPasangan;
                    $poin = min($bobotMaksimal, $poin);

                    $benar = $jumlahPasangan > 0
                        && $jumlahPasanganBenar === $jumlahPasangan;

                    $jawabanSimpan = json_encode(
                        $jawabanMatching,
                        JSON_UNESCAPED_UNICODE
                    );

                    $totalBobot += $bobotMaksimal;
                    $totalPoin += $poin;
                } else {
                    return back()->with(
                        'error',
                        'Tipe soal tidak dikenali.'
                    );
                }

                // VARCHAR(255): pastikan JSON tidak melebihi batas kolom.
                if (mb_strlen($jawabanSimpan) > 255) {
                    return back()
                        ->withErrors([
                            "jawaban.{$soal->id}" =>
                            'Jawaban terlalu panjang untuk disimpan.'
                        ])
                        ->withInput();
                }

                $jawabanTersimpan[] = [
                    'soal_id' => $soal->id,
                    'jawaban_dipilih' => $jawabanSimpan,
                    'benar' => $benar,
                    'poin_diperoleh' => $poin,
                    'skor_essay' => null,
                ];
            }

            // Konversi total poin ke skala nilai 0-100.
            $nilaiAkhir = $totalBobot > 0
                ? round(($totalPoin / $totalBobot) * 100, 2)
                : 0;

            $duplicateSubmit = false;

            DB::transaction(function () use (
                $siswa,
                $tugas,
                $status,
                $jawabanTersimpan,
                $nilaiAkhir,
                &$duplicateSubmit
            ) {
                \App\Models\Siswa::whereKey($siswa->id)
                    ->lockForUpdate()
                    ->first();

                if (
                    Nilai::where('siswa_id', $siswa->id)
                    ->where('tugas_id', $tugas->id)
                    ->exists()
                ) {
                    $duplicateSubmit = true;
                    return;
                }

                foreach ($jawabanTersimpan as $item) {
                    Menjawab::updateOrCreate(
                        [
                            'soal_id' => $item['soal_id'],
                            'siswa_id' => $siswa->id,
                        ],
                        [
                            'jawaban_dipilih' => $item['jawaban_dipilih'],
                            'benar' => $item['benar'],
                            'poin_diperoleh' => $item['poin_diperoleh'],
                            'skor_essay' => $item['skor_essay'],
                        ]
                    );
                }

                Nilai::create([
                    'siswa_id' => $siswa->id,
                    'tugas_id' => $tugas->id,
                    'nilai' => $nilaiAkhir,
                    'status' => $status,
                    'file_jawaban' => null,
                    'durasi' => null,
                ]);
            });

            if ($duplicateSubmit) {
                return back()->with(
                    'error',
                    'Kamu sudah mengumpulkan tugas ini dan tidak dapat mengubah jawaban.'
                );
            }

            // Kirim notifikasi kepada guru.
            $guruUser = $tugas->pengampuKelas?->guruMapel?->guru?->user;

            if ($guruUser) {
                $isLate = $status === 'telat';
                $namaSiswa = $siswa->nama_siswa ?? Auth::user()->name;
                $namaKelas = $tugas->pengampuKelas?->kelas?->nama_kelas ?? 'Kelas';

                Notifikasi::kirimAtauRollupKeGuru(
                    $guruUser->id,
                    ($isLate ? 'Pengumpulan Tugas Terlambat: ' : 'Tugas Pilihan Ganda Dikumpulkan: ') . $tugas->judul,
                    "Siswa {$namaSiswa} ({$namaKelas}) telah mengumpulkan tugas '{$tugas->judul}'.",
                    $isLate ? 'tugas_terlambat' : 'tugas_dikumpulkan',
                    route('guru.tugas.show', $tugas->id),
                    $tugas->id,
                    $namaSiswa,
                    $tugas->judul,
                    $isLate ? 'Mengumpulkan Tugas Terlambat' : 'Mengumpulkan Tugas',
                    [
                        'resource_type' => 'tugas',
                        'resource_id' => $tugas->id,
                        'tugas_id' => $tugas->id,
                        'siswa_id' => $siswa->id,
                        'is_late' => $isLate,
                    ]
                );
            }

            $nilai = Nilai::where('siswa_id', $siswa->id)
                ->where('tugas_id', $tugas->id)
                ->first();

            return redirect()
                ->route('siswa.tugas.show', $tugas->id)
                ->with(
                    'success',
                    'Tugas berhasil dikumpulkan! Nilai kamu: ' . $nilai->nilai
                );
        }

        // 5. Pengumpulan tugas upload file
        $validated = $request->validate([
            'file_jawaban' => [
                'required',
                'file',
                'mimes:pdf,docx,jpg,jpeg,png',
                'max:10240',
            ],
        ]);

        $pengumpulanLama = Nilai::where('siswa_id', $siswa->id)
            ->where('tugas_id', $tugas->id)
            ->orderByDesc('id')
            ->first();

        if ($pengumpulanLama && $pengumpulanLama->nilai !== null) {
            return back()->with(
                'error',
                'Tugas sudah dinilai dan tidak dapat diubah lagi.'
            );
        }

        $file = $request->file('file_jawaban')
            ->store('jawaban_tugas', 'local');

        try {
            $pengumpulan = DB::transaction(function () use (
                $siswa,
                $tugas,
                $file,
                $status
            ) {
                \App\Models\Siswa::whereKey($siswa->id)
                    ->lockForUpdate()
                    ->first();

                $pengumpulan = Nilai::where('siswa_id', $siswa->id)
                    ->where('tugas_id', $tugas->id)
                    ->orderByDesc('id')
                    ->first();

                if ($pengumpulan && $pengumpulan->nilai !== null) {
                    return null;
                }

                if (!$pengumpulan) {
                    $pengumpulan = new Nilai();
                    $pengumpulan->siswa_id = $siswa->id;
                    $pengumpulan->tugas_id = $tugas->id;
                }

                $pengumpulan->file_jawaban = $file;
                $pengumpulan->nilai = null;
                $pengumpulan->status = $status;
                $pengumpulan->save();

                return $pengumpulan;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($file);
            throw $e;
        }

        if (!$pengumpulan) {
            Storage::disk('local')->delete($file);

            return back()->with(
                'error',
                'Tugas sudah dinilai dan tidak dapat diubah lagi.'
            );
        }

        if (
            $pengumpulanLama &&
            $pengumpulanLama->file_jawaban &&
            $pengumpulanLama->file_jawaban !== $file
        ) {
            Storage::disk('local')->delete($pengumpulanLama->file_jawaban);
            Storage::disk('public')->delete($pengumpulanLama->file_jawaban);
        }

        $guruUser = $tugas->pengampuKelas?->guruMapel?->guru?->user;

        if ($guruUser) {
            $isLate = $status === 'telat';
            $namaSiswa = $siswa->nama_siswa ?? Auth::user()->name;
            $namaKelas = $tugas->pengampuKelas?->kelas?->nama_kelas ?? 'Kelas';

            Notifikasi::kirimAtauRollupKeGuru(
                $guruUser->id,
                ($isLate ? 'Pengumpulan Tugas Terlambat: ' : 'Pengumpulan Tugas Masuk: ') . $tugas->judul,
                "Siswa {$namaSiswa} ({$namaKelas}) telah mengumpulkan tugas '{$tugas->judul}'" . ($isLate ? ' melewati batas deadline.' : '.'),
                $isLate ? 'tugas_terlambat' : 'tugas_dikumpulkan',
                route('guru.tugas.show', $tugas->id),
                $tugas->id,
                $namaSiswa,
                $tugas->judul,
                $isLate ? 'Mengumpulkan Tugas Terlambat' : 'Mengumpulkan Tugas',
                [
                    'resource_type' => 'tugas',
                    'resource_id' => $tugas->id,
                    'tugas_id' => $tugas->id,
                    'siswa_id' => $siswa->id,
                    'is_late' => $isLate,
                ]
            );
        }

        return redirect()
            ->route('siswa.tugas.show', $tugas->id)
            ->with('success', 'Tugas berhasil dikumpulkan!');
    }

    // 6. Method tambahan
    public function indexSiswa()
    {
        return $this->index();
    }

    public function showSiswa(string $id)
    {
        return $this->show($id);
    }

    public function kumpulkan(Request $request, string $id)
    {
        return $this->kumpulkanTugas($request, $id);
    }
}
