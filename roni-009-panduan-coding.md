# Roni-009 - Panduan Coding Laravel dan Next.js

Panduan ini menjelaskan cara mulai mengerjakan fitur di monorepo ini, menentukan bagian yang perlu dibaca lebih dulu, dan memastikan backend Laravel serta frontend Next.js membentuk satu alur yang konsisten.

## 1. Pahami pembagian tanggung jawab

Repo ini memiliki dua aplikasi utama:

| Aplikasi | Lokasi | Tanggung jawab |
|---|---|---|
| Backend Laravel 11 | `apps/api` | Aturan bisnis, autentikasi dan otorisasi, validasi final, database, serta API `/api/v1` |
| Frontend Next.js 16 | `apps/web` | Halaman dan interaksi pengguna, validasi awal, state UI, serta pemanggilan API |

Walaupun frontend menggunakan Node.js untuk menjalankan Next.js, dalam arsitektur fitur aplikasi ini Next.js adalah **frontend**, bukan sumber aturan bisnis backend. Frontend boleh memeriksa input agar UX lebih baik, tetapi backend tetap harus memvalidasi dan memutuskan hasil akhirnya.

## 2. Jadi, Laravel atau Next.js yang harus dilihat dulu?

Jangan memilih urutan hanya berdasarkan bahasa atau framework. Mulailah dari **alur fitur dan kontrak data**.

| Jenis pekerjaan | Mulai dari | Urutan yang disarankan |
|---|---|---|
| Fitur baru yang melibatkan data, hak akses, transaksi, progress, nilai, atau status | Kontrak fitur, lalu Laravel | Tentukan request/response dan aturan → implementasikan backend → hubungkan Next.js |
| Perubahan UI yang memakai API yang sudah tersedia dan stabil | Next.js | Periksa kontrak API → ubah UI/state → verifikasi pemanggilan API |
| Perubahan aturan atau format response API yang sudah dipakai UI | Laravel dan kontrak API | Telusuri pemanggil yang terdampak → ubah backend dan frontend bersama-sama → uji alur utuh |
| Perbaikan yang belum jelas berada di sisi mana | Flow yang berjalan saat ini | Ikuti request dari halaman sampai route/controller dan kembali ke UI sebelum mengubah kode |

**Jawaban singkat:** untuk fitur baru yang menyentuh logika bisnis, tetapkan kontraknya dahulu dan mulai implementasi pada Laravel. Untuk UI saja dengan API yang sudah jelas, mulai dari Next.js boleh. Pada kedua kasus, selesaikan dan verifikasi alur lintas aplikasi.

## 3. Langkah sebelum mengubah kode

### Langkah 1 — Rumuskan perilaku yang diharapkan

Tuliskan singkat:

- siapa pengguna dan kondisi awalnya;
- tindakan yang dilakukan;
- hasil yang harus terjadi;
- kondisi yang harus ditolak;
- data yang berubah dan siapa yang berhak mengubahnya.

Contoh: siswa hanya dapat memulai ujian dari enrollment aktif miliknya; waktu ujian ditentukan server; jawaban tersimpan ke server; skor final dihitung backend.

### Langkah 2 — Baca dokumentasi flow dan kontrak

Mulai dengan dokumen yang paling dekat dengan domain pekerjaan:

- [roni-005-flow.md](./roni-005-flow.md) untuk jejak UI → store/API → Laravel → database dan status flow;
- [roni-006-rancangan.md](./roni-006-rancangan.md) untuk temuan sinkronisasi, risiko, dan urutan perbaikan;
- [docs/program-workspace-api.md](./docs/program-workspace-api.md) untuk kontrak Program dan Workspace;
- [apps/api/README.md](./apps/api/README.md) dan [apps/web/README.md](./apps/web/README.md) untuk tanggung jawab serta perintah verifikasi masing-masing aplikasi.

Dokumentasi adalah peta awal, bukan bukti bahwa implementasi terkini sudah sama. Cocokkan dengan route, pemanggil API, controller, dan test pada kode yang aktif.

### Langkah 3 — Telusuri fitur dari pintu masuknya

Untuk alur yang sudah ada:

