# Panduan Pengguna: Blueprint Paket Ujian (Layer 2 CBT)
# Arkanin Management System (AMS)

Modul **Component Assessments / Blueprint Builder** merupakan Layer 2 dari arsitektur CBT Arkanin. Modul ini digunakan oleh tim kurikulum dan pengajar untuk merangkai butir-butir soal dari Layer 1 (*Question Bank*) menjadi satu kesatuan paket ujian komprehensif dengan aturan navigasi, model visualisasi, dan formula penilaian tertentu.

API mengikuti RBAC: pengelolaan soal memakai permission `assessment-question.*`, sedangkan perubahan blueprint membutuhkan `assessment-blueprint.manage`. Status Approved hanya dapat ditetapkan oleh role dengan hak review (`assessment-question.review` atau fallback `manage_learning_content`); `assessment-blueprint.view` atau `component-definition.view` memberi akses baca blueprint.

---

## 1. Visual Mode (Tampilan Ujian CBT)

Arkanin CBT mendukung 6 mode visualisasi antarmuka ujian agar peserta merasakan pengalaman yang identik dengan ujian resmi target mereka:

| Mode Visual | Karakteristik Tampilan | Target Penggunaan |
| :--- | :--- | :--- |
| **CPNS CAT (BKN)** | Navigasi vertikal/grid nomor di sebelah kanan, nomor soal besar, tombol simpan & lanjut, timer melayang (*floating*). | Tryout SKD/SKB CPNS & Kedinasan |
| **UTBK SNBT** | Antarmuka modular dengan pembagian subtes ketat, timer subtes per bagian, blok navigasi modern. | Persiapan Masuk PTN |
| **AKM / Asesmen Nasional** | Layout ramah anak & literasi/numerasi dengan penekanan stimulus soal cerita dan tabel data interaktif. | Siswa SD/SMP/SMA |
| **OSN / Olimpiade Sains** | Fokus pada area pengerjaan soal esai, rumus TeX/LaTeX kompleks, tanpa petunjuk nomor kunci. | Olimpiade Sains & Matematika |
| **OMI (Madrasah)** | Desain terintegrasi dengan konteks studi keislaman & sains terpadu. | Kompetisi Sains Madrasah |
| **Standard** | Layout bersih, minimalis, dan serbaguna untuk evaluasi harian atau kuis reguler. | Kuis & Penilaian Harian |

---

## 2. Aturan Penilaian (Scoring Mode)

Admin dapat memilih metode kalkulasi nilai akhir paket ujian:
- **Same Weight (Bobot Seragam)**: Setiap soal bernilai sama (misal 1 poin jika benar, 0 jika salah).
- **Custom Weight (Bobot Bebas)**: Poin soal ditentukan per butir sesuai tingkat kesulitan.
- **Skala Bertingkat (TKP)**: Poin 1 sampai 5 untuk pilihan jawaban A-E (standar tes kepribadian CPNS).
- **IRT 2PL / Rasch (Item Response Theory)**: Bobot nilai dihitung secara dinamis pasca-ujian berdasarkan daya pembeda ($a$) dan tingkat kesulitan butir ($b$).

Admin juga dapat mengaktifkan **Sistem Minus / Negative Marking** (misal: benar $+4$, salah $-1$, kosong $0$) untuk simulasi UTBK klasik atau olimpiade.

---

## 3. Langkah Merangkai Paket Blueprint

1. Siapkan butir soal di menu **Question Bank**. Pilih bank saat membuat atau mengubah soal; soal baru berstatus **Draft** secara default.
2. Ajukan soal untuk review dan pastikan soal yang akan dipakai berstatus **Disetujui (Approved)**. Blueprint hanya menampilkan soal aktif yang sudah disetujui.
3. Buka **Programs & Components** $\rightarrow$ **Component Assessments** (`admin://view/component-assessments`) dan klik **Rancang Paket Blueprint**.
4. Isi informasi paket: nama, durasi, visual mode, metode penilaian, negative marking, dan opsi **Acak Urutan Soal**. Jika pengacakan dimatikan, urutan soal mengikuti susunan yang dibuat pada setiap seksi.
5. Untuk setiap **Sub-tes / Seksi Soal**:
   - Masukkan nama seksi dan pilih satu **Bank Soal**.
   - Klik **Pilih soal**, cari butir yang diperlukan, lalu centang soal Approved dari bank tersebut.
   - Susun urutan butir dengan tombol naik/turun; hapus atau tambahkan butir kapan saja.
   - Jumlah soal seksi dan total soal blueprint dihitung dari pilihan aktual, bukan angka yang diketik terpisah.
   - Pilih mode transisi: *Langsung Lanjut* atau *Jeda Terjadwal*.
6. Tambahkan, hapus, dan susun urutan seksi menggunakan kontrol pada builder. Setiap seksi wajib memiliki bank dan minimal satu soal Approved sebelum blueprint dapat disimpan.
7. Klik **Simpan Blueprint**. Saat ujian dibuat dari blueprint, sistem memakai butir yang terpilih; soal lain di bank tidak ikut otomatis.

Blueprint lama yang belum mempunyai daftar soal pilihan tetap menggunakan perilaku pemilihan bank yang lama sampai diedit. Saat mengeditnya, lengkapi setiap seksi dengan bank dan soal Approved sebelum menyimpan.
