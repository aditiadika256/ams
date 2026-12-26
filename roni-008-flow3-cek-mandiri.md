# Daftar Cek Fitur

## Tanpa Login
- [x] Tema gelap terang
- [] Beranda, Layout | saran Ref [Aksi Cerdas](aksicerdas.com)
- [] Beranda, Footer | beberapa Konten dan lamannya belum ada
- [] Beranda, Action Button | belum mengarah sesuai action yang direncakan, pelajari funnel dan UX
- [x] Beranda, Versi Mobile
- [] Beranda, Saran | Bisa membuat **Floating Side Panel** untuk kemudahan beralih ke bagian tertentu, Ref [CV-Roni](aturkata.my.id/cv-roni)
- [] Program, Fitur lihat detail | berfungsi dengan baik, saran perbaikan bagian _punya kode pendaftaran_ harusnya mengarah ke login dulu, bagian lanjut checkout sudah tepat mengarah ke pendaftaran
- [] Program, saran pengembangan | saat klik cardnya sebaiknya memunculkan jendela detail singkat dan juga tombol checkout, disini juga ada tombol lihat selengkapnya yang kemudian mengarah ke laman produk itu (versi lihat detail sangat detail), Ref [Katalog Aturkata](katalog.aturkata.my.id) 
- [] Program, saran pengembangan | bagian Komponen belum di cek apakah bisa _colapsible content_
- [] Program, saran pengembangan | karena katalog bertujuan melakukan pencarian den memudahkannya maka tombol **back** saaat di laman detail progam bisa dibuat floating (berlaku untuk desktop dan mobile), dan dibagian paling bawah dari laman detail program ini bisa dibuat galery view berupa program sejenis atau serupa atau mirip, Ref _Shopee atau e-commers lainnya_
- [] Program, saran pengembangan | Detail Program, untuk tombol masukkan keranjang belum ada, sebaiknya tombol ini juga  bisa dibuat floating (berlaku untuk desktop dan mobile) berbarengan dengan tombol back sehingga program gulir ke bawah akan tetap memunculkan dua (back dan kerangjang) atau sebaiknya tiga (back, keranjang, dan langsung checkout), menurutku cukup 2 sih
- [] Program, tombol keranjang | di bagian katalognya untuk setiap card itu tidak ada
- [] Keranjang, posisi kanan atas dekat tombol tema gelap terang, itu **TidakBerfungsi** atau **SalahAlamat**??
- [] Store, belum memiliki data produk
- [] Notifikasi, saran pengembangan | bagian ini perlu dibahas apa saja isinya jika belum login dan ada tombol `tandai dibaca` itu harusnya tersembunyi kalau belum login karena tujuannya adalah membuat notificasi ini semacam informasi awal untuk CALON PELANGGAN
- [] Notifikasi, tampilan secara umum oke, tetapi perlu diperbaiki supaya lebih menarik
- [] Footer, tanya | apakah tidak mengapa hanya muncul di beranda, dan dilaman lain itu tidak muncul atau tersembunyi?
- [] Animasi Menu Kiri Atas | Bagian ini tidak berjalan di laman Notifikasi (termasuk saat sudah login juga nih)
- [] Masuk & Daftar, saran pengembangan | hanya pada versi mobile tombol ini sebaiknya berbentuk icon `people`, saat di sorot mouse atau di klik maka memunculkan 2 menu atau pilihan yaitu `Masuk | Daftar`, kalau diingat lagi saran saat memulai itu adalah menjadikannya menu yang berubah menjadi workspace (versi mobile ya ini) | Nanti di cek lagi miro, tetapi ini gak masalah ko, hanya saran dan sepenuhnya dikembalikan kepada UX terbaik
- [] Fitur masuk, saran | sebaiknya bisaa login dengan whatsapp juga? dan apakah perlu validasi input kya menghindari bruteforce
- [] daftar, perlu perbaikan | tampilannya kegencet atau kurng rapi

## Login
### Sebagai Admin
- [] Branch, fungsi | Tidak berjalan untuk memanage (CRUD) - utamanya tidak bisa edit dan nambah branch
- [] User, fungsi mengatur branch tidak berjalan atau tidak tersimpan (versi admin),
- [] User, fitur edit ada tetapi fitur Klik detail | tidak ada tombolmya dan tidak menampilkan informasi yang memadai perihal profile setiap usernya, 
- [] User, active | belum ada pengaturan menonaktifkan user tertentu
- [] User, ubah role | ini tidak bisa mengubah ke student secara langsung kecuali ada program yang sedang enroll kan ya, dan juga ada bug fitur admin mengubah role itu tidak berpengaruh di akun user
- [] User, role | ada role user di seed datanya, itu apakah juga ada logikanya di backend?
- [] **PRIORITAS**, perlu membuat perbedaan antara role per role admin di menu dashboard admin, dan mengecek dengan login setiap usernya
- [] mentor


### Sebagai User (member)
- [] Branch, ada di profile | bisa berfungsi dengan baik jika ingin mengedit atau berpindah branch tetapi ini melengceng dari konsep karena kita pakai sistem pengajuan (diterima atau ditolak), - [] Profile, penambahan fitur edit profile dan save | jangan langsung berubah saat di edit tapi melalui proses klik edit, bisa edit, lalu klik simpan, dan ada warning jika melakukan perubahan tetapi berpindah tab atau mau mereload halaman.
- [] Halaman profile | dan bawaan didalamnya *tetap bisa terekpose meskipun belum login*
- [] Learning Topic muncul di sisi user member padahal ini khusus untuk mentor
- [] antara setting dan profile ini tumpang tindih fiturnya
- [] Label member di profil selalu muncul meskipun sdh diganti role nya


