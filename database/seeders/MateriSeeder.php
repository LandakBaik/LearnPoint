<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\Materi;
use App\Models\PengampuKelas;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MateriSeeder extends Seeder
{
    /**
     * Seeder data materi pembelajaran terhubung ke pengampu mapel & kelas SMPN 14 Jember.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $periodId = AcademicPeriod::currentId();

            $materiDefinitions = [
                [
                    'mapel'       => 'IPA',
                    'kelases'     => ['7A', '7B', '7C'],
                    'tingkatan'   => 7,
                    'judul'       => 'Hakikat Ilmu Sains, Pengukuran, dan Metode Ilmiah',
                    'deskripsi'   => 'Memahami cabang-cabang ilmu sains, besaran pokok dan turunan, satuan baku (SI), serta langkah-langkah metode ilmiah dalam percobaan laboratorium.',
                    'url_youtube' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                ],
                [
                    'mapel'       => 'Matematika',
                    'kelases'     => ['7A', '7B', '7C'],
                    'tingkatan'   => 7,
                    'judul'       => 'Bilangan Bulat dan Operasi Hitung Campuran',
                    'deskripsi'   => 'Konsep bilangan bulat positif dan negatif, garis bilangan, sifat komutatif/asosiatif/distributif, serta penerapan operasi hitung dalam kehidupan sehari-hari.',
                    'url_youtube' => null,
                ],
                [
                    'mapel'       => 'Bahasa Indonesia',
                    'kelases'     => ['7A', '7B', '7C'],
                    'tingkatan'   => 7,
                    'judul'       => 'Teks Deskripsi: Struktur, Ciri Kebahasaan, dan Penyusunan',
                    'deskripsi'   => 'Mengidentifikasi struktur teks deskripsi (identifikasi, deskripsi bagian, simpulan) serta penggunaan majas dan kata konkret untuk menggambarkan objek secara hidup.',
                    'url_youtube' => null,
                ],
                [
                    'mapel'       => 'Bahasa Inggris',
                    'kelases'     => ['7A', '7B'],
                    'tingkatan'   => 7,
                    'judul'       => 'Self Introduction, Greetings, and Leave-Taking',
                    'deskripsi'   => 'Ungkapan sapaan (greetings), perkenalan diri dan orang lain, serta salam perpisahan dalam percakapan sehari-hari secara sopan.',
                    'url_youtube' => null,
                ],
                [
                    'mapel'       => 'Informatika',
                    'kelases'     => ['7A', '7B', '7C'],
                    'tingkatan'   => 7,
                    'judul'       => 'Berpikir Komputasional: Dekomposisi dan Pengenalan Pola',
                    'deskripsi'   => 'Dasar berpikir komputasional (computational thinking): dekomposisi masalah, pengenalan pola, abstraksi, dan perancangan algoritma sederhana.',
                    'url_youtube' => null,
                ],
                [
                    'mapel'       => 'PAI',
                    'kelases'     => ['7A', '7B', '7C'],
                    'tingkatan'   => 7,
                    'judul'       => 'Al-Qur\'an dan Sunah sebagai Pedoman Hidup',
                    'deskripsi'   => 'Memahami kedudukan Al-Qur\'an dan Hadis sebagai sumber hukum Islam, hukum bacaan Alif Lam Syamsiyah & Qamariyah, serta penerapannya.',
                    'url_youtube' => null,
                ],
                [
                    'mapel'       => 'IPA',
                    'kelases'     => ['8A'],
                    'tingkatan'   => 8,
                    'judul'       => 'Pengenalan Sel: Struktur Sel Hewan dan Sel Tumbuhan',
                    'deskripsi'   => 'Mempelajari bagian-bagian mikroskop, organel sel beserta fungsinya, serta perbedaan mendasar antara sel hewan dan sel tumbuhan.',
                    'url_youtube' => null,
                ],
                [
                    'mapel'       => 'Matematika',
                    'kelases'     => ['8A'],
                    'tingkatan'   => 8,
                    'judul'       => 'Bilangan Berpangkat dan Bentuk Akar',
                    'deskripsi'   => 'Sifat-sifat eksponen bilangan bulat positif, nol, dan negatif, operasi bentuk akar, serta notasi ilmiah.',
                    'url_youtube' => null,
                ],
                [
                    'mapel'       => 'IPA',
                    'kelases'     => ['9A'],
                    'tingkatan'   => 9,
                    'judul'       => 'Pertumbuhan dan Perkembangan Makhluk Hidup',
                    'deskripsi'   => 'Faktor internal dan eksternal yang memengaruhi pertumbuhan serta perkembangan pada manusia, hewan, dan tumbuhan.',
                    'url_youtube' => null,
                ],
                [
                    'mapel'       => 'Informatika',
                    'kelases'     => ['9A'],
                    'tingkatan'   => 9,
                    'judul'       => 'Struktur Data Dasar dan Pemecahan Masalah Algoritmik',
                    'deskripsi'   => 'Pengenalan struktur data pohon (tree) dan graf (graph) sederhana serta penerapannya pada pencarian rute terpendek.',
                    'url_youtube' => null,
                ],
            ];

            foreach ($materiDefinitions as $index => $item) {
                $pengampus = PengampuKelas::query()
                    ->where('academic_period_id', $periodId)
                    ->whereHas('guruMapel.mapel', fn ($q) => $q->where('nama_mapel', $item['mapel']))
                    ->whereHas('kelas', fn ($q) => $q->whereIn('nama_kelas', $item['kelases']))
                    ->with('guruMapel')
                    ->get();

                if ($pengampus->isEmpty()) {
                    continue;
                }

                // Kelompokkan berdasarkan guru_mapel_id agar 1 materi dimiliki tepat 1 guru pengampu
                foreach ($pengampus->groupBy('guru_mapel_id') as $guruMapelId => $groupPengampus) {
                    $guruMapel = $groupPengampus->first()->guruMapel;

                    $materi = Materi::updateOrCreate(
                        [
                            'guru_mapel_id' => $guruMapelId,
                            'judul'         => $item['judul'],
                        ],
                        [
                            'guru_id'             => $guruMapel->guru_id,
                            'tingkatan'           => $item['tingkatan'],
                            'deskripsi'           => $item['deskripsi'],
                            'url_youtube'         => $item['url_youtube'],
                            'status'              => 'published',
                            'published_at'        => now()->subDays(max(1, 10 - $index)),
                            'notifikasi_terkirim' => true,
                        ]
                    );

                    $materi->pengampuKelases()->syncWithoutDetaching(
                        $groupPengampus->pluck('id')->all()
                    );
                }
            }
        });
    }
}
