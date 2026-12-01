# Laporan Performance Testing — Fitur Materi

Tanggal eksekusi: 29 November 2026 (WIB). Lingkup hanya lokal.

## Implementasi yang diuji

- Daftar materi guru: `GET /api/guru/materi`.
- Pencarian/filter: parameter `search`, `status`, `mapel_id`, `tingkatan`, dan `kelas_id` pada endpoint yang sama.
- Upload: `POST /api/guru/materi`; download privat: `GET /api/file/materi/{materi}`.
- Backend menyimpan file pada disk `local`; akses unduh memerlukan autentikasi.

## Test case dan artefak

| ID | Skenario | Status | Bukti |
|---|---|---|---|
| PERF-01 | Siapkan 1.000 materi dummy | PASS | `artifacts/performance/database-preparation.txt` |
| PERF-02 | Daftar materi pada 1, 10, 25, 50 VU | BLOCKED | k6 tidak tersedia di host |
| PERF-03 | Pencarian dan filter pada 1, 10, 25, 50 VU | BLOCKED | k6 tidak tersedia di host |
| PERF-04 | Upload dan download pada 1, 10, 25, 50 VU | NOT TESTED | skenario k6 upload/download belum dapat dieksekusi tanpa k6/token lokal |

## Hasil aktual

Database terpisah `database/learnpoint_performance.sqlite` berhasil dibuat, seluruh migrasi selesai, dan kueri PDO mengonfirmasi **1.000** record pada tabel `materis`. Database utama tidak dipakai.

Tidak ada angka average, median, p95, p99, throughput, atau error rate karena binary `k6` tidak terpasang. Mengisi metrik tanpa eksekusi akan menjadi hasil rekaan.

## Script siap-jalankan

- Skrip k6: `tests/performance/materi.js` — mencakup daftar dan pencarian/filter; `tests/performance/materi-upload-download.js` mencakup upload PDF dan download privat.
- Orkestrator lokal: `scripts/run-materi-performance.ps1` — membuat ulang database SQLite terpisah, seed 1.000 record, lalu menjalankan VU `1,10,25,50` dan menyimpan ringkasan JSON ke `artifacts/performance/`.
- Seeder: `database/seeders/MateriPerformanceSeeder.php` — memiliki guard nama database agar tidak dapat digunakan pada database utama.

Catatan: upload/download dijalankan dalam batch terpisah menggunakan PDF fixture lokal agar request perubahan data tidak mencampuri metrik list/filter.

## Kendala dan rekomendasi

- BLOCKED: pasang k6 pada mesin lokal, lalu jalankan PowerShell: `./scripts/run-materi-performance.ps1`.
- Setelah k6 tersedia, simpan JSON hasil tiap VU dan masukkan metrik `http_req_duration` (avg/med/p95/p99), `http_reqs` (throughput), dan `http_req_failed` (error rate) ke laporan ini.
- Endpoint mengembalikan seluruh koleksi dengan `get()` tanpa paginasi. Pada 1.000 record, pertimbangkan pagination API dan indeks yang sesuai untuk kolom filter/pencarian setelah hasil baseline tersedia.
