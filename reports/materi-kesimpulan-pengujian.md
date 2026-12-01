# Kesimpulan Keseluruhan Pengujian Nonfungsional Materi

Tanggal: 29 November 2026 (WIB). Seluruh eksekusi dilakukan secara lokal dan tidak memakai database utama.

| Aspek | Status | Ringkasan hasil aktual |
|---|---|---|
| Security (suite baru) | PASS | 5 test / 16 assertion lulus pada SQLite in-memory. |
| Security (regresi materi lama) | FAIL | 6 dari 13 test berfilter Materi gagal karena fixture masih memakai skema sebelum refactor junction. |
| Dependency audit | BLOCKED | Composer Audit gagal mengakses Packagist (`curl error 7`). |
| Performance data setup | PASS | SQLite terpisah berisi 1.000 materi dummy. |
| Performance measurement k6 | BLOCKED | k6 belum terpasang; metrik tidak dibuat-buat. |
| Usability automation | NOT TESTED | Tidak ada Playwright/Lighthouse dan tidak ada direktori Flutter `integration_test/`; tidak ada browser/emulator test run. |
| Usability responden | NOT TESTED | Skenario dan instrumen telah disiapkan, tetapi belum ada responden. |

## Keputusan

Fitur memiliki kontrol akses dan validasi upload yang terbukti lulus pada test baru, tetapi belum dapat dinyatakan siap sepenuhnya untuk rilis nonfungsional. Prioritasnya adalah memperbaiki fixture test legacy agar sejalan dengan pivot `materi_pengampu_kelas`, menjalankan audit dependensi ketika koneksi tersedia, memasang k6 dan mengumpulkan metrik lokal 1/10/25/50 VU, lalu menambahkan integration test Flutter serta uji responden.

Rujukan detail: `reports/materi-security-testing.md`, `reports/materi-performance-testing.md`, dan `reports/materi-usability-testing.md`.
