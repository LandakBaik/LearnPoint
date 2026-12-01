# Laporan Usability Testing — Fitur Materi

Tanggal asesmen: 29 November 2026 (WIB). Source Flutter tersedia pada `D:\IDEEE\sm3\fltr\learn_point1\LearnPoint_Mobile` dan mencakup layar materi siswa, detail materi, penyimpanan cache/offline, serta unduh lokal.

## Kondisi alat

- Playwright: NOT TESTED — paket tidak ada pada project mobile dan tidak ada target web test yang berjalan.
- Lighthouse: NOT TESTED — paket tidak ada dan tidak ada server browser lokal yang disiapkan.
- Flutter Integration Test: NOT TESTED — direktori `integration_test/` tidak ada. Tidak ada perangkat/emulator yang dipilih untuk eksekusi.
- Screenshot: NOT TESTED — tidak ada run browser/emulator, sehingga tidak ada screenshot yang sah untuk disimpan.

## Skenario otomatis yang disiapkan untuk run berikutnya

| ID | Alur | Kriteria penerimaan | Status |
|---|---|---|---|
| USE-01 | Buka daftar materi lalu detail | Judul, mapel, deskripsi, lampiran tampil; tombol kembali bekerja | NOT TESTED |
| USE-02 | Download dan buka lampiran | Ada loading/progress; berhasil membuka file atau menampilkan pesan gagal | NOT TESTED |
| USE-03 | Data kosong/gagal jaringan | Empty state/error state jelas dan tersedia aksi coba lagi | NOT TESTED |
| USE-04 | Pencarian/filter di pengelolaan guru | Hasil berubah sesuai filter, filter dapat dihapus | NOT TESTED |
| USE-05 | Tambah/edit/hapus materi | Validasi terlihat, hapus memakai dialog konfirmasi, daftar diperbarui | NOT TESTED |
| USE-06 | Responsif & aksesibilitas | Layar kecil/besar tidak overflow; label semantik dan fokus keyboard tersedia | NOT TESTED |

## Instrumen untuk responden manusia

Gunakan 5–8 responden yang mewakili guru dan siswa. Beri tugas tanpa instruksi langkah demi langkah: (1) cari materi tertentu, (2) buka dan unduh lampiran, (3) guru menambah materi PDF, (4) guru membatalkan penghapusan lalu menghapus materi dummy. Catat waktu selesai, keberhasilan, kesalahan, titik kebingungan, dan skor kepuasan 1–5. Setelah setiap tugas tanyakan: “Bagian mana yang paling membingungkan?” dan “Apa yang Anda harapkan terjadi?”

Template pencatatan: per responden simpan ID anonim, perangkat/ukuran layar, tugas, berhasil/gagal, durasi, jumlah bantuan, temuan, skor 1–5, dan persetujuan penggunaan data.

## Rekomendasi

Tambahkan `integration_test/materi_flow_test.dart` dengan API fake/mocked untuk loading, empty, error, download, dan dialog. Tambahkan key/semantic label stabil pada tombol materi agar test tidak bergantung pada teks visual. Setelah target web tersedia, jalankan Lighthouse dan Playwright pada server lokal dengan akun dummy.
