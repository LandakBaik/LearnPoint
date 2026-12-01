<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Menjawab;
use App\Models\Nilai;
use App\Models\PengampuKelas;
use App\Models\SeleksiUjian;
use App\Models\Siswa;
use App\Models\Soal;
use App\Models\Ujian;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UjianSeeder extends Seeder
{
    public function run(): void
    {
        $activePeriodId = AcademicPeriod::currentId();

        // 1. Ambil PengampuKelas dari Smpn14JemberSeeder (prioritaskan Matematika untuk Kelas 7A & 7B)
        $semuaPengampu = PengampuKelas::with(['guruMapel.mapel', 'guruMapel.guru', 'kelas'])
            ->when($activePeriodId, fn ($q) => $q->where('academic_period_id', $activePeriodId))
            ->get()
            ->filter(fn ($p) => $p->guruMapel?->mapel && $p->guruMapel?->guru && $p->kelas);

        if ($semuaPengampu->isEmpty()) {
            $this->command?->error('Data pengampu_kelas tidak ditemukan. Pastikan Smpn14JemberSeeder sudah dijalankan terlebih dahulu.');
            return;
        }

        // Prioritaskan pengampu Matematika kelas 7A (Puja Septi Pradani, S.Pd.), fallback ke pengampu Matematika / pertama yang tersedia
        $pk7A = $semuaPengampu->first(function ($p) {
            $namaMapel = strtolower($p->guruMapel->mapel->nama_mapel ?? '');
            return str_contains($namaMapel, 'matematika') && in_array($p->kelas->nama_kelas, ['7A', '7-A'], true);
        }) ?? $semuaPengampu->first(function ($p) {
            $namaMapel = strtolower($p->guruMapel->mapel->nama_mapel ?? '');
            return str_contains($namaMapel, 'matematika');
        }) ?? $semuaPengampu->first();

        $guruId = $pk7A->guruMapel->guru_id;
        $mapelId = $pk7A->guruMapel->mapel_id;
        $namaGuru = $pk7A->guruMapel->guru->nama ?? 'Guru Pengampu';

        $pengampuGuruMapel = $semuaPengampu->filter(
            fn ($p) => $p->guruMapel->guru_id === $guruId && $p->guruMapel->mapel_id === $mapelId
        );

        $pk7B = $pengampuGuruMapel->first(fn ($p) => in_array($p->kelas->nama_kelas, ['7B', '7-B'], true))
            ?? $pengampuGuruMapel->first(fn ($p) => $p->id !== $pk7A->id);

        $targetPengampu = collect([$pk7A, $pk7B])->filter()->unique('id')->values();
        $namaMapel = $pk7A->guruMapel->mapel->nama_mapel ?? 'Matematika';

        // 2. Ambil 5 siswa nyata dari kelas target (3 siswa kelas pertama, 2 siswa kelas kedua) hasil SiswaSeeder
        $siswaKelasA = AnggotaKelas::with('siswa')
            ->where('kelas_id', $pk7A->kelas_id)
            ->when($activePeriodId, fn ($q) => $q->where('academic_period_id', $activePeriodId))
            ->orderBy('id')
            ->limit(3)
            ->get()
            ->pluck('siswa')
            ->filter()
            ->values();

        $siswaKelasB = $pk7B
            ? AnggotaKelas::with('siswa')
                ->where('kelas_id', $pk7B->kelas_id)
                ->when($activePeriodId, fn ($q) => $q->where('academic_period_id', $activePeriodId))
                ->orderBy('id')
                ->limit(2)
                ->get()
                ->pluck('siswa')
                ->filter()
                ->values()
            : collect();

        $siswaBudi   = $siswaKelasA->get(0);
        $siswaDaniel = $siswaKelasA->get(1);
        $siswaMaria  = $siswaKelasA->get(2);
        $siswaSiti   = $siswaKelasB->get(0);
        $siswaMade   = $siswaKelasB->get(1);

        // 4. Siapkan gambar diagram segitiga nyata untuk Soal Bergambar
        $gambarSoalPath = $this->siapkanGambarSoalDemo();

        // 5. Daftar judul dummy agar idempotent (aman dijalankan ulang tanpa duplikat)
        $judulDummies = [
            "UTS {$namaMapel} Live Demo",
            "UH 2 Aljabar Evaluasi",
            "UH 1 Bilangan Bulat",
            "Latihan Soal Geometri",
            "Kuis Persiapan UAS",
        ];

        DB::transaction(function () use (
            $targetPengampu,
            $pk7A,
            $pk7B,
            $namaMapel,
            $gambarSoalPath,
            $judulDummies,
            $siswaBudi,
            $siswaDaniel,
            $siswaMaria,
            $siswaSiti,
            $siswaMade
        ) {
            // Bersihkan data ujian dummy lama milik guru ini jika seeder dijalankan ulang
            $existingIds = Ujian::whereIn('pengampu_kelas_id', $targetPengampu->pluck('id'))
                ->whereIn('judul', $judulDummies)
                ->pluck('id');

            if ($existingIds->isNotEmpty()) {
                $soalIds = Soal::whereIn('ujian_id', $existingIds)->pluck('id');
                $seleksiIds = SeleksiUjian::whereIn('ujian_id', $existingIds)->pluck('id');

                Nilai::whereIn('seleksi_ujian_id', $seleksiIds)->delete();
                Menjawab::whereIn('soal_id', $soalIds)->delete();
                SeleksiUjian::whereIn('id', $seleksiIds)->delete();
                Soal::whereIn('id', $soalIds)->delete();
                Ujian::whereIn('id', $existingIds)->delete();
            }

            // =================================================================
            // UJIAN 1: DIPUBLIKASI / LIVE (Siap Testing Jumat 4 Des 2026 13.00-17.00)
            // =================================================================
            // Sesi 1 (7-A): Mulai 2026-12-04 12:30 WIB, durasi 270 menit (aktif penuh 12:30 - 17:00 WIB)
            // Sesi 2 (7-B): Mulai 2026-12-05 08:00 WIB (demonstrasi sesi lintas hari)
            $grupLive = (string) Str::uuid();
            $soalLiveTemplate = $this->templateSoalCampuran($gambarSoalPath);
            $ujianLiveByPk = [];

            foreach ($targetPengampu as $idx => $pk) {
                $isSesi1 = $pk->id === $pk7A->id;
                $ujianLive = Ujian::create([
                    'id_grup_ujian'    => $grupLive,
                    'judul'            => "UTS {$namaMapel} Live Demo",
                    'kisi_kisi'        => "1. Operasi hitung campuran & persamaan linear.\n2. Penerapan teorema Pythagoras pada segitiga siku-siku.\n3. Pemecahan masalah bangun datar dan uraian langkah penyelesaian.",
                    'pengampu_kelas_id'=> $pk->id,
                    'sesi'             => $isSesi1 ? 1 : 2,
                    'durasi_menit'     => 270,
                    'kkm'              => 75.00,
                    'tampilkan_nilai'  => true,
                    'waktu_mulai'      => Carbon::create(2026, 11, 30, 7, 0, 0),
                    'waktu_mulai_sesi' => $isSesi1
                        ? Carbon::create(2026, 12, 4, 12, 30, 0)
                        : Carbon::create(2026, 12, 5, 8, 0, 0),
                    'deadline'         => Carbon::create(2026, 12, 5, 17, 0, 0),
                    'status'           => 'published',
                    'is_archived'      => false,
                    'jenis_ujian'      => 'reguler',
                    'token'            => $isSesi1 ? 'S1-DEMO' : 'S2-DEMO',
                    'unlock_code'      => 'BUKA99',
                    'dipublikasi_at'   => Carbon::create(2026, 11, 30, 7, 0, 0),
                ]);

                $soalsLive = $this->buatSoals($ujianLive, $soalLiveTemplate);
                $ujianLiveByPk[$pk->id] = ['ujian' => $ujianLive, 'soals' => $soalsLive];
            }

            // Isi 2 peserta awal di Monitoring Live 7-A (Budi dibiarkan kosong agar bisa langsung demo di HP!)
            $live7A = $ujianLiveByPk[$pk7A->id]['ujian'];
            $soalsLive7A = $ujianLiveByPk[$pk7A->id]['soals'];

            // Daniel (7-A): Status TERKUNCI (3x pelanggaran, sudah jawab 2/4 soal) -> siap demo "Buka Kunci"
            if ($siswaDaniel) {
                SeleksiUjian::create([
                    'ujian_id'          => $live7A->id,
                    'siswa_id'          => $siswaDaniel->id,
                    'nilai_awal'        => 0,
                    'nilai_akhir'       => 0,
                    'jumlah_remidi'     => 0,
                    'waktu_mulai'       => Carbon::create(2026, 12, 4, 12, 40, 0),
                    'waktu_selesai'     => null,
                    'status'            => 'terkunci',
                    'pelanggaran_count' => 3,
                ]);
                $this->simpanJawab($soalsLive7A[0], $siswaDaniel, 'b', true, 25);
                $this->simpanJawab($soalsLive7A[1], $siswaDaniel, 'c', true, 25);
            }

            // Maria (7-A): Status SELESAI (1x pelanggaran, 4/4 soal terjawab) -> siap demo "Buka Kembali"
            if ($siswaMaria) {
                $sesiMariaLive = SeleksiUjian::create([
                    'ujian_id'          => $live7A->id,
                    'siswa_id'          => $siswaMaria->id,
                    'nilai_awal'        => 75,
                    'nilai_akhir'       => 75,
                    'jumlah_remidi'     => 0,
                    'waktu_mulai'       => Carbon::create(2026, 12, 4, 12, 32, 0),
                    'waktu_selesai'     => Carbon::create(2026, 12, 4, 12, 55, 0),
                    'status'            => 'selesai',
                    'pelanggaran_count' => 1,
                ]);
                $this->simpanJawab($soalsLive7A[0], $siswaMaria, 'b', true, 25);
                $this->simpanJawab($soalsLive7A[1], $siswaMaria, 'c', true, 25);
                $this->simpanJawab($soalsLive7A[2], $siswaMaria, 'a,c', true, 25);
                $this->simpanJawab($soalsLive7A[3], $siswaMaria, 'Luas segitiga adalah setengah kali alas kali tinggi, sehingga 1/2 x 6 x 8 = 24 cm^2.', false, 0, null);

                Nilai::create([
                    'seleksi_ujian_id' => $sesiMariaLive->id,
                    'siswa_id'         => $siswaMaria->id,
                    'nilai'            => 75,
                    'status'           => 'selesai',
                    'durasi'           => 1380,
                    'tugas_id'         => null,
                    'quiz_id'          => null,
                    'file_jawaban'     => null,
                ]);
            }

            // =================================================================
            // UJIAN 2: SELESAI — UH 2 ALJABAR (Demo Rekap, Koreksi Essay, Remidi, Susulan, Edit Bobot)
            // =================================================================
            $grupUh2 = (string) Str::uuid();
            $soalUh2Template = $this->templateSoalCampuran($gambarSoalPath);
            $uh2ByPk = [];

            foreach ($targetPengampu as $pk) {
                $isSesi1 = $pk->id === $pk7A->id;
                $uh2 = Ujian::create([
                    'id_grup_ujian'     => $grupUh2,
                    'judul'             => 'UH 2 Aljabar Evaluasi',
                    'kisi_kisi'         => "1. Penyederhanaan bentuk aljabar dan persamaan linear satu variabel.\n2. Perhitungan sisi miring segitiga siku-siku.\n3. Soal uraian penerapan aljabar dalam kehidupan sehari-hari.",
                    'pengampu_kelas_id' => $pk->id,
                    'sesi'              => $isSesi1 ? 1 : 2,
                    'durasi_menit'      => 60,
                    'kkm'               => 75.00,
                    'tampilkan_nilai'   => true,
                    'waktu_mulai'       => Carbon::create(2026, 11, 24, 8, 0, 0),
                    'waktu_mulai_sesi'  => $isSesi1
                        ? Carbon::create(2026, 11, 24, 8, 0, 0)
                        : Carbon::create(2026, 11, 24, 10, 0, 0),
                    'deadline'          => Carbon::create(2026, 11, 25, 16, 0, 0),
                    'status'            => 'completed',
                    'is_archived'       => false,
                    'jenis_ujian'       => 'reguler',
                    'token'             => $isSesi1 ? 'S1-UH02' : 'S2-UH02',
                    'unlock_code'       => 'UH2999',
                    'dipublikasi_at'    => Carbon::create(2026, 11, 24, 7, 50, 0),
                ]);

                $soalsUh2 = $this->buatSoals($uh2, $soalUh2Template);
                $uh2ByPk[$pk->id] = ['ujian' => $uh2, 'soals' => $soalsUh2];
            }

            $uh2_7A = $uh2ByPk[$pk7A->id]['ujian'];
            $soalsUh2_7A = $uh2ByPk[$pk7A->id]['soals'];

            // 1) Budi (7-A): TUNTAS (Nilai 95 = PG 75 + Essay 20)
            if ($siswaBudi) {
                $sesi = SeleksiUjian::create([
                    'ujian_id'          => $uh2_7A->id,
                    'siswa_id'          => $siswaBudi->id,
                    'nilai_awal'        => 95,
                    'nilai_akhir'       => 95,
                    'jumlah_remidi'     => 0,
                    'waktu_mulai'       => Carbon::create(2026, 11, 24, 8, 2, 0),
                    'waktu_selesai'     => Carbon::create(2026, 11, 24, 8, 38, 0),
                    'status'            => 'selesai',
                    'pelanggaran_count' => 0,
                ]);
                $this->simpanJawab($soalsUh2_7A[0], $siswaBudi, 'b', true, 25);
                $this->simpanJawab($soalsUh2_7A[1], $siswaBudi, 'c', true, 25);
                $this->simpanJawab($soalsUh2_7A[2], $siswaBudi, 'a,c', true, 25);
                $this->simpanJawab(
                    $soalsUh2_7A[3],
                    $siswaBudi,
                    'Diketahui alas 6 cm dan tinggi 8 cm. Luas = 1/2 x a x t = 1/2 x 6 x 8 = 24 cm^2. Keliling = 6 + 8 + 10 = 24 cm.',
                    true,
                    20,
                    20,
                    'Langkah perhitungan sudah sangat runtut dan tepat.'
                );
                $this->simpanNilai($sesi, $siswaBudi, 95, 2160);
            }

            // 2) Daniel (7-A): REMIDI / DI BAWAH KKM (Nilai 40 = PG 25 + Essay 15)
            if ($siswaDaniel) {
                $sesi = SeleksiUjian::create([
                    'ujian_id'          => $uh2_7A->id,
                    'siswa_id'          => $siswaDaniel->id,
                    'nilai_awal'        => 40,
                    'nilai_akhir'       => 40,
                    'jumlah_remidi'     => 0,
                    'waktu_mulai'       => Carbon::create(2026, 11, 24, 8, 5, 0),
                    'waktu_selesai'     => Carbon::create(2026, 11, 24, 8, 50, 0),
                    'status'            => 'selesai',
                    'pelanggaran_count' => 0,
                ]);
                $this->simpanJawab($soalsUh2_7A[0], $siswaDaniel, 'b', true, 25);
                $this->simpanJawab($soalsUh2_7A[1], $siswaDaniel, 'a', false, 0);
                $this->simpanJawab($soalsUh2_7A[2], $siswaDaniel, 'b,d', false, 0);
                $this->simpanJawab(
                    $soalsUh2_7A[3],
                    $siswaDaniel,
                    'Luas segitiga = 6 x 8 / 2 = 24, tapi lupa rumus kelilingnya.',
                    true,
                    15,
                    15,
                    'Luas sudah benar, perlu latihan lagi untuk keliling segitiga.'
                );
                $this->simpanNilai($sesi, $siswaDaniel, 40, 2700);
            }

            // 3) Maria (7-A): MENUNGGU KOREKSI ESSAY (PG 50, Essay sudah dijawab tapi skor_essay NULL)
            if ($siswaMaria) {
                $sesi = SeleksiUjian::create([
                    'ujian_id'          => $uh2_7A->id,
                    'siswa_id'          => $siswaMaria->id,
                    'nilai_awal'        => 50,
                    'nilai_akhir'       => 50,
                    'jumlah_remidi'     => 0,
                    'waktu_mulai'       => Carbon::create(2026, 11, 24, 8, 3, 0),
                    'waktu_selesai'     => Carbon::create(2026, 11, 24, 8, 42, 0),
                    'status'            => 'selesai',
                    'pelanggaran_count' => 0,
                ]);
                $this->simpanJawab($soalsUh2_7A[0], $siswaMaria, 'b', true, 25);
                $this->simpanJawab($soalsUh2_7A[1], $siswaMaria, 'c', true, 25);
                $this->simpanJawab($soalsUh2_7A[2], $siswaMaria, 'a,b', false, 0);
                $this->simpanJawab(
                    $soalsUh2_7A[3],
                    $siswaMaria,
                    'Menggunakan teorema Pythagoras c = akar(6^2 + 8^2) = akar(100) = 10 cm. Jadi luasnya 1/2 x 6 x 8 = 24 cm^2 dan kelilingnya 24 cm.',
                    false,
                    0,
                    null,
                    null
                );
                $this->simpanNilai($sesi, $siswaMaria, 50, 2340);
            }

            // 4) Siti Aisyah (7-B): Sengaja TIDAK dibuat SeleksiUjian -> tampil "Belum Mengerjakan" (Demo Susulan)

            // 5) Made Wirawan (7-B): SELESAI + 2x PELANGGARAN (Nilai 85 = PG 75 + Essay 10)
            if ($pk7B && isset($uh2ByPk[$pk7B->id]) && $siswaMade) {
                $uh2_7B = $uh2ByPk[$pk7B->id]['ujian'];
                $soalsUh2_7B = $uh2ByPk[$pk7B->id]['soals'];

                $sesi = SeleksiUjian::create([
                    'ujian_id'          => $uh2_7B->id,
                    'siswa_id'          => $siswaMade->id,
                    'nilai_awal'        => 85,
                    'nilai_akhir'       => 85,
                    'jumlah_remidi'     => 0,
                    'waktu_mulai'       => Carbon::create(2026, 11, 24, 10, 4, 0),
                    'waktu_selesai'     => Carbon::create(2026, 11, 24, 10, 48, 0),
                    'status'            => 'selesai',
                    'pelanggaran_count' => 2,
                ]);
                $this->simpanJawab($soalsUh2_7B[0], $siswaMade, 'b', true, 25);
                $this->simpanJawab($soalsUh2_7B[1], $siswaMade, 'c', true, 25);
                $this->simpanJawab($soalsUh2_7B[2], $siswaMade, 'a,c', true, 25);
                $this->simpanJawab(
                    $soalsUh2_7B[3],
                    $siswaMade,
                    'Luasnya 24 cm^2.',
                    false,
                    10,
                    10,
                    'Jawaban akhir benar namun tidak menyertakan langkah penyelesaian.'
                );
                $this->simpanNilai($sesi, $siswaMade, 85, 2640);
            }

            // =================================================================
            // UJIAN 3: SELESAI — UH 1 BILANGAN BULAT (Melengkapi Leger Semester Multi-Ujian)
            // =================================================================
            $grupUh1 = (string) Str::uuid();
            $soalUh1Template = $this->templateSoalBilanganBulat();
            $uh1ByPk = [];

            foreach ($targetPengampu as $pk) {
                $isSesi1 = $pk->id === $pk7A->id;
                $uh1 = Ujian::create([
                    'id_grup_ujian'     => $grupUh1,
                    'judul'             => 'UH 1 Bilangan Bulat',
                    'kisi_kisi'         => 'Operasi penjumlahan, pengurangan, perkalian, dan pembagian bilangan bulat.',
                    'pengampu_kelas_id' => $pk->id,
                    'sesi'              => $isSesi1 ? 1 : 2,
                    'durasi_menit'      => 45,
                    'kkm'               => 75.00,
                    'tampilkan_nilai'   => true,
                    'waktu_mulai'       => Carbon::create(2026, 11, 10, 8, 0, 0),
                    'waktu_mulai_sesi'  => $isSesi1
                        ? Carbon::create(2026, 11, 10, 8, 0, 0)
                        : Carbon::create(2026, 11, 10, 9, 0, 0),
                    'deadline'          => Carbon::create(2026, 11, 11, 16, 0, 0),
                    'status'            => 'completed',
                    'is_archived'       => false,
                    'jenis_ujian'       => 'reguler',
                    'token'             => $isSesi1 ? 'S1-UH01' : 'S2-UH01',
                    'unlock_code'       => 'UH1888',
                    'dipublikasi_at'    => Carbon::create(2026, 11, 10, 7, 45, 0),
                ]);

                $soalsUh1 = $this->buatSoals($uh1, $soalUh1Template);
                $uh1ByPk[$pk->id] = ['ujian' => $uh1, 'soals' => $soalsUh1];
            }

            $uh1_7A = $uh1ByPk[$pk7A->id]['ujian'];
            $soalsUh1_7A = $uh1ByPk[$pk7A->id]['soals'];

            // Budi (7-A): 100
            if ($siswaBudi) {
                $sesi = SeleksiUjian::create([
                    'ujian_id' => $uh1_7A->id, 'siswa_id' => $siswaBudi->id,
                    'nilai_awal' => 100, 'nilai_akhir' => 100, 'jumlah_remidi' => 0,
                    'waktu_mulai' => Carbon::create(2026, 11, 10, 8, 1, 0),
                    'waktu_selesai' => Carbon::create(2026, 11, 10, 8, 25, 0),
                    'status' => 'selesai', 'pelanggaran_count' => 0,
                ]);
                $this->simpanJawab($soalsUh1_7A[0], $siswaBudi, 'b', true, 25);
                $this->simpanJawab($soalsUh1_7A[1], $siswaBudi, 'c', true, 25);
                $this->simpanJawab($soalsUh1_7A[2], $siswaBudi, 'a', true, 25);
                $this->simpanJawab($soalsUh1_7A[3], $siswaBudi, 'd', true, 25);
                $this->simpanNilai($sesi, $siswaBudi, 100, 1440);
            }

            // Daniel (7-A): Awal 50, Remidi jadi 75 (muncul tanda "(R)" di Leger PDF!)
            if ($siswaDaniel) {
                $sesi = SeleksiUjian::create([
                    'ujian_id' => $uh1_7A->id, 'siswa_id' => $siswaDaniel->id,
                    'nilai_awal' => 50, 'nilai_akhir' => 75, 'jumlah_remidi' => 1,
                    'waktu_mulai' => Carbon::create(2026, 11, 10, 8, 2, 0),
                    'waktu_selesai' => Carbon::create(2026, 11, 10, 8, 35, 0),
                    'status' => 'selesai', 'pelanggaran_count' => 0,
                ]);
                $this->simpanJawab($soalsUh1_7A[0], $siswaDaniel, 'b', true, 25);
                $this->simpanJawab($soalsUh1_7A[1], $siswaDaniel, 'c', true, 25);
                $this->simpanJawab($soalsUh1_7A[2], $siswaDaniel, 'b', false, 0);
                $this->simpanJawab($soalsUh1_7A[3], $siswaDaniel, 'a', false, 0);
                $this->simpanNilai($sesi, $siswaDaniel, 75, 1980);
            }

            // Maria (7-A): 75
            if ($siswaMaria) {
                $sesi = SeleksiUjian::create([
                    'ujian_id' => $uh1_7A->id, 'siswa_id' => $siswaMaria->id,
                    'nilai_awal' => 75, 'nilai_akhir' => 75, 'jumlah_remidi' => 0,
                    'waktu_mulai' => Carbon::create(2026, 11, 10, 8, 4, 0),
                    'waktu_selesai' => Carbon::create(2026, 11, 10, 8, 30, 0),
                    'status' => 'selesai', 'pelanggaran_count' => 0,
                ]);
                $this->simpanJawab($soalsUh1_7A[0], $siswaMaria, 'b', true, 25);
                $this->simpanJawab($soalsUh1_7A[1], $siswaMaria, 'c', true, 25);
                $this->simpanJawab($soalsUh1_7A[2], $siswaMaria, 'a', true, 25);
                $this->simpanJawab($soalsUh1_7A[3], $siswaMaria, 'b', false, 0);
                $this->simpanNilai($sesi, $siswaMaria, 75, 1560);
            }

            if ($pk7B && isset($uh1ByPk[$pk7B->id])) {
                $uh1_7B = $uh1ByPk[$pk7B->id]['ujian'];
                $soalsUh1_7B = $uh1ByPk[$pk7B->id]['soals'];

                // Siti (7-B): 100
                if ($siswaSiti) {
                    $sesi = SeleksiUjian::create([
                        'ujian_id' => $uh1_7B->id, 'siswa_id' => $siswaSiti->id,
                        'nilai_awal' => 100, 'nilai_akhir' => 100, 'jumlah_remidi' => 0,
                        'waktu_mulai' => Carbon::create(2026, 11, 10, 9, 2, 0),
                        'waktu_selesai' => Carbon::create(2026, 11, 10, 9, 28, 0),
                        'status' => 'selesai', 'pelanggaran_count' => 0,
                    ]);
                    $this->simpanJawab($soalsUh1_7B[0], $siswaSiti, 'b', true, 25);
                    $this->simpanJawab($soalsUh1_7B[1], $siswaSiti, 'c', true, 25);
                    $this->simpanJawab($soalsUh1_7B[2], $siswaSiti, 'a', true, 25);
                    $this->simpanJawab($soalsUh1_7B[3], $siswaSiti, 'd', true, 25);
                    $this->simpanNilai($sesi, $siswaSiti, 100, 1560);
                }

                // Made (7-B): 50
                if ($siswaMade) {
                    $sesi = SeleksiUjian::create([
                        'ujian_id' => $uh1_7B->id, 'siswa_id' => $siswaMade->id,
                        'nilai_awal' => 50, 'nilai_akhir' => 50, 'jumlah_remidi' => 0,
                        'waktu_mulai' => Carbon::create(2026, 11, 10, 9, 5, 0),
                        'waktu_selesai' => Carbon::create(2026, 11, 10, 9, 40, 0),
                        'status' => 'selesai', 'pelanggaran_count' => 0,
                    ]);
                    $this->simpanJawab($soalsUh1_7B[0], $siswaMade, 'b', true, 25);
                    $this->simpanJawab($soalsUh1_7B[1], $siswaMade, 'c', true, 25);
                    $this->simpanJawab($soalsUh1_7B[2], $siswaMade, 'c', false, 0);
                    $this->simpanJawab($soalsUh1_7B[3], $siswaMade, 'a', false, 0);
                    $this->simpanNilai($sesi, $siswaMade, 50, 2100);
                }
            }

            // =================================================================
            // UJIAN 4: TERJADWAL — LATIHAN SOAL GEOMETRI (Demo Sesi Lintas Hari)
            // =================================================================
            $grupScheduled = (string) Str::uuid();
            $soalSingkat = array_slice($soalUh1Template, 0, 2);
            $soalSingkat[0]['bobot'] = 50;
            $soalSingkat[1]['bobot'] = 50;

            foreach ($targetPengampu as $pk) {
                $isSesi1 = $pk->id === $pk7A->id;
                $ujianSched = Ujian::create([
                    'id_grup_ujian'     => $grupScheduled,
                    'judul'             => 'Latihan Soal Geometri',
                    'kisi_kisi'         => 'Sudut, garis sejajar, dan sifat bangun datar segitiga & segiempat.',
                    'pengampu_kelas_id' => $pk->id,
                    'sesi'              => $isSesi1 ? 1 : 2,
                    'durasi_menit'      => 60,
                    'kkm'               => 75.00,
                    'tampilkan_nilai'   => true,
                    'waktu_mulai'       => Carbon::create(2026, 12, 7, 7, 30, 0),
                    'waktu_mulai_sesi'  => $isSesi1
                        ? Carbon::create(2026, 12, 9, 8, 0, 0)
                        : Carbon::create(2026, 12, 11, 10, 0, 0),
                    'deadline'          => Carbon::create(2026, 12, 12, 16, 0, 0),
                    'status'            => 'scheduled',
                    'is_archived'       => false,
                    'jenis_ujian'       => 'reguler',
                    'token'             => $isSesi1 ? 'S1-GEO1' : 'S2-GEO2',
                    'unlock_code'       => 'GEO777',
                    'dipublikasi_at'    => null,
                ]);

                $this->buatSoals($ujianSched, $soalSingkat);
            }

            // =================================================================
            // UJIAN 5: DRAFT — KUIS PERSIAPAN UAS (Demo Kelola Publikasi & Edit)
            // =================================================================
            $grupDraft = (string) Str::uuid();

            foreach ($targetPengampu as $pk) {
                $ujianDraft = Ujian::create([
                    'id_grup_ujian'     => $grupDraft,
                    'judul'             => 'Kuis Persiapan UAS',
                    'kisi_kisi'         => 'Review materi semester ganjil untuk persiapan ujian akhir.',
                    'pengampu_kelas_id' => $pk->id,
                    'sesi'              => 1,
                    'durasi_menit'      => 60,
                    'kkm'               => 75.00,
                    'tampilkan_nilai'   => true,
                    'waktu_mulai'       => null,
                    'waktu_mulai_sesi'  => null,
                    'deadline'          => null,
                    'status'            => 'draft',
                    'is_archived'       => false,
                    'jenis_ujian'       => 'reguler',
                    'token'             => 'S1-DRFT',
                    'unlock_code'       => 'DRF111',
                    'dipublikasi_at'    => null,
                ]);

                $this->buatSoals($ujianDraft, $soalSingkat);
            }
        });

        $this->command?->info("UjianSeeder berhasil membuat 5 ujian dummy lengkap untuk guru \"{$namaGuru}\" ({$namaMapel})!");
    }

    /**
     * Template 4 butir soal lengkap (PG Tunggal, PG Bergambar, PG Kompleks, Essay).
     */
    private function templateSoalCampuran(?string $gambarPath): array
    {
        return [
            [
                'urutan'        => 1,
                'tipe_soal'     => 'single_choice',
                'pertanyaan'    => 'Jika 3x + 7 = 22, maka nilai x yang memenuhi persamaan tersebut adalah ...',
                'pilihan'       => ['3', '5', '7', '9'],
                'kunci_jawaban' => ['b'],
                'gambar'        => null,
                'kesulitan'     => 1,
                'bobot'         => 25,
            ],
            [
                'urutan'        => 2,
                'tipe_soal'     => 'single_choice',
                'pertanyaan'    => 'Perhatikan gambar segitiga siku-siku di atas dengan sisi tegak 6 cm dan alas 8 cm. Panjang sisi miring (c) adalah ...',
                'pilihan'       => ['8 cm', '9 cm', '10 cm', '12 cm'],
                'kunci_jawaban' => ['c'],
                'gambar'        => $gambarPath,
                'kesulitan'     => 2,
                'bobot'         => 25,
            ],
            [
                'urutan'        => 3,
                'tipe_soal'     => 'multiple_choice',
                'pertanyaan'    => 'Pilihlah SEMUA pernyataan yang benar mengenai sifat bilangan prima di bawah ini!',
                'pilihan'       => [
                    'Angka 2 adalah satu-satunya bilangan prima genap',
                    'Angka 9 termasuk bilangan prima',
                    'Bilangan prima hanya memiliki tepat dua faktor positif',
                    'Angka 1 merupakan bilangan prima terkecil',
                ],
                'kunci_jawaban' => ['a', 'c'],
                'gambar'        => null,
                'kesulitan'     => 2,
                'bobot'         => 25,
            ],
            [
                'urutan'        => 4,
                'tipe_soal'     => 'essay',
                'pertanyaan'    => 'Sebuah taman berbentuk segitiga siku-siku memiliki panjang alas 6 meter dan tinggi 8 meter. Hitunglah luas dan keliling taman tersebut beserta langkah penyelesaiannya!',
                'pilihan'       => [],
                'kunci_jawaban' => ['Sisi miring c = akar(6^2 + 8^2) = 10 m. Luas = 1/2 x 6 x 8 = 24 m^2. Keliling = 6 + 8 + 10 = 24 m.'],
                'gambar'        => null,
                'kesulitan'     => 3,
                'bobot'         => 25,
            ],
        ];
    }

    /**
     * Template 4 soal PG untuk UH 1 Bilangan Bulat.
     */
    private function templateSoalBilanganBulat(): array
    {
        return [
            [
                'urutan'        => 1,
                'tipe_soal'     => 'single_choice',
                'pertanyaan'    => 'Hasil dari (-12) + 25 - 8 adalah ...',
                'pilihan'       => ['3', '5', '-5', '15'],
                'kunci_jawaban' => ['b'],
                'gambar'        => null,
                'kesulitan'     => 1,
                'bobot'         => 25,
            ],
            [
                'urutan'        => 2,
                'tipe_soal'     => 'single_choice',
                'pertanyaan'    => 'Hasil dari (-6) x (-9) adalah ...',
                'pilihan'       => ['-54', '-45', '54', '63'],
                'kunci_jawaban' => ['c'],
                'gambar'        => null,
                'kesulitan'     => 1,
                'bobot'         => 25,
            ],
            [
                'urutan'        => 3,
                'tipe_soal'     => 'single_choice',
                'pertanyaan'    => 'Suhu di dalam ruangan awalnya 24°C lalu diturunkan sebesar 9°C. Suhu ruangan sekarang adalah ...',
                'pilihan'       => ['15°C', '16°C', '17°C', '33°C'],
                'kunci_jawaban' => ['a'],
                'gambar'        => null,
                'kesulitan'     => 1,
                'bobot'         => 25,
            ],
            [
                'urutan'        => 4,
                'tipe_soal'     => 'single_choice',
                'pertanyaan'    => 'Hasil dari 120 : (-4) + 10 adalah ...',
                'pilihan'       => ['40', '20', '-40', '-20'],
                'kunci_jawaban' => ['d'],
                'gambar'        => null,
                'kesulitan'     => 2,
                'bobot'         => 25,
            ],
        ];
    }

    /**
     * Helper membuat daftar soal untuk satu ujian.
     */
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

    /**
     * Helper menyimpan jawaban siswa.
     */
    private function simpanJawab(
        Soal $soal,
        Siswa $siswa,
        string $jawaban,
        bool $benar,
        float $poin,
        ?float $skorEssay = null,
        ?string $catatanGuru = null
    ): void {
        Menjawab::create([
            'soal_id'         => $soal->id,
            'siswa_id'        => $siswa->id,
            'power_id'        => null,
            'jawaban_dipilih' => $jawaban,
            'benar'           => $benar,
            'poin_diperoleh'  => $poin,
            'koin_diklaim'    => false,
            'skor_essay'      => $skorEssay,
            'catatan_guru'    => $catatanGuru,
        ]);
    }

    /**
     * Helper menyimpan rekap nilai ke tabel nilais.
     */
    private function simpanNilai(SeleksiUjian $sesi, Siswa $siswa, float $nilai, int $durasiDetik): void
    {
        Nilai::create([
            'seleksi_ujian_id' => $sesi->id,
            'siswa_id'         => $siswa->id,
            'nilai'            => $nilai,
            'status'           => 'selesai',
            'durasi'           => $durasiDetik,
            'tugas_id'         => null,
            'quiz_id'          => null,
            'file_jawaban'     => null,
        ]);
    }

    /**
     * Membuat file gambar PNG diagram segitiga siku-siku di storage/app/public/soal-images/demo-segitiga.png.
     */
    private function siapkanGambarSoalDemo(): string
    {
        $relativePath = 'soal-images/demo-segitiga.png';

        if (Storage::disk('public')->exists($relativePath)) {
            return $relativePath;
        }

        if (function_exists('imagecreatetruecolor')) {
            $img = imagecreatetruecolor(460, 250);
            $bg = imagecolorallocate($img, 248, 250, 252);
            $border = imagecolorallocate($img, 203, 213, 225);
            $fill = imagecolorallocate($img, 219, 234, 254);
            $blue = imagecolorallocate($img, 37, 99, 235);
            $dark = imagecolorallocate($img, 15, 23, 42);
            $rose = imagecolorallocate($img, 225, 29, 72);

            imagefilledrectangle($img, 0, 0, 459, 249, $bg);
            imagerectangle($img, 0, 0, 459, 249, $border);

            // Segitiga siku-siku: A(120, 45), B(120, 195), C(340, 195)
            $points = [120, 45, 120, 195, 340, 195];
            imagefilledpolygon($img, $points, $fill);
            imagesetthickness($img, 3);
            imagepolygon($img, $points, $blue);

            // Tanda siku-siku di titik B
            imagesetthickness($img, 2);
            imagerectangle($img, 120, 177, 138, 195, $blue);

            // Label sisi
            imagestring($img, 5, 45, 112, 'a = 6 cm', $dark);
            imagestring($img, 5, 195, 208, 'b = 8 cm', $dark);
            imagestring($img, 5, 242, 95, 'c = ?', $rose);
            imagestring($img, 3, 125, 14, 'Diagram Segitiga Siku-Siku (Soal Demo)', $dark);

            ob_start();
            imagepng($img);
            $pngBinary = ob_get_clean();
            imagedestroy($img);

            Storage::disk('public')->put($relativePath, $pngBinary);
            return $relativePath;
        }

        // Fallback PNG valid jika ekstensi GD belum aktif
        $fallbackPng = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        );
        Storage::disk('public')->put($relativePath, $fallbackPng);

        return $relativePath;
    }
}
