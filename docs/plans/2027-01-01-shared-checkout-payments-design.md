# Shared Checkout Payments Design

## Tujuan dan cakupan

Menyediakan pembayaran yang konsisten untuk order Program dan Store dengan empat pilihan: transfer manual ke rekening yang dikelola bersama, pembayaran tunai langsung di kantor/cabang, Duitku, dan Midtrans. Pengelolaan rekening dilakukan satu kali melalui admin dan rekening aktif tersedia pada kedua checkout.

Tunai langsung harus dikonfirmasi petugas berizin dan menyimpan identitas petugas serta waktu penerimaan. Untuk Store, pilihan ini hanya tersedia pada ambil sendiri di kantor/cabang; COD tidak termasuk. Transfer manual Store dapat menyertakan bukti privat opsional atau diverifikasi dari mutasi bank. Transfer manual Program tetap dikonfirmasi lewat alur Finance. Bukti transfer tidak berlaku untuk gateway atau Program.

Aturan tender Store: seluruh produk dalam satu order harus dibayar dengan satu pilihan—semua poin atau semua uang; satu produk tidak boleh dibayar sebagian dengan keduanya. Poin hanya membayar harga produk. Ongkir kurir selalu merupakan kewajiban tunai dan dibayar melalui metode reguler. Jika menggunakan poin dan ambil sendiri tanpa ongkir, order lunas saat checkout. Jika ada ongkir, order tetap menunggu pembayaran tunai. Untuk produk berbayar uang, metode reguler membayar produk dan ongkir.

## Arsitektur dan alur

`payment_accounts` menyimpan beberapa rekening transfer dengan status aktif/nonaktif. Admin mengelolanya melalui satu halaman pengaturan pembayaran. Endpoint checkout publik hanya menampilkan rekening aktif; saat order dibuat, API memvalidasi ID pilihan dan menyimpan snapshot rekening agar instruksi order lama tidak berubah setelah rekening dinonaktifkan atau diedit.

`payment_attempts` menyimpan provider, kanal, nominal tunai, referensi lokal/provider, status, URL pembayaran, masa berlaku, dan waktu pelunasan. Attempt dapat terkait dengan order Program atau Store. Order Program mempertahankan status `pending/paid/failed/expired`; keberhasilan gateway memanggil `ConfirmPaidOrder` agar pemberian akses Program tetap idempoten. Store menambahkan status pembayaran terpisah dari status pemenuhan; order baru boleh diproses/dikirim setelah seluruh kewajiban tunainya lunas. Attempt tunai langsung ditandai lunas hanya oleh petugas melalui endpoint terotorisasi.

Checkout menghitung ulang harga produk, ongkir, promo/voucher, dan biaya metode dari data/config server. Browser hanya mengirim pilihan metode, kanal, ID rekening, item, dan alamat; browser tidak menentukan nominal atau status lunas. Integrasi gateway membuat attempt pada server, lalu mengembalikan URL/aksi pembayaran ke browser. Callback provider memiliki endpoint dan validasi masing-masing. Callback harus mencocokkan signature, referensi lokal, nominal, dan status provider; pemrosesan mengunci attempt/order dan idempoten.

Kondisi saat ini: `PaymentWebhookController` telah memproses format notifikasi bergaya Midtrans untuk order Program, termasuk validasi signature, kecocokan nominal, dan retry idempoten. Namun belum ada pembuatan transaksi provider dan handler tersebut belum melunasi Store. Implementasi harus menjaga kompatibilitas callback Program yang ada, melengkapinya dengan penciptaan transaksi Midtrans dan callback Duitku, serta menambahkan dukungan Store.

## Upload bukti dan kontrol akses

Bukti transfer Store disimpan privat melalui pola `CloudflareMediaService::uploadPrivate()`. Tabel submission terpisah mempertahankan riwayat; satu order hanya boleh memiliki satu bukti menunggu review. Penolakan mencatat petugas, waktu, dan alasan, lalu mengizinkan upload baru. Pemilik order dapat mengunggah/melihat bukti miliknya; admin berizin dapat meninjau melalui endpoint stream terotorisasi. Jangan mengembalikan URL bucket publik.

Izin pengaturan rekening, verifikasi pembayaran Store, dan pemenuhan shipment dipisahkan. Endpoint admin dan UI memeriksa izin yang sama. Callback gateway adalah satu-satunya endpoint tanpa autentikasi pengguna dan hanya mempercayai signature provider yang valid. Kredensial Duitku/Midtrans disimpan dalam environment/config server; tidak pernah diserialisasi ke frontend atau log. Nominal, account ID, dan status dari browser tidak dipercaya.

Jenis file bukti, batas ukuran, dan masa retensi perlu mengikuti kebijakan operasional/privasi sebelum rilis; default implementasi yang diusulkan adalah JPEG/PNG/PDF maksimal 5 MB dan mengikuti retensi dokumen transaksi yang sudah berlaku. Bila kebijakan retensi belum ada, tetapkan sebelum fitur upload diaktifkan di produksi.

## Verifikasi

Feature tests harus mencakup akses rekening aktif saja, validasi snapshot rekening, metode tunai yang dibatasi, harga server-side, pembayaran poin Store dengan ongkir tunai, file private/IDOR, callback provider dengan signature atau nominal salah, callback duplikat, dan pemberian akses Program satu kali. Gunakan `Http::fake()` dan fake private storage untuk mencegah panggilan provider nyata. Transaksi live memerlukan sandbox credentials Duitku dan Midtrans.

Jangan menjalankan migration atau feature tests sebelum target database dikonfirmasi aman. Worktree asal sebelumnya memiliki konfigurasi cache yang pernah mengarahkan Laravel ke PostgreSQL `edutech`; verifikasi konfigurasi efektif pada worktree ini sebelum menjalankan Artisan/Pest.
