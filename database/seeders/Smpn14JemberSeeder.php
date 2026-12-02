<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\Guru;
use App\Models\GuruMapel;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\PengampuKelas;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class Smpn14JemberSeeder extends Seeder
{
    /**
     * Seeder data resmi SMP Negeri 14 Jember (Semester Ganjil Tahun Pelajaran 2026/2027):
     * - 1 Kepala Sekolah (role: kepala_sekolah)
     * - 23 Guru (19 Pegawai Tetap ber-NIP 18 digit + 4 Honorer dengan NIP NULL) beserta akun login otomatis
     * - 13 Mata Pelajaran
     * - 15 Kelas (7A-7E, 8A-8E, 9A-9E) beserta Wali Kelas
     * - 195 Penempatan Pengampu Mapel per Kelas (13 mapel x 15 kelas, 1 guru per mapel per kelas)
     */
    public function run(): void
    {
        DB::transaction(function () {
            // 1. Pastikan Paket Tahun Ajaran 2026/2027 (Semester Ganjil & Genap) tersedia, dengan Ganjil aktif
            $period = AcademicPeriod::firstOrCreate(
                [
                    'tahun_ajaran' => '2026/2027',
                    'semester'     => 'ganjil',
                ],
                [
                    'tanggal_mulai'   => '2026-07-01',
                    'tanggal_selesai' => '2026-12-31',
                    'is_active'       => true,
                    'is_locked'       => false,
                ]
            );

            AcademicPeriod::firstOrCreate(
                [
                    'tahun_ajaran' => '2026/2027',
                    'semester'     => 'genap',
                ],
                [
                    'tanggal_mulai'   => '2027-01-01',
                    'tanggal_selesai' => '2027-06-30',
                    'is_active'       => false,
                    'is_locked'       => false,
                ]
            );

            if (!$period->is_active) {
                AcademicPeriod::where('id', '!=', $period->id)->update(['is_active' => false]);
                $period->update(['is_active' => true]);
            }

            // 2. Akun Kepala Sekolah (No. 1 — Jabatan: KS, Gol: IV/c, password: kepala_sekolah1234)
            User::updateOrCreate(
                ['username' => '197606011999122002'],
                [
                    'name'     => 'Tutuk Pancaningtyas S, S.Pd',
                    'email'    => '197606011999122002@learnpoint.sch.id',
                    'password' => Hash::make('kepala_sekolah1234'),
                    'role'     => 'kepala_sekolah',
                    'status'   => 'aktif',
                    'guru_id'  => null,
                    'siswa_id' => null,
                ]
            );

            // 3. Data 23 Guru (Kode 2 - 24)
            $guruDefinitions = [
                // Pegawai Tetap (PNS / PPPK — Wajib NIP 18 digit)
                2  => ['nama' => 'Maryanta, S.Pd.',                'nip' => '197010051999031010', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                3  => ['nama' => 'Maftujianah, S.Pd.',             'nip' => '196806032005012006', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                4  => ['nama' => 'Nur Aini, S.Pd.',                'nip' => '197404242007012017', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                5  => ['nama' => 'Dewi Retno Pribawati, S.Pd.',    'nip' => '197412292006042023', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                6  => ['nama' => 'Ellyzabeth Reny D, S.Pd.',       'nip' => '197011062008012017', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                7  => ['nama' => 'Elly Hindariyanti, S.Pd., M.Pd.','nip' => '197101212005012009', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                8  => ['nama' => 'Muhamad Qodri, S.Pd.',           'nip' => '198307112010011010', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                9  => ['nama' => 'Endah Sarisiswati, S.Pd.',       'nip' => '196806212021212001', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                10 => ['nama' => 'Harnik Astik, S.Pd.',            'nip' => '197108082021212004', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                11 => ['nama' => 'Nurul Munifah, S.Pd.',           'nip' => '197206192021212001', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                12 => ['nama' => 'Nur Ani Junaidah, S.Pd.',        'nip' => '197802222021212002', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                13 => ['nama' => 'Arsy Lihervinna, S.T.',          'nip' => '197804222021212003', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                14 => ['nama' => 'Dian Susiloningtyas, S.Pd',      'nip' => '198203072022212001', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                15 => ['nama' => 'Pramudya Catur N., S.Pd.',       'nip' => '198704062022212002', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                16 => ['nama' => 'Umi Kulsum, S.Ag.',              'nip' => '197011182023212002', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                17 => ['nama' => 'Fajriatul Munawaroh, S.ThI',     'nip' => '199010282025212026', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                18 => ['nama' => 'Ghamal Abdul Ghafar, S.Sos.',    'nip' => '198012312025211196', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                19 => ['nama' => 'Zainur Rofik, S.Pd.',            'nip' => '198803022025211095', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],
                20 => ['nama' => 'Kiki Heniati, S.Pd.',            'nip' => '198904142025212155', 'status_kepegawaian' => Guru::STATUS_PEGAWAI_TETAP],

                // Honorer (Gol: '-' — NIP NULL, username di-generate dari nama)
                21 => ['nama' => 'Achmad Effendi, S.Pd.',          'nip' => null, 'status_kepegawaian' => Guru::STATUS_HONORER],
                22 => ['nama' => 'Naufal Teguh Wijaya, S.Tr.T',    'nip' => null, 'status_kepegawaian' => Guru::STATUS_HONORER],
                23 => ['nama' => 'Puja Septi Pradani, S.Pd.',      'nip' => null, 'status_kepegawaian' => Guru::STATUS_HONORER],
                24 => ['nama' => 'Dwi Putri Hastutiningsih, S.Pd.','nip' => null, 'status_kepegawaian' => Guru::STATUS_HONORER],
            ];

            /** @var array<int, Guru> $gurusByKode */
            $gurusByKode = [];
            $defaultGuruPasswordHash = Hash::make('guru1234');

            foreach ($guruDefinitions as $kode => $item) {
                if ($item['nip'] !== null) {
                    $guru = Guru::updateOrCreate(
                        ['nip' => $item['nip']],
                        [
                            'nama'               => $item['nama'],
                            'status_kepegawaian' => $item['status_kepegawaian'],
                            'status'             => 'aktif',
                        ]
                    );
                } else {
                    $guru = Guru::updateOrCreate(
                        [
                            'nama'               => $item['nama'],
                            'status_kepegawaian' => Guru::STATUS_HONORER,
                        ],
                        [
                            'nip'    => null,
                            'status' => 'aktif',
                        ]
                    );
                }

                $gurusByKode[$kode] = $guru;

                // Buat / sinkronkan akun login guru (password default: guru1234)
                $existingUser = User::where('guru_id', $guru->id)->first();
                if ($existingUser) {
                    $existingUser->update([
                        'name'     => $guru->nama,
                        'password' => $defaultGuruPasswordHash,
                        'role'     => 'guru',
                        'status'   => 'aktif',
                    ]);
                } else {
                    $username = $item['status_kepegawaian'] === Guru::STATUS_PEGAWAI_TETAP
                        ? $item['nip']
                        : Guru::generateUsernameFromNama($item['nama']);

                    User::updateOrCreate(
                        ['username' => $username],
                        [
                            'name'     => $guru->nama,
                            'email'    => $username . '@guru.learnpoint.sch.id',
                            'password' => $defaultGuruPasswordHash,
                            'role'     => 'guru',
                            'status'   => 'aktif',
                            'guru_id'  => $guru->id,
                        ]
                    );
                }
            }

            // 4. Data 13 Mata Pelajaran
            $mapelDefinitions = [
                'IPA'              => ['kkm' => 75, 'tipe_mapel' => 'teori_dan_praktik', 'asset' => 0],
                'IPS'              => ['kkm' => 75, 'tipe_mapel' => 'teori',             'asset' => 1],
                'Bahasa Indonesia' => ['kkm' => 75, 'tipe_mapel' => 'teori',             'asset' => 2],
                'Bahasa Inggris'   => ['kkm' => 75, 'tipe_mapel' => 'teori',             'asset' => 3],
                'PJOK'             => ['kkm' => 75, 'tipe_mapel' => 'teori_dan_praktik', 'asset' => 0],
                'BTA'              => ['kkm' => 75, 'tipe_mapel' => 'teori_dan_praktik', 'asset' => 1],
                'Bahasa Daerah'    => ['kkm' => 75, 'tipe_mapel' => 'teori',             'asset' => 2],
                'PPKn'             => ['kkm' => 75, 'tipe_mapel' => 'teori',             'asset' => 3],
                'Matematika'       => ['kkm' => 75, 'tipe_mapel' => 'teori',             'asset' => 0],
                'BK'               => ['kkm' => 75, 'tipe_mapel' => 'teori',             'asset' => 1],
                'Prakarya'         => ['kkm' => 75, 'tipe_mapel' => 'teori_dan_praktik', 'asset' => 2],
                'PAI'              => ['kkm' => 75, 'tipe_mapel' => 'agama_islam',       'asset' => 3],
                'Informatika'      => ['kkm' => 75, 'tipe_mapel' => 'teori_dan_praktik', 'asset' => 0],
            ];

            /** @var array<string, Mapel> $mapelsByName */
            $mapelsByName = [];

            foreach ($mapelDefinitions as $namaMapel => $attrs) {
                $mapelsByName[$namaMapel] = Mapel::updateOrCreate(
                    ['nama_mapel' => $namaMapel],
                    $attrs
                );
            }

            // 5. Data 15 Kelas (7A-9E) beserta Wali Kelas dari baris WALI KELAS pada Jadwal
            $kelasDefinitions = [
                '7A' => ['tingkatan' => 7, 'wali_kode' => 23],
                '7B' => ['tingkatan' => 7, 'wali_kode' => 21],
                '7C' => ['tingkatan' => 7, 'wali_kode' => 3],
                '7D' => ['tingkatan' => 7, 'wali_kode' => 19],
                '7E' => ['tingkatan' => 7, 'wali_kode' => 24],
                '8A' => ['tingkatan' => 8, 'wali_kode' => 4],
                '8B' => ['tingkatan' => 8, 'wali_kode' => 7],
                '8C' => ['tingkatan' => 8, 'wali_kode' => 16],
                '8D' => ['tingkatan' => 8, 'wali_kode' => 12],
                '8E' => ['tingkatan' => 8, 'wali_kode' => 18],
                '9A' => ['tingkatan' => 9, 'wali_kode' => 11],
                '9B' => ['tingkatan' => 9, 'wali_kode' => 17],
                '9C' => ['tingkatan' => 9, 'wali_kode' => 6],
                '9D' => ['tingkatan' => 9, 'wali_kode' => 10],
                '9E' => ['tingkatan' => 9, 'wali_kode' => 20],
            ];

            /** @var array<string, Kelas> $kelasesByName */
            $kelasesByName = [];

            foreach ($kelasDefinitions as $namaKelas => $cfg) {
                $kelasesByName[$namaKelas] = Kelas::updateOrCreate(
                    ['nama_kelas' => $namaKelas],
                    [
                        'tingkatan' => $cfg['tingkatan'],
                        'guru_id'   => $gurusByKode[$cfg['wali_kode']]->id,
                    ]
                );
            }

            // 6. Penempatan Pengampu Mapel per Kelas berdasarkan Jadwal Semester Ganjil 2026/2027
            $allClasses = array_keys($kelasDefinitions);

            $pengampuMatrix = [
                // IPA (Maftujianah 5 kls, Pramudya 4 kls, Maryanta 6 kls)
                ['guru_kode' => 3,  'mapel' => 'IPA',              'kelases' => ['7A', '7B', '7C', '7D', '7E']],
                ['guru_kode' => 15, 'mapel' => 'IPA',              'kelases' => ['8A', '8B', '8C', '8D']],
                ['guru_kode' => 2,  'mapel' => 'IPA',              'kelases' => ['8E', '9A', '9B', '9C', '9D', '9E']],

                // IPS (Nur Aini 7 kls, Achmad Effendi 3 kls, Harnik Astik 5 kls)
                ['guru_kode' => 4,  'mapel' => 'IPS',              'kelases' => ['7A', '7B', '7C', '7D', '7E', '8A', '8B']],
                ['guru_kode' => 21, 'mapel' => 'IPS',              'kelases' => ['8C', '8D', '8E']],
                ['guru_kode' => 10, 'mapel' => 'IPS',              'kelases' => ['9A', '9B', '9C', '9D', '9E']],

                // Bahasa Indonesia (Dwi Putri 5 kls, Endah Sarisiswati 5 kls, Dewi Retno 5 kls)
                ['guru_kode' => 24, 'mapel' => 'Bahasa Indonesia', 'kelases' => ['7A', '7B', '7C', '7D', '7E']],
                ['guru_kode' => 9,  'mapel' => 'Bahasa Indonesia', 'kelases' => ['8A', '8B', '8C', '8D', '8E']],
                ['guru_kode' => 5,  'mapel' => 'Bahasa Indonesia', 'kelases' => ['9A', '9B', '9C', '9D', '9E']],

                // Bahasa Inggris (Elly Hindariyanti 7 kls, Ellyzabeth Reny 8 kls)
                ['guru_kode' => 7,  'mapel' => 'Bahasa Inggris',   'kelases' => ['7A', '7B', '7C', '7D', '7E', '8A', '8B']],
                ['guru_kode' => 6,  'mapel' => 'Bahasa Inggris',   'kelases' => ['8C', '8D', '8E', '9A', '9B', '9C', '9D', '9E']],

                // PJOK (Zainur Rofik 7 kls, Muhamad Qodri 8 kls)
                ['guru_kode' => 19, 'mapel' => 'PJOK',             'kelases' => ['7A', '7B', '7C', '7D', '7E', '8A', '8B']],
                ['guru_kode' => 8,  'mapel' => 'PJOK',             'kelases' => ['8C', '8D', '8E', '9A', '9B', '9C', '9D', '9E']],

                // BTA (Umi Kulsum 5 kls, Fajriatul Munawaroh 4 kls, Ghamal 4 kls, Muhamad Qodri 2 kls)
                ['guru_kode' => 16, 'mapel' => 'BTA',              'kelases' => ['7A', '7B', '7C', '7D', '7E']],
                ['guru_kode' => 17, 'mapel' => 'BTA',              'kelases' => ['8A', '9A', '9B', '9C']],
                ['guru_kode' => 18, 'mapel' => 'BTA',              'kelases' => ['8B', '8C', '8D', '8E']],
                ['guru_kode' => 8,  'mapel' => 'BTA',              'kelases' => ['9D', '9E']],

                // Bahasa Daerah (Achmad Effendi 7 kls, Zainur Rofik 3 kls, Harnik Astik 5 kls)
                ['guru_kode' => 21, 'mapel' => 'Bahasa Daerah',    'kelases' => ['7A', '7B', '8A', '8B', '8C', '8D', '8E']],
                ['guru_kode' => 19, 'mapel' => 'Bahasa Daerah',    'kelases' => ['7C', '7D', '7E']],
                ['guru_kode' => 10, 'mapel' => 'Bahasa Daerah',    'kelases' => ['9A', '9B', '9C', '9D', '9E']],

                // PPKn (Kiki Heniati 5 kls, Nurul Munifah 10 kls)
                ['guru_kode' => 20, 'mapel' => 'PPKn',             'kelases' => ['7A', '7B', '7C', '7D', '7E']],
                ['guru_kode' => 11, 'mapel' => 'PPKn',             'kelases' => ['8A', '8B', '8C', '8D', '8E', '9A', '9B', '9C', '9D', '9E']],

                // Matematika (Puja Septi 4 kls, Nur Ani Junaidah 6 kls, Arsy Lihervinna 5 kls)
                ['guru_kode' => 23, 'mapel' => 'Matematika',       'kelases' => ['7A', '7B', '7C', '7D']],
                ['guru_kode' => 12, 'mapel' => 'Matematika',       'kelases' => ['7E', '8A', '8B', '8C', '8D', '8E']],
                ['guru_kode' => 13, 'mapel' => 'Matematika',       'kelases' => ['9A', '9B', '9C', '9D', '9E']],

                // BK (Dian Susiloningtyas — seluruh kelas 7, 8, 9)
                ['guru_kode' => 14, 'mapel' => 'BK',               'kelases' => $allClasses],

                // Prakarya (Puja Septi 5 kls, Ghamal 2 kls, Kiki Heniati 6 kls, Pramudya 2 kls)
                ['guru_kode' => 23, 'mapel' => 'Prakarya',         'kelases' => ['7A', '7B', '7C', '7D', '7E']],
                ['guru_kode' => 18, 'mapel' => 'Prakarya',         'kelases' => ['8A', '8B']],
                ['guru_kode' => 20, 'mapel' => 'Prakarya',         'kelases' => ['8C', '8D', '8E', '9C', '9D', '9E']],
                ['guru_kode' => 15, 'mapel' => 'Prakarya',         'kelases' => ['9A', '9B']],

                // PAI (Umi Kulsum 8 kls, Fajriatul Munawaroh 7 kls)
                ['guru_kode' => 16, 'mapel' => 'PAI',              'kelases' => ['7A', '7B', '7C', '7D', '7E', '8A', '8B', '8C']],
                ['guru_kode' => 17, 'mapel' => 'PAI',              'kelases' => ['8D', '8E', '9A', '9B', '9C', '9D', '9E']],

                // Informatika (Naufal Teguh Wijaya 10 kls, Ghamal Abdul Ghafar 5 kls)
                ['guru_kode' => 22, 'mapel' => 'Informatika',      'kelases' => ['7A', '7B', '7C', '7D', '7E', '8A', '8B', '8C', '8D', '8E']],
                ['guru_kode' => 18, 'mapel' => 'Informatika',      'kelases' => ['9A', '9B', '9C', '9D', '9E']],
            ];

            foreach ($pengampuMatrix as $row) {
                $guru = $gurusByKode[$row['guru_kode']];
                $mapel = $mapelsByName[$row['mapel']];

                $guruMapel = GuruMapel::firstOrCreate([
                    'guru_id'  => $guru->id,
                    'mapel_id' => $mapel->id,
                ]);

                foreach ($row['kelases'] as $namaKelas) {
                    $kelas = $kelasesByName[$namaKelas];

                    PengampuKelas::firstOrCreate([
                        'guru_mapel_id'      => $guruMapel->id,
                        'kelas_id'           => $kelas->id,
                        'academic_period_id' => $period->id,
                    ]);
                }
            }
        });
    }
}
