<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Akun Admin / Operator (password: operator1234)
        User::updateOrCreate(
            ['email' => 'admin@gmail.com'],
            [
                'name'     => 'Admin Operator',
                'username' => 'admin',
                'password' => Hash::make('operator1234'),
                'role'     => 'operator',
                'status'   => 'aktif',
            ]
        );

        // 2. Katalog Master Items (Power & Banner)
        Item::ensureDefaultCatalog();

        // 3. Data Resmi SMP Negeri 14 Jember (Guru, Mapel, Kelas, Wali Murid, Siswa) & Data Dummy Materi, Tugas, Ujian
        $this->call([
            Smpn14JemberSeeder::class,
            WaliMuridSeeder::class,
            SiswaSeeder::class,
            MateriSeeder::class,
            TugasSeeder::class,
            UjianSeeder::class,
            QuizKelas8ASeeder::class,
            UjianKelas8ASeeder::class,
            KuisInformatikaMahasiswaSeeder::class,
        ]);
    }
}
