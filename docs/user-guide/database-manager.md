# Panduan Pengguna: Data Manager
# Arkanin Management System (AMS)

Menu **Database > Data Manager** menampilkan status koneksi, statistik tabel, dan riwayat pemeliharaan. Akses baca memerlukan `database-manager.view`; menjalankan aksi memerlukan `database-manager.execute`. `manage_global_settings` tetap dapat mengakses seluruh fungsi.

## Status dan statistik

- Status koneksi dan latensi ditampilkan dari pemeriksaan koneksi database.
- Pada PostgreSQL, daftar tabel di schema aktif beserta estimasi jumlah baris, ukuran tabel dan indeks, jumlah perubahan sejak analisis, serta waktu analisis terakhir diambil dari katalog PostgreSQL. Jumlah baris adalah estimasi, bukan hitungan transaksi langsung.
- Driver selain PostgreSQL hanya menampilkan tabel inti yang tersedia; aksi PostgreSQL dinonaktifkan.
- Riwayat mencatat aksi, waktu, durasi, hasil, dan operator.

## Aksi pemeliharaan

Setiap aksi meminta konfirmasi dan menulis hasilnya ke riwayat.

1. **Bersihkan cache aplikasi** menginvalidasi cache menu, katalog program, daftar mentor, dan tema. OTP, token proctoring, cache sesi, dan cache lain tidak dihapus.
2. **Re-index wallet transactions** menjalankan `REINDEX TABLE CONCURRENTLY` pada tabel `wallet_transactions` di PostgreSQL.
3. **Vacuum & analyze wallet transactions** menjalankan `VACUUM (ANALYZE)` pada tabel yang sama.

Re-index dan vacuum/analyze dapat memakai sumber daya database selama berjalan. Aksi bersamaan ditolak; pemeliharaan PostgreSQL juga memakai lock database yang bertahan sampai operasi selesai. Jika aksi gagal atau driver tidak mendukungnya, halaman menampilkan kegagalan dan riwayat menyimpan statusnya.

Backup, snapshot, dan pemulihan database bukan bagian dari Data Manager; gunakan menu [Backup & Restore](./database-backup-restore.md).
