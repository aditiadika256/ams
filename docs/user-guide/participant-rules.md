# Panduan Admin — Participant Rules

Participant Rules mengelola roster grup secara manual untuk setiap batch.

## Membuat roster

1. Buka **Component Tool → Participant Rules**.
2. Pilih Program, lalu pilih Batch yang ingin dikelola.
3. Isi batas maksimum peserta per grup dan pilih **Simpan aturan**.
4. Buat grup dengan nama yang jelas, misalnya `Kelompok A`.
5. Pilih peserta aktif dari daftar pada kartu grup, lalu pilih **Tambahkan**.
6. Pilih **Jadikan ketua** pada anggota yang ditunjuk. Satu grup memiliki paling banyak satu ketua; penunjukan ini opsional.

Daftar peserta bersumber dari `ProgramAccess` aktif yang belum diarsipkan dan terkait langsung ke Batch tersebut. Role `student` atau `mentor` tidak cukup untuk masuk roster tanpa akses program yang sesuai.

## Mengubah roster

- **Ubah nama** mengganti label grup tanpa mengubah enrollment.
- **Keluarkan** menghapus keanggotaan. Jika peserta tersebut ketua, status ketua otomatis dikosongkan.
- Grup hanya dapat dihapus setelah semua anggota dikeluarkan.
- Akses yang menjadi tidak aktif setelah ditempatkan tetap tercatat dan menggunakan kuota sampai Admin mengeluarkannya.

## Tampilan peserta dan mentor

Peserta melihat nama grup dan status **Ketua** atau **Anggota** pada detail enrollment miliknya di Workspace. Mereka tidak melihat daftar anggota grup melalui tampilan ini.

Role mentor tidak membuka roster cohort. Tampilan dan akses mentor tetap mengikuti penugasan mentor pada sesi yang sudah ada; membership cohort tidak memberi hak mentor untuk melihat enrollment lain.
