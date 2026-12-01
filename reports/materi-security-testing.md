# Laporan Security Testing — Fitur Materi

Tanggal eksekusi: 29 November 2026 (WIB). Pengujian memakai Laravel PHPUnit dan SQLite in-memory (`:memory:`), bukan database utama.

## Struktur yang diverifikasi

- API berada di dalam middleware `auth:sanctum` dan `active`; endpoint guru ditambah `role:guru`.
- `Materi` menggunakan relasi many-to-many `materi_pengampu_kelas`; pemilik dilacak melalui `guru_id`/`guru_mapel_id`.
- `FileController::materi` membatasi guru ke pemilik dan siswa ke kelas target serta materi yang telah terbit.
- Validasi upload menerima `pdf,ppt,pptx`, batas `max:10240` (10 MB).

## Test case dan hasil

| ID | Skenario | Status |
|---|---|---|
| SEC-01 | Tanpa token tidak dapat mengakses daftar guru; role siswa ditolak | PASS |
| SEC-02 | Guru bukan pemilik tidak dapat membaca/menghapus materi | PASS |
| SEC-03 | Siswa di kelas target dapat mengunduh; siswa kelas lain dan guru lain ditolak | PASS |
| SEC-04 | File `.exe` dan PDF 10.241 KB ditolak | PASS |
| SEC-05 | Respons daftar tidak memaparkan `guru_id` atau `guru_mapel_id` | PASS |
| SEC-06 | Integritas relasi materi-kelas untuk create/update/delete | NOT TESTED pada suite baru; test lama ada tetapi tidak kompatibel dengan migrasi junction terbaru |
| SEC-07 | Composer Audit | BLOCKED — registry Packagist tidak dapat dihubungi dari lingkungan ini (`curl error 7`) |

Eksekusi aktual: **5 PASS, 16 assertion, 4,78 detik**. Log: `artifacts/security/phpunit-materi-nonfunctional.txt`.

## Temuan dan rekomendasi

1. Test fitur lama `MateriCrudGuruTest` dan `MateriTugasStudentFlowTest` masih membuat kolom lama `pengampu_kelas_id`/`id_grub_materi`, sedangkan migrasi 28 Nov 2026 telah menggantikannya dengan pivot `materi_pengampu_kelas`. Eksekusi `php artisan test --filter=Materi --testdox` menghasilkan **6 FAIL, 7 PASS**: 4 fail pada CRUD lama karena kini satu materi dengan dua kelas adalah satu record + dua pivot, dan 2 fail pada flow siswa karena fixture lama tidak lagi membuat relasi pivot. Perbarui test lama ke `Materi::pengampuKelases()->attach()/sync()`.
2. Respons guru masih mengirim `file_materi` (path storage internal) bersama `file_url`. Walau test di atas memastikan ID internal pemilik tidak bocor, pertimbangkan menghapus `file_materi` dari respons API dan hanya mengirim URL akses terautentikasi.
3. Jalankan ulang `composer audit --locked` ketika koneksi ke Packagist tersedia dan simpan outputnya sebagai artefak.
