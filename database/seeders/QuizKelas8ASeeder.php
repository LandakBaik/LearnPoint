<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Kelas;
use App\Models\Menjawab;
use App\Models\Nilai;
use App\Models\PengampuKelas;
use App\Models\Quiz;
use App\Models\Siswa;
use App\Models\Soal;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuizKelas8ASeeder extends Seeder
{
    private const TITLE_PREFIX = '[8A] ';

    public function run(): void
    {
        $kelas8A = Kelas::where('nama_kelas', '8A')->first();
        if (!$kelas8A) {
            $this->command?->error('Kelas 8A tidak ditemukan. Jalankan Smpn14JemberSeeder terlebih dahulu.');
            return;
        }

        $activePeriodId = AcademicPeriod::currentId();

        $pengampuList = PengampuKelas::with(['guruMapel.mapel', 'guruMapel.guru'])
            ->where('kelas_id', $kelas8A->id)
            ->when($activePeriodId, fn ($q) => $q->where('academic_period_id', $activePeriodId))
            ->get()
            ->filter(fn ($p) => $p->guruMapel?->mapel !== null);

        if ($pengampuList->isEmpty()) {
            $this->command?->error('Data pengampu_kelas untuk Kelas 8A tidak ditemukan.');
            return;
        }

        $siswaIds = AnggotaKelas::where('kelas_id', $kelas8A->id)
            ->when($activePeriodId, fn ($q) => $q->where('academic_period_id', $activePeriodId))
            ->pluck('siswa_id');

        $siswas = Siswa::whereIn('id', $siswaIds)->orderBy('id')->get();
        $now = Carbon::now();
        $totalQuiz = 0;
        $totalSoal = 0;

        DB::transaction(function () use ($pengampuList, $siswas, $now, &$totalQuiz, &$totalSoal) {
            $pengampuIds = $pengampuList->pluck('id');

            // Hapus kuis lama hasil seeder ini agar idempoten tanpa mengganggu kuis buatan manual
            $oldQuizIds = Quiz::whereIn('pengampu_kelas_id', $pengampuIds)
                ->where('judul', 'like', self::TITLE_PREFIX . '%')
                ->pluck('id');

            if ($oldQuizIds->isNotEmpty()) {
                $oldSoalIds = Soal::whereIn('quiz_id', $oldQuizIds)->pluck('id');
                if ($oldSoalIds->isNotEmpty()) {
                    Menjawab::whereIn('soal_id', $oldSoalIds)->delete();
                }
                Nilai::whereIn('quiz_id', $oldQuizIds)->delete();
                Soal::whereIn('quiz_id', $oldQuizIds)->delete();
                DB::table('quiz_pengampu_kelas')->whereIn('quiz_id', $oldQuizIds)->delete();
                Quiz::whereIn('id', $oldQuizIds)->delete();
            }

            foreach ($pengampuList as $idx => $pk) {
                $namaMapel = $pk->guruMapel->mapel->nama_mapel;
                $bank = $this->bankSoalPerMapel($namaMapel);

                // 1. Kuis Aktif (Published) — memiliki 3 Arc (Mudah, Sedang, Sulit)
                $quizAktif = Quiz::create([
                    'id_grup_kuis'      => (string) Str::uuid(),
                    'judul'             => self::TITLE_PREFIX . $bank['judul_aktif'],
                    'deskripsi'         => $bank['deskripsi_aktif'],
                    'status'            => 'published',
                    'asset'             => $idx % 3,
                    'kesulitan_aktif'   => ['Mudah', 'Sedang', 'Sulit'],
                    'waktu_mulai'       => $now->copy()->subDays(2),
                    'waktu_selesai'     => $now->copy()->addDays(14),
                    'acak_jawaban'      => true,
                    'level'             => 'Level 1',
                    'kesulitan'         => 'Mudah',
                    'pengampu_kelas_id' => $pk->id,
                ]);

                $soalsAktif = $this->simpanSoalQuiz($quizAktif, $bank['soals_aktif']);
                $quizAktif->sinkronisasiBobotSoal();
                $totalQuiz++;
                $totalSoal += count($soalsAktif);

                // Isi progres sampel untuk 5 siswa pertama pada 3 mapel pertama agar dashboard statistik terisi,
                // sementara siswa lain & mapel lain tetap segar untuk dikerjakan langsung.
                if ($idx < 3 && $siswas->count() >= 5) {
                    $this->seedSampleProgressQuiz($quizAktif, $soalsAktif, $siswas->take(5), $now);
                }

                // 2. Kuis Kedua (untuk mapel inti: jadwal upcoming / fleksibel)
                if (!empty($bank['soals_lanjutan'])) {
                    $isUpcoming = ($idx % 2 === 1);
                    $quizKedua = Quiz::create([
                        'id_grup_kuis'      => (string) Str::uuid(),
                        'judul'             => self::TITLE_PREFIX . $bank['judul_lanjutan'],
                        'deskripsi'         => $bank['deskripsi_lanjutan'],
                        'status'            => 'published',
                        'asset'             => ($idx + 1) % 3,
                        'kesulitan_aktif'   => ['Mudah', 'Sedang'],
                        'waktu_mulai'       => $isUpcoming ? $now->copy()->addDays(2) : null,
                        'waktu_selesai'     => $isUpcoming ? $now->copy()->addDays(16) : null,
                        'acak_jawaban'      => false,
                        'level'             => 'Level 1',
                        'kesulitan'         => 'Mudah',
                        'pengampu_kelas_id' => $pk->id,
                    ]);

                    $soalsKedua = $this->simpanSoalQuiz($quizKedua, $bank['soals_lanjutan']);
                    $quizKedua->sinkronisasiBobotSoal();
                    $totalQuiz++;
                    $totalSoal += count($soalsKedua);
                }
            }
        });

        $this->command?->info("QuizKelas8ASeeder selesai: {$totalQuiz} kuis dan {$totalSoal} soal berhasil dibuat untuk Kelas 8A.");
    }

    private function simpanSoalQuiz(Quiz $quiz, array $items): array
    {
        $created = [];
        foreach ($items as $urutan => $item) {
            $created[] = Soal::create([
                'pertanyaan'    => $item['pertanyaan'],
                'tipe_soal'     => 'single_choice',
                'pilihan'       => $item['pilihan'],
                'kunci_jawaban' => $item['kunci_jawaban'],
                'gambar'        => null,
                'bobot'         => 10,
                'urutan'        => $urutan + 1,
                'quiz_id'       => $quiz->id,
                'tugas_id'      => null,
                'ujian_id'      => null,
                'kesulitan'     => $item['kesulitan'],
                'level'         => $item['level'],
            ]);
        }

        return $created;
    }

    private function seedSampleProgressQuiz(Quiz $quiz, array $soals, $siswas, Carbon $now): void
    {
        $menjawabBatch = [];
        $nilaiBatch = [];

        foreach ($siswas as $sIdx => $siswa) {
            $totalPoin = 0.0;
            $jumlahBenar = 0;

            foreach ($soals as $qIdx => $soal) {
                $kunci = $soal->kunci_jawaban[0] ?? 'a';
                // Buat variasi jawaban benar/salah antar siswa
                $isBenar = (($sIdx + $qIdx) % 4 !== 0);
                $jawabanDipilih = $isBenar ? $kunci : ($kunci === 'a' ? 'b' : 'a');
                $poin = $isBenar ? (float) $soal->bobot : 0.0;

                if ($isBenar) {
                    $jumlahBenar++;
                    $totalPoin += $poin;
                }

                $menjawabBatch[] = [
                    'soal_id'         => $soal->id,
                    'siswa_id'        => $siswa->id,
                    'power_id'        => null,
                    'jawaban_dipilih' => $jawabanDipilih,
                    'benar'           => $isBenar,
                    'poin_diperoleh'  => $poin,
                    'koin_diklaim'    => true,
                    'skor_essay'      => null,
                    'catatan_guru'    => null,
                    'created_at'      => $now->copy()->subHours(5 - $sIdx)->toDateTimeString(),
                    'updated_at'      => $now->copy()->subHours(5 - $sIdx)->toDateTimeString(),
                ];
            }

            $nilaiAkhir = min(100, round($totalPoin, 2));
            $nilaiBatch[] = [
                'siswa_id'         => $siswa->id,
                'quiz_id'          => $quiz->id,
                'tugas_id'         => null,
                'seleksi_ujian_id' => null,
                'nilai'            => $nilaiAkhir,
                'status'           => 'selesai',
                'durasi'           => 240 + ($sIdx * 45),
                'file_jawaban'     => null,
                'created_at'       => $now->copy()->subHours(5 - $sIdx)->toDateTimeString(),
                'updated_at'       => $now->copy()->subHours(5 - $sIdx)->toDateTimeString(),
            ];
        }

        if (!empty($menjawabBatch)) {
            Menjawab::insert($menjawabBatch);
        }
        if (!empty($nilaiBatch)) {
            Nilai::insert($nilaiBatch);
        }
    }

    private function bankSoalPerMapel(string $namaMapel): array
    {
        $key = strtolower(trim($namaMapel));

        return match (true) {
            str_contains($key, 'matematika') => [
                'judul_aktif'        => 'Petualangan Pola Bilangan & Koordinat',
                'deskripsi_aktif'    => 'Kuis interaktif kelas 8A materi pola bilangan, barisan aritmetika, dan koordinat Kartesius.',
                'judul_lanjutan'     => 'Misi Relasi, Fungsi & Gradien Garis',
                'deskripsi_lanjutan' => 'Latihan soal relasi, fungsi linear, dan kemiringan garis lurus kelas 8A.',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'Suku ke-6 dari barisan bilangan 2, 5, 8, 11, ... adalah ...', ['14', '15', '17', '20'], ['c']),
                    $this->q('Mudah', 'Level 1', 'Dua suku berikutnya dari barisan 3, 6, 12, 24, ... adalah ...', ['36, 48', '48, 96', '30, 36', '48, 72'], ['b']),
                    $this->q('Mudah', 'Level 2', 'Titik A(4, -3) berada pada kuadran ...', ['Kuadran I', 'Kuadran II', 'Kuadran III', 'Kuadran IV'], ['d']),
                    $this->q('Sedang', 'Level 1', 'Diketahui barisan aritmetika dengan suku pertama 7 dan beda 4. Nilai suku ke-10 adalah ...', ['43', '47', '39', '41'], ['a']),
                    $this->q('Sedang', 'Level 1', 'Jarak titik P(2, 5) terhadap sumbu-X adalah ... satuan.', ['2', '3', '5', '7'], ['c']),
                    $this->q('Sulit', 'Level 1', 'Jumlah 10 suku pertama dari deret aritmetika 4 + 7 + 10 + 13 + ... adalah ...', ['165', '175', '185', '195'], ['b']),
                    $this->q('Sulit', 'Level 1', 'Jika titik A(1, 2), B(5, 2), dan C(5, 6) membentuk segitiga siku-siku, luas segitiga ABC adalah ... satuan luas.', ['6', '8', '10', '12'], ['b']),
                ],
                'soals_lanjutan'     => [
                    $this->q('Mudah', 'Level 1', 'Diketahui fungsi f(x) = 2x + 3. Nilai f(4) adalah ...', ['9', '10', '11', '12'], ['c']),
                    $this->q('Mudah', 'Level 1', 'Himpunan pasangan berurutan {(1,2), (2,4), (3,6)} merupakan fungsi karena ...', ['Semua anggota kodomain punya pasangan', 'Setiap anggota domain tepat satu pasangan', 'Nilainya selalu genap', 'Grafiknya melengkung'], ['b']),
                    $this->q('Sedang', 'Level 1', 'Gradien garis yang melalui titik (0, 0) dan (3, 9) adalah ...', ['2', '3', '6', '9'], ['b']),
                ],
            ],

            str_contains($key, 'ipa') => [
                'judul_aktif'        => 'Eksplorasi Gerak, Gaya & Pesawat Sederhana',
                'deskripsi_aktif'    => 'Kuis IPA kelas 8A tentang sistem gerak, hukum Newton, dan pesawat sederhana.',
                'judul_lanjutan'     => 'Misi Struktur Tumbuhan & Sistem Pencernaan',
                'deskripsi_lanjutan' => 'Evaluasi singkat jaringan tumbuhan dan enzim pencernaan manusia.',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'Satuan internasional (SI) untuk gaya adalah ...', ['Joule', 'Watt', 'Newton', 'Pascal'], ['c']),
                    $this->q('Mudah', 'Level 1', 'Sendi yang memungkinkan gerakan ke segala arah seperti pada bahu adalah sendi ...', ['Engsel', 'Peluru', 'Putar', 'Pelana'], ['b']),
                    $this->q('Mudah', 'Level 2', 'Katrol tetap memiliki keuntungan mekanis sebesar ...', ['1', '2', '3', '4'], ['a']),
                    $this->q('Sedang', 'Level 1', 'Sebuah benda bermassa 4 kg diberi gaya 20 N. Percepatan benda tersebut adalah ... m/s².', ['4', '5', '16', '80'], ['b']),
                    $this->q('Sedang', 'Level 1', 'Contoh tuas golongan pertama dalam kehidupan sehari-hari adalah ...', ['Gerobak dorong', 'Pinset', 'Gunting', 'Stapler'], ['c']),
                    $this->q('Sulit', 'Level 1', 'Sebuah bidang miring panjangnya 4 m dan tingginya 1 m digunakan untuk menaikkan beban 400 N. Gaya kuasa minimum yang diperlukan adalah ... N.', ['50', '100', '200', '400'], ['b']),
                ],
                'soals_lanjutan'     => [
                    $this->q('Mudah', 'Level 1', 'Jaringan tumbuhan yang berfungsi mengangkut air dan mineral dari akar ke daun adalah ...', ['Floem', 'Xilem', 'Kambium', 'Epidermis'], ['b']),
                    $this->q('Sedang', 'Level 1', 'Enzim amilase di rongga mulut berfungsi mengubah amilum menjadi ...', ['Asam amino', 'Gliserol', 'Maltosa', 'Pepton'], ['c']),
                ],
            ],

            str_contains($key, 'ips') => [
                'judul_aktif'        => 'Petualangan Negara-Negara ASEAN',
                'deskripsi_aktif'    => 'Kuis IPS kelas 8A mengenai letak geografis, kerja sama, dan interaksi antarnegara ASEAN.',
                'judul_lanjutan'     => 'Misi Mobilitas Sosial & Pluralitas',
                'deskripsi_lanjutan' => 'Latihan pemahaman bentuk mobilitas sosial dan keragaman masyarakat Indonesia.',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'ASEAN didirikan pada tanggal 8 Agustus 1967 di kota ...', ['Jakarta', 'Kuala Lumpur', 'Bangkok', 'Manila'], ['c']),
                    $this->q('Mudah', 'Level 1', 'Satu-satunya negara anggota ASEAN yang tidak memiliki wilayah laut adalah ...', ['Laos', 'Kamboja', 'Brunei Darussalam', 'Vietnam'], ['a']),
                    $this->q('Sedang', 'Level 1', 'Bentuk kerja sama ASEAN di bidang perdagangan bebas kawasan dikenal dengan istilah ...', ['MEA', 'AFTA', 'APEC', 'ZOPFAN'], ['b']),
                    $this->q('Sedang', 'Level 1', 'Iklim yang mendominasi sebagian besar wilayah negara-negara ASEAN adalah iklim ...', ['Subtropis', 'Tropis', 'Mediterania', 'Kontinental'], ['b']),
                    $this->q('Sulit', 'Level 1', 'Faktor pendorong kerja sama antarnegara ASEAN yang berkaitan dengan perbedaan sumber daya alam adalah ...', ['Kesamaan ideologi', 'Perbedaan potensi SDA', 'Kesamaan bahasa', 'Kedekatan politik'], ['b']),
                ],
                'soals_lanjutan'     => [
                    $this->q('Mudah', 'Level 1', 'Perpindahan status sosial seseorang dari kelas bawah ke kelas atas disebut mobilitas ...', ['Horizontal', 'Vertikal naik', 'Vertikal turun', 'Antargenerasi'], ['b']),
                    $this->q('Sedang', 'Level 1', 'Berikut yang merupakan saluran mobilitas sosial melalui bidang pendidikan adalah ...', ['Organisasi profesi', 'Sekolah dan universitas', 'Partai politik', 'Lembaga adat'], ['b']),
                ],
            ],

            str_contains($key, 'indonesia') => [
                'judul_aktif'        => 'Arena Teks Berita & Iklan',
                'deskripsi_aktif'    => 'Kuis Bahasa Indonesia kelas 8A tentang unsur 5W+1H teks berita, slogan, dan poster.',
                'judul_lanjutan'     => 'Misi Teks Eksposisi & Puisi',
                'deskripsi_lanjutan' => 'Uji pemahaman struktur teks eksposisi dan majas dalam puisi.',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'Unsur berita yang menanyakan alasan terjadinya suatu peristiwa adalah ...', ['Siapa', 'Kapan', 'Mengapa', 'Bagaimana'], ['c']),
                    $this->q('Mudah', 'Level 1', 'Bagian awal teks berita yang memuat inti pokok berita disebut ...', ['Teras berita (lead)', 'Tubuh berita', 'Ekor berita', 'Judul'], ['a']),
                    $this->q('Sedang', 'Level 1', 'Kalimat singkat yang menarik dan mudah diingat untuk menyampaikan tujuan tertentu disebut ...', ['Artikel', 'Slogan', 'Tajuk rencana', 'Resensi'], ['b']),
                    $this->q('Sulit', 'Level 1', 'Pola penyajian teks berita yang menempatkan informasi terpenting di awal disebut ...', ['Piramida tegak', 'Piramida terbalik', 'Kronologis', 'Deduktif'], ['b']),
                ],
                'soals_lanjutan'     => [
                    $this->q('Mudah', 'Level 1', 'Struktur teks eksposisi yang berisi pendapat penulis terhadap suatu isu adalah ...', ['Tesis', 'Rangkaian argumen', 'Penegasan ulang', 'Orientasi'], ['a']),
                    $this->q('Sedang', 'Level 1', 'Kata baku yang tepat sesuai KBBI di bawah ini adalah ...', ['Apotik', 'Praktek', 'Analisis', 'Resiko'], ['c']),
                ],
            ],

            str_contains($key, 'inggris') => [
                'judul_aktif'        => 'Quest: Ability, Obligation & Greeting Card',
                'deskripsi_aktif'    => 'English quiz for Grade 8A covering modal can/must, prohibition, and greeting cards.',
                'judul_lanjutan'     => 'Quest: Simple Past & Recount Text',
                'deskripsi_lanjutan' => 'Practice irregular verbs and recount text structure for Grade 8A.',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'Complete the sentence: "Rina ___ speak English fluently."', ['can', 'is', 'does', 'has'], ['a']),
                    $this->q('Mudah', 'Level 1', 'Which expression is used to ask for attention?', ['Thank you very much', 'Excuse me, listen to me!', 'I am sorry', 'See you tomorrow'], ['b']),
                    $this->q('Sedang', 'Level 1', '"Students ___ wear a helmet when riding a motorcycle." The best modal for obligation is ...', ['may', 'must', 'might', 'could'], ['b']),
                    $this->q('Sulit', 'Level 1', 'What is the main purpose of a congratulation card?', ['To invite someone to a party', 'To express happiness for someone’s achievement', 'To ask for forgiveness', 'To give a warning'], ['b']),
                ],
                'soals_lanjutan'     => [
                    $this->q('Mudah', 'Level 1', 'The past tense (V2) of the verb "go" is ...', ['goed', 'gone', 'went', 'going'], ['c']),
                    $this->q('Sedang', 'Level 1', '"Yesterday, we ___ a museum in Surabaya."', ['visit', 'visited', 'visiting', 'visits'], ['b']),
                ],
            ],

            str_contains($key, 'ppkn') => [
                'judul_aktif'        => 'Misi Pancasila & UUD NRI 1945',
                'deskripsi_aktif'    => 'Kuis PPKn kelas 8A tentang kedudukan Pancasila sebagai dasar negara dan pandangan hidup.',
                'judul_lanjutan'     => 'Misi Tata Urutan Peraturan Perundang-undangan',
                'deskripsi_lanjutan' => 'Pemahaman hierarki peraturan perundang-undangan di Indonesia.',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'Pancasila disahkan sebagai dasar negara Indonesia pada tanggal ...', ['1 Juni 1945', '17 Agustus 1945', '18 Agustus 1945', '28 Oktober 1928'], ['c']),
                    $this->q('Mudah', 'Level 1', 'Lembaga yang mengesahkan UUD NRI Tahun 1945 pada awal kemerdekaan adalah ...', ['BPUPKI', 'PPKI', 'KNIP', 'MPR'], ['b']),
                    $this->q('Sedang', 'Level 1', 'Kedudukan Pancasila sebagai pedoman sikap dan perilaku sehari-hari bangsa Indonesia disebut ...', ['Dasar negara', 'Pandangan hidup bangsa', 'Sumber hukum formal', 'Peraturan daerah'], ['b']),
                    $this->q('Sulit', 'Level 1', 'Menurut UU No. 12 Tahun 2011, peraturan perundang-undangan tertinggi di Indonesia adalah ...', ['TAP MPR', 'Undang-Undang', 'UUD NRI Tahun 1945', 'Peraturan Pemerintah'], ['c']),
                ],
                'soals_lanjutan'     => [
                    $this->q('Mudah', 'Level 1', 'Makna kebangkitan nasional tahun 1908 ditandai dengan berdirinya organisasi ...', ['Sarekat Islam', 'Budi Utomo', 'Indische Partij', 'Perhimpunan Indonesia'], ['b']),
                ],
            ],

            str_contains($key, 'informatika') => [
                'judul_aktif'        => 'Petualangan Berpikir Komputasional',
                'deskripsi_aktif'    => 'Kuis Informatika kelas 8A materi dekomposisi, pengenalan pola, abstraksi, dan sistem bilangan.',
                'judul_lanjutan'     => 'Misi Jaringan Komputer & Keamanan Digital',
                'deskripsi_lanjutan' => 'Latihan dasar topologi jaringan, internet, dan etika digital.',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'Memecah masalah kompleks menjadi bagian-bagian kecil agar mudah diselesaikan disebut ...', ['Abstraksi', 'Dekomposisi', 'Algoritma', 'Pengenalan pola'], ['b']),
                    $this->q('Mudah', 'Level 1', 'Sistem bilangan biner hanya menggunakan dua digit angka, yaitu ...', ['0 dan 1', '1 dan 2', '0 dan 9', '1 dan 10'], ['a']),
                    $this->q('Sedang', 'Level 1', 'Nilai desimal dari bilangan biner 1010₂ adalah ...', ['8', '10', '12', '14'], ['b']),
                    $this->q('Sulit', 'Level 1', 'Perangkat jaringan yang berfungsi menghubungkan dua atau lebih jaringan berbeda dan meneruskan paket data adalah ...', ['Switch', 'Hub', 'Router', 'Repeater'], ['c']),
                ],
                'soals_lanjutan'     => [
                    $this->q('Mudah', 'Level 1', 'Berikut ini yang merupakan contoh kata sandi (password) yang kuat adalah ...', ['12345678', 'tanggal lahir', 'K3l4s_8A!2026', 'qwerty'], ['c']),
                ],
            ],

            str_contains($key, 'pai') => [
                'judul_aktif'        => 'Misi Iman Kepada Kitab Allah & Akhlak Mulia',
                'deskripsi_aktif'    => 'Kuis PAI kelas 8A tentang kitab-kitab Allah, perilaku jujur, dan menjauhi minuman keras.',
                'judul_lanjutan'     => 'Misi Shalat Sunnah & Sejarah Daulah Abbasiyah',
                'deskripsi_lanjutan' => 'Pemahaman macam-macam shalat sunnah dan kejayaan ilmu pengetahuan Islam.',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'Kitab suci yang diturunkan kepada Nabi Dawud AS adalah ...', ['Taurat', 'Zabur', 'Injil', 'Al-Qur\'an'], ['b']),
                    $this->q('Mudah', 'Level 1', 'Kitab suci Al-Qur\'an diturunkan kepada Nabi Muhammad SAW melalui perantara Malaikat ...', ['Mikail', 'Israfil', 'Jibril', 'Izrail'], ['c']),
                    $this->q('Sedang', 'Level 1', 'Hukum melaksanakan shalat sunnah Idul Fitri dan Idul Adha adalah ...', ['Fardu ain', 'Sunnah muakkad', 'Sunnah ghairu muakkad', 'Mubah'], ['b']),
                    $this->q('Sulit', 'Level 1', 'Pusat ilmu pengetahuan dan perpustakaan terkenal pada masa Daulah Abbasiyah di Baghdad bernama ...', ['Baitul Hikmah', 'Al-Azhar', 'Cordoba', 'Nizamiyah'], ['a']),
                ],
                'soals_lanjutan'     => [],
            ],

            str_contains($key, 'pjok') => [
                'judul_aktif'        => 'Arena Permainan Bola Besar & Kebugaran Jasmani',
                'deskripsi_aktif'    => 'Kuis PJOK kelas 8A tentang teknik dasar bola basket, sepak bola, dan kebugaran jasmani.',
                'judul_lanjutan'     => '',
                'deskripsi_lanjutan' => '',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'Jumlah pemain satu regu dalam pertandingan bola basket di lapangan adalah ... orang.', ['5', '6', '9', '11'], ['a']),
                    $this->q('Mudah', 'Level 1', 'Teknik mengoper bola setinggi dada dalam permainan bola basket disebut ...', ['Bounce pass', 'Chest pass', 'Overhead pass', 'Lay up'], ['b']),
                    $this->q('Sedang', 'Level 1', 'Latihan push-up bertujuan utama untuk melatih kekuatan otot ...', ['Kaki', 'Perut', 'Lengan dan dada', 'Punggung'], ['c']),
                    $this->q('Sulit', 'Level 1', 'Dalam bola voli, pukulan keras dan menukik ke daerah lawan untuk mencetak poin disebut ...', ['Passing', 'Blocking', 'Servis', 'Smash'], ['d']),
                ],
                'soals_lanjutan'     => [],
            ],

            str_contains($key, 'daerah') => [
                'judul_aktif'        => 'Misi Basa Jawa: Teks Pawarta & Unggah-Ungguh',
                'deskripsi_aktif'    => 'Kuis Bahasa Daerah kelas 8A tentang struktur pawarta lan basa krama inggil.',
                'judul_lanjutan'     => '',
                'deskripsi_lanjutan' => '',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'Basa krama inggile tembung "mangan" yaiku ...', ['Neda', 'Dahar', 'Ngombe', 'Turu'], ['b']),
                    $this->q('Sedang', 'Level 1', 'Teks sing ngandharake kedadean nyata lan aktual ing masyarakat diarani ...', ['Geguritan', 'Pawarta', 'Cerkak', 'Tembang'], ['b']),
                    $this->q('Sulit', 'Level 1', 'Tembung "Ibu tindak menyang pasar" kalebu ragam basa ...', ['Ngoko lugu', 'Ngoko alus', 'Krama lugu', 'Krama alus'], ['b']),
                ],
                'soals_lanjutan'     => [],
            ],

            str_contains($key, 'bta') => [
                'judul_aktif'        => 'Misi Tajwid: Hukum Nun Sukun & Mad',
                'deskripsi_aktif'    => 'Kuis BTA kelas 8A tentang hukum bacaan izhar, idgham, ikhfa, iqlab, dan mad thabi\'i.',
                'judul_lanjutan'     => '',
                'deskripsi_lanjutan' => '',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'Apabila nun sukun bertemu huruf ba (ب), hukum bacaannya adalah ...', ['Izhar', 'Idgham', 'Iqlab', 'Ikhfa'], ['c']),
                    $this->q('Sedang', 'Level 1', 'Panjang bacaan Mad Thabi\'i adalah ... harakat.', ['1', '2', '4', '6'], ['b']),
                    $this->q('Sulit', 'Level 1', 'Berikut ini yang termasuk huruf Idgham Bighunnah adalah ...', ['ي ن م و', 'ل ر', 'ء هـ ع ح غ خ', 'ب'], ['a']),
                ],
                'soals_lanjutan'     => [],
            ],

            str_contains($key, 'prakarya') => [
                'judul_aktif'        => 'Misi Kerajinan Bahan Lunak & Pengolahan Serealia',
                'deskripsi_aktif'    => 'Kuis Prakarya kelas 8A tentang kerajinan bahan lunak dan pengolahan bahan pangan serealia.',
                'judul_lanjutan'     => '',
                'deskripsi_lanjutan' => '',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', 'Contoh bahan lunak alam yang sering dibuat gerabah adalah ...', ['Sabun', 'Tanah liat', 'Fiberglass', 'Plastisin'], ['b']),
                    $this->q('Sedang', 'Level 1', 'Tepung tapioka dibuat dari hasil ekstraksi pati umbi ...', ['Kentang', 'Ubi jalar', 'Singkong', 'Talas'], ['c']),
                    $this->q('Sulit', 'Level 1', 'Teknik memasak menggunakan uap air panas dalam wadah tertutup disebut ...', ['Menyangrai', 'Mengukus', 'Membakar', 'Menggoreng'], ['b']),
                ],
                'soals_lanjutan'     => [],
            ],

            default => [
                'judul_aktif'        => "Kuis Pemahaman {$namaMapel} Kelas 8A",
                'deskripsi_aktif'    => "Kuis latihan kompetensi dasar mata pelajaran {$namaMapel} untuk siswa kelas 8A.",
                'judul_lanjutan'     => '',
                'deskripsi_lanjutan' => '',
                'soals_aktif'        => [
                    $this->q('Mudah', 'Level 1', "Sikap positif yang perlu dikembangkan saat belajar {$namaMapel} adalah ...", ['Disiplin dan rasa ingin tahu', 'Menunda tugas', 'Menyontek teman', 'Acuh tak acuh'], ['a']),
                    $this->q('Sedang', 'Level 1', "Langkah pertama dalam menyelesaikan permasalahan pada materi {$namaMapel} adalah ...", ['Memahami inti persoalan', 'Langsung menebak jawaban', 'Mengabaikan instruksi', 'Menyerah sebelum mencoba'], ['a']),
                    $this->q('Sulit', 'Level 1', "Kerja sama kelompok yang baik dalam pembelajaran {$namaMapel} ditunjukkan dengan ...", ['Saling menghargai dan berbagi tugas', 'Bekerja sendiri tanpa komunikasi', 'Mengandalkan satu orang saja', 'Membantah pendapat teman'], ['a']),
                ],
                'soals_lanjutan'     => [],
            ],
        };
    }

    private function q(string $kesulitan, string $level, string $pertanyaan, array $pilihan, array $kunci): array
    {
        return [
            'kesulitan'     => $kesulitan,
            'level'         => $level,
            'pertanyaan'    => $pertanyaan,
            'pilihan'       => $pilihan,
            'kunci_jawaban' => $kunci,
        ];
    }
}
