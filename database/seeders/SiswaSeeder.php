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
     * Seeder 200 data dummy siswa yang terbagi merata ke seluruh kelas (7A-9E).
     * - 1 akun demo utama: Budi Siswa (username: siswa, email: siswa@gmail.com, password: siswa1234)
     * - 199 akun siswa tambahan: NIS 260002 s.d. 260200 (username: NIS, password: siswa1234)
     */
    public function run(): void
    {
        DB::transaction(function () {
            $activePeriodId = AcademicPeriod::currentId();
            Item::ensureDefaultCatalog();

            $kelases = Kelas::orderBy('tingkatan')->orderBy('nama_kelas')->get()->values();
            if ($kelases->isEmpty()) {
                return;
            }

            // Hash password sekali di luar loop agar proses seeding 200 siswa tetap sangat cepat
            $defaultPasswordHash = Hash::make('siswa1234');

            $maleFirstNames = [
                'Ahmad', 'Aditya', 'Bagas', 'Bima', 'Candra', 'Dafa', 'Dimas', 'Eko', 'Fajar', 'Farhan',
                'Galih', 'Gilang', 'Hafiz', 'Hendra', 'Ilham', 'Irfan', 'Joko', 'Kevin', 'Luthfi', 'Mahendra',
                'Naufal', 'Pandu', 'Rafi', 'Raka', 'Rendi', 'Reza', 'Rizky', 'Satria', 'Taufik', 'Wahyu',
                'Yoga', 'Yusuf', 'Zaki', 'Arif', 'Bayu', 'Danu', 'Fikri', 'Haris', 'Nanda', 'Rama',
            ];

            $femaleFirstNames = [
                'Aisyah', 'Alya', 'Amelia', 'Anisa', 'Aulia', 'Bunga', 'Citra', 'Desi', 'Dewi', 'Dina',
                'Eka', 'Farah', 'Fitri', 'Gita', 'Hana', 'Indah', 'Intan', 'Kartika', 'Keyla', 'Laras',
                'Lestari', 'Maya', 'Melati', 'Nabila', 'Nadia', 'Nisa', 'Putri', 'Rahma', 'Rani', 'Riska',
                'Salsa', 'Sari', 'Siti', 'Syifa', 'Tiara', 'Vina', 'Wulan', 'Yulia', 'Zahra', 'Nayla',
            ];

            $lastNames = [
                'Pratama', 'Saputra', 'Wijaya', 'Santoso', 'Hidayat', 'Nugroho', 'Ramadhan', 'Kurniawan',
                'Setiawan', 'Permana', 'Maulana', 'Wibowo', 'Firmansyah', 'Gunawan', 'Hartono', 'Kusuma',
                'Lestari', 'Maharani', 'Oktaviani', 'Puspita', 'Rahmawati', 'Safitri', 'Utami', 'Wulandari',
                'Anggraini', 'Cahyani', 'Handayani', 'Mulyani', 'Novita', 'Suryani',
            ];

            $parentFirstNames = [
                'Slamet', 'Bambang', 'Agus', 'Hendra', 'Suyanto', 'Mulyono', 'Supriyadi', 'Sutrisno',
                'Ahmad', 'Yohanes', 'Antonius', 'Wayan', 'Budi', 'Siti', 'Sri', 'Endang', 'Rina', 'Wati',
            ];

            $streets = [
                'Jl. Koptu Berlian', 'Jl. Kalimantan', 'Jl. Jawa', 'Jl. Mastrip', 'Jl. Karimata',
                'Jl. Sumatra', 'Jl. PB Sudirman', 'Jl. Gajah Mada', 'Jl. Sultan Agung', 'Jl. Hayam Wuruk',
                'Jl. Basuki Rahmat', 'Jl. Letjen Panjaitan', 'Jl. Riau', 'Jl. Trunojoyo', 'Jl. Ahmad Yani',
            ];

            $districts = ['Sumbersari', 'Patrang', 'Kaliwates', 'Pakusari', 'Arjasa'];

            // Distribusi agama realistis (mayoritas Islam + variasi Kristen, Katolik, Hindu, Buddha, Konghucu)
            $agamaPool = [
                'Islam', 'Islam', 'Islam', 'Islam', 'Islam', 'Islam', 'Islam', 'Islam',
                'Islam', 'Islam', 'Islam', 'Islam', 'Islam', 'Islam', 'Islam',
                'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu',
            ];

            $totalStudents = 200;
            $kelasCount = $kelases->count();

            for ($i = 0; $i < $totalStudents; $i++) {
                $targetKelas = $kelases[$i % $kelasCount];
                $tingkatan = (int) ($targetKelas->tingkatan ?? 7);

                // Tahun angkatan & rentang tahun lahir realistis sesuai tingkatan kelas
                $angkatan = match ($tingkatan) {
                    9       => 2024,
                    8       => 2025,
                    default => 2026,
                };
                $birthYear = $angkatan - 13;
                $birthMonth = ($i % 12) + 1;
                $birthDay = (($i * 7) % 28) + 1;
                $tanggalLahir = sprintf('%04d-%02d-%02d', $birthYear, $birthMonth, $birthDay);

                if ($i === 0) {
                    // Akun demo utama tetap dipertahankan
                    $nis = '12345';
                    $namaSiswa = 'Budi Siswa';
                    $jenisKelamin = 'L';
                    $agama = 'Islam';
                    $username = 'siswa';
                    $email = 'siswa@gmail.com';
                    $waliMurid = 'Orang Tua Budi';
                    $nohpWali = '081234567890';
                    $alamat = 'Jl. Pendidikan No. 123, Sumbersari, Jember';
                } else {
                    $nis = (string) (260001 + $i); // 260002 .. 260200 (6 digit)
                    $isMale = ($i % 2 === 1);
                    $jenisKelamin = $isMale ? 'L' : 'P';

                    $firstPool = $isMale ? $maleFirstNames : $femaleFirstNames;
                    $firstName = $firstPool[intdiv($i, 2) % count($firstPool)];
                    $lastName = $lastNames[($i + intdiv($i, count($firstPool)) * 3) % count($lastNames)];
                    $namaSiswa = "{$firstName} {$lastName}";

                    $agama = $agamaPool[$i % count($agamaPool)];
                    $username = $nis;
                    $email = "{$nis}@siswa.learnpoint.sch.id";

                    $parentFirst = $parentFirstNames[$i % count($parentFirstNames)];
                    $waliMurid = "{$parentFirst} {$lastName}";
                    $nohpWali = '0812' . str_pad((string) (34560000 + $i), 8, '0', STR_PAD_LEFT);

                    $street = $streets[$i % count($streets)];
                    $district = $districts[$i % count($districts)];
                    $houseNo = ($i % 150) + 1;
                    $alamat = "{$street} No. {$houseNo}, {$district}, Jember";
                }

                $siswa = Siswa::updateOrCreate(
                    ['nis' => $nis],
                    [
                        'nama_siswa'    => $namaSiswa,
                        'alamat'        => $alamat,
                        'tanggal_lahir' => $tanggalLahir,
                        'jenis_kelamin' => $jenisKelamin,
                        'agama'         => $agama,
                        'wali_murid'    => $waliMurid,
                        'nohp_wali'     => $nohpWali,
                        'angkatan'      => $angkatan,
                        'status'        => 'aktif',
                    ]
                );

                User::updateOrCreate(
                    ['email' => $email],
                    [
                        'name'     => $namaSiswa,
                        'username' => $username,
                        'password' => $defaultPasswordHash,
                        'role'     => 'siswa',
                        'status'   => 'aktif',
                        'siswa_id' => $siswa->id,
                    ]
                );

                AnggotaKelas::updateOrCreate(
                    [
                        'siswa_id'           => $siswa->id,
                        'academic_period_id' => $activePeriodId,
                    ],
                    [
                        'kelas_id' => $targetKelas->id,
                    ]
                );

                Inventory::initializeDefaultInventory($siswa);
            }
        });
    }
}
