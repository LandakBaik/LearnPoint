<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\PengampuKelas;
use App\Models\Soal;
use App\Models\Ujian;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UjianSeeder extends Seeder
{
    /**
     * Seeder data ujian beserta butir soal (pilihan ganda & essay) SMPN 14 Jember.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $periodId = AcademicPeriod::currentId();

            $ujianDefinitions = [
                [
                    'grup'         => 'GRP-IPA-7-UH1',
                    'mapel'        => 'IPA',
                    'kelases'      => ['7A', '7B', '7C'],
                    'judul'        => 'Ulangan Harian 1 IPA: Pengukuran & Metode Ilmiah',
                    'kisi_kisi'    => 'Besaran pokok, satuan internasional (SI), alat ukur panjang/massa/waktu, dan langkah metode ilmiah.',
                    'durasi_menit' => 60,
                    'kkm'          => 75,
                    'token'        => 'IPA701',
                    'soals'        => [
                        [
                            'pertanyaan'    => 'Satuan Sistem Internasional (SI) untuk besaran pokok panjang adalah...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => 'Sentimeter', 'b' => 'Meter', 'c' => 'Kilometer', 'd' => 'Milimeter'],
                            'kunci_jawaban' => 'b',
                            'bobot'         => 25,
                            'kesulitan'     => 1,
                        ],
                        [
                            'pertanyaan'    => 'Alat ukur yang paling tepat digunakan untuk mengukur diameter dalam sebuah cincin dengan ketelitian 0,01 cm adalah...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => 'Mistar', 'b' => 'Neraca Ohaus', 'c' => 'Jangka Sorong', 'd' => 'Stopwatch'],
                            'kunci_jawaban' => 'c',
                            'bobot'         => 25,
                            'kesulitan'     => 2,
                        ],
                        [
                            'pertanyaan'    => 'Dugaan sementara yang dirumuskan sebelum melakukan percobaan dalam metode ilmiah disebut...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => 'Observasi', 'b' => 'Hipotesis', 'c' => 'Kesimpulan', 'd' => 'Variabel kontrol'],
                            'kunci_jawaban' => 'b',
                            'bobot'         => 25,
                            'kesulitan'     => 1,
                        ],
                        [
                            'pertanyaan'    => 'Jelaskan perbedaan antara besaran pokok dan besaran turunan beserta masing-masing 2 contohnya!',
                            'tipe_soal'     => 'essay',
                            'pilihan'       => [],
                            'kunci_jawaban' => [],
                            'bobot'         => 25,
                            'kesulitan'     => 2,
                        ],
                    ],
                ],
                [
                    'grup'         => 'GRP-MTK-7-UH1',
                    'mapel'        => 'Matematika',
                    'kelases'      => ['7A', '7B', '7C'],
                    'judul'        => 'Ulangan Harian 1 Matematika: Bilangan Bulat',
                    'kisi_kisi'    => 'Operasi penjumlahan, pengurangan, perkalian, pembagian bilangan bulat, dan soal cerita.',
                    'durasi_menit' => 60,
                    'kkm'          => 75,
                    'token'        => 'MTK701',
                    'soals'        => [
                        [
                            'pertanyaan'    => 'Hasil dari (-15) + 28 - (-7) adalah...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => '6', 'b' => '13', 'c' => '20', 'd' => '26'],
                            'kunci_jawaban' => 'c',
                            'bobot'         => 25,
                            'kesulitan'     => 1,
                        ],
                        [
                            'pertanyaan'    => 'Hasil dari (-6) x 4 : (-3) adalah...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => '-8', 'b' => '-6', 'c' => '6', 'd' => '8'],
                            'kunci_jawaban' => 'd',
                            'bobot'         => 25,
                            'kesulitan'     => 1,
                        ],
                        [
                            'pertanyaan'    => 'Suhu di dalam kulkas mula-mula -4°C. Saat listrik padam, suhu naik 2°C setiap 10 menit. Suhu kulkas setelah 30 menit adalah...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => '-2°C', 'b' => '0°C', 'c' => '2°C', 'd' => '4°C'],
                            'kunci_jawaban' => 'c',
                            'bobot'         => 25,
                            'kesulitan'     => 2,
                        ],
                        [
                            'pertanyaan'    => 'Seorang penyelam berada pada kedalaman 18 meter di bawah permukaan laut. Kemudian ia naik 7 meter dan turun lagi 5 meter. Tentukan posisi penyelam sekarang terhadap permukaan laut beserta caranya!',
                            'tipe_soal'     => 'essay',
                            'pilihan'       => [],
                            'kunci_jawaban' => [],
                            'bobot'         => 25,
                            'kesulitan'     => 2,
                        ],
                    ],
                ],
                [
                    'grup'         => 'GRP-INF-7-UH1',
                    'mapel'        => 'Informatika',
                    'kelases'      => ['7A', '7B'],
                    'judul'        => 'Ulangan Harian 1 Informatika: Berpikir Komputasional',
                    'kisi_kisi'    => 'Dekomposisi, pengenalan pola, abstraksi, dan algoritma.',
                    'durasi_menit' => 45,
                    'kkm'          => 75,
                    'token'        => 'INF701',
                    'soals'        => [
                        [
                            'pertanyaan'    => 'Proses memecah masalah kompleks menjadi bagian-bagian kecil agar lebih mudah diselesaikan disebut...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => 'Abstraksi', 'b' => 'Dekomposisi', 'c' => 'Kompilasi', 'd' => 'Enkripsi'],
                            'kunci_jawaban' => 'b',
                            'bobot'         => 50,
                            'kesulitan'     => 1,
                        ],
                        [
                            'pertanyaan'    => 'Urutan langkah-langkah logis dan sistematis untuk menyelesaikan suatu masalah disebut...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => 'Algoritma', 'b' => 'Hardware', 'c' => 'Database', 'd' => 'Browser'],
                            'kunci_jawaban' => 'a',
                            'bobot'         => 50,
                            'kesulitan'     => 1,
                        ],
                    ],
                ],
                [
                    'grup'         => 'GRP-IPA-8-UH1',
                    'mapel'        => 'IPA',
                    'kelases'      => ['8A'],
                    'judul'        => 'Ulangan Harian 1 IPA: Pengenalan Sel',
                    'kisi_kisi'    => 'Organel sel, perbedaan sel hewan dan sel tumbuhan, serta penggunaan mikroskop.',
                    'durasi_menit' => 60,
                    'kkm'          => 75,
                    'token'        => 'IPA801',
                    'soals'        => [
                        [
                            'pertanyaan'    => 'Organel sel yang berfungsi sebagai tempat respirasi seluler dan penghasil energi (ATP) adalah...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => 'Ribosom', 'b' => 'Mitokondria', 'c' => 'Vakuola', 'd' => 'Dinding sel'],
                            'kunci_jawaban' => 'b',
                            'bobot'         => 50,
                            'kesulitan'     => 1,
                        ],
                        [
                            'pertanyaan'    => 'Bagian sel yang hanya dimiliki oleh sel tumbuhan dan berperan dalam fotosintesis adalah...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => 'Kloroplas', 'b' => 'Membran sel', 'c' => 'Sitoplasma', 'd' => 'Inti sel'],
                            'kunci_jawaban' => 'a',
                            'bobot'         => 50,
                            'kesulitan'     => 1,
                        ],
                    ],
                ],
                [
                    'grup'         => 'GRP-IPA-9-UH1',
                    'mapel'        => 'IPA',
                    'kelases'      => ['9A'],
                    'judul'        => 'Ulangan Harian 1 IPA: Pertumbuhan dan Perkembangan',
                    'kisi_kisi'    => 'Pertumbuhan primer/sekunder, metamorfosis, dan hormon tumbuhan.',
                    'durasi_menit' => 60,
                    'kkm'          => 75,
                    'token'        => 'IPA901',
                    'soals'        => [
                        [
                            'pertanyaan'    => 'Hormon tumbuhan yang berperan merangsang pemanjangan batang dan pertumbuhan akar adalah...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => 'Auksin', 'b' => 'Asam absisat', 'c' => 'Etilen', 'd' => 'Insulin'],
                            'kunci_jawaban' => 'a',
                            'bobot'         => 50,
                            'kesulitan'     => 2,
                        ],
                        [
                            'pertanyaan'    => 'Proses perubahan bentuk tubuh secara bertahap pada kupu-kupu dari telur hingga imago disebut...',
                            'tipe_soal'     => 'single_choice',
                            'pilihan'       => ['a' => 'Metagenesis', 'b' => 'Metamorfosis sempurna', 'c' => 'Metamorfosis tidak sempurna', 'd' => 'Fragmentasi'],
                            'kunci_jawaban' => 'b',
                            'bobot'         => 50,
                            'kesulitan'     => 1,
                        ],
                    ],
                ],
            ];

            foreach ($ujianDefinitions as $item) {
                $pengampus = PengampuKelas::query()
                    ->where('academic_period_id', $periodId)
                    ->whereHas('guruMapel.mapel', fn ($q) => $q->where('nama_mapel', $item['mapel']))
                    ->whereHas('kelas', fn ($q) => $q->whereIn('nama_kelas', $item['kelases']))
                    ->get();

                foreach ($pengampus as $pk) {
                    $ujian = Ujian::updateOrCreate(
                        [
                            'pengampu_kelas_id' => $pk->id,
                            'judul'             => $item['judul'],
                        ],
                        [
                            'id_grup_ujian'   => $item['grup'],
                            'kisi_kisi'       => $item['kisi_kisi'],
                            'durasi_menit'    => $item['durasi_menit'],
                            'kkm'             => $item['kkm'],
                            'tampilkan_nilai' => true,
                            'waktu_mulai'     => now()->subHour(),
                            'deadline'        => now()->addDays(7)->setTime(23, 59, 0),
                            'status'          => 'published',
                            'is_archived'     => false,
                            'jenis_ujian'     => 'reguler',
                            'token'           => $item['token'],
                            'dipublikasi_at'  => now()->subHour(),
                        ]
                    );

                    foreach ($item['soals'] as $idx => $soalData) {
                        Soal::updateOrCreate(
                            [
                                'ujian_id' => $ujian->id,
                                'urutan'   => $idx + 1,
                            ],
                            [
                                'pertanyaan'    => $soalData['pertanyaan'],
                                'tipe_soal'     => $soalData['tipe_soal'],
                                'pilihan'       => $soalData['pilihan'],
                                'kunci_jawaban' => $soalData['kunci_jawaban'],
                                'bobot'         => $soalData['bobot'],
                                'kesulitan'     => $soalData['kesulitan'],
                            ]
                        );
                    }
                }
            }
        });
    }
}
