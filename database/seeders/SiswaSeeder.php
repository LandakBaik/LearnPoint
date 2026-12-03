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
     * Seeder data resmi 434 siswa SMP Negeri 14 Jember (Tahun Pelajaran 2026/2027)
     * yang terdistribusi ke 15 kelas (7A-7E, 8A-8E, 9A-9E).
     *
     * Catatan:
     * - Username & NIS: menggunakan NIS resmi siswa (password default: siswa1234).
     * - Email otomatis: {nis}@siswa.learnpoint.sch.id.
     * - Wali murid wajib terisi dan ditautkan otomatis melalui WaliMuridSeeder::resolveWaliForSiswa().
     * - Kolom tanggal_lahir, alamat, dan agama diset NULL karena
     *   tidak tercantum pada daftar resmi kelas dari pihak sekolah.
     * - Koreksi duplikasi NIS dari lembar rekap kelas VIII:
     *   1) MIKAEL ZIDHAN ABDILLAH (8B): NIS 2682 (di lembar 8B tertulis 2700, duplikat dengan DIMAS HENDRIYANSHA 8A).
     *   2) MUHAMMAD NURUL HUDA (8C): NIS 2609 (di lembar 8C tertulis 2662, duplikat dengan MUHAMMAD DEXTRA MAULANA 8D).
     */
    public function run(): void
    {
        DB::transaction(function () {
            $activePeriod = AcademicPeriod::current();
            $activePeriodId = $activePeriod->id;
            Item::ensureDefaultCatalog();

            $defaultPasswordHash = Hash::make('siswa1234');

            $dataPerKelas = $this->getOfficialStudentsByClass();

            foreach ($dataPerKelas as $namaKelas => $students) {
                $tingkatan = (int) substr($namaKelas, 0, 1);

                $kelas = Kelas::firstOrCreate(
                    ['nama_kelas' => $namaKelas],
                    ['tingkatan' => $tingkatan]
                );

                $angkatan = match ($tingkatan) {
                    9       => 2024,
                    8       => 2025,
                    default => 2026,
                };

                foreach ($students as [$nis, $namaSiswa, $jenisKelamin]) {
                    $wali = WaliMuridSeeder::resolveWaliForSiswa($nis, $namaSiswa);

                    $siswa = Siswa::updateOrCreate(
                        ['nis' => $nis],
                        [
                            'nama_siswa'    => $namaSiswa,
                            'alamat'        => null,
                            'tanggal_lahir' => null,
                            'jenis_kelamin' => $jenisKelamin,
                            'agama'         => "Islam",
                            'wali_murid_id' => $wali->id,
                            'angkatan'      => $angkatan,
                            'status'        => 'aktif',
                        ]
                    );

                    User::updateOrCreate(
                        ['username' => $nis],
                        [
                            'name'     => $namaSiswa,
                            'email'    => "{$nis}@siswa.learnpoint.sch.id",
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
                            'kelas_id' => $kelas->id,
                        ]
                    );

                    Inventory::initializeDefaultInventory($siswa);
                }
            }

            // Bersihkan data wali murid hasil seed lama yang tidak lagi memiliki siswa tertaut
            \App\Models\WaliMurid::query()
                ->where('nomor_hp', 'like', '081234%')
                ->doesntHave('siswas')
                ->delete();
        });
    }

    /**
     * Daftar resmi siswa SMP Negeri 14 Jember TA 2026/2027 per kelas.
     * Format per item: [nis, nama_siswa, jenis_kelamin ('L'|'P')]
     *
     * @return array<string, array<int, array{0: string, 1: string, 2: string}>>
     */
    private function getOfficialStudentsByClass(): array
    {
        return [
            // ==========================================
            // KELAS VII A (29 siswa: 15 P, 14 L)
            // ==========================================
            '7A' => [
                ['2734', 'ACHMAD DAFFA ALIFIANORA', 'L'],
                ['2735', 'AHMAD MAULANA', 'L'],
                ['2736', 'AMELIA OKTAVIANI', 'P'],
                ['2737', 'ANINDYA SASI KIRANA', 'P'],
                ['2738', "AULIA RODDI'ATUL HASSANAH", 'P'],
                ['2739', 'AYRA FIATUS SHOLEHA', 'P'],
                ['2740', 'BAYU SANJAYA', 'L'],
                ['2741', 'CAMILYA ELIKA NAZILLA', 'P'],
                ['2742', 'DAFFA IZDIHAR', 'L'],
                ['2743', 'DESI DYAH AYU ANISA', 'P'],
                ['2744', 'FADIA MIKA AGUSTIN', 'P'],
                ['2745', 'FADIL RAFIANSYAH', 'L'],
                ['2746', 'HUSNUL AULIA ANGGITA', 'P'],
                ['2747', 'LAIL AKSAILU', 'P'],
                ['2748', 'MOHAMAD YOGI PRATAMA', 'L'],
                ['2749', 'MUHAMMAD ATHALLAH HADI FITRAHURRAHMAN', 'L'],
                ['2750', 'MUHAMMAD FATHIR ALFARIZI', 'L'],
                ['2751', 'MUHAMMAD KAMALUL HAYAT', 'L'],
                ['2752', 'MUHAMMAD SATRIA AJI P.', 'L'],
                ['2753', 'NADIFAH NAYLA SAFIRA', 'P'],
                ['2754', 'NUR LAILATUL VIDAH', 'P'],
                ['2755', 'PUTRA PRATAMA PRIBADI', 'L'],
                ['2756', 'RAUDATUL WINDI ARTIKA SARI', 'P'],
                ['2757', 'REVALDI WIJAYA KUSUMA', 'L'],
                ['2758', 'SABRINA YASMIN HOYRUNNISA', 'P'],
                ['2759', 'SITTI RIFA NUR ROHMAH', 'P'],
                ['2760', 'SULTAN ADI RASA DINATA', 'L'],
                ['2761', 'WIGI CANTIKA', 'P'],
                ['2762', 'YUDA PRAMANA', 'L'],
            ],

            // ==========================================
            // KELAS VII B (29 siswa: 16 P, 13 L)
            // ==========================================
            '7B' => [
                ['2763', 'ADE HENDRA ARDIANSYAH', 'L'],
                ['2764', 'ADELIA STEFANI', 'P'],
                ['2765', 'AHMAD ROHMAN RAMADHANI', 'L'],
                ['2766', 'AMELIA PUTRI', 'P'],
                ['2767', 'ASSABIRA HANA BALQISA', 'P'],
                ['2768', 'AZAFHA AYUDIAN FATATI', 'P'],
                ['2769', 'BRYANT AFKAR RAMADHAN', 'L'],
                ['2770', 'CLAUDIA SEARCH FEBRIYANTI', 'P'],
                ['2771', 'DESTA PUTRA PRATAMA', 'L'],
                ['2772', 'DHIA AIRA SYARAFANA', 'P'],
                ['2773', 'DIVANI NAZWA NATASYA', 'P'],
                ['2875', 'FAIZA ALYA AZIZAH', 'P'],
                ['2774', 'FATIMATUS ZAHRO RODHIALLAH HUAN', 'P'],
                ['2775', 'IFADATUN NAFISAH', 'P'],
                ['2776', 'KEVIN WISNU NUGROHO', 'L'],
                ['2777', 'MADINA APRILIA JASMIN', 'P'],
                ['2778', 'MUHAMAD KEVIN', 'L'],
                ['2779', 'MUHAMMAD DIAN FIRMANSYAH', 'L'],
                ['2780', 'MUHAMMAD FEBRIANSYAH', 'L'],
                ['2781', 'MUHAMMAD MISBAHUL MUNIR', 'L'],
                ['2782', 'MUHAMMAD SYAHRIL KAMIL', 'L'],
                ['2783', 'NAJWA FITRIANI NURJUFRI', 'P'],
                ['2784', 'NURUL AZIZAH RAMADANI', 'P'],
                ['2785', 'RAFI MAULANA HAFIZHAN AUFAR HIRZHI', 'L'],
                ['2786', 'RENI ANGGRAINI', 'P'],
                ['2787', 'ROFIT ROFIQ AL FATIH RAMADHAN', 'L'],
                ['2788', 'SALWA AZAHRA', 'P'],
                ['2789', 'SULTAN MAULANA', 'L'],
                ['2790', 'SYAFIRA NURUL AZAHRA', 'P'],
            ],

            // ==========================================
            // KELAS VII C (29 siswa: 15 P, 14 L)
            // ==========================================
            '7C' => [
                ['2791', 'ADIVARINDY ZELMIRA', 'P'],
                ['2792', 'ADYA RAFA EBINESHA', 'L'],
                ['2881', 'AHMAD ALI QOSIDI', 'L'],
                ['2793', 'ANDINI PUTRI ALIVI', 'P'],
                ['2794', 'AULIA KHOIRUNNISA', 'P'],
                ['2795', 'AZHANTI AYUDIAN FATATI', 'P'],
                ['2796', 'AZRIIL OKTA FIRMANSYAH', 'L'],
                ['2797', 'BUSRO HILMAN ALIM', 'L'],
                ['2798', 'CLAUDYA RAMADHANI', 'P'],
                ['2799', 'DWI LINTANG APRILIA', 'P'],
                ['2800', 'DWI PUTRA IRAWAN', 'L'],
                ['2801', 'FITRIA AGUSTINA ROHMADONY', 'P'],
                ['2802', 'IZMI SITI AISYAH AZIZ', 'P'],
                ['2803', 'MELY DIKA SEPTIYASARI', 'P'],
                ['2804', 'MOCHAMMAD AKBAR ARROSID', 'L'],
                ['2805', 'MUHAMMAD ALIF FINO PRATAMA', 'L'],
                ['2806', 'MUHAMMAD DIEGO SYAHGIT', 'L'],
                ['2807', 'MUHAMMAD FIRMANSYAH', 'L'],
                ['2808', 'MUHAMMAD NAZRIL SYAWAL FIRMANSYAH', 'L'],
                ['2809', 'MUHAMMAD ZAINAL ARIFIN', 'L'],
                ['2810', 'NAURA RAGIL BILQIS', 'P'],
                ['2811', 'PUTRI DWI MAULIDA', 'P'],
                ['2812', 'RAMA AHMAD JUNIANTO', 'L'],
                ['2813', 'RISSA RAMADHANI', 'P'],
                ['2814', 'SAHRUL MAULANA SAPUTRA', 'L'],
                ['2815', 'SEFIRA ELINA TIRTA', 'P'],
                ['2816', 'SYHAFIRA AZAHRA TRI ASWATI', 'P'],
                ['2817', 'UMAR FAROK', 'L'],
                ['2818', 'ZELVIANA GITA INDAH CAHYANI', 'P'],
            ],

            // ==========================================
            // KELAS VII D (29 siswa: 14 P, 15 L)
            // ==========================================
            '7D' => [
                ['2819', 'ADZKIA APRILIA RAHMA', 'P'],
                ['2820', 'AHMAD ALDI PURWANTO', 'L'],
                ['2821', 'AHMAD FAUZAN', 'L'],
                ['2822', 'ANGGUN DWI WIDIANI', 'P'],
                ['2823', 'AUREL ANAS TASYA', 'P'],
                ['2824', 'BAHRUL FATHIR', 'L'],
                ['2825', 'BUNGA AYU RAHMADANI', 'P'],
                ['2826', 'CHAESAR RIMEZA', 'L'],
                ['2827', 'DEA LOVA INDAH', 'P'],
                ['2828', 'EARLYTA ARSYFA SALSABILA', 'P'],
                ['2829', 'EVRIL ESA SEPTIANTO', 'L'],
                ['2830', 'GABBRILLA PUTRI ELSA', 'P'],
                ['2831', 'KAROMAH RAMADANIAH', 'P'],
                ['2877', 'M. FAREL ARIFIN', 'L'],
                ['2832', 'MITA NATASYA TRI AMARTA', 'P'],
                ['2833', 'MOCHAMMAD RAMDAN HASYA ROSYADRIANSAH', 'L'],
                ['2834', 'MUHAMMAD ALIF SUPRIADI', 'L'],
                ['2835', 'MUHAMMAD DWI HAKIKI', 'L'],
                ['2836', 'MUHAMMAD HABRI', 'L'],
                ['2837', 'MUHAMMAD RIFKI ARDIANSYAH', 'L'],
                ['2838', 'NAYLA NURIN NAJWA', 'P'],
                ['2839', 'NOVELIANT ERABBALUCA UTORO', 'L'],
                ['2840', 'PUTRI NOVITA AYU ANGGRAINI', 'P'],
                ['2841', 'RAMLAN MAULANA', 'L'],
                ['2842', 'ROBIATUL DAWIYAH', 'P'],
                ['2843', 'SAIF APRILIYANTO', 'L'],
                ['2844', 'SESILIA AURA PUTRI SYAM', 'P'],
                ['2845', 'TITA FIRNANDASARI', 'P'],
                ['2846', 'YOGA FEBRIAN SYAH', 'L'],
            ],

            // ==========================================
            // KELAS VII E (29 siswa: 16 P, 13 L)
            // ==========================================
            '7E' => [
                ['2847', 'AHMAD MAHROBI AINUN', 'L'],
                ['2848', 'AINA OCTAVIA ZAHRA', 'P'],
                ['2849', 'ANGGUN FARARIYA ADHA', 'P'],
                ['2850', 'AYLA GHOIDA SALSABILA', 'P'],
                ['2851', 'BASTIAN FAGIO PUTRA PRATAMA', 'L'],
                ['2852', 'CACA DWI SEPTIANA', 'P'],
                ['2853', 'DAFA IBNU ZAENUDIN AYUNDA', 'L'],
                ['2854', 'DELIA ZAHRA RAMADANI', 'P'],
                ['2876', 'DHEANDRA NADA LEVELIYAN CAITLYN', 'P'],
                ['2855', 'ELISHA FITRI HUMAIRA', 'P'],
                ['2856', 'FABIO KANA FARO NANDE', 'L'],
                ['2857', 'GLADIS CANTIKA BERLIANA', 'P'],
                ['2858', 'KAYLA MAHARANI', 'P'],
                ['2859', 'LINTANG', 'P'],
                ['2860', 'MOH. REZA ABDILLAH', 'L'],
                ['2861', 'MUHAMMAD ARDI AFTHONUR RIDHO', 'L'],
                ['2862', 'MUHAMMAD EZA PRATAMA', 'L'],
                ['2863', 'MUHAMMAD IQBAL NURUL NAJWA', 'L'],
                ['2864', 'MUHAMMAD RIVAN FAISAL', 'L'],
                ['2865', 'NADA ZAHIRA', 'P'],
                ['2866', 'NUR AISYAH', 'P'],
                ['2867', 'NUR MUHAMMAD SUBANDI', 'L'],
                ['2868', 'PUTRI TIARA ANGGELINA', 'P'],
                ['2869', 'RENDI MAULANA LUBIS', 'L'],
                ['2870', 'ROSIDA KANZA OCKTAVIA', 'P'],
                ['2871', 'SESAR RAMADANI SAPUTRA', 'L'],
                ['2872', 'SHAFINA PUTRI AMANI', 'P'],
                ['2873', 'VERA ANANDA SEPTIANA', 'P'],
                ['2874', 'YOSA RESTA ANANDA', 'L'],
            ],

            // ==========================================
            // KELAS VIII A (26 siswa: 11 P, 15 L)
            // ==========================================
            '8A' => [
                ['2591', 'ABDUL HALIM', 'L'],
                ['2619', 'AHMAD FADLI ARDIANSYAH', 'L'],
                ['2696', 'ANGGUN VERLITA SARI', 'P'],
                ['2673', 'ARIEL MAULANA IQBAL', 'L'],
                ['2621', 'CHELIA PUTRI FEBRIANTI', 'P'],
                ['2596', 'CHESTA NADIF MUHAMMAD', 'P'],
                ['2597', 'DEIFIN TRI SETIA', 'L'],
                ['2700', 'DIMAS HENDRIYANSHA', 'L'],
                ['2724', "DZAKIY 'AMMAAR HAFSYA PRATAMA", 'L'],
                ['2676', 'FAIQOTUL HIMMAH', 'P'],
                ['2599', 'FITRI AULIA AGUSTIN RAMADANI', 'P'],
                ['2628', 'KEYLA MOZA NOVABRINA WAHYUDI', 'P'],
                ['2656', 'KHEYKO RIZKY DAVININDA ARBIANTO', 'P'],
                ['2629', 'M. RAFLI', 'L'],
                ['2657', 'M. REZA EFAN WAHYUDI', 'L'],
                ['2732', 'MOCH FEBRIYAN', 'L'],
                ['2659', 'MOH. UBAI DILAH MUSTOFA', 'L'],
                ['2633', 'MUHAMMAD ABDURAHMAN SOLEH', 'L'],
                ['2634', 'MUHAMMAD AFANDI', 'L'],
                ['2635', 'MUHAMMAD REZA AFRIL JAELANI', 'L'],
                ['2719', 'MUHAMMAD ZAINAL ARIFIN', 'L'],
                ['2721', 'OKTAVIA MARDIATUL HASANAH', 'P'],
                ['2715', 'RANIA ALIYYA AL ANSORI', 'P'],
                ['2638', 'RISSA AYU WULANDARI', 'P'],
                ['2639', 'SANDI DUWI PRATAMA', 'L'],
                ['2640', 'SHABRINA TSAQIF TAQIYYATUL HUSNA', 'P'],
            ],

            // ==========================================
            // KELAS VIII B (28 siswa: 11 P, 17 L)
            // ==========================================
            '8B' => [
                ['2643', 'ADELIA KHOIRUNNISAK', 'P'],
                ['2646', 'AHMAD ZAYYINULLAH', 'L'],
                ['2620', 'AISYAH SALSABIL HIDAYAT', 'P'],
                ['2720', 'ALICA WITHA SYAKHI', 'P'],
                ['2648', 'CINTIYA TRI MEI RAHMANIA', 'P'],
                ['2622', 'DEKI WAHYUDI', 'L'],
                ['2699', 'DIAH AMIRA NUR ANISA', 'P'],
                ['2623', 'DYAH INTAN WULANDARI', 'P'],
                ['2626', 'GHANI MAULANA', 'L'],
                ['2653', 'HAMDANI', 'L'],
                ['2703', 'IBRA FIKRI RAMADHAN HERMANSYAH', 'L'],
                ['2602', 'ISMAH INSYIRA FAUZIAH', 'P'],
                ['2655', 'JESIKA SITI MAULISAH', 'P'],
                ['2604', 'M. FATHOR ROSI', 'L'],
                ['2682', 'MIKAEL ZIDHAN ABDILLAH', 'L'],
                ['2707', 'MOCH. FAESOL AKBAR', 'L'],
                ['2632', 'MOH. GOBRON ADI SAPUTRA ANDRIYANSAH', 'L'],
                ['2685', 'MOHAMMAD ALI IMRON', 'L'],
                ['2709', 'MOHAMMAD FARENDRA AYUBI', 'L'],
                ['2729', 'MUHAMMAD ARRAYHAN HILMI AKBAR', 'L'],
                ['2687', 'MUHAMMAD HAMDAN CHAHYONO', 'L'],
                ['2688', 'MUHAMMAD REYHAN PRATAMA', 'L'],
                ['2727', 'NATASYA ALFIA WINKY SETIAWATI', 'P'],
                ['2730', 'NUR AZIZATUL IMAMAH', 'P'],
                ['2637', 'RAMADANI', 'L'],
                ['2665', 'REHAN AFANDI', 'L'],
                ['2613', "SAFI'I", 'L'],
                ['2615', 'VIKA INDRI PRAWANSYAH', 'P'],
            ],

            // ==========================================
            // KELAS VIII C (26 siswa: 11 P, 15 L)
            // ==========================================
            '8C' => [
                ['2645', 'AHMAD YUSUF ARIFIN', 'L'],
                ['2670', 'AMELIA WULANDARI', 'P'],
                ['2671', "ANAS MAS'UD", 'L'],
                ['2672', 'ANDIKA', 'L'],
                ['2595', 'BENING CAHYA SAFIRA', 'P'],
                ['2675', 'DIKA DWI PRATAMA', 'L'],
                ['2650', 'ERFINA SEPTIA FEBRIANTI', 'P'],
                ['2624', 'FAADHIL AUFAA NOBIANO', 'L'],
                ['2651', 'FAHRI ANUGERAH PASHA', 'L'],
                ['2677', 'FAREL', 'L'],
                ['2701', 'FAZIRA CANTIKA PUJIARINI', 'P'],
                ['2880', 'FEBI NAJWATUS SHOLEHA', 'P'],
                ['2702', 'FERNANDO DWI SAPUTRO', 'L'],
                ['2625', 'GALUH MAHARANI PUTRI SAGARA', 'P'],
                ['2705', 'KARIN RIYAZATUR ROFIQOH', 'P'],
                ['2658', 'M. RISKI ZAILANI', 'L'],
                ['2606', 'MOCHAMAT GOTHFAN DZAKIAN SYAH', 'L'],
                ['2684', 'MOHAMAD REFALDO', 'L'],
                ['2711', 'MUHAMMAD IRFAN SAFIRULLOH', 'L'],
                ['2609', 'MUHAMMAD NURUL HUDA', 'L'],
                ['2713', 'MUHAMMAD RICKY RAMADANI', 'L'],
                ['2612', 'RESHMA KANAYA CHAIRUNNISA', 'P'],
                ['2666', 'RODIATUL HASANAH', 'P'],
                ['2726', 'SITI AMINAH', 'P'],
                ['2692', 'SITI NUR AINI', 'P'],
                ['2642', 'ZAKI NUR AFRIZAL', 'L'],
            ],

            // ==========================================
            // KELAS VIII D (26 siswa: 10 P, 16 L)
            // ==========================================
            '8D' => [
                ['2592', 'AFDAL SAPUTRA', 'L'],
                ['2617', 'AHMAD AFAN FIRMANSYAH', 'L'],
                ['2594', 'AISYAH AULIA SAFIRA', 'P'],
                ['2647', 'ALYCIA KHAIRA WILDA DOSIAN', 'P'],
                ['2725', 'DAVID RISKY KURNIAWAN', 'L'],
                ['2674', 'DAVINA NUR AINI', 'P'],
                ['2600', 'GALIH PUTRA IRIADI', 'L'],
                ['2652', 'HALIMATUS SAKDIYAH', 'P'],
                ['2678', 'HASAN', 'L'],
                ['2679', 'HATIMATUS SOLEHAH', 'P'],
                ['2603', 'KARTIKA JOANINA PUTRI SUSANTO', 'P'],
                ['2630', 'M. RAIHAN KURDIANSYAH', 'L'],
                ['2710', 'MOHAMMAD FATAH ALFATONY', 'L'],
                ['2607', 'MOHAMMAD HAFIZH AL-BAIHAQI', 'L'],
                ['2728', 'MUHAMMAD ANDREANSYAH WINKI SETIAWAN', 'L'],
                ['2662', 'MUHAMMAD DEXTRA MAULANA', 'L'],
                ['2712', 'MUHAMMAD MAHFUDZ FERDYANSYAH', 'L'],
                ['2610', 'NAJWA SHIFA SEPTIASAH', 'P'],
                ['2663', 'NAUFAL RIFQI ARRASYID', 'L'],
                ['2689', 'NOVAL DWI KUSUMA', 'L'],
                ['2611', 'RAMA RAHMAT MAULANA', 'L'],
                ['2690', 'RANI MARSELINA', 'P'],
                ['2614', 'SELA RAHMAWATI', 'P'],
                ['2717', 'SITTI KARUNIA RAMADHANI', 'P'],
                ['2718', 'UBAYDILLA FALIQUL ISBAH', 'L'],
                ['2616', "ZAIDAN WILLIAM'S ALIF FARHAN", 'L'],
            ],

            // ==========================================
            // KELAS VIII E (26 siswa: 11 P, 15 L)
            // ==========================================
            '8E' => [
                ['2669', 'ADELIA PUTRI AINI', 'P'],
                ['2694', 'AGISTA SINTIA RAMADHANI', 'L'],
                ['2644', 'AHMAD FERDI ADITIA', 'L'],
                ['2695', 'ANDIKI', 'L'],
                ['2649', 'DENY PUTRA WIJAYA', 'L'],
                ['2598', 'DILAJUWITA FAJRIATUS SHOLEHA', 'P'],
                ['2654', 'HAZNA KAILA MUNTAZA', 'P'],
                ['2601', 'ILHAM RIEZQY KURNIAWAN', 'L'],
                ['2627', 'JESICA RENATA YANUAR', 'P'],
                ['2680', 'JULIA RAHMADHANI', 'P'],
                ['2704', 'KAMILATUZZAHROH RAMADHANI', 'P'],
                ['2683', 'MOCH. DEVA KURNIAWAN', 'L'],
                ['2708', 'MOCH. RIKY ANDRIAN', 'L'],
                ['2605', 'MOCH. SAIFULLAH ABABIL', 'L'],
                ['2631', 'MOH ALIF NURSOLEH', 'L'],
                ['2660', 'MOHAMAD ANGGA ANDREANI', 'L'],
                ['2608', 'MUHAMAD ABDUL QODIR', 'L'],
                ['2661', 'MUHAMMAD ALDIANSAH', 'L'],
                ['2686', 'MUHAMMAD FAHRI WILDAN', 'L'],
                ['2636', 'NUR SEPTYANI HARDIANTI', 'P'],
                ['2664', 'POPI NOVITA SARI', 'P'],
                ['2714', 'RAFLI SEFIANDI', 'L'],
                ['2691', 'RODIYATUS SHOLEHAH', 'P'],
                ['2716', 'SALSABILA NOVITA AZHARANI', 'P'],
                ['2668', 'SYADAN PUTRA PRATAMA', 'L'],
                ['2641', 'YASMIN MURDYA LASTARI', 'P'],
            ],

            // ==========================================
            // KELAS IX A (31 siswa: 13 P, 18 L)
            // ==========================================
            '9A' => [
                ['2425', 'ADINDA NUR SAFITRI', 'P'],
                ['2426', 'AFLAHIN REFAN JULIAN', 'L'],
                ['2427', 'AHMAD RIFKI HABIBULLAH', 'L'],
                ['2428', 'ANDIKA ARIFIN', 'L'],
                ['2429', 'AZKA ISMAYLA ARASY ARSAPUTRA', 'L'],
                ['2430', 'CHALISTA AURELIA SALSABILA', 'P'],
                ['2431', 'CLAUDIA ERINA YASMIN', 'P'],
                ['2432', 'FAIQOTUL ROMADHON', 'P'],
                ['2433', 'FERDI OKTA DANA', 'L'],
                ['2434', 'HILMAN NUR DIANSYAH', 'L'],
                ['2436', 'KRISNA DWI SUGIONO', 'L'],
                ['2437', 'LINDA NOFIA FRANSISKA', 'P'],
                ['2438', 'MILADINA HAFSARI', 'P'],
                ['2439', 'MOCH. HABIBI SALAM', 'L'],
                ['2440', 'MOCH. REZA', 'L'],
                ['2441', 'MOCHAMMAD FAHRI ADZZAM SAMPURNO', 'L'],
                ['2442', 'MUHAMMAD AFAN RIZKI RAMADAN', 'L'],
                ['2443', 'MUHAMMAD DAVA HALIMULLAH', 'L'],
                ['2444', 'MUHAMMAD HASAN FAHMI', 'L'],
                ['2445', 'MUHAMMAD MAULANA ANDIKA', 'L'],
                ['2446', 'MUHAMMAD RAVA SAHRULLAH', 'L'],
                ['2447', 'MUHAMMAD TAUFIK HIDAYATULLAH', 'L'],
                ['2448', 'NABILA ASSYIFA SYAKIB', 'P'],
                ['2449', 'RAFA PUTRA KIANO', 'L'],
                ['2450', 'RASTI RAHMA HARINI', 'P'],
                ['2451', 'SAMSUL MUARIP', 'L'],
                ['2452', 'SHAFA SALSABILA FITRI', 'P'],
                ['2453', 'SHELLY MARGARETHA', 'P'],
                ['2454', 'TASYA IDA SAPUTRI', 'P'],
                ['2455', 'VITA ANGGRAINI', 'P'],
                ['2456', 'ZALVARANI GURROTUL UYUN', 'P'],
            ],

            // ==========================================
            // KELAS IX B (32 siswa: 14 P, 18 L)
            // ==========================================
            '9B' => [
                ['2457', 'ADITYA PRATAMA', 'L'],
                ['2459', 'AHMAD AZZRIL PUTRA MAULANA', 'L'],
                ['2460', 'AKBAR FATHONI ALFARIZQI', 'L'],
                ['2461', 'APRILIA CAHYA FANDANI', 'P'],
                ['2590', 'AZUAN NAUFAL SULAIMAN', 'L'],
                ['2462', 'CASANDRA TALITA CANDRA', 'P'],
                ['2463', 'DANAR KOKO MAULANA RAYSHA', 'L'],
                ['2464', 'DESTA KINANTI HARTINI', 'P'],
                ['2465', 'FINANTA AGUSTIN WULAN RAHMADANI', 'P'],
                ['2466', 'HANUN DAMAYANTI', 'P'],
                ['2467', 'ILHAM FAUZI', 'L'],
                ['2468', 'IVA INDRI LESTARI', 'P'],
                ['2469', 'LINTANG PRAMITA OKTAVIOLA', 'P'],
                ['2470', 'LUKMAN NAL HAKIM', 'L'],
                ['2471', 'MAHER AHMED MUSYADDAD QANDHIYAS', 'L'],
                ['2733', 'MAYLA KARIN SABRINA', 'P'],
                ['2472', 'MOCH. AMIR MAHMUD', 'L'],
                ['2474', 'MOCH. SOFYAN SAWRI', 'L'],
                ['2475', 'MOH. MAULANA IBRAHIM', 'L'],
                ['2476', 'MOH. REYFAN DARMAWAN', 'L'],
                ['2477', 'MUHAMMAD ARVA', 'L'],
                ['2478', 'MUHAMMAD IDRUS', 'L'],
                ['2479', 'MUHAMMAD IZIB MAHBUBI', 'L'],
                ['2480', 'MUHAMMAD RAIHAN PRATAMA', 'L'],
                ['2481', 'NICO HARIS OKTAGIAR', 'L'],
                ['2482', 'NIMAS INGGRIT PUTRI PRASASTY', 'P'],
                ['2483', 'REIHAN ADITYA RAMADHAN', 'L'],
                ['2484', 'REVA JESSICA ANGGRAINI', 'P'],
                ['2589', 'REVI MARISTA', 'P'],
                ['2486', 'SAHIRA DWI RAMADHANI', 'P'],
                ['2487', 'SHOLEHATIN HASANAH', 'P'],
                ['2488', 'SISKA WULANDARI', 'P'],
            ],

            // ==========================================
            // KELAS IX C (31 siswa: 13 P, 18 L)
            // ==========================================
            '9C' => [
                ['2491', 'AHMAD NABIL ZAKARIYAH', 'L'],
                ['2492', 'AINA KUSMAWATI', 'P'],
                ['2493', 'ALDO ANDRIAN SYAH PUTRA PRATAMA', 'L'],
                ['2494', 'DEANDRA SAID', 'P'],
                ['2495', 'DEWI RODIATUL HIKMAH', 'P'],
                ['2496', 'DIMAS HIDAYATULLAH', 'L'],
                ['2497', 'FITRIYANI AGUSTINA W.', 'P'],
                ['2498', 'HANUN NAJWA KHAIZANIA BERLIAN', 'P'],
                ['2499', 'JASMINE FAUZIAH RAMADHANI', 'P'],
                ['2500', 'JESICA RIYADI', 'P'],
                ['2501', 'KIRANA CAHYA KAMILA', 'P'],
                ['2502', 'M. EGI ZAINUL ABDILLAH', 'L'],
                ['2504', 'MOCHAMAD ALFIN WIDIYANTO', 'L'],
                ['2505', 'MOH. MUJIAN YES RAMADHAN', 'L'],
                ['2506', 'MOH. RAIHAN FAHMI', 'L'],
                ['2507', 'MOHAMMAD LYAN RAMADANI', 'L'],
                ['2508', 'MOHAMMAD RIFKI', 'L'],
                ['2509', 'MUHAMMAD ANGGUN GUNAWAN', 'L'],
                ['2510', 'MUHAMMAD BILLAL ABU AL-GHAZALI', 'L'],
                ['2511', 'MUHAMMAD DENDIS', 'L'],
                ['2512', 'MUHAMMAD MIFTAHUL HOIR', 'L'],
                ['2513', 'NAURA SIFATUR ROHMA', 'P'],
                ['2514', 'NOFIANTI', 'P'],
                ['2515', 'NUFATMAWATI', 'P'],
                ['2516', 'PUTRI ARWIANTI HIDAYAT', 'P'],
                ['2517', 'REZA MAHARDHIKA PRATAMA', 'L'],
                ['2518', 'RIKO FEBRIAN', 'L'],
                ['2519', 'SIFIN ULID MAULANA', 'L'],
                ['2520', 'SITI HUMAIROH', 'P'],
                ['2521', 'YUDHISTIRA RAMADHAN', 'L'],
                ['2879', 'ZAFIR AZHAR HIDAYAD', 'L'],
            ],

            // ==========================================
            // KELAS IX D (31 siswa: 15 P, 16 L)
            // ==========================================
            '9D' => [
                ['2522', 'AHMAD IMRON SANUSI', 'L'],
                ['2523', 'AIRIN PUTRI SALSABILA', 'P'],
                ['2524', 'ANDRE EKA PUTRA', 'L'],
                ['2525', 'AURA ISMIATI', 'P'],
                ['2526', 'DESIL VIA AROFA', 'P'],
                ['2527', 'DINI ALIFTA LAILI', 'P'],
                ['2529', 'HALIMA RAMADANI', 'P'],
                ['2530', 'HAURA ALFIAH TAHFAH', 'P'],
                ['2531', 'KATE STEFANI APRILIA', 'P'],
                ['2532', 'M. DWI FAHREZA', 'L'],
                ['2533', 'M. RISQI SETIAWAN', 'L'],
                ['2534', 'MASLUHATUL KARIMAH', 'P'],
                ['2535', 'MOCH. ALFIN PRAYITNO', 'L'],
                ['2536', 'MOCH. FARHAN RAMADON', 'L'],
                ['2537', 'MOH. FAHRI FAJRIL MAHGUBI', 'L'],
                ['2538', 'MOH. RIKI ARDIANSYAH', 'L'],
                ['2539', 'MUHAMAD SHOLEH HUDIN', 'L'],
                ['2540', 'MUHAMMAD ARDI DENIS MAULANA', 'L'],
                ['2541', 'MUHAMMAD FARIS ALDIANSYAH', 'L'],
                ['2542', 'MUHAMMAD IBAD KAYANA', 'L'],
                ['2543', 'MUHAMMAD NOVAL AL FATIH', 'L'],
                ['2544', 'MUHAMMAD ROBI', 'L'],
                ['2545', 'NUR ELISTAWATI', 'P'],
                ['2546', 'PUNKA SHANE METU LANANG AGUNG PUTRA BAKTI', 'L'],
                ['2547', 'PUTRI WAHYU SUGIARTI', 'P'],
                ['2548', 'SELFIATUR ROHMAN', 'P'],
                ['2549', 'SELFINAWATI', 'P'],
                ['2550', 'SHAFA FEBRIANTI', 'P'],
                ['2551', 'SURYA ADNAN RIDHOLLAH', 'L'],
                ['2552', 'SYERIL LIA AGUSTIN', 'P'],
                ['2553', 'ZHAFIRA MEGA AWALIA PUSPITA', 'P'],
            ],

            // ==========================================
            // KELAS IX E (32 siswa: 16 P, 16 L)
            // ==========================================
            '9E' => [
                ['2878', 'ACHMAD ZAINAL ABIDIN', 'L'],
                ['2555', 'AMELIA PUTRI SEPTIANA', 'P'],
                ['2556', 'ARDI SANTOSO', 'L'],
                ['2557', 'ARFIN APRILEO TRI CAHYA', 'L'],
                ['2558', 'ASYIFA NAHDA AUDINA', 'P'],
                ['2559', 'CHICA PUTRI AYONGSARI', 'P'],
                ['2560', 'DIAN RATIH', 'P'],
                ['2561', 'FAJZRIAN NUR AZYS', 'L'],
                ['2562', 'FILA OKTAFIA', 'P'],
                ['2563', 'HOLIFATUL FITRIA NINGSIH', 'P'],
                ['2564', 'KAWTSAR ROFI ADHRAFA', 'L'],
                ['2565', 'KHANIA APRILIA PUTRI', 'P'],
                ['2566', 'KRISHNA PUTRA BUANA', 'L'],
                ['2567', 'MIA INDRI', 'P'],
                ['2568', 'MOCH. ALZIKO WIDIYANTO', 'L'],
                ['2569', 'MUCHAMMAD VIRGO SEPTIAR ARDIANSYAH', 'L'],
                ['2570', 'MUHAMAD FIRDAN', 'L'],
                ['2571', 'MUHAMMAD ADITYA RAMADINI', 'L'],
                ['2572', 'MUHAMMAD ALFIN SETIAWAN', 'L'],
                ['2573', "MUHAMMAD JA'FAR SHODIQ", 'L'],
                ['2574', 'MUHAMMAD JELVIN NUH ALAMSAH', 'L'],
                ['2575', 'MUHAMMAD REFAL ALDIAN SAPUTRA', 'L'],
                ['2576', 'MUHAMMAD ULIL AMRI', 'L'],
                ['2577', 'NIMAS EVA PRAMUDITA', 'P'],
                ['2578', 'PUTRI FEBRIANA MAULIDA SUSANTI', 'P'],
                ['2579', 'RAFAEL PRATAMA SUSILO', 'L'],
                ['2723', 'SAFIRA AGUSTIN', 'P'],
                ['2580', 'SALSABILA AL AMANAH', 'P'],
                ['2582', 'SARALEE UNO QUINSA AQILA AFRIADI', 'P'],
                ['2581', 'SASMIKA PUTRI ARIANI', 'P'],
                ['2584', 'TASYA EKA PUTRI AGUSTIN', 'P'],
                ['2585', 'TUTUT HANDAYANI', 'P'],
            ],
        ];
    }
}
