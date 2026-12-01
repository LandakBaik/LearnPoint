# Laporan ERD Database LearnPoint

## Akun dan profil pengguna

Entitas `users` menyimpan autentikasi dan otorisasi pengguna, yaitu `name`, `email`, `username`, `password`, `role`, dan `status`. Nilai `role` berupa enum `siswa`, `guru`, `operator`, atau `kepala_sekolah`; tidak ada tabel `roles`. Akun dapat merujuk secara opsional ke profil `gurus` melalui `guru_id` atau ke profil `siswas` melalui `siswa_id`.

Entitas `gurus` menyimpan profil guru, meliputi `nama`, `nip`, `status`, dan `status_kepegawaian`. Entitas `siswas` menyimpan profil siswa, meliputi `nama_siswa`, `nis`, `alamat`, `tanggal_lahir`, `jenis_kelamin`, `agama`, `wali_murid`, `nohp_wali`, `angkatan`, `status`, serta data gamifikasi seperti `koin`, `pity_gacha`, dan banner yang dipakai.

## Struktur akademik

Entitas `kelases` menyimpan kelas dasar seperti `nama_kelas`, `tingkatan`, `jadwal`, dan wali kelas opsional (`guru_id`). Kelas tidak langsung melekat pada satu tahun ajaran.

Entitas `academic_periods` menyimpan periode akademik melalui `tahun_ajaran`, `semester`, `tanggal_mulai`, `tanggal_selesai`, `is_active`, dan `is_locked`. Tabel `kelas_periods` menghubungkan kelas dengan periode akademik dan dapat menyimpan wali kelas (`guru_id`) serta jadwal per periode.

Keanggotaan siswa dicatat pada `anggota_kelases`, dengan FK `siswa_id`, `kelas_id`, dan `academic_period_id`. Dengan desain ini, riwayat penempatan siswa pada tiap periode tetap tersimpan tanpa perlu menggandakan data kelas.

Entitas `mapels` menyimpan mata pelajaran melalui `nama_mapel`, `kkm`, `tipe_mapel`, dan aset pendukung. Tabel `guru_mapels` menghubungkan guru dengan mata pelajaran (`guru_id`, `mapel_id`) dan menyimpan jadwal. Selanjutnya, `pengampu_kelas` menetapkan kombinasi guru-mata pelajaran tersebut pada `kelas_id` dan `academic_period_id`. Jadi, relasi pengajaran utama adalah `guru -> guru_mapels -> pengampu_kelas`.

## Materi dan aktivitas pembelajaran

Entitas `materis` menyimpan materi yang dibuat guru, seperti `judul`, `deskripsi`, `file_materi`, `url_youtube`, `id_grub_materi`, `status`, `published_at`, dan `notifikasi_terkirim`. Materi dimiliki oleh `guru_id` serta `guru_mapel_id`. Distribusi materi ke beberapa kelas dilakukan oleh junction table `materi_pengampu_kelas` yang menyimpan `materi_id` dan `pengampu_kelas_id`.

Entitas `quizzes` menyimpan kuis melalui `id_grup_kuis`, `judul`, `deskripsi`, `status`, `level`, `kesulitan`, dan pengaturan jadwal/pengacakan. Kuis dapat dibagikan ke banyak pengampu-kelas melalui `quiz_pengampu_kelas` (`quiz_id`, `pengampu_kelas_id`).

Entitas `tugases` menyimpan tugas yang selalu ditujukan langsung ke satu `pengampu_kelas`. Atribut utama tugas adalah `judul`, `deskripsi`, `deadline`, `tipe`, dan `file_lampiran`. Tugas tidak memakai junction table karena satu tugas memang hanya untuk satu pengampu-kelas.

Entitas `ujians` menyimpan `id_grup_ujian`, `judul`, `kisi_kisi`, `waktu_mulai`, `deadline`, `kkm`, `status`, `tampilkan_nilai`, dan status arsip. Ujian dapat dibagikan ke beberapa kelas melalui `ujian_pengampu_kelas`, yang menyimpan `ujian_id`, `pengampu_kelas_id`, `sesi`, `token`, `unlock_code`, dan `waktu_mulai_sesi`.

Ujian reguler, remidi, dan susulan disimpan dalam tabel yang sama. Kolom `jenis_ujian` menentukan tipe ujian, sedangkan `parent_ujian_id` merupakan self-FK ke `ujians.id` untuk menghubungkan ujian remidi atau susulan ke ujian induknya. Kebijakan remidi disimpan pada `kebijakan_remidi`, sedangkan peserta khusus disimpan pada `peserta_khusus`.

## Soal, jawaban, dan nilai

Entitas `soals` menyimpan `pertanyaan`, `pilihan`, `kunci_jawaban`, level, kesulitan, dan FK opsional ke `quiz_id`, `tugas_id`, atau `ujian_id`. Artinya, soal dapat menjadi bagian dari kuis, tugas, atau ujian. Pada tugas, keberadaan soal bersifat opsional karena tugas juga dapat berupa unggahan pekerjaan.

Entitas `menjawabs` menyimpan jawaban per soal dari siswa: `soal_id`, `siswa_id`, `jawaban_dipilih`, `benar`, `skor_essay`, `catatan_guru`, dan `poin_diperoleh`. Kolom `power_id` bersifat opsional dan merujuk ke `items` ketika siswa memakai power saat menjawab.

Entitas `seleksi_ujians` menyimpan sesi ujian seorang siswa: `siswa_id`, `ujian_id`, `nilai_awal`, `nilai_akhir`, `jumlah_remidi`, `waktu_mulai`, `waktu_selesai`, dan `status`. Tabel ini menjadi sumber pencatatan hasil ujian dan riwayat remidi siswa.

Entitas `nilais` menyimpan nilai aktivitas siswa. Tabel ini memiliki `siswa_id` serta FK opsional `tugas_id`, `quiz_id`, atau `seleksi_ujian_id`, beserta `nilai`, `status`, `durasi`, dan `file_jawaban`.

## Pendukung aplikasi

Entitas `absensis` mencatat kehadiran dengan `siswa_id`, `user_id` opsional, `tanggal`, dan `keterangan` (`hadir`, `izin`, `sakit`, atau `alpa`).

Entitas `items` menyimpan katalog item gamifikasi, yaitu `kode`, `nama`, `kategori`, `deskripsi`, `rarity`, `bobot_gacha`, `is_stackable`, `asset_url`, `atribut`, dan `is_active`. Kepemilikan item siswa disimpan dalam `inventories` melalui `siswa_id`, `item_id`, `jumlah`, `is_equipped`, dan `metadata`.

Entitas `notifikasis` menyimpan notifikasi untuk `user_id`, dengan atribut seperti `judul`, `pesan`, `tipe`, `is_read`, `read_at`, dan `data`. Token perangkat untuk pengiriman notifikasi disimpan dalam `user_device_tokens` melalui `user_id`, `fcm_token`, `platform`, `device_name`, dan `last_used_at`.

Tabel teknis Laravel seperti `cache`, `jobs`, `sessions`, dan `personal_access_tokens` tidak dibahas dalam ERD bisnis karena tidak mewakili fitur utama LearnPoint.
