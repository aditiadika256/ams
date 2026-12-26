superadmin@arkanin.com
password

# Buka terminal di apps/api
cd apps/api
php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8000

# Buka terminal di apps/web
cd apps/web
NODE_OPTIONS="--max-old-space-size=1536" npm run dev -- --hostname 127.0.0.1

# Hasil Build
Web (Next.js): http://localhost:3000
API (Laravel): http://localhost:8000/api/v1
PostgreSQL (untuk DBeaver): 127.0.0.1:5432 (db: edutech, user: edutech_user)

# Untuk membukanya di hp maka
Berikut langkah lengkap dan urut dari awal sampai jalan di Ubuntu dan HP Android:

## Tahap 1: Instal ADB di Laptop Ubuntu

Buka terminal di laptop Ubuntu kamu, lalu instal alat adb dengan perintah berikut:
```
sudo apt update && sudo apt install adb -y
```

## Tahap 2: Aktifkan USB Debugging di HP Android

1. Buka Setelan (Settings) di HP > masuk ke Tentang Ponsel (About Phone).
2. Cari tulisan Nomor Versi (Build Number) (pada Xiaomi/Redmi, ketuk Versi MIUI / HyperOS; pada Samsung, masuk ke Informasi Perangkat Lunak dulu).
3. Ketuk 7 kali berturut-turut sampai muncul notifikasi "Anda sekarang adalah pengembang!" (You are now a developer!).
4. Kembali ke menu utama Setelan > buka Sistem (System) atau Setelan Tambahan (Additional Settings) > pilih Opsi Pengembang (Developer Options).
5. Aktifkan sakelar USB Debugging. (Jika memakai HP Xiaomi/Poco/Redmi, aktifkan juga opsi USB Debugging (Security Settings) di bawahnya agar izin koneksi berjalan lancar).

## Tahap 3: Hubungkan HP ke Laptop & Beri Izin

1. Sambungkan HP Android ke laptop menggunakan kabel USB yang mendukung transfer data (bukan kabel khusus charger saja).
2. Di layar HP akan muncul pop-up "Izinkan debugging USB?" (Allow USB debugging?). Centang Selalu izinkan dari komputer ini lalu ketuk Izinkan (Allow).
3. Cek di terminal Ubuntu apakah HP sudah terbaca:bash
adb devices
Use code with caution.
Pastikan muncul kode perangkat diikuti tulisan device (bukan unauthorized atau kosong).

## Tahap 4: Jalankan Port Forwarding & Server

1. Teruskan port Next.js (3000) dan port Laravel (8000) lewat satu perintah di terminal:
```
adb reverse tcp:3000 tcp:3000 && adb reverse tcp:8000 tcp:8000
```

Use code with caution.
(Jika port Laravel atau Next.js kamu memakai angka berbeda, sesuaikan angkanya).
2. Jalankan Laravel API seperti biasa di terminal pertama:bash
php artisan serve
Use code with caution.
3. Jalankan Next.js seperti biasa di terminal kedua (cukup pakai 127.0.0.1 atau default):bash
NODE_OPTIONS="--max-old-space-size=1536" npm run dev
Use code with caution.
4. Buka browser di HP (Chrome/Brave/Edge), lalu ketik:text
http://localhost:3000
Use code with caution.

## Catatan Tambahan

• Cara mematikan setelah selesai: Jika kabel USB dicabut, aturan adb reverse otomatis berhenti. Jika ingin menghapusnya manual saat kabel masih tercolok, jalankan
```
adb reverse --remove-all
```

• Keamanan: Setelah selesai pengembangan, kamu bisa mematikan kembali USB Debugging di HP jika jarang memakainya.
Jika saat menjalankan adb devices statusnya masih unauthorized atau tidak terdeteksi, beri tahu merek HP Android yang kamu pakai agar bisa dicek pengaturan spesifiknya.


# Masalah USB Debugging
Error insufficient permissions for device: missing udev rules terjadi karena sistem Linux Ubuntu secara bawaan memblokir akses tulis langsung ke port USB oleh pengguna biasa tanpa aturan izin perangkat (udev rules) yang mengenali ID vendor HP Android kamu.
Sesuai dengan panduan di dokumentasi resmi Android Developers: Run apps on a hardware device, berikut cara mengatasinya dalam 3 langkah singkat:

1. Instal paket udev rules Android di Ubuntu

Jalankan perintah berikut di terminal untuk memasang daftar aturan USB standar untuk berbagai merek HP Android:
```
sudo apt update && sudo apt install android-sdk-platform-tools-common -y
```

2. Muat ulang layanan udev dan restart server ADB
Agar sistem Ubuntu langsung menerapkan aturan baru tanpa perlu restart laptop, jalankan perintah ini:
```
sudo udevadm control --reload-rules
sudo udevadm trigger
adb kill-server
adb start-server
```

3. Cabut dan colokkan kembali kabel USB HP

1. Cabut kabel USB dari HP, lalu colokkan lagi.
2. Periksa layar HP — sekarang pop-up "Izinkan debugging USB?" (Allow USB debugging?) akan muncul. Centang Selalu izinkan dan ketuk Izinkan.
3. Cek kembali di terminal dengan ```adb devices``` hingga statusnya berubah menjadi device.
(Catatan: Jika setelah langkah di atas masih muncul error yang sama, cek ID USB HP dengan perintah lsusb, lalu tambahkan kode vendornya secara manual ke /etc/udev/rules.d/51-android.rules).
