<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Menjawab;
use App\Models\Nilai;
use App\Models\PengampuKelas;
use App\Models\SeleksiUjian;
use App\Models\Siswa;
use App\Models\Soal;
use App\Models\Ujian;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class UjianController extends Controller
{
    /**
     * SISWA: Menampilkan daftar ujian untuk kelas siswa (beserta status pengerjaan & filter peserta_khusus).
     */
    public function siswaIndex(Request $request)
    {
        $siswa = $request->user()?->siswa;
        $kelas = $siswa?->kelas;
        $kelasId = $kelas?->id;

        if (!$kelasId) {
            return $this->notFoundResponse('Data kelas siswa tidak ditemukan.');
        }

        $ujians = Ujian::with([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.guruMapel.guru',
            'pengampuKelas.kelas',
            'seleksiUjians' => function ($q) use ($siswa) {
                if ($siswa) {
                    $q->where('siswa_id', $siswa->id);
                }
            },
            'seleksiUjians.nilais',
        ])
            ->withCount('soals')
            ->whereHas('pengampuKelas', function ($q) use ($kelasId, $siswa) {
                $q->where('kelas_id', $kelasId)->forSiswa($siswa);
            })
            ->whereIn('status', ['published', 'scheduled', 'completed'])
            ->latest('waktu_mulai')
            ->get()
            ->filter(function ($u) use ($siswa) {
                if (in_array($u->jenis_ujian, ['remidi', 'susulan']) && !empty($u->peserta_khusus)) {
                    return $siswa && in_array((int) $siswa->id, array_map('intval', $u->peserta_khusus));
                }
                return true;
            })
            ->values()
            ->map(function ($u) {
                $u->sinkronisasiStatus();
                $sesi = $u->seleksiUjians->first();
                $nilai = $sesi?->nilais?->first();
                $sudahDikerjakan = $nilai !== null || ($sesi && $sesi->status === 'selesai');
                $skorTampil = $nilai?->nilai ?? ($sesi && $sesi->status === 'selesai' ? $sesi->nilai_akhir : null);

                return [
                    'id'               => $u->id,
                    'judul'            => $u->judul,
                    'kisi_kisi'        => $u->kisi_kisi,
                    'jenis_ujian'      => $u->jenis_ujian ?? 'reguler',
                    'durasi_menit'     => (int) ($u->durasi_menit ?? 60),
                    'total_soal'       => (int) ($u->soals_count ?? 0),
                    'kkm'              => (float) ($u->kkm ?? 75),
                    'tampilkan_nilai'  => (bool) $u->tampilkan_nilai,
                    'sesi'             => (int) ($u->sesi ?? 1),
                    'status'           => $u->status,
                    'status_label'     => $u->status_label,
                    'waktu_mulai'      => $u->waktu_mulai?->toIso8601String(),
                    'waktu_mulai_sesi' => $u->waktu_mulai_sesi?->toIso8601String(),
                    'deadline'         => $u->deadline?->toIso8601String(),
                    'mapel'            => $u->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                    'kelas'            => $u->pengampuKelas?->kelas?->nama_kelas,
                    'guru'             => $u->pengampuKelas?->guruMapel?->guru?->nama,
                    'sudah_mulai'      => $sesi !== null,
                    'sudah_dikerjakan' => $sudahDikerjakan,
                    'status_sesi'      => $sesi?->status,
                    'waktu_selesai'    => $sesi?->waktu_selesai,
                    'nilai_siswa'      => $u->tampilkan_nilai ? $skorTampil : null,
                ];
            });

        return $this->successResponse($ujians);
    }

    /**
     * SISWA: Detail ujian & kisi-kisi untuk siswa.
     */
    public function siswaShow(Request $request, Ujian $ujian)
    {
        $siswa = $request->user()?->siswa;
        $kelas = $siswa?->kelas;
        $kelasId = $kelas?->id;

        if (!$kelasId || (int) $ujian->pengampuKelas?->kelas_id !== (int) $kelasId) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        if (!$ujian->pengampuKelas?->guruMapel?->mapel?->isAccessibleBySiswa($siswa)) {
            return $this->forbiddenResponse('Mata pelajaran ujian ini tidak sesuai dengan agama Anda.');
        }

        if (in_array($ujian->jenis_ujian, ['remidi', 'susulan']) && !empty($ujian->peserta_khusus)) {
            if (!in_array((int) $siswa->id, array_map('intval', $ujian->peserta_khusus))) {
                return $this->forbiddenResponse('Anda tidak terdaftar sebagai peserta pada ujian remidi/susulan ini.');
            }
        }

        $ujian->sinkronisasiStatus();

        if (!in_array($ujian->status, ['published', 'scheduled', 'completed'], true)) {
            return $this->forbiddenResponse('Ujian ini belum dipublikasikan atau sedang tidak aktif.');
        }

        $ujian->load([
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.guruMapel.guru',
            'soals',
            'seleksiUjians' => fn ($q) => $q->where('siswa_id', $siswa->id),
            'seleksiUjians.nilais',
        ]);

        $sesi = $ujian->seleksiUjians->first();
        $nilai = $sesi?->nilais?->first();

        $ringkasanTipe = [
            'single_choice'   => $ujian->soals->where('tipe_soal', 'single_choice')->count(),
            'multiple_choice' => $ujian->soals->where('tipe_soal', 'multiple_choice')->count(),
            'essay'           => $ujian->soals->where('tipe_soal', 'essay')->count(),
            'matching'        => $ujian->soals->where('tipe_soal', 'matching')->count(),
            'total_soal'      => $ujian->soals->count(),
            'total_poin'      => $ujian->soals->sum('bobot') ?: 100,
        ];

        $waktuMulaiSesi = Carbon::parse($ujian->waktu_mulai_sesi ?? $ujian->waktu_mulai ?? now());
        $batasAkhirSesi = $waktuMulaiSesi->copy()->addMinutes((int) $ujian->durasi_menit);

        return $this->successResponse([
            'id'               => $ujian->id,
            'judul'            => $ujian->judul,
            'deskripsi'        => $ujian->deskripsi,
            'kisi_kisi'        => $ujian->kisi_kisi,
            'jenis_ujian'      => $ujian->jenis_ujian ?? 'reguler',
            'durasi_menit'     => $ujian->durasi_menit,
            'kkm'              => $ujian->kkm,
            'tampilkan_nilai'  => (bool) $ujian->tampilkan_nilai,
            'sesi'             => $ujian->sesi ?? 1,
            'status'           => $ujian->status,
            'status_label'     => $ujian->status_label,
            'waktu_mulai'      => $ujian->waktu_mulai,
            'waktu_mulai_sesi' => $waktuMulaiSesi,
            'batas_akhir_sesi' => $batasAkhirSesi,
            'deadline'         => $ujian->deadline,
            'mapel'            => $ujian->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
            'kelas'            => $ujian->pengampuKelas?->kelas?->nama_kelas,
            'guru'             => $ujian->pengampuKelas?->guruMapel?->guru?->nama,
            'ringkasan_tipe'   => $ringkasanTipe,
            'sudah_mulai'      => $sesi !== null,
            'sudah_dikerjakan' => $nilai !== null || ($sesi && $sesi->status === 'selesai'),
            'status_sesi'      => $sesi?->status,
            'nilai_siswa'      => $ujian->tampilkan_nilai
                ? ($nilai?->nilai ?? ($sesi && $sesi->status === 'selesai' ? $sesi->nilai_akhir : null))
                : null,
        ]);
    }

    /**
     * SISWA: Konfirmasi sebelum masuk ruang ujian.
     */
    public function siswaKonfirmasi(Request $request, Ujian $ujian)
    {
        return $this->siswaShow($request, $ujian);
    }

    /**
     * Memastikan ujian milik kelas siswa (serta sesuai agama dan peserta khusus jika remidi/susulan).
     */
    private function authorizeUjianSiswaApi(Ujian $ujian, $siswa)
    {
        if (!$siswa) {
            return $this->forbiddenResponse('Profil siswa tidak ditemukan.');
        }

        $ujian->loadMissing(['pengampuKelas.guruMapel.mapel']);

        $kelas = $siswa->kelas;
        $kelasId = $kelas?->id;

        if (!$kelasId || (int) $ujian->pengampuKelas?->kelas_id !== (int) $kelasId) {
            return $this->forbiddenResponse('Anda tidak memiliki akses ke ujian kelas lain.');
        }

        $mapel = $ujian->pengampuKelas?->guruMapel?->mapel;
        if ($mapel && method_exists($mapel, 'isAccessibleBySiswa') && !$mapel->isAccessibleBySiswa($siswa)) {
            return $this->forbiddenResponse('Mata pelajaran ujian ini tidak sesuai dengan agama Anda.');
        }

        if (in_array($ujian->jenis_ujian, ['remidi', 'susulan']) && !empty($ujian->peserta_khusus)) {
            if (!in_array((int) $siswa->id, array_map('intval', $ujian->peserta_khusus))) {
                return $this->forbiddenResponse('Anda tidak terdaftar sebagai peserta pada ujian remidi/susulan ini.');
            }
        }

        return null;
    }

    /**
     * SISWA: Validasi Token Sesi & Jadwal Sesi sebelum membuka lembar soal ujian.
     */
    public function siswaValidasiToken(Request $request, Ujian $ujian)
    {
        $validator = Validator::make($request->all(), [
            'token' => ['required', 'string'],
        ], [
            'token.required' => 'Token ujian wajib diisi.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $siswa = $request->user()?->siswa;
        if ($denied = $this->authorizeUjianSiswaApi($ujian, $siswa)) {
            return $denied;
        }

        $ujian->sinkronisasiStatus();

        if ($ujian->status !== 'published') {
            return $this->errorResponse('Ujian ini sedang tidak aktif.', 422);
        }

        $inputToken = strtoupper(trim($request->token));
        $tokenKelas = strtoupper(trim((string) $ujian->token));
        $nomorSesiKelas = $ujian->sesi ?? 1;

        if (empty($tokenKelas) || $inputToken !== $tokenKelas) {
            if ($ujian->id_grup_ujian) {
                $ujianSesiLain = Ujian::where('id_grup_ujian', $ujian->id_grup_ujian)
                    ->whereRaw('UPPER(token) = ?', [$inputToken])
                    ->first();

                if ($ujianSesiLain) {
                    return $this->errorResponse("Token tersebut milik Sesi {$ujianSesiLain->sesi}. Kelas Anda terdaftar pada Sesi {$nomorSesiKelas}.", 422);
                }
            }

            return $this->errorResponse('Token ujian tidak valid atau belum dirilis oleh guru pengawas.', 422);
        }

        $waktuMulaiSesi = Carbon::parse($ujian->waktu_mulai_sesi ?? $ujian->waktu_mulai ?? now());
        $batasAkhirSesi = $waktuMulaiSesi->copy()->addMinutes((int) $ujian->durasi_menit);

        if (now()->lt($waktuMulaiSesi)) {
            return $this->errorResponse("Sesi {$nomorSesiKelas} belum dimulai. Jadwal sesi Anda dibuka pada pukul " . $waktuMulaiSesi->format('H:i') . " WIB.", 422);
        }

        if (now()->greaterThanOrEqualTo($batasAkhirSesi)) {
            return $this->errorResponse("Waktu pengerjaan untuk Sesi {$nomorSesiKelas} telah berakhir pada pukul " . $batasAkhirSesi->format('H:i') . " WIB.", 422);
        }

        if (session()->isStarted()) {
            session(['token_ujian_verified_' . $ujian->id => $ujian->token]);
        }
        Cache::put("token_ujian_verified_{$siswa->id}_{$ujian->id}", $ujian->token, now()->addHours(12));

        $sesi = SeleksiUjian::firstOrCreate(
            [
                'ujian_id' => $ujian->id,
                'siswa_id' => $siswa->id,
            ],
            [
                'nilai_awal'        => 0,
                'nilai_akhir'       => 0,
                'jumlah_remidi'     => 0,
                'waktu_mulai'       => now(),
                'status'            => 'sedang_mengerjakan',
                'pelanggaran_count' => 0,
            ]
        );

        if (!$sesi->waktu_mulai) {
            $sesi->update(['waktu_mulai' => now(), 'status' => 'sedang_mengerjakan']);
        }

        return $this->successResponse([
            'seleksi_id' => $sesi->id,
            'status'     => $sesi->status,
            'sisa_detik' => max(0, (int) now()->diffInSeconds($batasAkhirSesi, false)),
        ], 'Token ujian valid. Selamat mengerjakan!');
    }

    /**
     * SISWA: Mengambil lembar soal ujian aktif beserta sisa waktu & jawaban tersimpan.
     */
    public function siswaKerjakan(Request $request, Ujian $ujian)
    {
        $siswa = $request->user()?->siswa;
        if ($denied = $this->authorizeUjianSiswaApi($ujian, $siswa)) {
            return $denied;
        }

        $ujian->sinkronisasiStatus();

        if ($ujian->status !== 'published') {
            return $this->errorResponse('Ujian ini sedang ditarik dari publikasi atau belum aktif.', 422);
        }

        $sesi = SeleksiUjian::where('ujian_id', $ujian->id)
            ->where('siswa_id', $siswa->id)
            ->first();

        if ($sesi && ($sesi->status === 'selesai' || !is_null($sesi->waktu_selesai))) {
            return $this->errorResponse('Ujian Anda telah selesai.', 400, [
                'tampilkan_nilai' => (bool) $ujian->tampilkan_nilai,
                'nilai_akhir'     => $ujian->tampilkan_nilai ? $sesi->nilai_akhir : null,
            ]);
        }

        if (!$sesi) {
            return $this->forbiddenResponse('Silakan validasi token sesi ujian terlebih dahulu.');
        }

        $verifiedToken = Cache::get("token_ujian_verified_{$siswa->id}_{$ujian->id}")
            ?? (session()->isStarted() ? session('token_ujian_verified_' . $ujian->id) : null);
        if (!empty($ujian->token) && ($verifiedToken === null || strtoupper(trim((string) $verifiedToken)) !== strtoupper(trim((string) $ujian->token)))) {
            return $this->forbiddenResponse('Token sesi ujian belum terverifikasi atau telah diperbarui. Silakan validasi ulang token terbaru.');
        }

        $waktuMulaiSesi = Carbon::parse($ujian->waktu_mulai_sesi ?? $ujian->waktu_mulai ?? $sesi->waktu_mulai ?? now());
        $batasAkhirSesi = $waktuMulaiSesi->copy()->addMinutes((int) $ujian->durasi_menit);
        $sisaDetik = max(0, (int) now()->diffInSeconds($batasAkhirSesi, false));

        if ($sisaDetik <= 0) {
            return $this->siswaSubmit($request, $ujian);
        }

        $soalsRaw = $ujian->soals()->orderBy('urutan', 'asc')->orderBy('id', 'asc')->get()->values();
        $idSiswaAcak = (int) $siswa->id;
        $idUjianAcak = (int) $ujian->id;

        if ($soalsRaw->count() > 1) {
            $urutanDasar = $soalsRaw->sortBy(fn ($item) => md5("base-ujian-{$idUjianAcak}-soal-{$item->id}"))->values();
            $indexPertama = ($idSiswaAcak + $idUjianAcak) % $soalsRaw->count();
            $soalPertama = $urutanDasar->get($indexPertama);
            $sisaSoal = $urutanDasar->forget($indexPertama)
                ->sortBy(fn ($item) => md5("acak-ujian-{$idUjianAcak}-siswa-{$idSiswaAcak}-soal-{$item->id}"))
                ->values();

            $soals = collect([$soalPertama])->concat($sisaSoal)->values();
        } else {
            $soals = $soalsRaw;
        }
        $savedAnswers = Menjawab::where('siswa_id', $siswa->id)
            ->whereIn('soal_id', $soals->pluck('id'))
            ->pluck('jawaban_dipilih', 'soal_id')
            ->toArray();

        $soalsData = $soals->map(function ($soal, $index) use ($savedAnswers) {
            $pilihan = is_array($soal->pilihan) ? $soal->pilihan : json_decode((string) $soal->pilihan, true) ?? [];
            $opsiFormatted = [];
            foreach ($pilihan as $k => $v) {
                $kode = is_numeric($k) ? chr(97 + (int) $k) : strtolower((string) $k);
                $opsiFormatted[] = [
                    'kode'  => $kode,
                    'label' => strtoupper($kode),
                    'teks'  => $v,
                ];
            }

            $gambarUrl = null;
            if (!empty($soal->gambar)) {
                $pathBersih = ltrim((string) $soal->gambar, '/');
                if (str_starts_with($pathBersih, 'http://') || str_starts_with($pathBersih, 'https://')) {
                    $gambarUrl = $pathBersih;
                } elseif (str_starts_with($pathBersih, 'storage/')) {
                    $gambarUrl = asset($pathBersih);
                } else {
                    $gambarUrl = asset('storage/' . $pathBersih);
                }
            }

            return [
                'id'           => $soal->id,
                'nomor'        => $index + 1,
                'pertanyaan'   => $soal->pertanyaan,
                'tipe_soal'    => $soal->tipe_soal,
                'gambar'       => $gambarUrl,
                'bobot'        => (float) ($soal->bobot ?? 1),
                'pilihan'      => $opsiFormatted,
                'saved_answer' => $savedAnswers[$soal->id] ?? null,
            ];
        });

        return $this->successResponse([
            'ujian' => [
                'id'           => $ujian->id,
                'judul'        => $ujian->judul,
                'durasi_menit' => $ujian->durasi_menit,
                'sesi'         => $ujian->sesi ?? 1,
            ],
            'sesi' => [
                'id'                => $sesi->id,
                'status'            => $sesi->status,
                'pelanggaran_count' => (int) ($sesi->pelanggaran_count ?? 0),
                'sisa_detik'        => $sisaDetik,
            ],
            'soals'         => $soalsData,
            'saved_answers' => (object) $savedAnswers,
        ]);
    }

    /**
     * SISWA: Auto-save satu jawaban soal ujian.
     */
    public function siswaSimpanJawaban(Request $request, Ujian $ujian)
    {
        $validator = Validator::make($request->all(), [
            'soal_id' => ['required', 'exists:soals,id'],
            'jawaban' => ['nullable'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $siswa = $request->user()?->siswa;
        if ($denied = $this->authorizeUjianSiswaApi($ujian, $siswa)) {
            return $denied;
        }

        $ujian->sinkronisasiStatus();
        if ($ujian->status !== 'published') {
            return $this->forbiddenResponse('Ujian sedang tidak aktif.');
        }

        $sesi = SeleksiUjian::where('ujian_id', $ujian->id)
            ->where('siswa_id', $siswa->id)
            ->first();

        if (!$sesi) {
            return $this->forbiddenResponse('Sesi ujian belum dimulai. Silakan validasi token terlebih dahulu.');
        }

        if ($sesi->status === 'terkunci') {
            return $this->forbiddenResponse('Sesi ujian Anda sedang terkunci.');
        }

        if ($sesi->status === 'selesai') {
            return $this->forbiddenResponse('Ujian sudah diselesaikan dan jawaban tidak dapat diubah.');
        }

        $waktuMulaiSesi = Carbon::parse($ujian->waktu_mulai_sesi ?? $ujian->waktu_mulai ?? $sesi->waktu_mulai ?? now());
        $batasAkhirSesi = $waktuMulaiSesi->copy()->addMinutes((int) $ujian->durasi_menit);
        if (now()->greaterThan($batasAkhirSesi->copy()->addMinutes(2))) {
            return $this->forbiddenResponse('Waktu pengerjaan ujian telah berakhir.');
        }

        $soal = Soal::where('ujian_id', $ujian->id)->find($request->soal_id);
        if (!$soal) {
            return $this->notFoundResponse('Soal tidak ditemukan pada ujian ini.');
        }

        $rawJawaban = $request->jawaban;
        if ($soal->tipe_soal === 'multiple_choice') {
            $cleanJawaban = is_array($rawJawaban)
                ? array_values(array_unique(array_filter(array_map(fn ($v) => strtolower(trim((string) $v)), $rawJawaban))))
                : array_values(array_unique(array_filter(array_map(fn ($v) => strtolower(trim($v)), explode(',', (string) $rawJawaban)))));
            sort($cleanJawaban);
            $jawabanString = implode(',', $cleanJawaban);
        } else {
            $jawabanString = is_array($rawJawaban) ? implode(',', $rawJawaban) : (string) $rawJawaban;
        }

        $kunci = $soal->kunci_jawaban;
        $isBenar = false;

        if ($soal->tipe_soal === 'multiple_choice') {
            $cleanKunci = is_array($kunci)
                ? array_values(array_unique(array_filter(array_map(fn ($v) => strtolower(trim((string) $v)), $kunci))))
                : array_values(array_unique(array_filter(array_map(fn ($v) => strtolower(trim($v)), explode(',', (string) $kunci)))));

            sort($cleanKunci);
            $isBenar = ($cleanKunci === $cleanJawaban);
        } elseif ($soal->tipe_soal === 'single_choice') {
            $isBenar = (strtolower(trim($jawabanString)) === strtolower(trim(is_array($kunci) ? ($kunci[0] ?? '') : (string) $kunci)));
        }

        Menjawab::updateOrCreate(
            [
                'soal_id'  => $soal->id,
                'siswa_id' => $siswa->id,
            ],
            [
                'jawaban_dipilih' => $jawabanString,
                'benar'           => $isBenar,
            ]
        );

        return $this->successResponse([
            'soal_id' => $soal->id,
            'jawaban' => $jawabanString,
        ], 'Jawaban berhasil disimpan otomatis.');
    }

    /**
     * SISWA: Heartbeat cek status sesi ujian (anti-cheat & timer).
     */
    public function siswaCekStatusSesi(Request $request, Ujian $ujian)
    {
        $siswa = $request->user()?->siswa;
        if ($denied = $this->authorizeUjianSiswaApi($ujian, $siswa)) {
            return $denied;
        }

        if ($ujian->status === 'unpublished' || $ujian->status === 'draft') {
            return $this->successResponse([
                'status'  => 'ditarik',
                'message' => 'Ujian telah ditarik dari publikasi oleh guru pengawas.',
            ]);
        }

        $siswaId = $siswa->id;
        $sesi = SeleksiUjian::where('ujian_id', $ujian->id)
            ->where('siswa_id', $siswaId)
            ->first();

        if (!$sesi) {
            return $this->successResponse(['status' => 'belum_mulai']);
        }

        $waktuMulaiSesi = Carbon::parse($ujian->waktu_mulai_sesi ?? $ujian->waktu_mulai ?? $sesi->waktu_mulai ?? now());
        $batasAkhirSesi = $waktuMulaiSesi->copy()->addMinutes((int) $ujian->durasi_menit);
        $sisaDetik = max(0, (int) now()->diffInSeconds($batasAkhirSesi, false));

        return $this->successResponse([
            'status'            => $sesi->status,
            'pelanggaran_count' => (int) ($sesi->pelanggaran_count ?? 0),
            'sisa_detik'        => $sisaDetik,
            'is_timeout'        => ($sisaDetik <= 0 && $sesi->status !== 'selesai'),
        ]);
    }

    /**
     * SISWA: Catat pelanggaran pindah aplikasi/layar (anti-cheat).
     */
    public function siswaCatatPelanggaran(Request $request, Ujian $ujian)
    {
        $siswa = $request->user()?->siswa;
        if ($denied = $this->authorizeUjianSiswaApi($ujian, $siswa)) {
            return $denied;
        }

        $siswaId = $siswa->id;

        $sesi = SeleksiUjian::where('ujian_id', $ujian->id)
            ->where('siswa_id', $siswaId)
            ->first();

        if (!$sesi || in_array($sesi->status, ['selesai', 'terkunci'], true)) {
            return $this->successResponse(['status' => 'ignored']);
        }

        $sesi->increment('pelanggaran_count');
        $sesi->refresh();

        $maxToleransi = 3;
        $isLocked = false;

        // Mulai pelanggaran ke-3, 4, 5, 6, dst. langsung terkunci otomatis
        if ($sesi->pelanggaran_count >= $maxToleransi) {
            $sesi->update(['status' => 'terkunci']);
            $isLocked = true;
        }

        return $this->successResponse([
            'pelanggaran_count' => (int) $sesi->pelanggaran_count,
            'max_toleransi'     => $maxToleransi,
            'is_locked'         => $isLocked,
        ]);
    }

    /**
     * SISWA: Buka kunci sesi ujian yang terblokir dengan kode dari pengawas.
     */
    public function siswaBukaKunciDenganKode(Request $request, Ujian $ujian)
    {
        $validator = Validator::make($request->all(), [
            'kode' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $siswa = $request->user()?->siswa;
        if ($denied = $this->authorizeUjianSiswaApi($ujian, $siswa)) {
            return $denied;
        }

        $siswaId = $siswa->id;
        $sesi = SeleksiUjian::where('ujian_id', $ujian->id)
            ->where('siswa_id', $siswaId)
            ->first();

        if (!$sesi) {
            return $this->notFoundResponse('Sesi ujian tidak ditemukan.');
        }

        if ($sesi->status !== 'terkunci') {
            return $this->successResponse($sesi, 'Sesi ujian sudah aktif.');
        }

        $inputKode = strtoupper(trim($request->kode));
        $kodeAktif = strtoupper(trim((string) $ujian->unlock_code));

        if (empty($kodeAktif) || $inputKode !== $kodeAktif) {
            return $this->errorResponse('Kode buka blokir tidak valid atau sudah diperbarui oleh pengawas.', 422);
        }

        $sesi->update([
            'status' => 'sedang_mengerjakan',
        ]);

        return $this->successResponse($sesi->fresh(), 'Blokir berhasil dibuka. Silakan lanjutkan pengerjaan ujian.');
    }

    /**
     * SISWA: Submit ujian, kalkulasi skor proporsional, dan simpan nilai.
     */
    public function siswaSubmit(Request $request, Ujian $ujian)
    {
        $siswa = $request->user()?->siswa;
        if ($denied = $this->authorizeUjianSiswaApi($ujian, $siswa)) {
            return $denied;
        }

        $siswaId = $siswa->id;

        $ujian->sinkronisasiStatus();

        $sesi = SeleksiUjian::where('ujian_id', $ujian->id)
            ->where('siswa_id', $siswaId)
            ->first();

        if (!$sesi) {
            return $this->forbiddenResponse('Sesi ujian belum dimulai. Silakan validasi token terlebih dahulu.');
        }

        if ($sesi->status === 'selesai') {
            return $this->errorResponse('Ujian Anda sudah dikumpulkan sebelumnya.', 400, [
                'seleksi_id' => $sesi->id,
                'status'     => 'selesai',
            ]);
        }

        if ($sesi->status === 'terkunci') {
            return $this->forbiddenResponse('Sesi ujian Anda sedang terkunci. Hubungi pengawas untuk membuka kunci.');
        }

        if (!in_array($ujian->status, ['published', 'completed'], true)) {
            return $this->forbiddenResponse('Ujian sedang tidak aktif.');
        }

        $batchJawaban = ($request->filled('jawaban') && is_array($request->input('jawaban')))
            ? $request->input('jawaban')
            : null;

        $result = DB::transaction(function () use ($ujian, $siswa, $siswaId, $sesi, $batchJawaban) {
            if ($batchJawaban !== null) {
                $soalsMap = $ujian->soals()->get()->keyBy('id');
                foreach ($batchJawaban as $soalId => $rawJwb) {
                    $soal = $soalsMap->get((int) $soalId);
                    if (!$soal) {
                        continue;
                    }
                    if ($soal->tipe_soal === 'multiple_choice') {
                        $jwbArr = is_array($rawJwb) ? $rawJwb : explode(',', (string) $rawJwb);
                        $jwbArr = $this->normalizeKunciPilihan($jwbArr);
                        $jwbStr = implode(',', $jwbArr);
                    } else {
                        $jwbStr = is_array($rawJwb) ? implode(',', $rawJwb) : (string) $rawJwb;
                    }
                    $hasil = $this->hitungSkorSatuSoal($soal, new Menjawab(['jawaban_dipilih' => $jwbStr]));
                    Menjawab::updateOrCreate(
                        ['soal_id' => $soal->id, 'siswa_id' => $siswaId],
                        ['jawaban_dipilih' => $jwbStr, 'benar' => $hasil['is_benar']]
                    );
                }
            }

            $soals = $ujian->soals;
            $soalIds = $soals->pluck('id');

            $jawabanSiswa = Menjawab::where('siswa_id', $siswaId)
                ->whereIn('soal_id', $soalIds)
                ->get()
                ->keyBy('soal_id');

            $totalBobot = $soals->sum('bobot') ?: 100;
            $skorDiperoleh = 0;

            foreach ($soals as $soal) {
                $skorDiperoleh += $this->hitungSkorSatuSoal($soal, $jawabanSiswa->get($soal->id))['skor'];
            }

            $nilaiAkhir = $totalBobot > 0 ? min(100, round(($skorDiperoleh / $totalBobot) * 100, 2)) : 0;

            $waktuAwal = $sesi->waktu_mulai ?? $sesi->created_at ?? now();
            $durasiDetik = (int) Carbon::parse($waktuAwal)->diffInSeconds(now());

            $sesi->update([
                'status'        => 'selesai',
                'waktu_selesai' => now(),
                'nilai_awal'    => $nilaiAkhir,
                'nilai_akhir'   => $nilaiAkhir,
            ]);

            $nilaiRecord = Nilai::updateOrCreate(
                [
                    'seleksi_ujian_id' => $sesi->id,
                    'siswa_id'         => $siswaId,
                ],
                [
                    'nilai'        => $nilaiAkhir,
                    'status'       => 'selesai',
                    'durasi'       => $durasiDetik,
                    'tugas_id'     => null,
                    'quiz_id'      => null,
                    'file_jawaban' => null,
                ]
            );

            foreach ($soals->where('tipe_soal', 'essay') as $soalEssay) {
                Menjawab::firstOrCreate(
                    ['soal_id' => $soalEssay->id, 'siswa_id' => $siswaId],
                    ['jawaban_dipilih' => '', 'benar' => false, 'skor_essay' => null]
                );
            }

            $adaEssay = $soals->where('tipe_soal', 'essay')->isNotEmpty();
            if (!$adaEssay && $ujian->parent_ujian_id && in_array($ujian->jenis_ujian, ['remidi', 'susulan'])) {
                $ujianInduk = Ujian::find($ujian->parent_ujian_id);
                if ($ujianInduk) {
                    $sesiInduk = SeleksiUjian::firstOrCreate(
                        ['ujian_id' => $ujianInduk->id, 'siswa_id' => $siswaId],
                        ['nilai_awal' => $nilaiAkhir, 'nilai_akhir' => $nilaiAkhir, 'jumlah_remidi' => 0, 'status' => 'selesai', 'waktu_selesai' => now()]
                    );

                    $kkmInduk = (float) ($ujianInduk->kkm ?? 75);
                    $nilaiAwalInduk = (float) $sesiInduk->nilai_awal;

                    if ($ujian->jenis_ujian === 'susulan') {
                        $nilaiFinalInduk = $nilaiAkhir;
                        $sesiInduk->update([
                            'nilai_awal'    => $nilaiFinalInduk,
                            'nilai_akhir'   => $nilaiFinalInduk,
                            'status'        => 'selesai',
                            'waktu_selesai' => $sesiInduk->waktu_selesai ?? now(),
                        ]);
                    } else {
                        $kebijakan = $ujian->kebijakan_remidi ?? 'kkm';
                        if ($kebijakan === 'terbaik') {
                            $nilaiFinalInduk = max($nilaiAwalInduk, $nilaiAkhir);
                        } elseif ($kebijakan === 'rata_rata') {
                            $nilaiFinalInduk = round(($nilaiAwalInduk + $nilaiAkhir) / 2, 2);
                        } else {
                            $nilaiFinalInduk = min($kkmInduk, max($nilaiAwalInduk, $nilaiAkhir));
                        }

                        $sesiInduk->update([
                            'nilai_akhir'   => $nilaiFinalInduk,
                            'jumlah_remidi' => (int) $sesiInduk->jumlah_remidi + 1,
                        ]);
                    }

                    Nilai::updateOrCreate(
                        ['seleksi_ujian_id' => $sesiInduk->id, 'siswa_id' => $siswaId],
                        ['nilai' => $nilaiFinalInduk, 'status' => 'selesai']
                    );
                }
            }

            app(\App\Services\UjianNotifikasiService::class)->notifyUjianSelesaiKeGuru(
                $ujian,
                $siswa,
                (float) $nilaiAkhir,
                $adaEssay
            );

            return [
                'seleksi_id'      => $sesi->id,
                'tampilkan_nilai' => (bool) $ujian->tampilkan_nilai,
                'nilai'           => $ujian->tampilkan_nilai ? $nilaiRecord->nilai : null,
                'durasi_detik'    => $durasiDetik,
                'status'          => 'selesai',
            ];
        });

        return $this->successResponse($result, 'Ujian berhasil dikumpulkan!');
    }

    /**
     * SISWA: Menampilkan ringkasan skor dan hasil pengerjaan ujian.
     */
    public function siswaHasil(Request $request, Ujian $ujian)
    {
        $siswa = $request->user()?->siswa;
        if ($denied = $this->authorizeUjianSiswaApi($ujian, $siswa)) {
            return $denied;
        }

        $ujian->load(['pengampuKelas.guruMapel.mapel', 'pengampuKelas.guruMapel.guru', 'pengampuKelas.kelas']);

        $siswaId = $siswa->id;

        $sesi = SeleksiUjian::where('ujian_id', $ujian->id)
            ->where('siswa_id', $siswaId)
            ->first();

        if (!$sesi || $sesi->status !== 'selesai') {
            return $this->forbiddenResponse('Anda belum menyelesaikan ujian ini.');
        }

        $nilai = Nilai::where('seleksi_ujian_id', $sesi->id)
            ->where('siswa_id', $siswaId)
            ->first();

        $skorNilai = $nilai ? (float) $nilai->nilai : (float) ($sesi->nilai_akhir ?? $sesi->nilai_awal ?? 0);

        $soalIds = $ujian->soals()->pluck('id');
        $totalSoal = $soalIds->count();

        $jawaban = Menjawab::where('siswa_id', $siswaId)
            ->whereIn('soal_id', $soalIds)
            ->get();

        $totalBenar = $jawaban->where('benar', true)->count();
        $totalSalah = max(0, $totalSoal - $totalBenar);
        $essaySoalIds = $ujian->soals()->where('tipe_soal', 'essay')->pluck('id');
        $adaEssay = $essaySoalIds->isNotEmpty();
        $essayBelumDinilai = $adaEssay && $jawaban->whereIn('soal_id', $essaySoalIds)->whereNull('skor_essay')->count() > 0;

        return $this->successResponse([
            'ujian' => [
                'id'              => $ujian->id,
                'judul'           => $ujian->judul,
                'mapel'           => $ujian->pengampuKelas?->guruMapel?->mapel?->nama_mapel,
                'kelas'           => $ujian->pengampuKelas?->kelas?->nama_kelas,
                'guru'            => $ujian->pengampuKelas?->guruMapel?->guru?->nama,
                'kkm'             => $ujian->kkm,
                'tampilkan_nilai' => (bool) $ujian->tampilkan_nilai,
            ],
            'summary' => [
                'seleksi_id'          => $sesi->id,
                'nilai'               => $ujian->tampilkan_nilai ? $skorNilai : null,
                'nilai_awal'          => $ujian->tampilkan_nilai ? (float) $sesi->nilai_awal : null,
                'nilai_akhir'         => $ujian->tampilkan_nilai ? (float) $sesi->nilai_akhir : null,
                'tuntas'              => $ujian->tampilkan_nilai ? ($skorNilai >= (float) ($ujian->kkm ?? 75)) : null,
                'status'              => $sesi->status,
                'total_soal'          => $totalSoal,
                'total_benar'         => $ujian->tampilkan_nilai ? $totalBenar : null,
                'total_salah'         => $ujian->tampilkan_nilai ? $totalSalah : null,
                'ada_essay'           => $adaEssay,
                'essay_belum_dinilai' => $essayBelumDinilai,
                'durasi_detik'        => $nilai?->durasi,
                'waktu_mulai'         => $sesi->waktu_mulai,
                'waktu_selesai'       => $sesi->waktu_selesai,
            ],
        ]);
    }

    // =========================================================================
    // HELPER INTERNAL PENILAIAN UJIAN
    // =========================================================================

    private function hitungSkorSatuSoal(Soal $soal, ?Menjawab $jawab): array
    {
        $bobotSoal = (float) ($soal->bobot ?? 0);

        if ($bobotSoal <= 0 || (!is_null($soal->kesulitan) && (int) $soal->kesulitan === 0)) {
            return [
                'skor'     => 0,
                'is_benar' => false,
                'dianulir' => true,
            ];
        }

        if ($soal->tipe_soal === 'essay') {
            $skor = ($jawab && !is_null($jawab->skor_essay)) ? (float) $jawab->skor_essay : 0;
            return [
                'skor'     => $skor,
                'is_benar' => $skor >= ($bobotSoal * 0.5),
            ];
        }

        if (!$jawab || empty($jawab->jawaban_dipilih)) {
            return ['skor' => 0, 'is_benar' => false];
        }

        $kunci = $soal->kunci_jawaban;

        if ($soal->tipe_soal === 'multiple_choice') {
            $cleanKunci = is_array($kunci)
                ? array_values(array_unique(array_filter(array_map(fn ($v) => strtolower(trim((string) $v)), $kunci))))
                : array_values(array_unique(array_filter(array_map(fn ($v) => strtolower(trim($v)), explode(',', (string) $kunci)))));

            $jawabanArr = array_values(array_unique(array_filter(array_map(fn ($v) => strtolower(trim($v)), explode(',', (string) $jawab->jawaban_dipilih)))));
            $totalKunci = count($cleanKunci);

            if ($totalKunci > 0) {
                $benar = count(array_intersect($jawabanArr, $cleanKunci));
                $salah = count(array_diff($jawabanArr, $cleanKunci));
                $net = max(0, min($totalKunci, $benar - $salah));
                $skor = min($bobotSoal, $bobotSoal * ($net / $totalKunci));
                return [
                    'skor'     => $skor,
                    'is_benar' => ($benar === $totalKunci && $salah === 0),
                ];
            }
            return ['skor' => 0, 'is_benar' => false];
        }

        $kunciTunggal = is_array($kunci) ? ($kunci[0] ?? '') : (string) $kunci;
        $isBenar = strtolower(trim((string) $jawab->jawaban_dipilih)) === strtolower(trim((string) $kunciTunggal));

        return [
            'skor'     => $isBenar ? $bobotSoal : 0,
            'is_benar' => $isBenar,
        ];
    }

    private function rekalkulasiNilaiSiswa(int $ujianId, int $siswaId): array
    {
        $ujian = Ujian::with('soals')->findOrFail($ujianId);
        $sesi = SeleksiUjian::where('ujian_id', $ujianId)->where('siswa_id', $siswaId)->firstOrFail();

        $soals = $ujian->soals;
        $jawabanMap = Menjawab::where('siswa_id', $siswaId)
            ->whereIn('soal_id', $soals->pluck('id'))
            ->get()
            ->keyBy('soal_id');

        $totalBobot = $soals->sum('bobot') ?: 100;
        $totalSkor = 0;

        foreach ($soals as $s) {
            $totalSkor += $this->hitungSkorSatuSoal($s, $jawabanMap->get($s->id))['skor'];
        }

        $nilaiUjianIni = min(100, round(($totalSkor / $totalBobot) * 100, 2));

        $sesi->update([
            'nilai_awal'  => $nilaiUjianIni,
            'nilai_akhir' => $nilaiUjianIni,
        ]);

        Nilai::updateOrCreate(
            ['seleksi_ujian_id' => $sesi->id, 'siswa_id' => $siswaId],
            ['nilai' => $nilaiUjianIni, 'status' => 'selesai']
        );

        if ($ujian->parent_ujian_id && in_array($ujian->jenis_ujian, ['remidi', 'susulan'])) {
            $ujianInduk = Ujian::find($ujian->parent_ujian_id);
            if ($ujianInduk) {
                $sesiInduk = SeleksiUjian::firstOrCreate(
                    ['ujian_id' => $ujianInduk->id, 'siswa_id' => $siswaId],
                    ['nilai_awal' => $nilaiUjianIni, 'nilai_akhir' => $nilaiUjianIni, 'jumlah_remidi' => 0, 'status' => 'selesai', 'waktu_selesai' => now()]
                );

                $kkmInduk = (float) ($ujianInduk->kkm ?? 75);
                $nilaiAwalInduk = (float) $sesiInduk->nilai_awal;

                if ($ujian->jenis_ujian === 'susulan') {
                    $nilaiFinalInduk = $nilaiUjianIni;
                    $sesiInduk->update([
                        'nilai_awal'    => $nilaiFinalInduk,
                        'nilai_akhir'   => $nilaiFinalInduk,
                        'status'        => 'selesai',
                        'waktu_selesai' => $sesiInduk->waktu_selesai ?? now(),
                    ]);
                } else {
                    $kebijakan = $ujian->kebijakan_remidi ?? 'kkm';
                    if ($kebijakan === 'terbaik') {
                        $nilaiFinalInduk = max($nilaiAwalInduk, $nilaiUjianIni);
                    } elseif ($kebijakan === 'rata_rata') {
                        $nilaiFinalInduk = round(($nilaiAwalInduk + $nilaiUjianIni) / 2, 2);
                    } else {
                        $nilaiFinalInduk = min($kkmInduk, max($nilaiAwalInduk, $nilaiUjianIni));
                    }

                    $sesiInduk->update([
                        'nilai_akhir'   => $nilaiFinalInduk,
                        'jumlah_remidi' => max(1, (int) $sesiInduk->jumlah_remidi),
                    ]);
                }

                Nilai::updateOrCreate(
                    ['seleksi_ujian_id' => $sesiInduk->id, 'siswa_id' => $siswaId],
                    ['nilai' => $nilaiFinalInduk, 'status' => 'selesai']
                );
            }
        }

        $kkm = (float) ($ujian->kkm ?? 75);
        return [
            'nilai_akhir' => $nilaiUjianIni,
            'status_kkm'  => $nilaiUjianIni >= $kkm ? 'Tuntas' : 'Remidi',
        ];
    }

    private function normalizeKunciPilihan($kunci): array
    {
        if (!is_array($kunci)) {
            $kunci = $kunci !== null && $kunci !== '' ? [$kunci] : [];
        }

        return collect($kunci)
            ->map(function ($value) {
                $value = strtolower(trim((string) $value));
                if (preg_match('/^[0-5]$/', $value)) {
                    return chr(97 + (int) $value);
                }
                return $value;
            })
            ->filter(fn ($value) => preg_match('/^[a-f]$/', $value))
            ->unique()
            ->values()
            ->all();
    }
}
