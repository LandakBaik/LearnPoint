<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\PengampuKelas;
use App\Models\Tugas;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TugasSeeder extends Seeder
{
    /**
     * Seeder data tugas pembelajaran terhubung ke pengampu mapel & kelas SMPN 14 Jember.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $periodId = AcademicPeriod::currentId();

            $tugasDefinitions = [
                [
                    'mapel'         => 'IPA',
                    'kelases'       => ['7A', '7B', '7C'],
                    'judul'         => 'Laporan Praktikum Pengukuran Panjang dan Massa',
                    'deskripsi'     => 'Lakukan pengukuran terhadap 5 benda di sekitar rumah menggunakan penggaris/meteran, catat hasilnya dalam satuan cm dan meter, lalu unggah laporan dalam format PDF.',
                    'tipe'          => 'upload',
                    'deadline_days' => 7,
                ],
                [
                    'mapel'         => 'Matematika',
                    'kelases'       => ['7A', '7B', '7C'],
                    'judul'         => 'Latihan Soal Operasi Hitung Bilangan Bulat',
                    'deskripsi'     => 'Kerjakan 10 soal cerita operasi hitung campuran bilangan bulat pada buku tulis, tuliskan langkah penyelesaian dengan rapi, lalu foto dan unggah jawabanmu.',
                    'tipe'          => 'upload',
                    'deadline_days' => 5,
                ],
                [
                    'mapel'         => 'Bahasa Indonesia',
                    'kelases'       => ['7A', '7B', '7C'],
                    'judul'         => 'Menulis Teks Deskripsi Lingkungan Sekolah',
                    'deskripsi'     => 'Buatlah teks deskripsi minimal 3 paragraf tentang salah satu sudut favorit di SMP Negeri 14 Jember dengan memperhatikan struktur dan kaidah kebahasaan.',
                    'tipe'          => 'upload',
                    'deadline_days' => 10,
                ],
                [
                    'mapel'         => 'Bahasa Inggris',
                    'kelases'       => ['7A', '7B'],
                    'judul'         => 'Dialogue Writing: Introducing Yourself and a Friend',
                    'deskripsi'     => 'Tuliskan teks percakapan singkat dalam bahasa Inggris antara dua siswa baru yang saling berkenalan (minimal 8 baris dialog).',
                    'tipe'          => 'upload',
                    'deadline_days' => 6,
                ],
                [
                    'mapel'         => 'Informatika',
                    'kelases'       => ['7A', '7B', '7C'],
                    'judul'         => 'Membuat Flowchart Algoritma Aktivitas Harian',
                    'deskripsi'     => 'Rancang diagram alir (flowchart) untuk langkah-langkah persiapan berangkat sekolah secara runtut menggunakan simbol flowchart standar.',
                    'tipe'          => 'upload',
                    'deadline_days' => 8,
                ],
                [
                    'mapel'         => 'PAI',
                    'kelases'       => ['7A', '7B', '7C'],
                    'judul'         => 'Identifikasi Hukum Bacaan Alif Lam pada QS. An-Nisa',
                    'deskripsi'     => 'Temukan masing-masing 5 contoh bacaan Alif Lam Syamsiyah dan Alif Lam Qamariyah beserta alasan hukum bacaannya.',
                    'tipe'          => 'upload',
                    'deadline_days' => 9,
                ],
                [
                    'mapel'         => 'IPA',
                    'kelases'       => ['8A'],
                    'judul'         => 'Perbandingan Organel Sel Hewan dan Sel Tumbuhan',
                    'deskripsi'     => 'Buat tabel perbandingan struktur organel sel hewan dan sel tumbuhan beserta fungsi masing-masing organel.',
                    'tipe'          => 'upload',
                    'deadline_days' => 7,
                ],
                [
                    'mapel'         => 'Matematika',
                    'kelases'       => ['8A'],
                    'judul'         => 'Penyederhanaan Bilangan Berpangkat & Bentuk Akar',
                    'deskripsi'     => 'Selesaikan latihan soal penyederhanaan bilangan berpangkat dan rasionalisasi penyebut bentuk akar.',
                    'tipe'          => 'upload',
                    'deadline_days' => 6,
                ],
                [
                    'mapel'         => 'IPA',
                    'kelases'       => ['9A'],
                    'judul'         => 'Pengamatan Pertumbuhan Kecambah Kacang Hijau',
                    'deskripsi'     => 'Amati tinggi kecambah selama 5 hari di tempat terang dan gelap, buat grafik pertumbuhannya, dan simpulkan pengaruh cahaya terhadap pertumbuhan.',
                    'tipe'          => 'upload',
                    'deadline_days' => 12,
                ],
            ];

            foreach ($tugasDefinitions as $item) {
                $pengampus = PengampuKelas::query()
                    ->where('academic_period_id', $periodId)
                    ->whereHas('guruMapel.mapel', fn ($q) => $q->where('nama_mapel', $item['mapel']))
                    ->whereHas('kelas', fn ($q) => $q->whereIn('nama_kelas', $item['kelases']))
                    ->get();

                foreach ($pengampus as $pk) {
                    Tugas::updateOrCreate(
                        [
                            'pengampu_kelas_id' => $pk->id,
                            'judul'             => $item['judul'],
                        ],
                        [
                            'deskripsi' => $item['deskripsi'],
                            'tipe'      => $item['tipe'],
                            'deadline'  => now()->addDays($item['deadline_days'])->setTime(23, 59, 0),
                        ]
                    );
                }
            }
        });
    }
}
