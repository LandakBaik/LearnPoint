<?php

namespace Database\Seeders;

use App\Models\Siswa;
use App\Models\User;
use App\Models\WaliMurid;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class WaliMuridSeeder extends Seeder
{
    /**
     * Daftar nama depan wali murid laki-laki (25 nama).
     *
     * @var array<int, string>
     */
    public const NAMA_DEPAN_PRIA = [
        'Hendra',
        'Rahmat',
        'Bambang',
        'Agus',
        'Slamet',
        'Eko',
        'Joko',
        'Mulyadi',
        'Wahyu',
        'Supriyadi',
        'Sutrisno',
        'Didik',
        'Hariyanto',
        'Sugeng',
        'Budiono',
        'Taufik',
        'Lukman',
        'Saiful',
        'Dedi',
        'Arif',
        'Heri',
        'Rudi',
        'Fajar',
        'Ahmad',
        'Yusuf',
    ];

    /**
     * Daftar nama belakang wali murid laki-laki (20 nama -> 500 kombinasi unik).
     *
     * @var array<int, string>
     */
    public const NAMA_BELAKANG_PRIA = [
        'Kusuma',
        'Hidayat',
        'Suryono',
        'Setiawan',
        'Riyadi',
        'Prasetyo',
        'Susilo',
        'Nugroho',
        'Purwanto',
        'Prayitno',
        'Ismail',
        'Hakim',
        'Bahri',
        'Kurniawan',
        'Rahman',
        'Santoso',
        'Wijaya',
        'Wibowo',
        'Hartono',
        'Gunawan',
    ];

    /**
     * Daftar nama depan wali murid perempuan (20 nama).
     *
     * @var array<int, string>
     */
    public const NAMA_DEPAN_WANITA = [
        'Siti',
        'Sri',
        'Dewi',
        'Endang',
        'Nur',
        'Lilik',
        'Ratna',
        'Rina',
        'Yuli',
        'Indah',
        'Titik',
        'Anita',
        'Nining',
        'Wati',
        'Dian',
        'Tri',
        'Eka',
        'Fitri',
        'Mega',
        'Putri',
    ];

    /**
     * Daftar nama belakang wali murid perempuan (15 nama -> 300 kombinasi unik).
     *
     * @var array<int, string>
     */
    public const NAMA_BELAKANG_WANITA = [
        'Aminah',
        'Wahyuni',
        'Sartika',
        'Sulistyowati',
        'Handayani',
        'Sari',
        'Wijayanti',
        'Astuti',
        'Permatasari',
        'Rahayu',
        'Susanti',
        'Kurniasih',
        'Ningsih',
        'Lestari',
        'Anggraini',
    ];

    /**
     * Pemetaan NIS saudara kandung (anak kedua/ketiga -> NIS anak pertama)
     * agar contoh 1 wali murid yang memiliki lebih dari 1 anak langsung terlihat di data seeder.
     *
     * @var array<string, string>
     */
    public const SIBLING_PRIMARY_NIS = [
        '2795' => '2768', // AZHANTI AYUDIAN FATATI & AZAFHA AYUDIAN FATATI
        '2657' => '2628', // M. REZA EFAN WAHYUDI & KEYLA MOZA NOVABRINA WAHYUDI
        '2728' => '2727', // MUHAMMAD ANDREANSYAH WINKI SETIAWAN & NATASYA ALFIA WINKY SETIAWATI
        '2568' => '2504', // MOCH. ALZIKO WIDIYANTO & MOCHAMAD ALFIN WIDIYANTO
        '2683' => '2601', // MOCH. DEVA KURNIAWAN & ILHAM RIEZQY KURNIAWAN
        '2725' => '2601', // DAVID RISKY KURNIAWAN (3 bersaudara dengan 2601)
        '2622' => '2628', // DEKI WAHYUDI (3 bersaudara dengan 2628)
        '2745' => '2734',
        '2771' => '2763',
        '2805' => '2791',
        '2834' => '2819',
        '2862' => '2847',
        '2459' => '2425',
        '2493' => '2457',
        '2524' => '2491',
    ];

    /**
     * Menghasilkan daftar seluruh kombinasi nama unik yang natural (800 nama unik).
     *
     * @return array<int, string>
     */
    private static function buildUniqueNameCatalog(): array
    {
        static $catalog = null;

        if ($catalog !== null) {
            return $catalog;
        }

        $maleNames = [];
        foreach (self::NAMA_BELAKANG_PRIA as $last) {
            foreach (self::NAMA_DEPAN_PRIA as $first) {
                $maleNames[] = "{$first} {$last}";
            }
        }

        $femaleNames = [];
        foreach (self::NAMA_BELAKANG_WANITA as $last) {
            foreach (self::NAMA_DEPAN_WANITA as $first) {
                $femaleNames[] = "{$first} {$last}";
            }
        }

        // Selang-seling nama pria dan wanita agar distribusi wali murid seimbang
        $catalog = [];
        $max = max(count($maleNames), count($femaleNames));
        for ($i = 0; $i < $max; $i++) {
            if (isset($maleNames[$i])) {
                $catalog[] = $maleNames[$i];
            }
            if (isset($femaleNames[$i])) {
                $catalog[] = $femaleNames[$i];
            }
        }

        return $catalog;
    }

    /**
     * Membuat atau mengambil data WaliMurid secara deterministik berdasarkan NIS siswa.
     * Menjamin nama wali murid unik (tidak duplikat) dan mendukung beberapa anak dalam 1 wali murid.
     */
    public static function resolveWaliForSiswa(string $nis, string $namaSiswa = ''): WaliMurid
    {
        $canonicalNis = self::SIBLING_PRIMARY_NIS[$nis] ?? $nis;
        $digits = preg_replace('/\D+/', '', $canonicalNis) ?: '1000';
        $numericNis = (int) $digits;
        $nomorHp = '081234' . str_pad(substr($digits, -6), 6, '0', STR_PAD_LEFT);

        $catalog = self::buildUniqueNameCatalog();
        $totalCatalog = count($catalog);

        // Gunakan prime stride agar nama tidak berurutan monoton dan tetap 1-ke-1 (coprime dengan 800)
        $startIndex = (($numericNis * 17) + 13) % $totalCatalog;
        $namaWali = $catalog[$startIndex];

        // Pastikan tidak ada wali lain (dengan nomor_hp berbeda) yang memakai nama yang sama
        for ($offset = 0; $offset < $totalCatalog; $offset++) {
            $candidate = $catalog[($startIndex + $offset) % $totalCatalog];
            $existsOther = WaliMurid::where('nama', $candidate)
                ->where('nomor_hp', '!=', $nomorHp)
                ->exists();

            if (! $existsOther) {
                $namaWali = $candidate;
                break;
            }
        }

        $wali = WaliMurid::updateOrCreate(
            ['nomor_hp' => $nomorHp],
            ['nama' => mb_substr($namaWali, 0, 100)]
        );

        static $cachedPasswordHash = null;
        if ($cachedPasswordHash === null) {
            $cachedPasswordHash = Hash::make(User::defaultPasswordForRole('wali_murid'));
        }
        $wali->ensureUserAccount($cachedPasswordHash);

        return $wali;
    }

    /**
     * Sinkronisasi data wali murid beserta akun user mobile (role: wali_murid) untuk seluruh siswa.
     */
    public function run(): void
    {
        $defaultPasswordHash = Hash::make(User::defaultPasswordForRole('wali_murid'));

        DB::transaction(function () use ($defaultPasswordHash) {
            // Pastikan siswa yang belum memiliki wali_murid_id ditautkan ke wali murid deterministik
            Siswa::query()
                ->whereNull('wali_murid_id')
                ->orderBy('id')
                ->each(function (Siswa $siswa): void {
                    $wali = self::resolveWaliForSiswa((string) $siswa->nis, (string) $siswa->nama_siswa);
                    $siswa->update(['wali_murid_id' => $wali->id]);
                });

            // Hapus 5 master wali dummy lama (081234000001..000005) jika tidak tertaut ke siswa mana pun
            WaliMurid::query()
                ->whereIn('nomor_hp', [
                    '081234000001',
                    '081234000002',
                    '081234000003',
                    '081234000004',
                    '081234000005',
                ])
                ->doesntHave('siswas')
                ->delete();

            // Pastikan setiap WaliMurid yang ada memiliki akun User (role: wali_murid)
            WaliMurid::query()
                ->doesntHave('user')
                ->orderBy('id')
                ->each(function (WaliMurid $wali) use ($defaultPasswordHash): void {
                    $wali->ensureUserAccount($defaultPasswordHash);
                });
        });
    }
}
