# Panduan Pengguna: Backup & Restore

Menu **Database > Backup & Restore** digunakan untuk membuat arsip PostgreSQL terenkripsi, memeriksa integritasnya, mengunduh salinan pribadi, serta memulihkan database. Backup disimpan di disk privat yang dikonfigurasi; penghapusan dilakukan manual dan mempertahankan indeks/log.

## Akses

- Melihat halaman: `database-backup.view`.
- Membuat backup: `database-backup.create`.
- Mengunduh: `database-backup.download`.
- Menghapus file: `database-backup.delete`.
- Memulihkan: `database-backup.restore`.
- `manage_global_settings` merupakan override.

Hak spreadsheet terpisah: `manage_users_global` untuk Users, `manage_branches` untuk Branches. User yang hanya memiliki hak salah satu entitas hanya melihat opsi tersebut.

## Backup dan unduhan

1. Pilih **Buat backup**, lalu konfirmasi.
2. Server membuat dump PostgreSQL, mengenkripsi, menyimpan ke R2 privat sesuai konfigurasi, membaca kembali file, memeriksa SHA-256, mendekripsi sementara, dan memvalidasi arsip.
3. Hanya status **Terverifikasi** yang dapat diunduh atau dipulihkan.
4. Indeks menunjukkan jenis, waktu, ukuran, checksum, operator, serta waktu verifikasi. Unduhan memeriksa ulang ukuran dan checksum.

Backup tidak memiliki retensi otomatis: file tetap ada sampai operator yang berizin menghapusnya secara manual. Penghapusan file tidak menghapus catatan indeks dan riwayat.

## Restore

Restore mengganti isi database aktif dan tidak dapat dibatalkan sebagai operasi aplikasi biasa. Sebelum restore, sistem membuat backup `pre_restore` dan harus memverifikasi file tersebut. Dialog meminta operator mengetik `RESTORE {id}`. Gunakan hanya setelah prosedur perubahan database disetujui dan koneksi target telah dipastikan.

Jika proses restore gagal, PostgreSQL menjalankan operasi dalam satu transaksi dan membatalkan perubahan. Snapshot pra-restore tetap menjadi pemulihan tambahan. Setelah insiden, hentikan perubahan aplikasi, periksa log server dan indeks backup, lalu minta operator database memulihkan snapshot tervalidasi. Jangan mencoba menjalankan restore berulang tanpa memahami error.

> **Batas verifikasi:** restore ke database PostgreSQL lokal terisolasi dan koneksi nyata ke R2 belum diuji dalam pekerjaan ini. Fitur belum diverifikasi pada deployment dan bukan bukti kesiapan disaster recovery.

## Spreadsheet Users dan Branches

1. Ekspor CSV untuk mendapatkan template dan nilai saat ini. File dapat dibuka di Excel/Sheets; format `.xlsx` belum didukung.
2. Pertahankan kolom identitas dan header, ubah hanya kolom yang diizinkan.
3. Pilih file lalu **Pratinjau impor**. Perbaiki semua kesalahan sebelum melanjutkan.
4. Konfirmasi penerapan. Sistem menolak file yang berubah setelah pratinjau atau jika sumber data berubah.

Users hanya dapat memperbarui nama dari akun yang sudah ada. Email adalah identitas; password, PIN, role, dan token tidak diekspor untuk diedit maupun diimpor. Branches tidak dapat dibuat/dihapus lewat CSV; ID dan kode branch tidak bisa diubah. Status cabang dapat diubah lewat nilai `1`, `0`, `true`, atau `false`.

CSV ekspor mengamankan nilai yang dapat dianggap formula oleh spreadsheet. Jangan berbagi file CSV karena berisi data pengguna/cabang sesuai izin akun Anda.
