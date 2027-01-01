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

## Kontrak provider dan persiapan rilis

- Duitku Merchant API v2 membuat transaksi melalui endpoint inquiry sandbox (`https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry`) atau produksi (`https://passport.duitku.com/webapi/api/merchant/v2/inquiry`). Signature request adalah HMAC-SHA256 atas gabungan `merchantCode + merchantOrderId + paymentAmount + email + paymentMethod`. Callback dikirim sebagai form-urlencoded; signature-nya memakai `merchantCode + amount + merchantOrderId + reference + paymentCode + resultCode + publisherOrderId`. `resultCode=00` menandakan pembayaran berhasil; status lain tidak boleh melunasi order.
- Midtrans Snap membuat transaksi melalui `POST /snap/v1/transactions` pada host sandbox (`https://app.sandbox.midtrans.com`) atau produksi (`https://app.midtrans.com`), memakai Basic Auth dengan Server Key. Signature notifikasi adalah SHA-512 dari `order_id + status_code + gross_amount + server_key`. `settlement`, atau `capture` dengan `fraud_status=accept`, dapat dianggap berhasil. Reversal setelah settlement ke `deny` harus tetap ditangani secara eksplisit dan tidak boleh diam-diam dibiarkan sebagai pembayaran sukses.
- Endpoint dan signature ini mengikuti [Duitku Merchant API](https://docs.duitku.com/api/en/) dan [Midtrans Snap API](https://docs.midtrans.com/reference/create-snap-transaction) / [HTTP notifications](https://docs.midtrans.com/docs/https-notification-webhooks). Kredensial hanya dibaca dari `services.php` melalui environment; flag provider default nonaktif.
- Checkout hanya menampilkan metode Duitku yang diaktifkan operator melalui daftar kode `DUITKU_PAYMENT_METHODS` yang dipisahkan koma; daftar ini harus sesuai kanal yang tersedia pada akun merchant.
- Sebelum sandbox/live verification, operator perlu mengisi merchant code dan API key Duitku serta Server Key Midtrans, mengaktifkan masing-masing provider, lalu mendaftarkan callback URL yang cocok dengan route provider dan return URL aplikasi pada dashboard merchant. Callback URL harus memakai HTTPS di lingkungan yang dapat diakses provider. Kredensial sandbox belum tersedia, jadi verifikasi transaksi nyata tetap terblokir; pengujian aplikasi memakai `Http::fake()`.

## Upload bukti dan kontrol akses

Bukti transfer Store disimpan privat melalui pola `CloudflareMediaService::uploadPrivate()`. Tabel submission terpisah mempertahankan riwayat; satu order hanya boleh memiliki satu bukti menunggu review. Penolakan mencatat petugas, waktu, dan alasan, lalu mengizinkan upload baru. Pemilik order dapat mengunggah/melihat bukti miliknya; admin berizin dapat meninjau melalui endpoint stream terotorisasi. Jangan mengembalikan URL bucket publik.

Izin pengaturan rekening, verifikasi pembayaran Store, dan pemenuhan shipment dipisahkan. Endpoint admin dan UI memeriksa izin yang sama. Callback gateway adalah satu-satunya endpoint tanpa autentikasi pengguna dan hanya mempercayai signature provider yang valid. Kredensial Duitku/Midtrans disimpan dalam environment/config server; tidak pernah diserialisasi ke frontend atau log. Nominal, account ID, dan status dari browser tidak dipercaya.

Jenis file bukti, batas ukuran, dan masa retensi perlu mengikuti kebijakan operasional/privasi sebelum rilis; default implementasi yang diusulkan adalah JPEG/PNG/PDF maksimal 5 MB dan mengikuti retensi dokumen transaksi yang sudah berlaku. Bila kebijakan retensi belum ada, tetapkan sebelum fitur upload diaktifkan di produksi.

## Verifikasi

Feature tests harus mencakup akses rekening aktif saja, validasi snapshot rekening, metode tunai yang dibatasi, harga server-side, pembayaran poin Store dengan ongkir tunai, file private/IDOR, callback provider dengan signature atau nominal salah, callback duplikat, dan pemberian akses Program satu kali. Gunakan `Http::fake()` dan fake private storage untuk mencegah panggilan provider nyata. Transaksi live memerlukan sandbox credentials Duitku dan Midtrans.

Jangan menjalankan migration atau feature tests sebelum target database dikonfirmasi aman. Worktree asal sebelumnya memiliki konfigurasi cache yang pernah mengarahkan Laravel ke PostgreSQL `edutech`; verifikasi konfigurasi efektif pada worktree ini sebelum menjalankan Artisan/Pest.
