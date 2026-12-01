# Deskripsi Entity Relationship Diagram (ERD) LearnPoint

## 1. Entitas Pengguna

Entitas `users` digunakan untuk menyimpan data akun yang diperlukan pada proses autentikasi dan otorisasi pengguna. Atribut utamanya meliputi `name`, `email`, `username`, `password`, `role`, dan `status`. Nilai `role` membedakan pengguna sebagai siswa, guru, operator, atau kepala sekolah. Sistem tidak menggunakan tabel role terpisah karena peran disimpan langsung dalam atribut `role` pada tabel `users`.

Setiap akun dapat dikaitkan dengan profil guru melalui `guru_id` atau profil siswa melalui `siswa_id`. Data profil guru disimpan pada entitas `gurus`, sedangkan data profil siswa disimpan pada entitas `siswas`. Entitas guru memuat data seperti nama, NIP, status aktif, dan status kepegawaian. Entitas siswa menyimpan identitas akademik dan pribadi, antara lain NIS, nama, alamat, tanggal lahir, jenis kelamin, data wali, angkatan, serta status siswa.

## 2. Entitas Akademik

Entitas `kelases` menyimpan data dasar kelas berupa nama kelas, tingkatan, jadwal, dan wali kelas opsional. Agar data kelas dapat digunakan kembali pada tahun ajaran yang berbeda, periode akademik tidak disimpan langsung sebagai bagian dari identitas kelas.

Periode pembelajaran disimpan pada entitas `academic_periods` yang memiliki atribut tahun ajaran, semester, tanggal mulai, tanggal selesai, status aktif, dan status penguncian periode. Hubungan kelas terhadap periode dicatat melalui `kelas_periods`. Tabel ini menyimpan pasangan kelas dan periode akademik, serta dapat mencatat wali kelas dan jadwal yang berlaku pada periode tersebut.

Keanggotaan siswa dalam kelas disimpan dalam entitas `anggota_kelases`. Entitas ini menghubungkan satu siswa dengan satu kelas pada satu periode akademik. Dengan demikian, riwayat perpindahan atau penempatan kelas siswa tetap dapat dicatat tanpa mengubah data kelas utama.

## 3. Entitas Mata Pelajaran dan Pengampu

Entitas `mapels` berfungsi sebagai master data mata pelajaran. Data yang disimpan meliputi nama mata pelajaran, KKM, tipe mata pelajaran, dan aset pendukung. Hubungan guru dengan mata pelajaran dicatat pada entitas `guru_mapels`, yang memuat foreign key `guru_id` dan `mapel_id` serta jadwal mengajar.

Penugasan guru pada kelas dan periode akademik dicatat pada entitas `pengampu_kelas`. Entitas ini menghubungkan `guru_mapels`, `kelases`, dan `academic_periods`. Oleh karena itu, sistem dapat menentukan secara tepat guru yang mengampu mata pelajaran tertentu pada kelas dan periode tertentu.

## 4. Entitas Materi dan Aktivitas Pembelajaran

Entitas `materis` menyimpan materi pembelajaran yang dibuat oleh guru, seperti judul, deskripsi, file materi, tautan YouTube, status publikasi, dan waktu publikasi. Materi dapat ditujukan ke lebih dari satu kelas melalui entitas penghubung `materi_pengampu_kelas`. Tabel tersebut menghubungkan satu materi dengan satu atau lebih data pengampu kelas.

Entitas `quizzes` digunakan untuk menyimpan kuis, meliputi judul, deskripsi, level, kesulitan, status, dan kelompok kuis. Kuis dapat dibagikan kepada beberapa kelas melalui junction table `quiz_pengampu_kelas`.

Entitas `tugases` menyimpan tugas yang diberikan guru kepada satu pengampu kelas. Atribut tugas mencakup judul, deskripsi, batas waktu, tipe tugas, dan lampiran. Berbeda dengan kuis dan ujian, tugas tidak memerlukan junction table karena satu tugas dirancang untuk satu pengampu kelas.

Entitas `ujians` menyimpan data ujian, seperti judul, kisi-kisi, waktu mulai, batas waktu, KKM, status, serta pengaturan penampilan nilai. Ujian dapat dibagikan ke beberapa kelas melalui `ujian_pengampu_kelas`. Selain relasi ujian dan kelas, tabel penghubung ini juga menyimpan sesi, token, kode buka, dan waktu mulai sesi.

Ujian remidi dan susulan tidak disimpan dalam tabel tersendiri. Keduanya tetap menggunakan entitas `ujians`, dengan `jenis_ujian` sebagai penanda jenis ujian dan `parent_ujian_id` sebagai relasi ke ujian induk. Desain ini memudahkan sistem melacak nilai awal, hasil remidi, dan kebijakan nilai remidi.

## 5. Entitas Soal, Jawaban, dan Nilai

Entitas `soals` menyimpan butir soal, pilihan jawaban, kunci jawaban, level, dan kesulitan. Satu soal dapat dikaitkan secara opsional dengan kuis, tugas, atau ujian melalui foreign key `quiz_id`, `tugas_id`, atau `ujian_id`.

Jawaban siswa per soal disimpan pada entitas `menjawabs`. Data tersebut mencakup siswa yang menjawab, soal yang dikerjakan, jawaban yang dipilih, status benar atau salah, skor essay, serta catatan guru. Jika siswa menggunakan item gamifikasi ketika menjawab, data item tersebut direkam melalui `power_id`.

Hasil pengerjaan ujian siswa dicatat pada entitas `seleksi_ujians`. Entitas ini menghubungkan siswa dan ujian, serta menyimpan nilai awal, nilai akhir, jumlah remidi, waktu mulai, waktu selesai, dan status pengerjaan. Selanjutnya, entitas `nilais` menyimpan hasil aktivitas siswa untuk tugas, kuis, maupun sesi ujian. Atribut utamanya berupa nilai, status, durasi pengerjaan, dan file jawaban.

## 6. Entitas Pendukung

Entitas `absensis` digunakan untuk mencatat kehadiran siswa. Atributnya meliputi tanggal, keterangan kehadiran, `siswa_id`, dan `user_id` sebagai pencatat jika diperlukan.

Fitur gamifikasi menggunakan entitas `items` sebagai katalog item, misalnya power, banner, atau aset lainnya. Kepemilikan item oleh siswa disimpan pada entitas `inventories`, yang mencatat siswa pemilik, item, jumlah, status penggunaan, dan metadata item.

Entitas `notifikasis` menyimpan notifikasi yang dikirim kepada pengguna, termasuk judul, pesan, tipe, status dibaca, waktu dibaca, dan data tambahan. Sementara itu, `user_device_tokens` menyimpan token perangkat untuk mendukung pengiriman notifikasi ke perangkat pengguna.

## 7. Kesimpulan

ERD LearnPoint dirancang untuk memisahkan data master, data transaksi pembelajaran, dan data pendukung aplikasi. Penggunaan junction table pada materi, kuis, dan ujian memungkinkan satu aktivitas dibagikan kepada beberapa kelas tanpa duplikasi data. Sementara itu, penggunaan periode akademik dan pengampu kelas memastikan data pembelajaran selalu terkait dengan kelas, guru, mata pelajaran, dan periode yang tepat.
