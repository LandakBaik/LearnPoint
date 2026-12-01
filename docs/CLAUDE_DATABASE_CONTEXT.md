# LearnPoint — Database Context for Claude

Gunakan dokumen ini sebagai konteks database sebelum mengubah backend LearnPoint (Laravel 12, MySQL). Sumber kebenaran schema adalah `database/migrations`.

## Aturan utama

- Primary key memakai `id` (bigint).
- Hampir semua tabel domain memakai `created_at` dan `updated_at`.
- `pengampu_kelas` adalah konteks pengajaran: satu guru-mapel untuk satu kelas pada satu periode akademik.
- Jangan menghapus kolom legacy `quizzes.pengampu_kelas_id` atau `ujians.pengampu_kelas_id` sebelum seluruh controller, API, notifikasi, dan laporan sudah memakai tabel pivot baru.

## Tabel inti dan relasi

```text
users.guru_id  -> gurus.id
users.siswa_id -> siswas.id

guru_mapels.guru_id  -> gurus.id
guru_mapels.mapel_id -> mapels.id

pengampu_kelas.guru_mapel_id      -> guru_mapels.id
pengampu_kelas.kelas_id           -> kelases.id
pengampu_kelas.academic_period_id -> academic_periods.id

anggota_kelases.siswa_id           -> siswas.id
anggota_kelases.kelas_id           -> kelases.id
anggota_kelases.academic_period_id -> academic_periods.id
```

## Konten pembelajaran

```text
materis --< materi_pengampu_kelas >-- pengampu_kelas
quizzes --< quiz_pengampu_kelas >-- pengampu_kelas
ujians  --< ujian_pengampu_kelas >-- pengampu_kelas
tugases.pengampu_kelas_id -> pengampu_kelas.id

soals.quiz_id  -> quizzes.id   (nullable)
soals.tugas_id -> tugases.id   (nullable)
soals.ujian_id -> ujians.id    (nullable)
```

Satu `soals` harus terkait tepat dengan satu aktivitas: quiz, tugas, atau ujian. Database MySQL memiliki `CHECK` untuk aturan ini; SQLite test tidak selalu menerapkannya.

## Junction multi-kelas yang baru

Migration: `2026_11_30_120000_create_quiz_and_ujian_pengampu_kelas_tables.php`.

### `quiz_pengampu_kelas`

| Kolom | Keterangan |
|---|---|
| `id` | Primary key |
| `quiz_id` | FK ke `quizzes`, cascade delete |
| `pengampu_kelas_id` | FK ke `pengampu_kelas`, cascade delete |

Unique key: `(quiz_id, pengampu_kelas_id)`.

### `ujian_pengampu_kelas`

| Kolom | Keterangan |
|---|---|
| `id` | Primary key |
| `ujian_id` | FK ke `ujians`, cascade delete |
| `pengampu_kelas_id` | FK ke `pengampu_kelas`, cascade delete |
| `sesi` | Nomor sesi khusus kelas |
| `token` | Token ujian khusus kelas/sesi |
| `unlock_code` | Kode buka khusus kelas/sesi |
| `waktu_mulai_sesi` | Waktu mulai sesi khusus kelas |

Unique key: `(ujian_id, pengampu_kelas_id)`.

## Status implementasi

- Model `Quiz` dan `Ujian` punya relasi `pengampuKelases()`.
- Model `PengampuKelas` punya relasi balik `targetQuizzes()` dan `targetUjians()`.
- Controller pembuatan Quiz web/API sudah membuat satu quiz lalu melakukan `sync()` ke `quiz_pengampu_kelas`.
- Controller Ujian masih memakai pola lama: membuat satu record `ujians` per kelas. Refactor berikutnya harus membuat satu ujian, satu set `soals`, lalu menyimpan setiap kelas di `ujian_pengampu_kelas` beserta nilai pivot `sesi`, `token`, `unlock_code`, dan `waktu_mulai_sesi`.
- Migration belum diterapkan pada MySQL lokal karena MySQL `127.0.0.1:3306` sedang tidak aktif saat percobaan terakhir.

## Relasi hasil belajar

```text
menjawabs.soal_id  -> soals.id
menjawabs.siswa_id -> siswas.id
menjawabs.power_id -> items.id (nullable)

seleksi_ujians.siswa_id -> siswas.id
seleksi_ujians.ujian_id -> ujians.id

nilais.siswa_id          -> siswas.id
nilais.tugas_id          -> tugases.id (nullable)
nilais.quiz_id           -> quizzes.id (nullable)
nilais.seleksi_ujian_id  -> seleksi_ujians.id (nullable)
```

## Penting saat melanjutkan refactor Ujian

1. Jangan menduplikasi `ujians` dan `soals` untuk setiap kelas baru.
2. Pindahkan pembacaan kelas target dari `ujian.pengampuKelas` ke `ujian.pengampuKelases`.
3. Saat siswa masuk ujian, cari pivot kelas siswa pada periode aktif lalu gunakan token/sesi dari pivot tersebut.
4. Saat mengirim notifikasi, iterasi semua `pengampuKelases`.
5. Update laporan, rekap nilai, dan halaman guru yang masih memakai `ujians.pengampu_kelas_id`.
6. Pertahankan FK legacy sementara sebagai fallback untuk data lama; hapus hanya setelah seluruh pembacaan sudah berpindah.

## File relevan

- `app/Models/Quiz.php`
- `app/Models/Ujian.php`
- `app/Models/PengampuKelas.php`
- `app/Http/Controllers/Guru/QuizController.php`
- `app/Http/Controllers/Api/QuizController.php`
- `app/Http/Controllers/Guru/UjianController.php`
- `app/Http/Controllers/Api/UjianController.php`
- `app/Http/Controllers/Siswa/UjianController.php`
- `app/Services/QuizService.php`
- `app/Services/UjianNotifikasiService.php`
