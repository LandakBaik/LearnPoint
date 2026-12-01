# Entity Relationship Diagram (ERD) LearnPoint

Dokumen ini menggambarkan skema database domain aplikasi berdasarkan migration terakhir. Kolom `created_at` dan `updated_at` ada pada hampir semua tabel domain dan tidak ditampilkan agar diagram tetap ringkas.

```mermaid
erDiagram
    USERS {
        bigint id PK
        string name
        string username UK
        string email UK
        enum role
        enum status
        bigint guru_id FK
        bigint siswa_id FK
    }

    GURUS {
        bigint id PK
        string nama
        string nuptk UK
        string nomor_telepon
        enum jenis_kelamin
        enum status
    }

    SISWAS {
        bigint id PK
        string nama_siswa
        string nis UK
        year angkatan
        enum jenis_kelamin
        string agama
        enum status
        int koin
        int pity_gacha
        string equipped_banner
    }

    KELASES {
        bigint id PK
        string nama_kelas
        int tingkatan
        bigint guru_id FK
        string jadwal
    }

    ACADEMIC_PERIODS {
        bigint id PK
        string tahun_ajaran
        enum semester
        date tanggal_mulai
        date tanggal_selesai
        boolean is_active
    }

    ANGGOTA_KELASES {
        bigint id PK
        bigint kelas_id FK
        bigint siswa_id FK
        bigint academic_period_id FK
    }

    MAPELS {
        bigint id PK
        string nama_mapel
        int kkm
        enum tipe_mapel
        tinyint asset
    }

    GURU_MAPELS {
        bigint id PK
        bigint guru_id FK
        bigint mapel_id FK
        string jadwal
    }

    PENGAMPU_KELAS {
        bigint id PK
        bigint guru_mapel_id FK
        bigint kelas_id FK
        bigint academic_period_id FK
    }

    MATERIS {
        bigint id PK
        bigint guru_id FK
        bigint guru_mapel_id FK
        string judul
        text deskripsi
        string file_materi
        string url_youtube
        string tingkatan
        enum status
        timestamp published_at
    }

    MATERI_PENGAMPU_KELAS {
        bigint id PK
        bigint materi_id FK
        bigint pengampu_kelas_id FK
    }

    TUGASES {
        bigint id PK
        bigint pengampu_kelas_id FK
        string judul
        text deskripsi
        datetime deadline
        enum tipe
        string file_lampiran
    }

    QUIZZES {
        bigint id PK
        bigint pengampu_kelas_id FK
        uuid id_grup_kuis
        string judul
        string level
        string kesulitan
        string status
        datetime waktu_mulai
        datetime waktu_selesai
    }

    UJIANS {
        bigint id PK
        bigint pengampu_kelas_id FK
        bigint parent_ujian_id FK
        uuid id_grup_ujian
        string judul
        enum status
        string jenis_ujian
        decimal kkm
        datetime waktu_mulai
        datetime deadline
    }

    SOALS {
        bigint id PK
        bigint quiz_id FK
        bigint tugas_id FK
        bigint ujian_id FK
        enum tipe_soal
        text pertanyaan
        json pilihan
        text kunci_jawaban
        decimal bobot
        int urutan
    }

    MENJAWABS {
        bigint id PK
        bigint soal_id FK
        bigint siswa_id FK
        bigint power_id FK
        text jawaban_dipilih
        boolean benar
        decimal poin_diperoleh
        decimal skor_essay
    }

    SELEKSI_UJIANS {
        bigint id PK
        bigint siswa_id FK
        bigint ujian_id FK
        decimal nilai_awal
        decimal nilai_akhir
        int jumlah_remidi
    }

    NILAIS {
        bigint id PK
        bigint siswa_id FK
        bigint tugas_id FK
        bigint quiz_id FK
        bigint seleksi_ujian_id FK
        decimal nilai
        enum status
        int durasi
    }

    ABSENSIS {
        bigint id PK
        bigint siswa_id FK
        bigint user_id FK
        date tanggal
        enum keterangan
    }

    NOTIFIKASIS {
        bigint id PK
        bigint user_id FK
        string judul
        text pesan
        string tipe
        bigint id_referensi
        boolean is_read
    }

    ITEMS {
        bigint id PK
        string kode UK
        string nama
        string kategori
        string rarity
        int bobot_gacha
        boolean is_stackable
        boolean is_active
    }

    INVENTORIES {
        bigint id PK
        bigint siswa_id FK
        bigint item_id FK
        int jumlah
        boolean is_equipped
        json metadata
    }

    GURUS o|--o| USERS : "akun guru"
    SISWAS o|--o| USERS : "akun siswa"
    GURUS o|--o| KELASES : "wali kelas"
    GURUS ||--o{ GURU_MAPELS : mengajar
    MAPELS ||--o{ GURU_MAPELS : diajar
    GURU_MAPELS ||--o{ PENGAMPU_KELAS : ditugaskan
    KELASES ||--o{ PENGAMPU_KELAS : memiliki
    ACADEMIC_PERIODS ||--o{ PENGAMPU_KELAS : berlaku
    KELASES ||--o{ ANGGOTA_KELASES : beranggotakan
    SISWAS ||--o{ ANGGOTA_KELASES : terdaftar
    ACADEMIC_PERIODS ||--o{ ANGGOTA_KELASES : periode

    GURUS ||--o{ MATERIS : membuat
    GURU_MAPELS o|--o{ MATERIS : konteks_mapel
    MATERIS ||--o{ MATERI_PENGAMPU_KELAS : dibagikan
    PENGAMPU_KELAS ||--o{ MATERI_PENGAMPU_KELAS : menerima
    PENGAMPU_KELAS ||--o{ TUGASES : memiliki
    PENGAMPU_KELAS ||--o{ QUIZZES : memiliki
    PENGAMPU_KELAS ||--o{ UJIANS : memiliki

    QUIZZES o|--o{ SOALS : berisi
    TUGASES o|--o{ SOALS : berisi
    UJIANS o|--o{ SOALS : berisi
    UJIANS o|--o{ UJIANS : "induk/remidi/susulan"
    SOALS ||--o{ MENJAWABS : dijawab
    SISWAS ||--o{ MENJAWABS : menjawab
    ITEMS o|--o{ MENJAWABS : "power digunakan"

    SISWAS ||--o{ SELEKSI_UJIANS : mengikuti
    UJIANS ||--o{ SELEKSI_UJIANS : hasil
    SISWAS ||--o{ NILAIS : mendapat
    TUGASES o|--o{ NILAIS : nilai_tugas
    QUIZZES o|--o{ NILAIS : nilai_kuis
    SELEKSI_UJIANS o|--o| NILAIS : nilai_ujian
    SISWAS ||--o{ ABSENSIS : dicatat
    USERS o|--o{ ABSENSIS : pencatat
    USERS ||--o{ NOTIFIKASIS : menerima
    SISWAS ||--o{ INVENTORIES : memiliki
    ITEMS ||--o{ INVENTORIES : tersimpan
```

## Aturan penting

- `anggota_kelases` merekam keanggotaan siswa per periode akademik. Satu siswa hanya boleh mempunyai satu baris per `academic_period_id`.
- `pengampu_kelas` adalah penghubung guru–mata pelajaran–kelas–periode; kombinasi keempat konteks tersebut unik.
- `materi_pengampu_kelas` memungkinkan satu materi dibagikan ke banyak kelas.
- Setiap `soals` harus terkait tepat dengan satu aktivitas: `quiz_id`, `tugas_id`, atau `ujian_id`.
- `nilais` dapat merepresentasikan nilai tugas, kuis, atau ujian; hanya FK aktivitas yang relevan yang terisi.
- `id_referensi` pada `notifikasis` adalah referensi polimorfik berdasarkan kolom `tipe`, sehingga bukan foreign key database.

Tabel teknis Laravel seperti `sessions`, `jobs`, `cache`, dan `personal_access_tokens` sengaja tidak dimasukkan karena bukan bagian dari domain utama aplikasi.
