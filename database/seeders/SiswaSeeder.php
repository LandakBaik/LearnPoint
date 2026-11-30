<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Inventory;
use App\Models\Item;
use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SiswaSeeder extends Seeder
{
    /**
     * Seeder data dummy siswa untuk pengujian (mencakup lintas kelas & agama).
     */
    public function run(): void
    {
        DB::transaction(function () {
            $activePeriodId = AcademicPeriod::currentId();
            Item::ensureDefaultCatalog();

            $fallbackKelas = Kelas::orderBy('tingkatan')->orderBy('nama_kelas')->first();

            $students = [
                [
                    'nis'           => '12345',
                    'nama_siswa'    => 'Budi Siswa',
                    'email'         => 'siswa@gmail.com',
                    'username'      => 'siswa',
                    'alamat'        => 'Jl. Pendidikan No. 123, Jember',
                    'tanggal_lahir' => '2013-01-10',
                    'jenis_kelamin' => 'L',
                    'agama'         => 'Islam',
                    'wali_murid'    => 'Orang Tua Budi',
                    'nohp_wali'     => '081234567890',
                    'kelas'         => '7A',
                    'angkatan'      => 2026,
                ],
                [
                    'nis'           => '12346',
                    'nama_siswa'    => 'Daniel Pratama',
                    'email'         => 'daniel@gmail.com',
                    'username'      => 'daniel',
                    'alamat'        => 'Jl. Pendidikan Jember',
                    'tanggal_lahir' => '2013-02-14',
                    'jenis_kelamin' => 'L',
                    'agama'         => 'Kristen',
                    'wali_murid'    => 'Yohanes Pratama',
                    'nohp_wali'     => '081234567891',
                    'kelas'         => '7A',
                    'angkatan'      => 2026,
                ],
                [
                    'nis'           => '12347',
                    'nama_siswa'    => 'Maria Fransiska',
                    'email'         => 'maria@gmail.com',
                    'username'      => 'maria',
                    'alamat'        => 'Jl. Pendidikan Jember',
                    'tanggal_lahir' => '2013-04-20',
                    'jenis_kelamin' => 'P',
                    'agama'         => 'Katolik',
                    'wali_murid'    => 'Antonius Susanto',
                    'nohp_wali'     => '081234567892',
                    'kelas'         => '7A',
                    'angkatan'      => 2026,
                ],
                [
                    'nis'           => '12348',
                    'nama_siswa'    => 'Siti Aisyah',
                    'email'         => 'aisyah@gmail.com',
                    'username'      => 'aisyah',
                    'alamat'        => 'Jl. Pendidikan Jember',
                    'tanggal_lahir' => '2013-06-10',
                    'jenis_kelamin' => 'P',
                    'agama'         => 'Islam',
                    'wali_murid'    => 'Ahmad Fauzi',
                    'nohp_wali'     => '081234567893',
                    'kelas'         => '7B',
                    'angkatan'      => 2026,
                ],
                [
                    'nis'           => '12349',
                    'nama_siswa'    => 'Made Wirawan',
                    'email'         => 'made@gmail.com',
                    'username'      => 'made',
                    'alamat'        => 'Jl. Pendidikan Jember',
                    'tanggal_lahir' => '2013-08-05',
                    'jenis_kelamin' => 'L',
                    'agama'         => 'Hindu',
                    'wali_murid'    => 'Wayan Sudarta',
                    'nohp_wali'     => '081234567894',
                    'kelas'         => '7B',
                    'angkatan'      => 2026,
                ],
                [
                    'nis'           => '12350',
                    'nama_siswa'    => 'Kevin Wijaya',
                    'email'         => 'kevin@gmail.com',
                    'username'      => 'kevin',
                    'alamat'        => 'Jl. Pendidikan Jember',
                    'tanggal_lahir' => '2013-09-18',
                    'jenis_kelamin' => 'L',
                    'agama'         => 'Buddha',
                    'wali_murid'    => 'Hendra Wijaya',
                    'nohp_wali'     => '081234567895',
                    'kelas'         => '7C',
                    'angkatan'      => 2026,
                ],
                [
                    'nis'           => '12351',
                    'nama_siswa'    => 'Mei Ling',
                    'email'         => 'meiling@gmail.com',
                    'username'      => 'meiling',
                    'alamat'        => 'Jl. Pendidikan Jember',
                    'tanggal_lahir' => '2012-11-22',
                    'jenis_kelamin' => 'P',
                    'agama'         => 'Konghucu',
                    'wali_murid'    => 'Budi Hartono',
                    'nohp_wali'     => '081234567896',
                    'kelas'         => '8A',
                    'angkatan'      => 2025,
                ],
                [
                    'nis'           => '12352',
                    'nama_siswa'    => 'Rizky Ramadhan',
                    'email'         => 'rizky@gmail.com',
                    'username'      => 'rizky',
                    'alamat'        => 'Jl. Koptu Berlian, Sumbersari, Jember',
                    'tanggal_lahir' => '2011-07-15',
                    'jenis_kelamin' => 'L',
                    'agama'         => 'Islam',
                    'wali_murid'    => 'Slamet Ramadhan',
                    'nohp_wali'     => '081234567897',
                    'kelas'         => '9A',
                    'angkatan'      => 2024,
                ],
            ];

            foreach ($students as $item) {
                $siswa = Siswa::updateOrCreate(
                    ['nis' => $item['nis']],
                    [
                        'nama_siswa'    => $item['nama_siswa'],
                        'alamat'        => $item['alamat'],
                        'tanggal_lahir' => $item['tanggal_lahir'],
                        'jenis_kelamin' => $item['jenis_kelamin'],
                        'agama'         => $item['agama'],
                        'wali_murid'    => $item['wali_murid'],
                        'nohp_wali'     => $item['nohp_wali'],
                        'angkatan'      => $item['angkatan'],
                        'status'        => 'aktif',
                    ]
                );

                User::updateOrCreate(
                    ['email' => $item['email']],
                    [
                        'name'     => $item['nama_siswa'],
                        'username' => $item['username'],
                        'password' => Hash::make('1234'),
                        'role'     => 'siswa',
                        'status'   => 'aktif',
                        'siswa_id' => $siswa->id,
                    ]
                );

                $targetKelas = Kelas::where('nama_kelas', $item['kelas'])->first() ?? $fallbackKelas;
                if ($targetKelas) {
                    AnggotaKelas::updateOrCreate(
                        [
                            'siswa_id'           => $siswa->id,
                            'academic_period_id' => $activePeriodId,
                        ],
                        [
                            'kelas_id' => $targetKelas->id,
                        ]
                    );
                }

                Inventory::initializeDefaultInventory($siswa);
            }
        });
    }
}
