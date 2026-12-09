<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Kelas;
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
use Illuminate\Support\Str;

class UjianKelas8ASeeder extends Seeder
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
            ->filter(fn ($p) => $p->guruMapel?->mapel !== null)
            ->values();

        if ($pengampuList->isEmpty()) {
            $this->command?->error('Data pengampu_kelas untuk Kelas 8A tidak ditemukan.');
            return;
        }

        $siswaIds = AnggotaKelas::where('kelas_id', $kelas8A->id)
            ->when($activePeriodId, fn ($q) => $q->where('academic_period_id', $activePeriodId))
            ->pluck('siswa_id');

        $siswas = Siswa::whereIn('id', $siswaIds)->orderBy('id')->get();
        $now = Carbon::now();
        $totalUjian = 0;
        $totalSoal = 0;

        DB::transaction(function () use ($pengampuList, $siswas, $now, &$totalUjian, &$totalSoal) {
            $pengampuIds = $pengampuList->pluck('id');

            // Hapus hanya ujian milik seeder ini agar idempoten dan tidak mengganggu UjianSeeder (Prakarya)
            $oldUjianIds = Ujian::whereIn('pengampu_kelas_id', $pengampuIds)
                ->where('judul', 'like', self::TITLE_PREFIX . '%')
                ->pluck('id');

            if ($oldUjianIds->isNotEmpty()) {
                $oldSoalIds = Soal::whereIn('ujian_id', $oldUjianIds)->pluck('id');
                if ($oldSoalIds->isNotEmpty()) {
                    Menjawab::whereIn('soal_id', $oldSoalIds)->delete();
                }
                $oldSeleksiIds = SeleksiUjian::whereIn('ujian_id', $oldUjianIds)->pluck('id');
                if ($oldSeleksiIds->isNotEmpty()) {
                    Nilai::whereIn('seleksi_ujian_id', $oldSeleksiIds)->delete();
                }
                SeleksiUjian::whereIn('ujian_id', $oldUjianIds)->delete();
                Soal::whereIn('ujian_id', $oldUjianIds)->delete();
                DB::table('ujian_pengampu_kelas')->whereIn('ujian_id', $oldUjianIds)->delete();
                Ujian::whereIn('id', $oldUjianIds)->delete();
            }

            foreach ($pengampuList as $idx => $pk) {
                $namaMapel = $pk->guruMapel->mapel->nama_mapel;
                $kode = $this->kodeMapel($namaMapel, $idx);
                $bank = $this->bankUjianPerMapel($namaMapel);

                // 1. Ujian Aktif (Published) — bisa langsung dikerjakan siswa kelas 8A
                $mulaiAktif = $now->copy()->subHours(12);
                $deadlineAktif = $now->copy()->addDays(7);

                $ujianAktif = Ujian::create([
                    'id_grup_ujian'     => (string) Str::uuid(),
                    'judul'             => self::TITLE_PREFIX . "Penilaian Harian {$namaMapel}",
                    'kisi_kisi'         => $bank['kisi_aktif'],
                    'pengampu_kelas_id' => $pk->id,
                    'sesi'              => 1,
                    'durasi_menit'      => 60,
                    'kkm'               => 75.00,
                    'tampilkan_nilai'   => true,
                    'waktu_mulai'       => $mulaiAktif,
                    'waktu_mulai_sesi'  => $mulaiAktif,
                    'deadline'          => $deadlineAktif,
                    'status'            => 'published',
                    'is_archived'       => false,
                    'jenis_ujian'       => 'reguler',
                    'parent_ujian_id'   => null,
                    'kebijakan_remidi'  => null,
                    'peserta_khusus'    => null,
                    'token'             => "8A-{$kode}1",
                    'unlock_code'       => "{$kode}8A1",
                    'dipublikasi_at'    => $mulaiAktif->copy()->subMinutes(15),
                ]);

                $soalsAktif = $this->simpanSoalUjian($ujianAktif, $bank['soals_aktif']);
                $totalUjian++;
                $totalSoal += count($soalsAktif);

                // 2. Untuk 4 mapel inti pertama (Matematika, IPA, IPS, Bahasa Indonesia), tambahkan 1 Ujian Selesai (Completed)
                // beserta data SeleksiUjian, Menjawab, dan Nilai siswa kelas 8A.
                if ($idx < 4) {
                    $mulaiSelesai = $now->copy()->subDays(14);
                    $deadlineSelesai = $now->copy()->subDays(10);

                    $ujianSelesai = Ujian::create([
                        'id_grup_ujian'     => (string) Str::uuid(),
                        'judul'             => self::TITLE_PREFIX . "Evaluasi Bab 1 {$namaMapel}",
                        'kisi_kisi'         => $bank['kisi_selesai'],
                        'pengampu_kelas_id' => $pk->id,
                        'sesi'              => 1,
                        'durasi_menit'      => 60,
                        'kkm'               => 75.00,
                        'tampilkan_nilai'   => true,
                        'waktu_mulai'       => $mulaiSelesai,
                        'waktu_mulai_sesi'  => $mulaiSelesai,
                        'deadline'          => $deadlineSelesai,
                        'status'            => 'completed',
                        'is_archived'       => false,
                        'jenis_ujian'       => 'reguler',
                        'parent_ujian_id'   => null,
                        'kebijakan_remidi'  => null,
                        'peserta_khusus'    => null,
                        'token'             => "8A-{$kode}0",
                        'unlock_code'       => "{$kode}8A0",
                        'dipublikasi_at'    => $mulaiSelesai->copy()->subMinutes(15),
                    ]);

                    $soalsSelesai = $this->simpanSoalUjian($ujianSelesai, $bank['soals_aktif']);
                    $this->seedPengerjaanUjian($ujianSelesai, $soalsSelesai, $siswas, $mulaiSelesai);
                    $totalUjian++;
                    $totalSoal += count($soalsSelesai);
                } elseif ($idx >= 4 && $idx < 8) {
                    // 3. Untuk 4 mapel berikutnya, tambahkan 1 Ujian Terjadwal (Scheduled)
                    $mulaiJadwal = $now->copy()->addDays(4);
                    $deadlineJadwal = $now->copy()->addDays(10);

                    $ujianJadwal = Ujian::create([
                        'id_grup_ujian'     => (string) Str::uuid(),
                        'judul'             => self::TITLE_PREFIX . "Ujian Akhir Bab {$namaMapel}",
                        'kisi_kisi'         => $bank['kisi_selesai'],
                        'pengampu_kelas_id' => $pk->id,
                        'sesi'              => 1,
                        'durasi_menit'      => 75,
                        'kkm'               => 75.00,
                        'tampilkan_nilai'   => true,
                        'waktu_mulai'       => $mulaiJadwal,
                        'waktu_mulai_sesi'  => $mulaiJadwal,
                        'deadline'          => $deadlineJadwal,
                        'status'            => 'scheduled',
                        'is_archived'       => false,
                        'jenis_ujian'       => 'reguler',
                        'parent_ujian_id'   => null,
                        'kebijakan_remidi'  => null,
                        'peserta_khusus'    => null,
                        'token'             => "8A-{$kode}2",
                        'unlock_code'       => "{$kode}8A2",
                        'dipublikasi_at'    => $now,
                    ]);

                    $soalsJadwal = $this->simpanSoalUjian($ujianJadwal, $bank['soals_aktif']);
                    $totalUjian++;
                    $totalSoal += count($soalsJadwal);
                }
            }
        });

        $this->command?->info("UjianKelas8ASeeder selesai: {$totalUjian} ujian dan {$totalSoal} soal berhasil dibuat untuk Kelas 8A.");
    }

    private function simpanSoalUjian(Ujian $ujian, array $template): array
    {
        $created = [];
        foreach ($template as $idx => $item) {
            $created[] = Soal::create([
                'pertanyaan'    => $item['pertanyaan'],
                'tipe_soal'     => $item['tipe_soal'],
                'pilihan'       => $item['pilihan'],
                'kunci_jawaban' => $item['kunci_jawaban'],
                'gambar'        => null,
                'bobot'         => $item['bobot'],
                'urutan'        => $idx + 1,
                'kesulitan'     => $item['kesulitan'],
                'ujian_id'      => $ujian->id,
                'quiz_id'       => null,
                'tugas_id'      => null,
            ]);
        }

        return $created;
    }

    private function seedPengerjaanUjian(Ujian $ujian, array $soals, $siswas, Carbon $mulai): void
    {
        $menjawabBatch = [];
        $nilaiBatch = [];

        foreach ($siswas as $sIdx => $siswa) {
            $waktuStart = $mulai->copy()->addMinutes(5 + ($sIdx % 10));
            $durasiDetik = 1800 + (($sIdx % 8) * 180);
            $waktuEnd = $waktuStart->copy()->addSeconds($durasiDetik);

            $totalNilai = 0.0;

            foreach ($soals as $qIdx => $soal) {
                $bobot = (float) $soal->bobot;
                $isBenar = (($sIdx + $qIdx) % 5 !== 0);

                if ($soal->tipe_soal === 'essay') {
                    $skorEssay = $isBenar ? $bobot : round($bobot * 0.6, 2);
                    $totalNilai += $skorEssay;

                    $menjawabBatch[] = [
                        'soal_id'         => $soal->id,
                        'siswa_id'        => $siswa->id,
                        'power_id'        => null,
                        'jawaban_dipilih' => $soal->kunci_jawaban[0] ?? 'Jawaban uraian siswa kelas 8A.',
                        'benar'           => $skorEssay >= ($bobot * 0.75),
                        'poin_diperoleh'  => $skorEssay,
                        'koin_diklaim'    => false,
                        'skor_essay'      => $skorEssay,
                        'catatan_guru'    => $isBenar ? 'Jawaban jelas dan tepat.' : 'Perlu melengkapi penjelasan.',
                        'created_at'      => $waktuEnd->toDateTimeString(),
                        'updated_at'      => $waktuEnd->toDateTimeString(),
                    ];
                } elseif ($soal->tipe_soal === 'multiple_choice') {
                    $kunci = $soal->kunci_jawaban;
                    $jawaban = $isBenar ? json_encode($kunci) : json_encode([$kunci[0] ?? 'a']);
                    $poin = $isBenar ? $bobot : 0.0;
                    $totalNilai += $poin;

                    $menjawabBatch[] = [
                        'soal_id'         => $soal->id,
                        'siswa_id'        => $siswa->id,
                        'power_id'        => null,
                        'jawaban_dipilih' => $jawaban,
                        'benar'           => $isBenar,
                        'poin_diperoleh'  => $poin,
                        'koin_diklaim'    => false,
                        'skor_essay'      => null,
                        'catatan_guru'    => null,
                        'created_at'      => $waktuEnd->toDateTimeString(),
                        'updated_at'      => $waktuEnd->toDateTimeString(),
                    ];
                } else {
                    $kunci = $soal->kunci_jawaban[0] ?? 'a';
                    $jawaban = $isBenar ? $kunci : ($kunci === 'a' ? 'b' : 'a');
                    $poin = $isBenar ? $bobot : 0.0;
                    $totalNilai += $poin;

                    $menjawabBatch[] = [
                        'soal_id'         => $soal->id,
                        'siswa_id'        => $siswa->id,
                        'power_id'        => null,
                        'jawaban_dipilih' => $jawaban,
                        'benar'           => $isBenar,
                        'poin_diperoleh'  => $poin,
                        'koin_diklaim'    => false,
                        'skor_essay'      => null,
                        'catatan_guru'    => null,
                        'created_at'      => $waktuEnd->toDateTimeString(),
                        'updated_at'      => $waktuEnd->toDateTimeString(),
                    ];
                }
            }

            $nilaiAkhir = min(100, round($totalNilai, 2));

            $seleksi = SeleksiUjian::create([
                'ujian_id'          => $ujian->id,
                'siswa_id'          => $siswa->id,
                'nilai_awal'        => $nilaiAkhir,
                'jumlah_remidi'     => 0,
                'nilai_akhir'       => $nilaiAkhir,
                'waktu_mulai'       => $waktuStart,
                'waktu_selesai'     => $waktuEnd,
                'status'            => 'selesai',
                'pelanggaran_count' => 0,
            ]);

            $nilaiBatch[] = [
                'seleksi_ujian_id' => $seleksi->id,
                'siswa_id'         => $siswa->id,
                'nilai'            => $nilaiAkhir,
                'status'           => 'selesai',
                'durasi'           => $durasiDetik,
                'tugas_id'         => null,
                'quiz_id'          => null,
                'file_jawaban'     => null,
                'created_at'       => $waktuEnd->toDateTimeString(),
                'updated_at'       => $waktuEnd->toDateTimeString(),
            ];
        }

        if (!empty($menjawabBatch)) {
            Menjawab::insert($menjawabBatch);
        }
        if (!empty($nilaiBatch)) {
            Nilai::insert($nilaiBatch);
        }
    }

    private function kodeMapel(string $namaMapel, int $idx): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z]/', '', $namaMapel));
        return substr($clean ?: ('MP' . $idx), 0, 3);
    }

    private function bankUjianPerMapel(string $namaMapel): array
    {
        $key = strtolower(trim($namaMapel));

        return match (true) {
            str_contains($key, 'matematika') => [
                'kisi_aktif'   => 'Pola bilangan, barisan aritmetika, koordinat Kartesius, relasi, dan fungsi linear.',
                'kisi_selesai' => 'Pola bilangan dan sistem koordinat Kartesius kelas VIII.',
                'soals_aktif'  => [
                    $this->s('single_choice', 1, 15, 'Rumus suku ke-n dari barisan 4, 9, 14, 19, ... adalah ...', ['5n - 1', '5n + 1', '4n + 1', '5n - 2'], ['a']),
                    $this->s('single_choice', 2, 20, 'Titik P(-5, 4) dan Q(3, 4) dihubungkan oleh sebuah garis. Garis PQ tersebut sejajar dengan ...', ['Sumbu-Y', 'Sumbu-X', 'Garis y = x', 'Garis y = -x'], ['b']),
                    $this->s('multiple_choice', 2, 20, 'Pilihlah SEMUA titik yang terletak di Kuadran II!', ['(-3, 5)', '(4, 2)', '(-1, 7)', '(2, -6)'], ['a', 'c']),
                    $this->s('single_choice', 2, 20, 'Gradien garis dengan persamaan 2x - y + 6 = 0 adalah ...', ['-2', '1', '2', '6'], ['c']),
                    $this->s('essay', 3, 25, 'Diketahui fungsi f(x) = 3x - 5. Tentukan nilai f(4) dan nilai x jika f(x) = 13!', [], ['f(4) = 3(4) - 5 = 7. Jika 3x - 5 = 13 maka 3x = 18 sehingga x = 6.']),
                ],
            ],

            str_contains($key, 'ipa') => [
                'kisi_aktif'   => 'Sistem gerak manusia, Hukum Newton, usaha, pesawat sederhana, dan struktur tumbuhan.',
                'kisi_selesai' => 'Gerak benda, gaya, dan pesawat sederhana kelas VIII.',
                'soals_aktif'  => [
                    $this->s('single_choice', 1, 15, 'Kelainan tulang belakang yang melengkung ke arah samping disebut ...', ['Kifosis', 'Lordosis', 'Skoliosis', 'Osteoporosis'], ['c']),
                    $this->s('single_choice', 2, 20, 'Sebuah gaya 50 N mendorong balok hingga berpindah sejauh 4 meter. Usaha yang dilakukan adalah ... Joule.', ['12,5', '54', '100', '200'], ['d']),
                    $this->s('multiple_choice', 2, 20, 'Pilihlah SEMUA contoh pesawat sederhana yang termasuk bidang miring!', ['Tangga', 'Sekrup', 'Katrol tetap', 'Baji'], ['a', 'b', 'd']),
                    $this->s('single_choice', 2, 20, 'Bagian daun yang menjadi tempat utama berlangsungnya fotosintesis adalah jaringan ...', ['Epidermis', 'Palisade (tiang)', 'Xilem', 'Kambium'], ['b']),
                    $this->s('essay', 3, 25, 'Jelaskan bunyi Hukum II Newton dan berikan satu contoh penerapannya dalam kehidupan sehari-hari!', [], ['Percepatan benda berbanding lurus dengan resultan gaya dan berbanding terbalik dengan massanya (a = F/m). Contoh: mendorong troli belanja kosong lebih mudah daripada troli penuh.']),
                ],
            ],

            str_contains($key, 'ips') => [
                'kisi_aktif'   => 'Interaksi keruangan negara-negara ASEAN, mobilitas sosial, dan pluralitas masyarakat.',
                'kisi_selesai' => 'Karakteristik geografis dan kerja sama negara-negara ASEAN.',
                'soals_aktif'  => [
                    $this->s('single_choice', 1, 15, 'Negara anggota ASEAN yang memiliki pendapatan per kapita tertinggi dan bertumpu pada sektor jasa/perdagangan adalah ...', ['Malaysia', 'Singapura', 'Thailand', 'Brunei Darussalam'], ['b']),
                    $this->s('single_choice', 2, 20, 'Batas sebelah utara kawasan Asia Tenggara adalah ...', ['Samudra Hindia', 'Benua Australia', 'Republik Rakyat Tiongkok', 'Samudra Pasifik'], ['c']),
                    $this->s('multiple_choice', 2, 20, 'Pilihlah SEMUA negara pendiri ASEAN pada Deklarasi Bangkok 1967!', ['Indonesia', 'Vietnam', 'Singapura', 'Thailand'], ['a', 'c', 'd']),
                    $this->s('single_choice', 2, 20, 'Seorang guru SMP yang dipindahkan tugas menjadi guru di SMP lain tanpa perubahan jabatan mengalami mobilitas sosial ...', ['Vertikal naik', 'Vertikal turun', 'Horizontal', 'Antargenerasi'], ['c']),
                    $this->s('essay', 3, 25, 'Jelaskan dua dampak positif kerja sama ASEAN di bidang ekonomi bagi Indonesia!', [], ['Meningkatkan ekspor produk dalam negeri ke pasar ASEAN serta menarik investasi dan lapangan kerja baru.']),
                ],
            ],

            str_contains($key, 'indonesia') => [
                'kisi_aktif'   => 'Teks berita, iklan/slogan/poster, teks eksposisi, dan teks puisi.',
                'kisi_selesai' => 'Struktur dan kaidah kebahasaan teks berita dan slogan.',
                'soals_aktif'  => [
                    $this->s('single_choice', 1, 15, 'Kalimat yang berfungsi memberi informasi secara objektif sesuai fakta di lapangan terdapat pada teks ...', ['Puisi', 'Berita', 'Fabel', 'Pantun'], ['b']),
                    $this->s('single_choice', 2, 20, 'Konjungsi yang menyatakan hubungan sebab akibat dalam teks eksposisi adalah ...', ['Sedangkan', 'Melainkan', 'Oleh karena itu', 'Kemudian'], ['c']),
                    $this->s('multiple_choice', 2, 20, 'Pilihlah SEMUA unsur yang termasuk kaidah kebahasaan teks berita!', ['Kalimat langsung', 'Bahasa baku', 'Konjungsi temporal', 'Majas hiperbola berlebihan'], ['a', 'b', 'c']),
                    $this->s('single_choice', 2, 20, '"Buku adalah jendela dunia." Kalimat tersebut merupakan contoh ...', ['Slogan', 'Berita', 'Cerpen', 'Editorial'], ['a']),
                    $this->s('essay', 3, 25, 'Sebutkan dan jelaskan secara singkat tiga bagian struktur teks eksposisi!', [], ['1. Tesis (pengenalan isu/pendapat), 2. Rangkaian argumen (fakta/alasan pendukung), 3. Penegasan ulang (simpulan).']),
                ],
            ],

            str_contains($key, 'inggris') => [
                'kisi_aktif'   => 'Checking understanding, modal can/must, prohibition, greeting cards, and simple past tense.',
                'kisi_selesai' => 'Expressions of attention, ability, and obligation.',
                'soals_aktif'  => [
                    $this->s('single_choice', 1, 15, 'Teacher: "Do you understand what I mean?" Student: "..."', ['Yes, I am fine', 'Yes, Ma\'am. I get it.', 'See you later', 'You are welcome'], ['b']),
                    $this->s('single_choice', 2, 20, 'Look at the sign: "NO LITTERING". What does it mean?', ['We must throw rubbish here', 'We are not allowed to throw rubbish here', 'We can clean the park', 'We should buy a bin'], ['b']),
                    $this->s('multiple_choice', 2, 20, 'Select ALL irregular verbs in past tense (V2) form!', ['Went', 'Played', 'Wrote', 'Bought'], ['a', 'c', 'd']),
                    $this->s('single_choice', 2, 20, 'My brother ___ finish his homework before playing games.', ['must', 'musts', 'to must', 'musting'], ['a']),
                    $this->s('essay', 3, 25, 'Write two sentences using "can" (ability) and "must" (obligation) in school context!', [], ['I can solve math problems quickly. Students must wear neat uniforms at school.']),
                ],
            ],

            default => [
                'kisi_aktif'   => "Kompetensi dasar dan materi inti mata pelajaran {$namaMapel} kelas 8A semester ganjil.",
                'kisi_selesai' => "Evaluasi awal materi {$namaMapel} kelas 8A.",
                'soals_aktif'  => [
                    $this->s('single_choice', 1, 15, "Tujuan utama mempelajari kompetensi dasar pada mata pelajaran {$namaMapel} di kelas VIII adalah ...", ['Memahami konsep dan menerapkannya', 'Menghafal tanpa memahami', 'Mengabaikan praktik lapangan', 'Menunda evaluasi'], ['a']),
                    $this->s('single_choice', 2, 20, "Dalam pembelajaran {$namaMapel}, sumber belajar yang paling dapat dipertanggungjawabkan adalah ...", ['Buku teks resmi dan modul guru', 'Rumor tanpa sumber', 'Catatan tidak lengkap', 'Tebakan semata'], ['a']),
                    $this->s('multiple_choice', 2, 20, "Pilihlah SEMUA sikap yang mencerminkan pelajar Pancasila saat mengikuti ujian {$namaMapel}!", ['Jujur', 'Mandiri', 'Menyontek', 'Teliti'], ['a', 'b', 'd']),
                    $this->s('single_choice', 2, 20, "Jika menemukan kendala materi pada {$namaMapel}, langkah terbaik yang dilakukan siswa adalah ...", ['Berdiskusi dan bertanya kepada guru', 'Membiarkannya', 'Tidak mengerjakan tugas', 'Keluar kelas'], ['a']),
                    $this->s('essay', 3, 25, "Jelaskan satu konsep penting yang sudah kamu pelajari pada mata pelajaran {$namaMapel} dan contoh penerapannya!", [], ["Siswa menjelaskan konsep inti {$namaMapel} beserta contoh penerapannya dalam kehidupan sehari-hari."]),
                ],
            ],
        };
    }

    private function s(
        string $tipeSoal,
        int $kesulitan,
        float $bobot,
        string $pertanyaan,
        array $pilihan,
        array $kunciJawaban
    ): array {
        return [
            'tipe_soal'     => $tipeSoal,
            'kesulitan'     => $kesulitan,
            'bobot'         => $bobot,
            'pertanyaan'    => $pertanyaan,
            'pilihan'       => $pilihan,
            'kunci_jawaban' => $kunciJawaban,
        ];
    }
}