1. Temukan halaman atau komponen yang memulai aksi di `apps/web/src`.
2. Cari pemanggilan `apiClient` dan tipe payload/response yang digunakan.
3. Periksa `apps/web/src/lib/api.ts`; client ini menggunakan prefix `/api/v1` dan menangani header/error bersama.
4. Temukan route API di `apps/api/routes`.
5. Ikuti controller/domain yang menangani route tersebut, lalu periksa model, aturan akses, dan perubahan database yang relevan.
6. Baca test terkait untuk mengetahui perilaku yang memang dijaga.

Jangan mulai dengan mengubah komponen UI atau controller sebelum tahu keseluruhan jalur data dan siapa sumber kebenaran untuk state tersebut.

### Langkah 4 — Tetapkan kontrak sebelum implementasi

Untuk fitur lintas aplikasi, sepakati hal-hal berikut:

- method dan path endpoint;
- apakah perlu autentikasi serta permission apa yang dibutuhkan;
- bentuk request, response sukses, dan error;
- validasi dan transisi status yang diperbolehkan;
- data mana yang dipercaya dari server dan mana yang hanya input tampilan;
- keadaan loading, kosong, berhasil, gagal, dan akses ditolak di UI.

Jika kontrak lama berubah, identifikasi semua pemanggilnya sebelum mengganti bentuk atau makna response. Hindari membuat endpoint, tipe TypeScript, atau fallback UI yang mendeskripsikan perilaku berbeda.

## 4. Urutan implementasi fitur end-to-end

### A. Jika aturan bisnis atau data berubah

1. **Periksa model dan aturan domain Laravel.** Tentukan validitas input, ownership, permission, status, idempotensi, dan dampak ke data.
2. **Buat atau perbarui API Laravel.** Validasi request di backend, jalankan aturan bisnis di lapisan domain yang sesuai, dan kembalikan response yang konsisten.
3. **Tambahkan test backend.** Uji kasus berhasil, input tidak valid, tidak berwenang, serta transisi atau pengulangan aksi yang berisiko.
4. **Hubungkan frontend.** Perbarui tipe TypeScript, fungsi di API client/store yang relevan, lalu halaman atau komponennya.
5. **Uji alur dari UI ke API.** Pastikan UI menampilkan hasil server dan tidak membuat kesimpulan bisnis sendiri.

### B. Jika API sudah tersedia dan hanya UI yang berubah

1. Baca dokumentasi dan implementasi endpoint yang dipakai.
2. Gunakan API client serta tipe data yang sudah ada; jangan membuat jalur request kedua tanpa alasan.
3. Ubah state dan tampilan untuk kondisi loading, kosong, sukses, dan error.
4. Jalankan test frontend yang relevan dan pastikan request/response masih sesuai kontrak.

### C. Jika perubahan memengaruhi kedua aplikasi

1. Tetapkan kontrak terlebih dahulu.
2. Implementasikan dan uji aturan server.
3. Sesuaikan tipe dan pemanggil API pada Next.js.
4. Uji satu skenario lengkap dari aksi pengguna sampai hasil yang disimpan server.
5. Perbarui flow atau kontrak dokumentasi bila perilaku yang terlihat berubah.

Urutan ini menjaga UI tidak dibangun di atas asumsi yang berbeda dari aturan backend.

## 5. Bagaimana kedua aplikasi terhubung?

Alur umumnya:

```text
Pengguna
  → halaman/komponen Next.js
  → apiClient dan tipe TypeScript
  → HTTP request ke /api/v1
  → route + middleware Laravel
  → validasi, permission, dan aturan domain
  → database
  → resource/response API
  → apiClient/store Next.js
  → UI menampilkan hasil atau error
```

Pada repo ini:

- URL dasar API frontend diatur melalui `NEXT_PUBLIC_API_URL`; `apps/web/src/lib/api.ts` menambahkan prefix `/api/v1`.
- Pemanggilan endpoint dan tipe payload/response dikelompokkan melalui API client serta tipe di `apps/web/src`.
- Laravel mengekspos route di bawah `/api/v1`; controller/domain memproses request dan membaca atau mengubah data server.
- Frontend mengirim **niat pengguna** dan input yang diperlukan, bukan hasil bisnis yang dianggap sudah sah.

Contoh aturan sumber kebenaran:

| Data atau keputusan | Sumber kebenaran |
|---|---|
| Kredensial dan permission | Backend Laravel |
| Harga final, status pembayaran, dan hak akses Program | Backend Laravel |
| Ownership enrollment dan akses komponen Workspace | Backend Laravel |
| Waktu ujian, penyimpanan jawaban, dan skor final | Backend Laravel |
| Tab aktif, dialog terbuka, input yang belum disimpan, dan state tampilan | Frontend Next.js |

