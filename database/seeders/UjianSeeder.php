<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Guru;
use App\Models\Menjawab;
use App\Models\Nilai;
use App\Models\PengampuKelas;
use App\Models\SeleksiUjian;
use App\Models\Siswa;
use App\Models\Soal;
use App\Models\Ujian;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UjianSeeder extends Seeder
{
    private const TARGET_GURU_NIP = '198012312025211196';
    private const TARGET_GURU_NAMA = 'Ghamal Abdul Ghafar';

    public function run(): void
    {
        $activePeriodId = AcademicPeriod::currentId();

        // 1. Cari Guru target: Ghamal Abdul Ghafar, S.Sos.
        $guru = Guru::where('nip', self::TARGET_GURU_NIP)->first()
            ?? Guru::where('nama', 'like', '%' . self::TARGET_GURU_NAMA . '%')->first();

        if (!$guru) {
            $this->command?->error('Guru Ghamal Abdul Ghafar, S.Sos. tidak ditemukan. Jalankan Smpn14JemberSeeder terlebih dahulu.');
            return;
        }

        // 2. Ambil seluruh PengampuKelas milik guru target pada periode aktif
        $semuaPengampu = PengampuKelas::with(['guruMapel.mapel', 'guruMapel.guru', 'kelas'])
            ->whereHas('guruMapel', fn ($q) => $q->where('guru_id', $guru->id))
            ->when($activePeriodId, fn ($q) => $q->where('academic_period_id', $activePeriodId))
            ->get()
            ->filter(fn ($p) => $p->guruMapel?->mapel && $p->kelas)
            ->sortBy(fn ($p) => $p->kelas->nama_kelas)
            ->values();

        if ($semuaPengampu->isEmpty()) {
            $this->command?->error("Data pengampu_kelas untuk {$guru->nama} tidak ditemukan.");
            return;
        }

        $pengampuPerMapel = $semuaPengampu->groupBy(fn ($p) => $p->guruMapel->mapel->nama_mapel);
        $now = Carbon::now();
        $ringkasanOutput = [];

        DB::transaction(function () use ($semuaPengampu, $pengampuPerMapel, $activePeriodId, $now, &$ringkasanOutput) {
            // Bersihkan seluruh ujian lama milik guru ini (menghapus UH/Evaluasi/Kuis lama agar murni UTS & UAS)
            $this->bersihkanUjianGuru($semuaPengampu->pluck('id'));

            $menjawabBatch = [];
            $nilaiBatch = [];

            foreach ($pengampuPerMapel as $namaMapel => $itemsPengampu) {
                $kelasPengampu = $itemsPengampu->sortBy(fn ($p) => $p->kelas->nama_kelas)->values();
                $konfig = $this->konfigurasiMapel($namaMapel);
                $kode = $konfig['kode'];

                // Generate 2 diagram PNG khusus per mapel (1 untuk UTS, 1 untuk UAS)
                $gambarUts = $this->siapkanGambarSoal(
                    "uts-{$kode}",
                    $konfig['diagram_uts_judul'],
                    $konfig['diagram_uts_lines']
                );
                $gambarUas = $this->siapkanGambarSoal(
                    "uas-{$kode}",
                    $konfig['diagram_uas_judul'],
                    $konfig['diagram_uas_lines']
                );

                $templateSoalUts = $this->templateSoalUts($kode, $gambarUts);
                $templateSoalUas = $this->templateSoalUas($kode, $gambarUas);

                // Ambil daftar siswa per pengampu_kelas_id (100% siswa nyata dari SiswaSeeder)
                $siswaByPk = [];
                $totalSiswaMapel = 0;
                foreach ($kelasPengampu as $pk) {
                    $list = $this->ambilSiswaKelas($pk->kelas_id, $activePeriodId);
                    $siswaByPk[$pk->id] = $list;
                    $totalSiswaMapel += $list->count();
                }

                // =============================================================
                // A. UTS GANJIL (STATUS: COMPLETED — 100% SISWA DI SEMUA KELAS TERISI)
                // =============================================================
                $grupUts = (string) Str::uuid();
                $grupRemidi = (string) Str::uuid();
                $grupSusulan = (string) Str::uuid();

                $utsMulai = Carbon::create(2026, 10, 12, 7, 30, 0);
                $utsDeadline = Carbon::create(2026, 10, 16, 16, 0, 0);

                foreach ($kelasPengampu as $kIdx => $pk) {
                    $nomorSesiUts = $this->tentukanNomorSesi($kIdx, $kelasPengampu->count());
                    $waktuMulaiSesiUts = match ($nomorSesiUts) {
                        1 => Carbon::create(2026, 10, 12, 8, 0, 0),
                        2 => Carbon::create(2026, 10, 13, 9, 30, 0),
                        default => Carbon::create(2026, 10, 14, 10, 0, 0),
                    };

                    $ujianUts = Ujian::create([
                        'id_grup_ujian'     => $grupUts,
                        'judul'             => "UTS Ganjil {$namaMapel}",
                        'kisi_kisi'         => $konfig['kisi_uts'],
                        'pengampu_kelas_id' => $pk->id,
                        'sesi'              => $nomorSesiUts,
                        'durasi_menit'      => 90,
                        'kkm'               => 75.00,
                        'tampilkan_nilai'   => true,
                        'waktu_mulai'       => $utsMulai,
                        'waktu_mulai_sesi'  => $waktuMulaiSesiUts,
                        'deadline'          => $utsDeadline,
                        'status'            => 'completed',
                        'is_archived'       => false,
                        'jenis_ujian'       => 'reguler',
                        'parent_ujian_id'   => null,
                        'kebijakan_remidi'  => null,
                        'peserta_khusus'    => null,
                        'token'             => "S{$nomorSesiUts}-{$kode}T",
                        'unlock_code'       => "{$kode}100",
                        'dipublikasi_at'    => $utsMulai->copy()->subMinutes(15),
                    ]);

                    $soalsUts = $this->buatSoals($ujianUts, $templateSoalUts);
                    $daftarSiswa = $siswaByPk[$pk->id];

                    $pesertaRemidi = [];
                    $pesertaSusulan = [];

                    foreach ($daftarSiswa as $sIdx => $siswa) {
                        $waktuStart = $waktuMulaiSesiUts->copy()->addMinutes(($sIdx % 6) + 1);
                        $durasiDetik = 2400 + (($sIdx % 10) * 180);
                        $waktuEnd = $waktuStart->copy()->addSeconds($durasiDetik);

                        // Pemetaan skenario terukur pada 7 siswa teratas + variasi alami untuk siswa lainnya
                        if ($sIdx === 0) {
                            // 1) Tuntas Sempurna (95)
                            $this->seedPengerjaanUts(
                                $ujianUts, $soalsUts, $siswa, 'tuntas_95',
                                $waktuStart, $waktuEnd, $durasiDetik, 0, 0, null,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                        } elseif ($sIdx === 1) {
                            // 2) Tuntas melalui UTS Remidi -> Nilai Awal 55, Nilai Akhir sesuai kebijakan, kode (R) di Leger
                            $nilaiRemidi = 85.0;
                            $nilaiFinal = $this->hitungNilaiKebijakanRemidi($konfig['kebijakan_remidi'], 55.0, $nilaiRemidi, 75.0);
                            $this->seedPengerjaanUts(
                                $ujianUts, $soalsUts, $siswa, 'remidi_55',
                                $waktuStart, $waktuEnd, $durasiDetik, 0, 1, $nilaiFinal,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                            $pesertaRemidi[] = ['siswa' => $siswa, 'nilai_remidi' => $nilaiRemidi];
                        } elseif ($sIdx === 2) {
                            // 3) Di Bawah KKM / Remidi Aktif (50) -> Siap demo tombol "Buat Remidi"
                            $this->seedPengerjaanUts(
                                $ujianUts, $soalsUts, $siswa, 'remidi_50',
                                $waktuStart, $waktuEnd, $durasiDetik, 0, 0, null,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                        } elseif ($sIdx === 3) {
                            // 4) Menunggu Koreksi Essay (PG 60, Essay sudah dijawab, skor_essay = NULL) -> Siap demo SpeedGrader
                            $this->seedPengerjaanUts(
                                $ujianUts, $soalsUts, $siswa, 'menunggu_essay',
                                $waktuStart, $waktuEnd, $durasiDetik, 0, 0, null,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                        } elseif ($sIdx === 4 && $kode === 'INF') {
                            // 5) Khusus Informatika: Tuntas via UTS Susulan -> Nilai 85, muncul kode (S) di Leger
                            $this->seedPengerjaanUts(
                                $ujianUts, $soalsUts, $siswa, 'tuntas_85',
                                Carbon::create(2026, 10, 19, 8, 5, 0),
                                Carbon::create(2026, 10, 19, 8, 52, 0),
                                2820, 0, 0, null,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                            $pesertaSusulan[] = ['siswa' => $siswa];
                        } elseif ($sIdx === 5) {
                            // 6) Tuntas + 2x Pelanggaran Anti-Curang (85)
                            $this->seedPengerjaanUts(
                                $ujianUts, $soalsUts, $siswa, 'tuntas_85',
                                $waktuStart, $waktuEnd, $durasiDetik, 2, 0, null,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                        } elseif ($sIdx === 6) {
                            // 7) Di Bawah KKM ke-2 (55) -> agar daftar kandidat Remidi di Rekap tidak hanya 1 orang
                            $this->seedPengerjaanUts(
                                $ujianUts, $soalsUts, $siswa, 'remidi_55',
                                $waktuStart, $waktuEnd, $durasiDetik, 1, 0, null,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                        } elseif ($sIdx === 7 && $kIdx === 0) {
                            // 8) Siswa ke-2 Menunggu Koreksi Essay di kelas pertama (biar koreksi massal terasa nyata)
                            $this->seedPengerjaanUts(
                                $ujianUts, $soalsUts, $siswa, 'menunggu_essay',
                                $waktuStart, $waktuEnd, $durasiDetik, 0, 0, null,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                        } elseif ($sIdx % 9 === 0) {
                            // Sebagian siswa tambahan ikut Remidi (R) agar Leger kaya variasi
                            $nilaiRemidi = 80.0;
                            $nilaiFinal = $this->hitungNilaiKebijakanRemidi($konfig['kebijakan_remidi'], 50.0, $nilaiRemidi, 75.0);
                            $this->seedPengerjaanUts(
                                $ujianUts, $soalsUts, $siswa, 'remidi_50',
                                $waktuStart, $waktuEnd, $durasiDetik, 0, 1, $nilaiFinal,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                            $pesertaRemidi[] = ['siswa' => $siswa, 'nilai_remidi' => $nilaiRemidi];
                        } else {
                            // Sisa seluruh siswa: Tuntas bervariasi (75, 80, 85, 90, 95) — 100% terisi!
                            $polaTuntas = ['tuntas_90', 'tuntas_85', 'tuntas_80', 'tuntas_75', 'tuntas_95'][$sIdx % 5];
                            $pelanggaran = ($sIdx % 11 === 0) ? 1 : 0;
                            $this->seedPengerjaanUts(
                                $ujianUts, $soalsUts, $siswa, $polaTuntas,
                                $waktuStart, $waktuEnd, $durasiDetik, $pelanggaran, 0, null,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                        }
                    }

                    // Buat Ujian Anak: UTS Remidi (terhubung ke parent_ujian_id & peserta_khusus)
                    if (!empty($pesertaRemidi)) {
                        $ujianRemidi = Ujian::create([
                            'id_grup_ujian'     => $grupRemidi,
                            'judul'             => "UTS Remidi {$namaMapel}",
                            'kisi_kisi'         => "Program perbaikan nilai UTS Ganjil {$namaMapel} (Kebijakan: {$konfig['kebijakan_remidi']}).",
                            'pengampu_kelas_id' => $pk->id,
                            'sesi'              => 1,
                            'durasi_menit'      => 60,
                            'kkm'               => 75.00,
                            'tampilkan_nilai'   => true,
                            'waktu_mulai'       => Carbon::create(2026, 10, 20, 13, 0, 0),
                            'waktu_mulai_sesi'  => Carbon::create(2026, 10, 20, 13, 0, 0),
                            'deadline'          => Carbon::create(2026, 10, 20, 16, 0, 0),
                            'status'            => 'completed',
                            'is_archived'       => false,
                            'jenis_ujian'       => 'remidi',
                            'parent_ujian_id'   => $ujianUts->id,
                            'kebijakan_remidi'  => $konfig['kebijakan_remidi'],
                            'peserta_khusus'    => array_values(array_map(fn ($x) => $x['siswa']->id, $pesertaRemidi)),
                            'token'             => "S1-R{$kode}",
                            'unlock_code'       => "R{$kode}99",
                            'dipublikasi_at'    => Carbon::create(2026, 10, 20, 12, 45, 0),
                        ]);

                        $soalsRemidi = $this->buatSoals($ujianRemidi, $templateSoalUts);
                        foreach ($pesertaRemidi as $rIdx => $rItem) {
                            $polaRemidi = ($rItem['nilai_remidi'] >= 85) ? 'tuntas_85' : 'tuntas_80';
                            $this->seedPengerjaanUts(
                                $ujianRemidi, $soalsRemidi, $rItem['siswa'], $polaRemidi,
                                Carbon::create(2026, 10, 20, 13, 2 + $rIdx, 0),
                                Carbon::create(2026, 10, 20, 13, 42 + $rIdx, 0),
                                2400, 0, 0, null,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                        }
                    }

                    // Buat Ujian Anak: UTS Susulan (khusus Informatika, memunculkan kode (S) di Leger)
                    if (!empty($pesertaSusulan)) {
                        $ujianSusulan = Ujian::create([
                            'id_grup_ujian'     => $grupSusulan,
                            'judul'             => "UTS Susulan {$namaMapel}",
                            'kisi_kisi'         => "Pelaksanaan ujian susulan UTS Ganjil {$namaMapel} bagi peserta berhalangan hadir.",
                            'pengampu_kelas_id' => $pk->id,
                            'sesi'              => 1,
                            'durasi_menit'      => 90,
                            'kkm'               => 75.00,
                            'tampilkan_nilai'   => true,
                            'waktu_mulai'       => Carbon::create(2026, 10, 19, 8, 0, 0),
                            'waktu_mulai_sesi'  => Carbon::create(2026, 10, 19, 8, 0, 0),
                            'deadline'          => Carbon::create(2026, 10, 19, 15, 0, 0),
                            'status'            => 'completed',
                            'is_archived'       => false,
                            'jenis_ujian'       => 'susulan',
                            'parent_ujian_id'   => $ujianUts->id,
                            'kebijakan_remidi'  => null,
                            'peserta_khusus'    => array_values(array_map(fn ($x) => $x['siswa']->id, $pesertaSusulan)),
                            'token'             => "S1-S{$kode}",
                            'unlock_code'       => "S{$kode}88",
                            'dipublikasi_at'    => Carbon::create(2026, 10, 19, 7, 45, 0),
                        ]);

                        $soalsSusulan = $this->buatSoals($ujianSusulan, $templateSoalUts);
                        foreach ($pesertaSusulan as $sItem) {
                            $this->seedPengerjaanUts(
                                $ujianSusulan, $soalsSusulan, $sItem['siswa'], 'tuntas_85',
                                Carbon::create(2026, 10, 19, 8, 5, 0),
                                Carbon::create(2026, 10, 19, 8, 52, 0),
                                2820, 0, 0, null,
                                $konfig, $menjawabBatch, $nilaiBatch, $now
                            );
                        }
                    }
                }

                // =============================================================
                // B. UAS GANJIL (3 STATUS BERBEDA DI 3 MAPEL UNTUK DEMO FULL FITUR)
                // =============================================================
                $grupUas = (string) Str::uuid();

                if ($kode === 'INF') {
                    // 1) INFORMATIKA: UAS DIPUBLIKASI / LIVE — Siap Testing Jumat, 4 Desember 2026 (13.00 - 17.00 WIB)
                    //    Periode publikasi: 2 Des 2026 07:00 s.d. 7 Des 2026 17:00 (status tetap 'published')
                    //    Sesi 1 (9A, 9B): Jumat 4 Des 2026 13:00 - 17:00 WIB (durasi 240 menit)
                    //    Sesi 2 (9C, 9D): Sabtu 5 Des 2026 08:00 - 12:00 WIB (lintas hari)
                    //    Sesi 3 (9E)    : Senin 7 Des 2026 08:00 - 12:00 WIB (lintas hari)
                    $uasMulai = Carbon::create(2026, 12, 2, 7, 0, 0);
                    $uasDeadline = Carbon::create(2026, 12, 7, 17, 0, 0);

                    foreach ($kelasPengampu as $kIdx => $pk) {
                        $nomorSesi = $this->tentukanNomorSesi($kIdx, $kelasPengampu->count());
                        $mulaiSesi = match ($nomorSesi) {
                            1 => Carbon::create(2026, 12, 4, 13, 0, 0),
                            2 => Carbon::create(2026, 12, 5, 8, 0, 0),
                            default => Carbon::create(2026, 12, 7, 8, 0, 0),
                        };

                        $ujianUas = Ujian::create([
                            'id_grup_ujian'     => $grupUas,
                            'judul'             => "UAS Ganjil {$namaMapel}",
                            'kisi_kisi'         => $konfig['kisi_uas'],
                            'pengampu_kelas_id' => $pk->id,
                            'sesi'              => $nomorSesi,
                            'durasi_menit'      => 240,
                            'kkm'               => 75.00,
                            'tampilkan_nilai'   => true,
                            'waktu_mulai'       => $uasMulai,
                            'waktu_mulai_sesi'  => $mulaiSesi,
                            'deadline'          => $uasDeadline,
                            'status'            => 'published',
                            'is_archived'       => false,
                            'jenis_ujian'       => 'reguler',
                            'parent_ujian_id'   => null,
                            'kebijakan_remidi'  => null,
                            'peserta_khusus'    => null,
                            'token'             => "S{$nomorSesi}-INF9",
                            'unlock_code'       => 'INF999',
                            'dipublikasi_at'    => $uasMulai,
                        ]);

                        $soalsUas = $this->buatSoals($ujianUas, $templateSoalUas);

                        // Isi data Monitoring Live untuk seluruh peserta Sesi 1 (9A & 9B)
                        // Siswa urutan #0 di 9A (2425 ADINDA) & 9B (2457 ADITYA) sengaja belum masuk agar siap demo CBT Mobile di HP!
                        if ($nomorSesi === 1) {
                            $daftarSiswaSesi1 = $siswaByPk[$pk->id];

                            foreach ($daftarSiswaSesi1 as $sIdx => $siswa) {
                                if ($sIdx === 0) {
                                    continue; // Akun demo langsung di HP Flutter (belum kerjakan)
                                }

                                $startLive = Carbon::create(2026, 12, 4, 13, 2 + ($sIdx % 10), 0);

                                if ($sIdx === 1 || $sIdx === 2) {
                                    // Status TERKUNCI (3x pelanggaran, progres 3/5 soal) -> siap demo "Buka Kunci"
                                    SeleksiUjian::create([
                                        'ujian_id'          => $ujianUas->id,
                                        'siswa_id'          => $siswa->id,
                                        'nilai_awal'        => 0,
                                        'nilai_akhir'       => 0,
                                        'jumlah_remidi'     => 0,
                                        'waktu_mulai'       => $startLive,
                                        'waktu_selesai'     => null,
                                        'status'            => 'terkunci',
                                        'pelanggaran_count' => 3,
                                    ]);
                                    $this->tambahJawab($menjawabBatch, $soalsUas[0], $siswa->id, 'b', true, 10, null, null, $now);
                                    $this->tambahJawab($menjawabBatch, $soalsUas[1], $siswa->id, 'c', true, 20, null, null, $now);
                                    $this->tambahJawab($menjawabBatch, $soalsUas[2], $siswa->id, 'a,c', true, 20, null, null, $now);
                                } elseif ($sIdx >= 3 && $sIdx <= 12) {
                                    // Status SEDANG MENGERJAKAN (progres 2/5 s.d. 4/5 soal) -> siap demo "Tarik Paksa"
                                    $pel = ($sIdx % 4 === 0) ? 2 : (($sIdx % 3 === 0) ? 1 : 0);
                                    SeleksiUjian::create([
                                        'ujian_id'          => $ujianUas->id,
                                        'siswa_id'          => $siswa->id,
                                        'nilai_awal'        => 0,
                                        'nilai_akhir'       => 0,
                                        'jumlah_remidi'     => 0,
                                        'waktu_mulai'       => $startLive,
                                        'waktu_selesai'     => null,
                                        'status'            => 'sedang_mengerjakan',
                                        'pelanggaran_count' => $pel,
                                    ]);
                                    $this->tambahJawab($menjawabBatch, $soalsUas[0], $siswa->id, 'b', true, 10, null, null, $now);
                                    $this->tambahJawab($menjawabBatch, $soalsUas[1], $siswa->id, 'c', true, 20, null, null, $now);
                                    if ($sIdx >= 6) {
                                        $this->tambahJawab($menjawabBatch, $soalsUas[2], $siswa->id, 'a,c', true, 20, null, null, $now);
                                    }
                                    if ($sIdx >= 10) {
                                        $this->tambahJawab($menjawabBatch, $soalsUas[3], $siswa->id, 'd', true, 20, null, null, $now);
                                    }
                                } else {
                                    // Status SELESAI (5/5 soal terjawab, siap demo "Buka Kembali" & sudah tampil di Leger)
                                    $polaLive = ['tuntas_90', 'tuntas_85', 'tuntas_80', 'tuntas_95', 'remidi_55'][$sIdx % 5];
                                    $pel = ($sIdx === 13) ? 1 : 0;
                                    $this->seedPengerjaanUts(
                                        $ujianUas, $soalsUas, $siswa, $polaLive,
                                        $startLive,
                                        $startLive->copy()->addMinutes(42),
                                        2520, $pel, 0, null,
                                        $konfig, $menjawabBatch, $nilaiBatch, $now
                                    );
                                }
                            }
                        }
                    }
                } elseif ($kode === 'BTA') {
                    // 2) BTA: UAS TERJADWAL (Periode 1 minggu: Senin 7 Des - Jumat 11 Des 2026, 2 sesi lintas hari)
                    $uasMulai = Carbon::create(2026, 12, 7, 7, 30, 0);
                    $uasDeadline = Carbon::create(2026, 12, 11, 16, 0, 0);

                    foreach ($kelasPengampu as $kIdx => $pk) {
                        $nomorSesi = ($kIdx < 2) ? 1 : 2;
                        $mulaiSesi = $nomorSesi === 1
                            ? Carbon::create(2026, 12, 8, 8, 0, 0)   // Selasa 08:00 (8B, 8C)
                            : Carbon::create(2026, 12, 10, 10, 0, 0); // Kamis 10:00 (8D, 8E)

                        $ujianUas = Ujian::create([
                            'id_grup_ujian'     => $grupUas,
                            'judul'             => "UAS Ganjil {$namaMapel}",
                            'kisi_kisi'         => $konfig['kisi_uas'],
                            'pengampu_kelas_id' => $pk->id,
                            'sesi'              => $nomorSesi,
                            'durasi_menit'      => 90,
                            'kkm'               => 75.00,
                            'tampilkan_nilai'   => true,
                            'waktu_mulai'       => $uasMulai,
                            'waktu_mulai_sesi'  => $mulaiSesi,
                            'deadline'          => $uasDeadline,
                            'status'            => 'scheduled',
                            'is_archived'       => false,
                            'jenis_ujian'       => 'reguler',
                            'parent_ujian_id'   => null,
                            'kebijakan_remidi'  => null,
                            'peserta_khusus'    => null,
                            'token'             => "S{$nomorSesi}-BTA8",
                            'unlock_code'       => 'BTA999',
                            'dipublikasi_at'    => null,
                        ]);

                        $this->buatSoals($ujianUas, $templateSoalUas);
                    }
                } else {
                    // 3) PRAKARYA: UAS DRAFT (5 soal siap pakai -> demo Modal Publikasi, Edit Penuh, & Duplikasi)
                    foreach ($kelasPengampu as $pk) {
                        $ujianUas = Ujian::create([
                            'id_grup_ujian'     => $grupUas,
                            'judul'             => "UAS Ganjil {$namaMapel}",
                            'kisi_kisi'         => $konfig['kisi_uas'],
                            'pengampu_kelas_id' => $pk->id,
                            'sesi'              => 1,
                            'durasi_menit'      => 90,
                            'kkm'               => 75.00,
                            'tampilkan_nilai'   => true,
                            'waktu_mulai'       => null,
                            'waktu_mulai_sesi'  => null,
                            'deadline'          => null,
                            'status'            => 'draft',
                            'is_archived'       => false,
                            'jenis_ujian'       => 'reguler',
                            'parent_ujian_id'   => null,
                            'kebijakan_remidi'  => null,
                            'peserta_khusus'    => null,
                            'token'             => 'S1-PRK8',
                            'unlock_code'       => 'PRK999',
                            'dipublikasi_at'    => null,
                        ]);

                        $this->buatSoals($ujianUas, $templateSoalUas);
                    }
                }

                $ringkasanOutput[] = "{$namaMapel} (" . $kelasPengampu->pluck('kelas.nama_kelas')->implode(', ') . " — {$totalSiswaMapel} siswa)";
            }

            // Bulk insert agar proses seeding cepat & atomik
            foreach (array_chunk($menjawabBatch, 300) as $chunk) {
                Menjawab::insert($chunk);
            }
            foreach (array_chunk($nilaiBatch, 300) as $chunk) {
                Nilai::insert($chunk);
            }
        });

        $this->command?->info("UjianSeeder selesai untuk {$guru->nama}: " . implode(' | ', $ringkasanOutput));
    }

    /**
     * Menghapus ujian lama milik pengampu kelas guru ini secara aman terhadap FK parent_ujian_id.
     */
    private function bersihkanUjianGuru(Collection $pengampuKelasIds): void
    {
        $existingIds = Ujian::whereIn('pengampu_kelas_id', $pengampuKelasIds)->pluck('id');
        if ($existingIds->isEmpty()) {
            return;
        }

        $soalIds = Soal::whereIn('ujian_id', $existingIds)->pluck('id');
        $seleksiIds = SeleksiUjian::whereIn('ujian_id', $existingIds)->pluck('id');

        Nilai::whereIn('seleksi_ujian_id', $seleksiIds)->delete();
        Menjawab::whereIn('soal_id', $soalIds)->delete();
        SeleksiUjian::whereIn('id', $seleksiIds)->delete();
        Soal::whereIn('id', $soalIds)->delete();

        // Putuskan relasi parent_ujian_id terlebih dahulu sebelum menghapus baris ujians
        Ujian::whereIn('id', $existingIds)->update(['parent_ujian_id' => null]);
        Ujian::whereIn('id', $existingIds)->delete();
    }

    private function tentukanNomorSesi(int $indexKelas, int $totalKelas): int
    {
        if ($totalKelas <= 2) {
            return $indexKelas + 1;
        }
        if ($indexKelas < 2) {
            return 1; // Kelas 1 & 2 -> Sesi 1
        }
        if ($indexKelas < 4) {
            return 2; // Kelas 3 & 4 -> Sesi 2
        }
        return 3; // Kelas 5 -> Sesi 3
    }

    private function hitungNilaiKebijakanRemidi(string $kebijakan, float $nilaiAwal, float $nilaiRemidi, float $kkm): float
    {
        return match ($kebijakan) {
            'terbaik'   => max($nilaiAwal, $nilaiRemidi),
            'rata_rata' => round(($nilaiAwal + $nilaiRemidi) / 2, 2),
            default     => min($kkm, max($nilaiAwal, $nilaiRemidi)), // 'kkm'
        };
    }

    /**
     * Mencatat 1 pengerjaan lengkap (SeleksiUjian + 5 Menjawab + Nilai) yang presisi secara matematis.
     * Bobot 5 soal: [10, 20, 20, 20, 30] = 100.
     */
    private function seedPengerjaanUts(
        Ujian $ujian,
        array $soals,
        Siswa $siswa,
        string $pola,
        Carbon $waktuMulai,
        Carbon $waktuSelesai,
        int $durasiDetik,
        int $pelanggaranCount,
        int $jumlahRemidi,
        ?float $overrideNilaiAkhir,
        array $konfig,
        array &$menjawabBatch,
        array &$nilaiBatch,
        Carbon $now
    ): void {
        // Definisi jawaban PG + skor essay agar kalkulasi otomatis di UjianController::rekap() cocok 100%
        $spec = match ($pola) {
            'tuntas_95' => [
                'pg' => [['b', true, 10], ['c', true, 20], ['a,c', true, 20], ['d', true, 20]],
                'essay_teks' => $konfig['essay_bagus'], 'skor_essay' => 25.0, 'catatan' => 'Sangat baik, penjelasan runtut dan lengkap.', 'nilai_awal' => 95.0,
            ],
            'tuntas_90' => [
                'pg' => [['b', true, 10], ['c', true, 20], ['a,c', true, 20], ['d', true, 20]],
                'essay_teks' => $konfig['essay_bagus'], 'skor_essay' => 20.0, 'catatan' => 'Jawaban benar dan jelas.', 'nilai_awal' => 90.0,
            ],
            'tuntas_85' => [
                'pg' => [['b', true, 10], ['c', true, 20], ['a', false, 10], ['d', true, 20]],
                'essay_teks' => $konfig['essay_bagus'], 'skor_essay' => 25.0, 'catatan' => 'Uraian sangat tepat dan sesuai rubrik.', 'nilai_awal' => 85.0,
            ],
            'tuntas_80' => [
                'pg' => [['b', true, 10], ['c', true, 20], ['a', false, 10], ['d', true, 20]],
                'essay_teks' => $konfig['essay_cukup'], 'skor_essay' => 20.0, 'catatan' => 'Cukup baik, tambahkan contoh penerapan.', 'nilai_awal' => 80.0,
            ],
            'tuntas_75' => [
                'pg' => [['a', false, 0], ['c', true, 20], ['a,c', true, 20], ['d', true, 20]],
                'essay_teks' => $konfig['essay_cukup'], 'skor_essay' => 15.0, 'catatan' => 'Sudah memenuhi KKM.', 'nilai_awal' => 75.0,
            ],
            'remidi_55' => [
                'pg' => [['b', true, 10], ['a', false, 0], ['a', false, 10], ['d', true, 20]],
                'essay_teks' => $konfig['essay_kurang'], 'skor_essay' => 15.0, 'catatan' => 'Masih perlu mengulang pemahaman konsep utama.', 'nilai_awal' => 55.0,
            ],
            'remidi_50' => [
                'pg' => [['b', true, 10], ['a', false, 0], ['b,d', false, 0], ['d', true, 20]],
                'essay_teks' => $konfig['essay_cukup'], 'skor_essay' => 20.0, 'catatan' => 'Perlu latihan lagi pada soal pilihan ganda.', 'nilai_awal' => 50.0,
            ],
            'menunggu_essay' => [
                'pg' => [['a', false, 0], ['c', true, 20], ['a,c', true, 20], ['d', true, 20]],
                'essay_teks' => $konfig['essay_bagus'], 'skor_essay' => null, 'catatan' => null, 'nilai_awal' => 60.0,
            ],
            default => [
                'pg' => [['b', true, 10], ['c', true, 20], ['a,c', true, 20], ['d', true, 20]],
                'essay_teks' => $konfig['essay_cukup'], 'skor_essay' => 15.0, 'catatan' => 'Baik.', 'nilai_awal' => 85.0,
            ],
        };

        $nilaiAkhir = $overrideNilaiAkhir ?? $spec['nilai_awal'];

        $sesi = SeleksiUjian::create([
            'ujian_id'          => $ujian->id,
            'siswa_id'          => $siswa->id,
            'nilai_awal'        => $spec['nilai_awal'],
            'nilai_akhir'       => $nilaiAkhir,
            'jumlah_remidi'     => $jumlahRemidi,
            'waktu_mulai'       => $waktuMulai,
            'waktu_selesai'     => $waktuSelesai,
            'status'            => 'selesai',
            'pelanggaran_count' => $pelanggaranCount,
        ]);

        // Simpan 4 jawaban PG (Soal 1-4)
        for ($i = 0; $i < 4; $i++) {
            [$jwb, $benar, $poin] = $spec['pg'][$i];
            $this->tambahJawab($menjawabBatch, $soals[$i], $siswa->id, $jwb, $benar, (float) $poin, null, null, $now);
        }

        // Simpan jawaban Essay (Soal 5)
        $skorEssay = $spec['skor_essay'];
        $essayBenar = $skorEssay !== null && $skorEssay >= 15.0;
        $this->tambahJawab(
            $menjawabBatch,
            $soals[4],
            $siswa->id,
            $spec['essay_teks'],
            $essayBenar,
            $skorEssay ?? 0.0,
            $skorEssay,
            $spec['catatan'],
            $now
        );

        $this->tambahNilai($nilaiBatch, $sesi->id, $siswa->id, $nilaiAkhir, $durasiDetik, $now);
    }

    private function ambilSiswaKelas(int $kelasId, ?int $activePeriodId): Collection
    {
        return AnggotaKelas::with('siswa')
            ->where('kelas_id', $kelasId)
            ->when($activePeriodId, fn ($q) => $q->where('academic_period_id', $activePeriodId))
            ->orderBy('id')
            ->get()
            ->pluck('siswa')
            ->filter()
            ->values();
    }

    /**
     * Konfigurasi metadata, kisi-kisi, diagram, dan jawaban esai per mata pelajaran.
     */
    private function konfigurasiMapel(string $namaMapel): array
    {
        $lower = strtolower($namaMapel);

        if (str_contains($lower, 'informatika')) {
            return [
                'kode'              => 'INF',
                'kebijakan_remidi'  => 'kkm',
                'kisi_uts'          => "1. Berpikir komputasional (dekomposisi, abstraksi, algoritma).\n2. Membaca diagram alur (flowchart) percabangan.\n3. Perangkat keras, perangkat lunak, dan pengolah data.",
                'kisi_uas'          => "1. Sistem komputer, jaringan lokal (LAN), dan keamanan digital.\n2. Konversi sistem bilangan biner ke desimal.\n3. Struktur data, etika digital, dan pemecahan masalah komputasi.",
                'diagram_uts_judul' => 'Flowchart Penentuan Kelulusan Siswa (UTS Informatika)',
                'diagram_uts_lines' => ['[ MULAI ]', 'Input Nilai = 82', 'Cek Kondisi: Nilai >= 75 ?', 'YA -> Output "TUNTAS"   |   TIDAK -> Output "REMIDI"'],
                'diagram_uas_judul' => 'Topologi Jaringan Laboratorium Sekolah (UAS Informatika)',
                'diagram_uas_lines' => ['[ INTERNET / ISP ]', 'Router Sekolah (Gateway 192.168.1.1)', 'Switch Utama Lab Komputer (24 Port)', 'PC Guru + 20 PC Siswa (Terhubung dalam 1 LAN)'],
                'essay_bagus'       => 'Perangkat keras (hardware) adalah komponen fisik komputer seperti CPU, keyboard, dan monitor, sedangkan perangkat lunak (software) adalah program pengatur kerja hardware seperti sistem operasi Windows dan browser.',
                'essay_cukup'       => 'Hardware adalah bagian fisik komputer yang bisa disentuh seperti mouse dan monitor, sedangkan software adalah program seperti aplikasi pengolah kata.',
                'essay_kurang'      => 'Hardware adalah alat komputer dan software adalah aplikasi di dalamnya.',
            ];
        }

        if (str_contains($lower, 'bta')) {
            return [
                'kode'              => 'BTA',
                'kebijakan_remidi'  => 'terbaik',
                'kisi_uts'          => "1. Hukum bacaan Nun Sukun dan Tanwin (Izhar, Idgham, Iqlab, Ikhfa).\n2. Identifikasi huruf-huruf tajwid pada ayat Al-Quran.\n3. Membedakan bacaan dengung (ghunnah) dan jelas.",
                'kisi_uas'          => "1. Hukum bacaan Mim Sukun (Ikhfa Syafawi, Idgham Mimi, Izhar Syafawi).\n2. Hukum bacaan Qalqalah Sugra dan Qalqalah Kubra.\n3. Kaidah bacaan Mad Thabi'i dan tanda waqaf.",
                'diagram_uts_judul' => 'Bagan Hukum Nun Sukun & Tanwin (UTS BTA)',
                'diagram_uts_lines' => ['NUN SUKUN / TANWIN', '1. Izhar (Dibaca Jelas)   |   2. Idgham (Melebur)', '3. Iqlab (Huruf Tunggal: Ba -> Berubah Mim)', '4. Ikhfa Haqiqi (Dibaca Samar 2 Harakat)'],
                'diagram_uas_judul' => 'Bagan Hukum Mim Sukun (UAS BTA)',
                'diagram_uas_lines' => ['MIM SUKUN BERTEMU HURUF HIJAIYAH', '1. Bertemu Ba  -> Ikhfa Syafawi (Samar di Bibir)', '2. Bertemu Mim -> Idgham Mimi (Melebur Dengung)', '3. Huruf Lain  -> Izhar Syafawi (Dibaca Jelas)'],
                'essay_bagus'       => 'Idgham Bighunnah dibaca melebur disertai dengung selama 2 harakat apabila bertemu huruf Ya, Nun, Mim, atau Wau. Sedangkan Idgham Bilaghunnah dibaca melebur tanpa dengung apabila bertemu huruf Lam atau Ra.',
                'essay_cukup'       => 'Idgham Bighunnah dibaca masuk dengan dengung (huruf Ya, Nun, Mim, Wau), sedangkan Bilaghunnah masuk tanpa dengung (Lam, Ra).',
                'essay_kurang'      => 'Idgham Bighunnah dibaca dengung dan Bilaghunnah tidak dibaca dengung.',
            ];
        }

        // Prakarya
        return [
            'kode'              => 'PRK',
            'kebijakan_remidi'  => 'rata_rata',
            'kisi_uts'          => "1. Prinsip 3R (Reduce, Reuse, Recycle) dalam kerajinan.\n2. Jenis bahan lunak alami dan buatan.\n3. Tahapan perancangan, produksi, dan pengemasan produk.",
            'kisi_uas'          => "1. Pengolahan bahan pangan serealia, kacang-kacangan, dan umbi.\n2. Teknik pengolahan pangan panas basah dan panas kering.\n3. Rekayasa alat penjernih air sederhana dan evaluasi produk.",
            'diagram_uts_judul' => 'Tahapan Pembuatan Karya Kerajinan (UTS Prakarya)',
            'diagram_uts_lines' => ['1. Perencanaan (Identifikasi Ide & Sketsa Desain)', '2. Persiapan Alat dan Bahan Lunak', '3. Pelaksanaan / Proses Pembuatan Karya', '4. Finishing, Pengemasan Produk & Evaluasi'],
            'diagram_uas_judul' => 'Susunan Lapisan Alat Penjernih Air (UAS Prakarya)',
            'diagram_uas_lines' => ['Lapisan Atas: Air Keruh Masuk', 'Lapisan 1 & 2: Kerikil & Pasir Silika (Saring Kotoran)', 'Lapisan 3: Arang Aktif (Serap Bau & Warna)', 'Lapisan Bawah: Ijuk / Spons -> Air Jernih Keluar'],
            'essay_bagus'       => 'Empat tahapan utama adalah perencanaan ide dan sketsa, persiapan alat bahan, pelaksanaan pembuatan karya, serta finishing dan evaluasi. Kemasan berfungsi melindungi produk dari kerusakan, menjaga kebersihan, dan meningkatkan nilai estetika.',
            'essay_cukup'       => 'Tahapannya yaitu merencanakan desain, menyiapkan bahan, membuat karya, lalu finishing. Kemasan berguna melindungi barang dan memperindah tampilan.',
            'essay_kurang'      => 'Membuat desain dulu, menyiapkan bahan, membuat kerajinan, lalu dibungkus.',
        ];
    }

    /**
     * Bank 5 Soal UTS per Mapel — Bobot [10, 20, 20, 20, 30] = 100 | Kunci PG konsisten: b, c, [a,c], d.
     */
    private function templateSoalUts(string $kode, string $gambarPath): array
    {
        if ($kode === 'INF') {
            return [
                [
                    'urutan' => 1, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 1, 'bobot' => 10,
                    'pertanyaan' => 'Urutan langkah-langkah logis yang disusun secara sistematis untuk menyelesaikan masalah komputasi disebut ...',
                    'pilihan' => ['Web Browser', 'Algoritma', 'Perangkat Keras', 'Topologi'], 'kunci_jawaban' => ['b'],
                ],
                [
                    'urutan' => 2, 'tipe_soal' => 'single_choice', 'gambar' => $gambarPath, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Perhatikan diagram alur (flowchart) kelulusan di atas. Jika nilai yang dimasukkan adalah 82, maka keluaran program adalah ...',
                    'pilihan' => ['REMIDI', 'ERROR', 'TUNTAS', 'TIDAK VALID'], 'kunci_jawaban' => ['c'],
                ],
                [
                    'urutan' => 3, 'tipe_soal' => 'multiple_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Pilihlah SEMUA perangkat di bawah ini yang termasuk perangkat masukan (Input Device)!',
                    'pilihan' => ['Keyboard', 'Monitor', 'Mouse', 'Printer'], 'kunci_jawaban' => ['a', 'c'],
                ],
                [
                    'urutan' => 4, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Proses memecah masalah besar dan kompleks menjadi bagian-bagian kecil yang lebih mudah diselesaikan dalam berpikir komputasional disebut ...',
                    'pilihan' => ['Abstraksi', 'Pengenalan Pola', 'Iterasi', 'Dekomposisi'], 'kunci_jawaban' => ['d'],
                ],
                [
                    'urutan' => 5, 'tipe_soal' => 'essay', 'gambar' => null, 'kesulitan' => 3, 'bobot' => 30,
                    'pertanyaan' => 'Jelaskan perbedaan antara perangkat keras (hardware) dan perangkat lunak (software) pada sistem komputer, serta berikan masing-masing dua contohnya!',
                    'pilihan' => [],
                    'kunci_jawaban' => ['Hardware: komponen fisik dapat disentuh (CPU, keyboard, monitor). Software: program/instruksi digital (Windows, browser).'],
                ],
            ];
        }

        if ($kode === 'BTA') {
            return [
                [
                    'urutan' => 1, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 1, 'bobot' => 10,
                    'pertanyaan' => 'Apabila Nun Sukun atau Tanwin bertemu huruf tenggorokan (Halqi), maka cara membacanya harus jelas dan disebut ...',
                    'pilihan' => ['Ikhfa Haqiqi', 'Izhar Halqi', 'Iqlab', 'Idgham'], 'kunci_jawaban' => ['b'],
                ],
                [
                    'urutan' => 2, 'tipe_soal' => 'single_choice', 'gambar' => $gambarPath, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Berdasarkan bagan hukum Nun Sukun dan Tanwin di atas, hukum bacaan yang hanya memiliki satu huruf yaitu huruf Ba adalah ...',
                    'pilihan' => ['Izhar', 'Idgham', 'Iqlab', 'Ikhfa'], 'kunci_jawaban' => ['c'],
                ],
                [
                    'urutan' => 3, 'tipe_soal' => 'multiple_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Pilihlah SEMUA huruf di bawah ini yang termasuk ke dalam huruf Idgham Bighunnah!',
                    'pilihan' => ['Huruf Mim', 'Huruf Lam', 'Huruf Nun', 'Huruf Ra'], 'kunci_jawaban' => ['a', 'c'],
                ],
                [
                    'urutan' => 4, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Panjang bacaan dengung (ghunnah) yang tepat ketika membaca hukum Idgham Bighunnah dan Ikhfa Haqiqi adalah ...',
                    'pilihan' => ['1 harakat', '4 harakat', '6 harakat', '2 harakat'], 'kunci_jawaban' => ['d'],
                ],
                [
                    'urutan' => 5, 'tipe_soal' => 'essay', 'gambar' => null, 'kesulitan' => 3, 'bobot' => 30,
                    'pertanyaan' => 'Jelaskan perbedaan cara membaca hukum Idgham Bighunnah dan Idgham Bilaghunnah beserta seluruh huruf-hurufnya!',
                    'pilihan' => [],
                    'kunci_jawaban' => ['Idgham Bighunnah: melebur dengan dengung 2 harakat (Ya, Nun, Mim, Wau). Idgham Bilaghunnah: melebur tanpa dengung (Lam, Ra).'],
                ],
            ];
        }

        // Prakarya UTS
        return [
            [
                'urutan' => 1, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 1, 'bobot' => 10,
                'pertanyaan' => 'Prinsip 3R yang berarti mengolah kembali limbah atau barang bekas menjadi produk kerajinan baru bernilai guna disebut ...',
                'pilihan' => ['Reduce', 'Recycle', 'Replace', 'Repair'], 'kunci_jawaban' => ['b'],
            ],
            [
                'urutan' => 2, 'tipe_soal' => 'single_choice', 'gambar' => $gambarPath, 'kesulitan' => 2, 'bobot' => 20,
                'pertanyaan' => 'Perhatikan bagan tahapan pembuatan karya di atas. Langkah yang dilakukan tepat setelah persiapan alat dan bahan adalah ...',
                'pilihan' => ['Evaluasi akhir', 'Pengemasan produk', 'Pelaksanaan atau pembuatan karya', 'Sketsa awal'], 'kunci_jawaban' => ['c'],
            ],
            [
                'urutan' => 3, 'tipe_soal' => 'multiple_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                'pertanyaan' => 'Pilihlah SEMUA contoh di bawah ini yang termasuk bahan lunak alami untuk kerajinan!',
                'pilihan' => ['Tanah liat', 'Polymer clay', 'Getah nyatu', 'Fiberglass'], 'kunci_jawaban' => ['a', 'c'],
            ],
            [
                'urutan' => 4, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                'pertanyaan' => 'Teknik pembentukan kerajinan keramik dari tanah liat dengan cara menekan-nekan menggunakan jari tangan disebut teknik ...',
                'pilihan' => ['Cetak tuang', 'Putar', 'Lempengan', 'Pijat tekan (pinch)'], 'kunci_jawaban' => ['d'],
            ],
            [
                'urutan' => 5, 'tipe_soal' => 'essay', 'gambar' => null, 'kesulitan' => 3, 'bobot' => 30,
                'pertanyaan' => 'Uraikan 4 tahapan utama dalam pembuatan sebuah produk kerajinan serta jelaskan 2 fungsi utama kemasan produk!',
                'pilihan' => [],
                'kunci_jawaban' => ['4 tahap: perencanaan, persiapan alat bahan, pelaksanaan pembuatan, finishing & evaluasi. Kemasan melindungi produk dan menambah estetika/daya tarik.'],
            ],
        ];
    }

    /**
     * Bank 5 Soal UAS per Mapel (berbeda dari UTS) — Bobot [10, 20, 20, 20, 30] = 100 | Kunci PG konsisten: b, c, [a,c], d.
     */
    private function templateSoalUas(string $kode, string $gambarPath): array
    {
        if ($kode === 'INF') {
            return [
                [
                    'urutan' => 1, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 1, 'bobot' => 10,
                    'pertanyaan' => 'Komponen utama komputer yang bertugas mengeksekusi seluruh instruksi logika dan aritmatika disebut ...',
                    'pilihan' => ['RAM', 'CPU', 'Harddisk', 'PSU'], 'kunci_jawaban' => ['b'],
                ],
                [
                    'urutan' => 2, 'tipe_soal' => 'single_choice', 'gambar' => $gambarPath, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Perhatikan topologi jaringan laboratorium sekolah di atas. Perangkat yang menghubungkan 20 PC siswa dalam satu jaringan lokal (LAN) adalah ...',
                    'pilihan' => ['Printer', 'Proyektor', 'Switch Utama', 'Scanner'], 'kunci_jawaban' => ['c'],
                ],
                [
                    'urutan' => 3, 'tipe_soal' => 'multiple_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Pilihlah SEMUA langkah keamanan digital yang tepat untuk melindungi akun pribadi di internet!',
                    'pilihan' => ['Menggunakan kata sandi kombinasi kuat', 'Membagikan kode OTP ke teman dekat', 'Mengaktifkan autentikasi dua faktor (2FA)', 'Memakai tanggal lahir sebagai sandi'], 'kunci_jawaban' => ['a', 'c'],
                ],
                [
                    'urutan' => 4, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Nilai bilangan desimal yang setara dengan bilangan biner 1010 adalah ...',
                    'pilihan' => ['8', '9', '12', '10'], 'kunci_jawaban' => ['d'],
                ],
                [
                    'urutan' => 5, 'tipe_soal' => 'essay', 'gambar' => null, 'kesulitan' => 3, 'bobot' => 30,
                    'pertanyaan' => 'Jelaskan perbedaan antara jaringan lokal (LAN) dan internet (WAN), lalu jelaskan mengapa etika digital penting diterapkan oleh pelajar saat bermedia sosial!',
                    'pilihan' => [],
                    'kunci_jawaban' => ['LAN mencakup area terbatas (lab/sekolah), WAN mencakup area luas antar kota/negara (internet). Etika digital mencegah perundungan siber, hoaks, dan menjaga jejak digital.'],
                ],
            ];
        }

        if ($kode === 'BTA') {
            return [
                [
                    'urutan' => 1, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 1, 'bobot' => 10,
                    'pertanyaan' => 'Apabila Mim Sukun bertemu dengan huruf Mim berharakat, maka hukum bacaannya disebut ...',
                    'pilihan' => ['Izhar Syafawi', 'Idgham Mimi', 'Ikhfa Syafawi', 'Qalqalah Kubra'], 'kunci_jawaban' => ['b'],
                ],
                [
                    'urutan' => 2, 'tipe_soal' => 'single_choice', 'gambar' => $gambarPath, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Berdasarkan bagan hukum Mim Sukun di atas, apabila Mim Sukun bertemu huruf selain Mim dan Ba maka dibaca jelas dan disebut ...',
                    'pilihan' => ['Ikhfa Syafawi', 'Idgham Mimi', 'Izhar Syafawi', 'Iqlab'], 'kunci_jawaban' => ['c'],
                ],
                [
                    'urutan' => 3, 'tipe_soal' => 'multiple_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Pilihlah SEMUA huruf di bawah ini yang termasuk ke dalam 5 huruf Qalqalah!',
                    'pilihan' => ['Huruf Qaf dan Dal', 'Huruf Sin dan Syin', 'Huruf Ba dan Jim', 'Huruf Lam dan Mim'], 'kunci_jawaban' => ['a', 'c'],
                ],
                [
                    'urutan' => 4, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                    'pertanyaan' => 'Pantulan suara pada huruf Qalqalah yang berada di akhir ayat karena diwaqafkan disebut ...',
                    'pilihan' => ['Qalqalah Sugra', 'Mad Wajib', 'Mad Jaiz', 'Qalqalah Kubra'], 'kunci_jawaban' => ['d'],
                ],
                [
                    'urutan' => 5, 'tipe_soal' => 'essay', 'gambar' => null, 'kesulitan' => 3, 'bobot' => 30,
                    'pertanyaan' => 'Jelaskan perbedaan antara Ikhfa Syafawi, Idgham Mimi, dan Izhar Syafawi pada hukum bacaan Mim Sukun!',
                    'pilihan' => [],
                    'kunci_jawaban' => ['Ikhfa Syafawi: Mim sukun bertemu Ba (samar di bibir). Idgham Mimi: Mim sukun bertemu Mim (melebur dengung). Izhar Syafawi: Mim sukun bertemu huruf selain Mim & Ba (jelas).'],
                ],
            ];
        }

        // Prakarya UAS
        return [
            [
                'urutan' => 1, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 1, 'bobot' => 10,
                'pertanyaan' => 'Teknik memasak bahan pangan dengan memanfaatkan uap air mendidih dalam wadah tertutup disebut ...',
                'pilihan' => ['Menggoreng', 'Mengukus', 'Membakar', 'Menyangrai'], 'kunci_jawaban' => ['b'],
            ],
            [
                'urutan' => 2, 'tipe_soal' => 'single_choice', 'gambar' => $gambarPath, 'kesulitan' => 2, 'bobot' => 20,
                'pertanyaan' => 'Perhatikan susunan lapisan alat penjernih air sederhana di atas. Bahan yang berfungsi utama menyerap bau dan menjernihkan warna air adalah ...',
                'pilihan' => ['Kerikil kasar', 'Pasir silika', 'Arang aktif', 'Kain kasa'], 'kunci_jawaban' => ['c'],
            ],
            [
                'urutan' => 3, 'tipe_soal' => 'multiple_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                'pertanyaan' => 'Pilihlah SEMUA bahan pangan berikut yang termasuk kelompok serealia!',
                'pilihan' => ['Padi (beras)', 'Singkong', 'Jagung', 'Ubi jalar'], 'kunci_jawaban' => ['a', 'c'],
            ],
            [
                'urutan' => 4, 'tipe_soal' => 'single_choice', 'gambar' => null, 'kesulitan' => 2, 'bobot' => 20,
                'pertanyaan' => 'Bahan pangan setengah jadi berupa tepung yang dihasilkan dari ekstraksi pati umbi singkong adalah tepung ...',
                'pilihan' => ['Terigu', 'Maizena', 'Beras', 'Tapioka'], 'kunci_jawaban' => ['d'],
            ],
            [
                'urutan' => 5, 'tipe_soal' => 'essay', 'gambar' => null, 'kesulitan' => 3, 'bobot' => 30,
                'pertanyaan' => 'Jelaskan perbedaan teknik pengolahan pangan panas basah dan panas kering, lalu sebutkan fungsi susunan bahan penyaring pada alat penjernih air sederhana!',
                'pilihan' => [],
                'kunci_jawaban' => ['Panas basah memakai cairan/uap (rebus, kukus), panas kering tanpa air (panggang, bakar, sangrai). Kerikil/pasir menyaring kotoran padat, arang aktif menyerap bau & warna, ijuk menyaring partikel halus.'],
            ],
        ];
    }

    private function buatSoals(Ujian $ujian, array $template): array
    {
        $created = [];
        foreach ($template as $item) {
            $created[] = Soal::create([
                'pertanyaan'    => $item['pertanyaan'],
                'tipe_soal'     => $item['tipe_soal'],
                'pilihan'       => $item['pilihan'],
                'kunci_jawaban' => $item['kunci_jawaban'],
                'gambar'        => $item['gambar'],
                'bobot'         => $item['bobot'],
                'urutan'        => $item['urutan'],
                'kesulitan'     => $item['kesulitan'],
                'ujian_id'      => $ujian->id,
                'quiz_id'       => null,
                'tugas_id'      => null,
            ]);
        }
        return $created;
    }

    private function tambahJawab(
        array &$batch,
        Soal $soal,
        int $siswaId,
        string $jawaban,
        bool $benar,
        float $poin,
        ?float $skorEssay,
        ?string $catatanGuru,
        Carbon $now
    ): void {
        $batch[] = [
            'soal_id'         => $soal->id,
            'siswa_id'        => $siswaId,
            'power_id'        => null,
            'jawaban_dipilih' => $jawaban,
            'benar'           => $benar,
            'poin_diperoleh'  => $poin,
            'koin_diklaim'    => false,
            'skor_essay'      => $skorEssay,
            'catatan_guru'    => $catatanGuru,
            'created_at'      => $now->toDateTimeString(),
            'updated_at'      => $now->toDateTimeString(),
        ];
    }

    private function tambahNilai(
        array &$batch,
        int $seleksiUjianId,
        int $siswaId,
        float $nilai,
        int $durasiDetik,
        Carbon $now
    ): void {
        $batch[] = [
            'seleksi_ujian_id' => $seleksiUjianId,
            'siswa_id'         => $siswaId,
            'nilai'            => $nilai,
            'status'           => 'selesai',
            'durasi'           => $durasiDetik,
            'tugas_id'         => null,
            'quiz_id'          => null,
            'file_jawaban'     => null,
            'created_at'       => $now->toDateTimeString(),
            'updated_at'       => $now->toDateTimeString(),
        ];
    }

    /**
     * Membuat file gambar PNG diagram khusus di storage/app/public/soal-images/.
     */
    private function siapkanGambarSoal(string $slug, string $judulDiagram, array $lines): string
    {
        $relativePath = 'soal-images/' . strtolower($slug) . '.png';

        if (function_exists('imagecreatetruecolor')) {
            $img = imagecreatetruecolor(560, 275);
            $bg = imagecolorallocate($img, 248, 250, 252);
            $border = imagecolorallocate($img, 203, 213, 225);
            $headerBg = imagecolorallocate($img, 29, 78, 216);
            $boxFill = imagecolorallocate($img, 239, 246, 255);
            $boxBorder = imagecolorallocate($img, 59, 130, 246);
            $white = imagecolorallocate($img, 255, 255, 255);
            $dark = imagecolorallocate($img, 15, 23, 42);

            imagefilledrectangle($img, 0, 0, 559, 274, $bg);
            imagerectangle($img, 0, 0, 559, 274, $border);

            imagefilledrectangle($img, 0, 0, 559, 42, $headerBg);
            imagestring($img, 4, 18, 13, $judulDiagram, $white);

            $y = 58;
            foreach ($lines as $idx => $line) {
                imagefilledrectangle($img, 28, $y, 532, $y + 34, $boxFill);
                imagerectangle($img, 28, $y, 532, $y + 34, $boxBorder);
                imagestring($img, 3, 42, $y + 10, $line, $dark);

                if ($idx < count($lines) - 1) {
                    imageline($img, 280, $y + 34, 280, $y + 49, $boxBorder);
                }
                $y += 50;
            }

            ob_start();
            imagepng($img);
            $pngBinary = ob_get_clean();
            imagedestroy($img);

            Storage::disk('public')->put($relativePath, $pngBinary);
            return $relativePath;
        }

        if (!Storage::disk('public')->exists($relativePath)) {
            $fallbackPng = base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
            );
            Storage::disk('public')->put($relativePath, $fallbackPng);
        }

        return $relativePath;
    }
}
