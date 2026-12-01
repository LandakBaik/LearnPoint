<?php

namespace Database\Seeders;

use App\Models\Siswa;
use App\Models\WaliMurid;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class WaliMuridSeeder extends Seeder
{
    /**
     * Daftar nama orang tua / wali murid realistis untuk seeding deterministik & idempoten.
     *
     * @var array<int, string>
     */
    public const NAMA_WALI_POOL = [
        'Hendra Kusuma',
        'Rahmat Hidayat',
        'Bambang Suryono',
        'Siti Aminah',
        'Agus Setiawan',
        'Sri Wahyuni',
        'Slamet Riyadi',
        'Dewi Sartika',
        'Eko Prasetyo',
        'Endang Sulistyowati',
        'Joko Susilo',
        'Nurhayati',
        'Mulyadi',
        'Sulastri',
        'Wahyu Nugroho',
        'Lilik Handayani',
        'Supriyadi',
        'Ratna Sari',
        'Sutrisno',
        'Rina Wijayanti',
        'Didik Purwanto',
        'Sumiati',
        'Hariyanto',
        'Yuli Astuti',
        'Sugeng Prayitno',
        'Indah Permatasari',
        'budiono',
        'Titik Rahayu',
        'Taufik Ismail',
        'anita Susanti',
        'Lukman Hakim',
        'ernawati',
        'Saiful Bahri',
        'Maimunah',
        'Dedi Kurniawan',
        'Suryani',
        'Arif Rahman',
        'Nining Kurniasih',
        'heri Santoso',
        'Wati Ningsih',
    ];

    /**
     * Membuat atau mengambil data WaliMurid secara deterministik berdasarkan NIS siswa.
     */
    public static function resolveWaliForSiswa(string $nis, string $namaSiswa = ''): WaliMurid
    {
        $digits = preg_replace('/\D+/', '', $nis) ?: '1000';
        $numericNis = (int) $digits;

        $pool = self::NAMA_WALI_POOL;
        $rawName = $pool[$numericNis % count($pool)] ?? ('Wali dari ' . trim($namaSiswa));
        $namaWali = mb_convert_case(trim($rawName), MB_CASE_TITLE, 'UTF-8');

        $nomorHp = '081234' . str_pad(substr($digits, -6), 6, '0', STR_PAD_LEFT);

        return WaliMurid::updateOrCreate(
            ['nomor_hp' => $nomorHp],
            ['nama' => mb_substr($namaWali, 0, 100)]
        );
    }

    /**
     * Seed data master wali murid dan pastikan seluruh siswa yang sudah ada memiliki wali murid.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $masterWali = [
                ['nomor_hp' => '081234000001', 'nama' => 'Hendra Kusuma'],
                ['nomor_hp' => '081234000002', 'nama' => 'Rahmat Hidayat'],
                ['nomor_hp' => '081234000003', 'nama' => 'Bambang Suryono'],
                ['nomor_hp' => '081234000004', 'nama' => 'Siti Aminah'],
                ['nomor_hp' => '081234000005', 'nama' => 'Agus Setiawan'],
            ];

            foreach ($masterWali as $item) {
                WaliMurid::updateOrCreate(
                    ['nomor_hp' => $item['nomor_hp']],
                    ['nama' => $item['nama']]
                );
            }

            // Jika sudah ada siswa yang belum memiliki wali_murid_id valid, tautkan secara otomatis
            Siswa::query()
                ->whereNull('wali_murid_id')
                ->orderBy('id')
                ->each(function (Siswa $siswa): void {
                    $wali = self::resolveWaliForSiswa((string) $siswa->nis, (string) $siswa->nama_siswa);
                    $siswa->update(['wali_murid_id' => $wali->id]);
                });
        });
    }
}