Frontend boleh menampilkan perkiraan atau validasi awal, tetapi nilai atau keputusan tersebut harus dikonfirmasi ulang oleh backend sebelum menjadi data resmi.

## 6. Contoh: alur CBT yang konsisten

1. Siswa membuka ujian dari Workspace; frontend meneruskan `program_access_id` yang dipilih.
2. Frontend meminta paket atau memulai attempt melalui endpoint API.
3. Laravel memeriksa identitas, kepemilikan access, ketersediaan komponen assessment, dan attempt aktif.
4. Backend mengembalikan attempt dan waktu yang berlaku; UI menampilkan waktu berdasarkan data server, bukan durasi statis.
5. Frontend menampilkan soal dan mengirim perubahan jawaban ke endpoint penyimpanan.
6. Laravel memvalidasi attempt dan jawaban, lalu menyimpan jawaban.
7. Saat submit atau waktu habis, backend memfinalisasi attempt dan menghitung skor.
8. Frontend menampilkan status dan hasil yang dikembalikan API.

Karena itu, timer yang hanya berjalan di browser, skor yang dihitung hanya di UI, atau attempt yang dapat dibuka tanpa pemeriksaan access akan membuat satu flow memiliki aturan yang bertentangan.

## 7. Checklist supaya logikanya valid

### Backend

- [ ] Route memakai autentikasi dan middleware permission yang sesuai.
- [ ] Request divalidasi di server; frontend bukan pengganti validasi backend.
- [ ] Ownership dan status resource diperiksa sebelum data dibaca atau diubah.
- [ ] Aturan bisnis memiliki satu sumber kebenaran dan dijalankan secara konsisten.
- [ ] Aksi sensitif atau yang dapat diulang aman terhadap duplikasi sesuai kebutuhan.
- [ ] Response dan error cukup jelas untuk ditangani frontend.
- [ ] Test mencakup kasus sukses serta penolakan yang penting.

### Frontend

- [ ] Endpoint dipanggil melalui API client bersama dan URL tidak dirangkai berbeda-beda.
- [ ] Tipe request/response cocok dengan kontrak API.
- [ ] UI menangani loading, data kosong, sukses, error, dan akses ditolak.
- [ ] UI tidak menganggap aksi berhasil sebelum mendapat response yang sesuai.
- [ ] Data bisnis penting ditampilkan dari server; state lokal hanya untuk interaksi sementara.
- [ ] Tidak ada mock, fallback, atau nilai statis yang tersisa di flow produksi.

### Integrasi

- [ ] Method, path, nama field, format, dan arti status sama di kedua sisi.
- [ ] Autentikasi dan permission berjalan pada request nyata.
- [ ] Satu test atau pemeriksaan manual mengikuti aksi dari halaman sampai hasil server.
- [ ] Dokumentasi flow diperbarui jika langkah atau perilaku pengguna berubah.

## 8. Verifikasi sesuai perubahan

Jalankan pemeriksaan yang paling dekat dengan perubahan, lalu tambah pemeriksaan lintas aplikasi jika kontrak atau flow berubah:

```bash
# Backend Laravel
cd apps/api
composer test

# Frontend Next.js
cd ../web
npm run test:program-contract
npm exec tsc -- --noEmit
npm run build
```

Untuk pengembangan sehari-hari, jalankan test yang relevan terlebih dahulu; suite penuh dan build dapat dijalankan untuk perubahan lintas domain atau sebelum menyatakan pekerjaan selesai. Test backend default menggunakan SQLite in-memory. Jika perubahan bergantung pada perilaku khusus PostgreSQL, gunakan database test PostgreSQL khusus dan ikuti instruksi di `apps/api/README.md`.

## 9. Ringkasan keputusan

- **Fitur bisnis/data baru:** rancang kontrak, tetapkan aturan di Laravel, uji backend, lalu hubungkan Next.js.
- **UI saja:** mulai dari Next.js setelah memastikan API yang ada sudah memenuhi kebutuhan.
- **Perubahan kontrak:** telusuri semua pemanggil, ubah kedua sisi secara sinkron, lalu verifikasi flow end-to-end.
- **Jika ragu:** mulai dari `roni-005-flow.md`, ikuti request sampai sumber data di Laravel, dan jangan menganggap UI sebagai otoritas keputusan bisnis.
